<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\MassPrunable;

/** One action in the app: who, as whom (Login as), what and on what. */
class ActivityLog extends Model
{
    // One chunked DELETE a night, not a model per row
    use MassPrunable;

    /** How long rows are kept; older ones are removed daily (model:prune). */
    public const KEEP_MONTHS = 2;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'user_email', 'impersonator_id', 'impersonator_email',
        'action', 'description', 'details', 'meta', 'ip',
    ];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }
}
