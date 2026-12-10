<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file attached to a progress entry; `path` is on the private disk and never sent out. */
class PdpProgressFile extends Model
{
    protected $fillable = ['progress_id', 'user_id', 'name', 'path', 'mime', 'size'];

    protected $hidden = ['path', 'user_id', 'progress_id', 'updated_at'];

    protected $appends = ['url', 'is_image'];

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
}
