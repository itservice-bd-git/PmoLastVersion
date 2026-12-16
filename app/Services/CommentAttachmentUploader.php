<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CommentAttachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Shared by ProjectController::storeNote() and CabinetController::storeNote()
 * (the Project and Cabinet Comment tabs both post through the same
 * ActivityLog 'note' flow): public/uploads, randomized filename, defensive
 * .htaccess, mime allowlist. Comments (chat) are the only place files are
 * uploaded to.
 */
class CommentAttachmentUploader
{
    private const UPLOAD_DIR = 'uploads/comment-attachments';

    public const ALLOWED_MIMES = 'pdf,doc,docx,xls,xlsx,jpg,jpeg,png,dwg,dxf';

    /** the largest file taken (KB): 20 MB */
    public const MAX_KB = 20480;

    /** the rule for each file attached anywhere in the app (a comment, a delivery, a task's chat) */
    public static function fileRule(): array
    {
        return ['file', 'max:'.self::MAX_KB, 'mimes:'.self::ALLOWED_MIMES];
    }

    /** the rules of a Comment tab's post (Project / Cabinet): the note and up to 5 files */
    public static function noteRules(): array
    {
        return [
            'note' => ['required', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => self::fileRule(),
        ];
    }

    /** the Thai messages of a "files" field holding up to $max files (the delivery windows) */
    public static function fileMessages(int $max): array
    {
        return ['files.max' => 'แนบได้ครั้งละไม่เกิน '.$max.' ไฟล์', 'files.*.max' => 'ไฟล์ :attribute ใหญ่เกิน 20 MB',
            'files.*.mimes' => 'แนบได้เฉพาะ PDF, Word, Excel, รูปภาพ (JPG / PNG), DWG / DXF', 'files.*.uploaded' => 'อัปโหลดไฟล์ไม่สำเร็จ (ไฟล์อาจใหญ่เกินไป)'];
    }

    /**
     * A Comment tab's post (Project / Cabinet): the note in the timeline with its files.
     *
     * @param  list<UploadedFile>  $files
     */
    public function note(int $projectId, Model $subject, string $note, array $files, ?int $userId): ActivityLog
    {
        $log = ActivityLog::record($projectId, $userId, $subject, 'note', $note);

        foreach ($files as $file) {
            $this->store($log, $file, $userId);
        }

        return $log;
    }

    /**
     * The folder is there and the web server may write to it (with its .htaccess). Asked before anything is saved where a
     * failed upload would leave half a save behind (activity_logs is MyISAM: no rollback), e.g. DeliveryFlow::deliver().
     */
    public function ready(): bool
    {
        $destination = public_path(self::UPLOAD_DIR);
        if (! is_dir($destination)) {
            @mkdir($destination, 0755, true);
        }
        $htaccess = $destination.'/.htaccess';
        if (is_dir($destination) && ! file_exists($htaccess)) {
            @file_put_contents($htaccess, "php_flag engine off\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phar\n");
        }

        return is_dir($destination) && is_writable($destination) && file_exists($htaccess);
    }

    public function store(ActivityLog $log, UploadedFile $file, ?int $userId): CommentAttachment
    {
        $destination = public_path(self::UPLOAD_DIR);

        if (! is_dir($destination)) {
            mkdir($destination, 0755, true);
        }

        $htaccess = $destination.'/.htaccess';
        if (! file_exists($htaccess)) {
            file_put_contents($htaccess, "php_flag engine off\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phar\n");
        }

        $originalName = $file->getClientOriginalName();
        $mimeType = $file->getClientMimeType();
        $size = $file->getSize();
        $storedName = Str::random(40).'.'.$file->getClientOriginalExtension();

        $file->move($destination, $storedName);

        return $log->attachments()->create([
            'original_name' => $originalName,
            'path' => $storedName,
            'mime_type' => $mimeType,
            'size' => $size,
            'uploaded_by' => $userId,
        ]);
    }
}
