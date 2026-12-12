<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file attached to a progress entry; `path` is on the private disk and never sent out. */
class PdpProgressFile extends Model
{
    protected $fillable = ['progress_id', 'user_id', 'name', 'path', 'mime', 'size'];

    protected $hidden = ['path', 'user_id', 'progress_id', 'updated_at'];

    protected $appends = ['url', 'is_image', 'is_html', 'is_pdf', 'is_text'];

    protected $casts = ['size' => 'integer'];

    /** Image types shown inline (a preview); everything else is downloaded. */
    public const INLINE_IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    public function progress(): BelongsTo
    {
        return $this->belongsTo(PdpSkillCriterionProgress::class, 'progress_id');
    }

    public function getUrlAttribute(): string
    {
        return '/progress-files/'.$this->id;
    }

    public function getIsImageAttribute(): bool
    {
        return in_array($this->mime, self::INLINE_IMAGES, true);
    }

    /** A real PDF (by its content, not the name): opened in the browser's PDF viewer. */
    public function getIsPdfAttribute(): bool
    {
        return $this->mime === 'application/pdf';
    }

    /** JSON or plain text: opened in a tab as text (never run, whatever it holds). */
    public function getIsTextAttribute(): bool
    {
        return in_array(strtolower(pathinfo($this->name, PATHINFO_EXTENSION)), ['json', 'txt'], true) && ! $this->is_pdf && ! $this->is_image;
    }

    /** An HTML report: opened in the browser, sandboxed (PdpProgressFileController::show). */
    public function getIsHtmlAttribute(): bool
    {
        return in_array(strtolower(pathinfo($this->name, PATHINFO_EXTENSION)), ['html', 'htm'], true) && ! $this->is_pdf && ! $this->is_image;
    }
}
