<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected static function booted(): void
    {
        static::deleted(fn (Attachment $a) => Storage::disk('local')->delete($a->path));
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Can be looked at in the browser without downloading: a PDF or a picture. */
    public function isViewable(): bool
    {
        return in_array($this->mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    }

    /** What the preview window (partials/doc-preview) is opened with. */
    public function previewData(): array
    {
        return [
            'title' => $this->original_name,
            'url' => route('attachments.download', ['attachment' => $this, 'view' => 1]),
            'download' => route('attachments.download', $this),
            'label' => __('Faylı yüklə'),
        ];
    }

    public function humanSize(): string
    {
        $size = (float) $this->size;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($size < 1024) {
                return round($size, 1).' '.$unit;
            }
            $size /= 1024;
        }

        return round($size, 1).' TB';
    }
}
