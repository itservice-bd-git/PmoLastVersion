<?php

namespace App\Services\Concerns;

use App\Models\ActivityLog;
use App\Models\Cabinet;
use App\Models\ProjectDelivery;
use App\Models\User;
use App\Services\DeliveryChecklist;
use App\Services\ProjectLock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * DeliveryFlow, a round PM runs alone (ลูกค้ามารับเอง, ไม่มีการจัดส่ง - pm_run): no vehicle, no packing by the delivery
 * department. แจ้งเปิดบิล once every other Checklist item of its cabinets is ticked (the billing department hears it as
 * ever), then ส่งมอบเสร็จสิ้น, which ticks ห่อตู้ / ดำเนินการส่งมอบ / ส่งมอบเสร็จสิ้น of every cabinet in it. A step back
 * by PM unticks them.
 */
trait DeliveryHandover
{
    public function billOwn(ProjectDelivery $delivery, User $actor): ProjectDelivery
    {
        $this->assert(self::canBook($actor), 'แจ้งเปิดบิลได้เฉพาะ Admin / PM');

        return DB::transaction(function () use ($delivery, $actor) {
            $d = $this->own($delivery);
            $this->assert(! $d->date_pending_at, self::PENDING_TEXT);
            $this->assert($d->status === ProjectDelivery::SCHEDULED && ! $d->billed_at, $d->status === ProjectDelivery::DELIVERED ? 'รอบนี้ส่งมอบแล้ว' : 'รอบนี้แจ้งเปิดบิลแล้ว');
            $ids = array_map('intval', $d->cabinet_ids ?? []);
            if ($left = $this->checklist->remaining($ids)) {
                $this->assert(false, 'แจ้งเปิดบิลไม่ได้ · งานยังไม่เสร็จ: '.Cabinet::whereIn('id', array_keys($left))->orderBy('sequence')->orderBy('id')
                    ->get(['id', 'mo_no', 'cabinet_name'])->map(fn ($c) => ($c->mo_no ?: $c->cabinet_name).' (เหลือ '.$left[$c->id].' รายการ)')->implode(', '));
            }
            $d->fill(['billed_at' => now(), 'billed_by' => $actor->id])->save();
            $this->checklist->mark($ids, DeliveryChecklist::BILL, true, $actor);

            $this->log($actor, $d, "การจัดส่งรอบที่ {$d->round}: แจ้งเปิดบิล · ".$this->describe($d));
            $this->notices->deliveryBilling($d, $actor);

            return $d;
        });
    }

