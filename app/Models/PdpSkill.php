<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdpSkill extends Model
{
    use HasFactory;

    protected $fillable = [
        'pdp_id',
        'skill',
        'description',
        'why',
        'blocked_reason',
        'criteria',
        'priority',
        'eta',
        'status',
        'order_column',
        'template_skill_key',
        'is_manual_override',
    ];

    protected $casts = [
        'is_manual_override' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function pdp(): BelongsTo
    {
        return $this->belongsTo(Pdp::class);
    }

    protected static function booted(): void
    {
        // Files of its progress entries leave the disk with it (rows go by cascade)
        \App\Support\ProgressFiles::bind(self::class, 'skill');
    }
}
