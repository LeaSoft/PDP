<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;

class Pdp extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'priority',
        'eta',
        'status',
        'template_id',
        'creator_id',
        'is_draft',
        'draft_owner_id',
        'draft_mentor_ids',
        'blocked_reason',
        'closed_at',
        'closed_by_id',
        'close_summary',
    ];

    /** Description limit for new text (older, longer ones are kept until edited). */
    public const DESCRIPTION_MAX = 2000;

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'is_draft' => 'boolean',
        // Owner checks compare with === to the user's int id, whatever the DB driver returns
        'user_id' => 'integer',
        'draft_mentor_ids' => 'array',
        'closed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Who closed it ("Close PDP"); null while open, or if that account is gone */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /** Most a closing summary may hold */
    public const CLOSE_SUMMARY_MAX = 1000;

    public function skills(): HasMany
    {
        return $this->hasMany(PdpSkill::class)->orderBy('order_column');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(PdpTemplate::class, 'template_id');
    }

    /**
     * For a write that must not land on a closed PDP: call inside DB::transaction.
     * The row is read again under a lock, so it waits for a close happening at the
     * same moment and then refuses (422) instead of changing a closed PDP.
     */
    public function lockOpen(): self
    {
        $fresh = self::query()->lockForUpdate()->findOrFail($this->id);
        abort_if($fresh->isFinalized(), 422, 'The PDP is closed; reopen it to make changes');

        return $fresh;
    }

    public function isFinalized(): bool
    {
        // Closed with "Close PDP" (status Done). A draft is never closed: one saved
        // as Done before closing existed stays editable
        return ! $this->is_draft && $this->status === 'Done';
    }

    /** Published PDPs only: drafts are visible to their creator alone. */
    public function scopePublished($query)
    {
        return $query->where('is_draft', false);
    }

    public function curators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'pdp_curators', 'pdp_id', 'user_id')->withTimestamps();
    }

    public function isAccessibleBy(AuthenticatableContract $user): bool
    {
        if ($this->user_id === $user->getAuthIdentifier()) return true;
        return $this->curators()->where('user_id', $user->getAuthIdentifier())->exists();
    }

    protected static function booted(): void
    {
        // Files of its progress entries leave the disk with it (rows go by cascade)
        \App\Support\ProgressFiles::bind(self::class, 'pdp');
    }
}
