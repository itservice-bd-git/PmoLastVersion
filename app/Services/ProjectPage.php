<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\Project;
use App\Models\ProjectDateReason;
use App\Models\ProjectDelivery;
use App\Models\ProjectFat;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything the project page (projects.show) reads from the database, worked out before the view renders it: the header's
 * FAT / delivery tiles and followers, the ข้อมูลโครงการ tab, the วัน FAT panel (_fat), the การจัดส่ง panel (_delivery) and
 * the เลื่อน / แก้วัน windows (_dates, the cabinet page's too). The views only lay it out (CLAUDE.md "Views do not query").
 */
class ProjectPage
{
    public function __construct(private ProjectDates $dates) {}

    /** All of the page's data, for ProjectController::show. */
    public function build(Project $project, User $user): array
    {
        $fats = $project->fats()->get();   // the header, the status line and the FAT panel share one read
        $canAppt = $user->canDispatchWork() && ! $project->isLocked();

        return [
            'hdrFat' => ProjectFat::current($fats),
            'hdrRounds' => $project->deliveries()->with('vehicles.vehicle')
                ->when(! DeliveryFlow::canBook($user), fn ($q) => $q->where('status', '!=', ProjectDelivery::DRAFT))->get(),
            'hdrCanAppt' => $canAppt,
            'followers' => $project->followers()->orderBy('name')->get(['users.id', 'name']),
            // ข้อมูลโครงการ: the cabinets' sizes, most used first; เลื่อน / แก้วัน: how many rounds, and the button
            'sizes' => $project->cabinets()->whereNotNull('size')->where('size', '!=', '')->pluck('size')->countBy()->sortDesc(),
            'dates' => $this->dates->summary($project),
            'canDates' => $canAppt,
            'canFatResult' => $user->canRecordFat() && ! $project->isLocked(),   // ผล FAT: QC too (edit.fat_result)
        ] + $this->fat($project, $fats, $canAppt)
            + $this->delivery($project, $canAppt)
            + $this->dateWindow($project, $canAppt);
    }

    /** วัน FAT (_fat): its rounds, the cabinets to pick, the move history, and (Admin / PM) the window's starting values. */
    public function fat(Project $project, Collection $fats, bool $canFat): array
    {
        $cabinets = $project->cabinets()->orderBy('sequence')->orderBy('id')->get(['id', 'mo_no', 'cabinet_name']);
        $ids = $cabinets->pluck('id')->all();

        return [
            'fats' => $fats,
            'canFat' => $canFat,
            'fatCabinets' => $cabinets,
            // a new round ('new'), each round to edit, and each failed round booked again ('again{id}')
            'fatForms' => $canFat ? ['new' => ProjectFat::formData($project, null, $fats, $ids)]
                + $fats->mapWithKeys(fn ($f) => [$f->id => ProjectFat::formData($project, $f, $fats, $ids)])->all()
                + $fats->where('status', ProjectFat::FAILED)->mapWithKeys(fn ($f) => ['again'.$f->id => ProjectFat::formData($project, null, $fats, $ids, $f)])->all() : [],
            'fatMoves' => EventDates::history($project, EventDates::FAT),
        ];
    }

    /** การจัดส่ง (_delivery): every round, the photos of those that arrived, the window's data and each round's starting values. */
    public function delivery(Project $project, bool $canDeliver): array
    {
        $rounds = $project->deliveries()->with('vehicles.vehicle', 'rejecter', 'biller')->get();
        // a round still to go opens in the window (draft, sent back, waiting, scheduled); one that left or arrived does not
        $editable = $rounds->whereNotIn('status', [ProjectDelivery::DEPARTED, ProjectDelivery::DELIVERED]);

        return [
            'rounds' => $rounds,
            'roundFiles' => ProjectDelivery::filesOf($rounds->where('status', ProjectDelivery::DELIVERED)->pluck('id')),   // sent with ส่งถึงแล้ว
            'canDeliver' => $canDeliver,
            'win' => DeliveryWindow::data($project),
            'deliveryForms' => $canDeliver
                ? ['new' => DeliveryWindow::form($project, null)] + $editable->mapWithKeys(fn ($d) => [$d->id => DeliveryWindow::form($project, $d)])->all()
                : [],
            'dlMoves' => EventDates::history($project, EventDates::DELIVERY),
            // a round PM runs alone: its Checklist items still open before แจ้งเปิดบิล, and the ส่งมอบ window's values
            'ownLeft' => $rounds->filter(fn ($d) => $d->pm_run && $d->status === ProjectDelivery::SCHEDULED && ! $d->billed_at)
                ->mapWithKeys(fn ($d) => [$d->id => array_sum(app(DeliveryChecklist::class)->remaining(array_map('intval', $d->cabinet_ids ?? [])))]),
            'handovers' => $canDeliver ? $rounds->filter(fn ($d) => $d->pm_run && ($d->billed_at || $d->status === ProjectDelivery::DELIVERED))
                ->mapWithKeys(fn ($d) => [$d->id => ['id' => $d->id, 'url' => route('project-deliveries.handover', $d), 'again' => $d->status === ProjectDelivery::DELIVERED,
                    'title' => ($d->status === ProjectDelivery::DELIVERED ? 'แก้การส่งมอบรอบที่ ' : 'ส่งมอบรอบที่ ').$d->round,
                    'at' => ($d->delivered_at ?? now())->format('Y-m-d H:i'), 'receiver' => (string) $d->receiver, 'doc_no' => (string) $d->doc_no,
                    'invoice_no' => (string) $d->invoice_no, 'issue' => (string) $d->issue]])->all() : [],
        ];
    }

    /**
     * เลื่อน / แก้วัน (_dates) of a project or a cabinet: the reasons to pick, the FAT / delivery rounds that go along (a
     * project's own), and the departments a postponement tells. Only Admin / PM ($canDates) get the form, so only they need it.
     */
    public function dateWindow(Project|Cabinet $subject, bool $canDates): array
    {
        return [
            'reasons' => $canDates ? ProjectDateReason::where('is_active', true)->orderBy('sequence')->orderBy('id')->get(['id', 'name']) : collect(),
            'linked' => $canDates && $subject instanceof Project ? ProjectDates::linkedEvents($subject) : collect(),
            'notifyDepts' => $canDates ? ProjectDates::departments($subject)->pluck('name') : collect(),
        ];
    }
}