    /**
     * ส่งมอบเสร็จสิ้น (saved again = a correction): when, who received it, the delivery note, the IV, a note and files
     * (a project comment carrying the round's id, as deliver()).
     *
     * @param  array{delivered_date: string, delivered_time?: ?string, receiver?: ?string, doc_no?: ?string, invoice_no?: ?string, issue?: ?string}  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function handOver(ProjectDelivery $delivery, array $data, User $actor, array $files = []): ProjectDelivery
    {
        $this->assert(self::canBook($actor), 'บันทึกส่งมอบได้เฉพาะ Admin / PM');
        if ($files && ! $this->uploader->ready()) {
            throw ValidationException::withMessages(['files' => 'เซิร์ฟเวอร์เก็บไฟล์ไม่ได้ (โฟลเดอร์ uploads/comment-attachments เขียนไม่ได้) · ยังไม่ได้บันทึก · แจ้งผู้ดูแลระบบ หรือบันทึกโดยไม่แนบไฟล์']);
        }

        return DB::transaction(function () use ($delivery, $data, $actor, $files) {
            $d = $this->own($delivery);
            $again = $d->status === ProjectDelivery::DELIVERED;
            $this->assert($again || (bool) $d->billed_at, 'แจ้งเปิดบิลก่อน');
            $this->assert($again || ! ProjectLock::isLocked($d->project_id), ProjectLock::message($d->project_id));
            $ids = array_map('intval', $d->cabinet_ids ?? []);
            $at = Carbon::parse($data['delivered_date'].' '.(($data['delivered_time'] ?? null) ?: '00:00'));
            $text = fn (string $k) => mb_substr(trim((string) ($data[$k] ?? '')), 0, 500) ?: null;
            $d->fill(['status' => ProjectDelivery::DELIVERED, 'departed_at' => $at, 'delivered_at' => $at,
                'packed' => $d->packed ?: (array_fill_keys($ids, $at->format('Y-m-d H:i')) ?: null),
                'receiver' => $text('receiver'), 'doc_no' => $text('doc_no'), 'issue' => $text('issue')]
                + (array_key_exists('invoice_no', $data) ? ['invoice_no' => $text('invoice_no')] : []))->save();
            if (! $again) {
                foreach ([DeliveryChecklist::PACK, DeliveryChecklist::DEPART, DeliveryChecklist::DELIVER] as $step) {
                    $this->checklist->mark($ids, $step, true, $actor);
                }
            }

            $line = ($again ? 'แก้การส่งมอบ ' : 'ส่งมอบเสร็จสิ้น ').$at->thaiDate().($at->format('H:i') !== '00:00' ? ' '.$at->format('H:i').' น.' : '').' · '.$this->describe($d)
                .($d->receiver ? ' · ผู้รับ '.$d->receiver : '').($d->doc_no ? ' · ใบส่งของ '.$d->doc_no : '').($d->invoice_no ? ' · IV '.$d->invoice_no : '')
                .($d->issue ? ' · หมายเหตุ: '.$d->issue : '').($files ? ' · แนบไฟล์ '.count($files).' ไฟล์' : '');
            $this->log($actor, $d, "การจัดส่งรอบที่ {$d->round}: {$line}");
            if ($files) {
                $note = ActivityLog::record($d->project_id, $actor->id, $d->project, 'note', "ไฟล์การส่งมอบรอบที่ {$d->round} · ".$at->thaiDate(), ['delivery_id' => $d->id]);
                foreach ($files as $file) {
                    $this->uploader->store($note, $file, $actor->id);
                }
            }

            return $d;
        });
    }

    /** ย้อนขั้น, one step: ส่งมอบแล้ว → แจ้งเปิดบิลแล้ว → รอแจ้งเปิดบิล. */
    public function stepBackOwn(ProjectDelivery $delivery, User $actor): ProjectDelivery
    {
        $this->assert(self::canBook($actor), 'ย้อนขั้นได้เฉพาะ Admin / PM');

        return DB::transaction(function () use ($delivery, $actor) {
            $d = $this->own($delivery);
            $this->assert(! ProjectLock::isLocked($d->project_id), ProjectLock::message($d->project_id));
            $ids = array_map('intval', $d->cabinet_ids ?? []);
            $from = $d->step()['text'];
            if ($d->status === ProjectDelivery::DELIVERED) {
                $d->fill(['status' => ProjectDelivery::SCHEDULED, 'departed_at' => null, 'delivered_at' => null, 'packed' => null, 'receiver' => null, 'doc_no' => null, 'issue' => null])->save();
                foreach ([DeliveryChecklist::DELIVER, DeliveryChecklist::DEPART, DeliveryChecklist::PACK] as $step) {
                    $this->checklist->mark($ids, $step, false, $actor);
                }
            } elseif ($d->billed_at) {
                $d->fill(['billed_at' => null, 'billed_by' => null])->save();
                $this->checklist->mark($ids, DeliveryChecklist::BILL, false, $actor);
            } else {
                $this->assert(false, 'ไม่มีขั้นให้ย้อน');
            }
            $this->log($actor, $d, "การจัดส่งรอบที่ {$d->round}: ย้อนขั้น {$from} → ".$d->step()['text']);

            return $d;
        });
    }

    /** The round, locked; only one PM runs alone. */
    private function own(ProjectDelivery $delivery): ProjectDelivery
    {
        $d = $this->lock($delivery);
        $this->assert((bool) $d->pm_run, 'รอบนี้ส่งผ่านแผนกจัดส่ง');

        return $d;
    }
}
