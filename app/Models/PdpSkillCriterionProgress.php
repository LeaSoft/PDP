<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PdpSkillCriterionProgress extends Model
{
    use HasFactory;

    protected $table = 'pdp_skill_criterion_progress';

    protected $fillable = [
        'pdp_skill_id',
        'criterion_index',
        'user_id',
        'note',
        'approved',
        'curator_comment',
        'status',
        'returned_by',
        'returned_at',
    ];

    protected $casts = ['returned_at' => 'datetime'];

    public function skill(): BelongsTo
    {
        return $this->belongsTo(PdpSkill::class, 'pdp_skill_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The mentor who returned the entry to the owner (with curator_comment) */
    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    /** Images and files attached to the entry */
    public function files(): HasMany
    {
        return $this->hasMany(PdpProgressFile::class, 'progress_id')->orderBy('id');
    }

    protected static function booted(): void
    {
        // Its files leave the disk with it (query-builder deletes call ProgressFiles themselves)
        \App\Support\ProgressFiles::bind(self::class, 'entry');
    }
}
