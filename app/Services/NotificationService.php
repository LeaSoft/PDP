<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Pdp;
use App\Models\PdpSkill;
use App\Models\User;

class NotificationService
{
    public function send(int $userId, string $title, string $message = '', string $type = 'info', ?string $url = null)
    {
        return Notification::create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'url' => $url,
        ]);
    }

    /**
     * Tells the PDP's mentors that the owner added a progress entry, or sent a returned one again.
     * Every mentor gets it (whoever approves first, the link shows the entry as it is now),
     * except the one who did it. Type "entry": not counted as an approval or a comment on the PDP page.
     */
    public function entryForMentors(Pdp $pdp, PdpSkill $skill, int $index, int $entryId, User $actor, bool $resubmitted): void
    {
        if ($pdp->is_draft) {
            return;
        }
        $who = $actor->name ?: 'Your mentee';
        [$title, $message] = $resubmitted
            ? ['Entry sent again', "{$who} changed a returned progress entry in “{$skill->skill}” and sent it again"]
            : ['New progress entry', "{$who} added a progress entry in “{$skill->skill}”"];

        $mentorIds = $pdp->curators()->where('users.id', '!=', $actor->id)->pluck('users.id');
        foreach ($mentorIds as $id) {
            $this->send((int) $id, $title, $message, 'entry', "/pdps/{$pdp->id}?skill={$skill->id}&criterion={$index}&entry={$entryId}");
        }
    }

    /**
     * Tells the people just made mentors of a published PDP, except the one who did it
     * (a mentor who creates a PDP for a mentee and stays its mentor).
     *
     * @param  int[]  $mentorIds
     */
    public function addedAsMentor(Pdp $pdp, array $mentorIds, int $actorId): void
    {
        if ($pdp->is_draft) {
            return;
        }
        $actor = User::query()->find($actorId);
        $owner = (int) $pdp->user_id === $actorId ? null : User::query()->find($pdp->user_id);
        // "Oleh added you as a mentor of “QA Plan”", "… of Petro’s PDP “QA Plan”" when made for someone else
        $of = $owner ? ($owner->name ?: 'a colleague')."’s PDP “{$pdp->title}”" : "“{$pdp->title}”";

        foreach (array_unique(array_map('intval', $mentorIds)) as $id) {
            if ($id === $actorId || $id === (int) $pdp->user_id) {
                continue;
            }
            $this->send($id, 'You are a mentor', ($actor?->name ?: 'A colleague')." added you as a mentor of {$of}", 'info', "/pdps/{$pdp->id}");
        }
    }

    /**
     * Tells the owner and the mentors of a PDP what happened to it (closed, reopened, deleted,
     * restored), except the one who did it. $url null: the PDP can't be opened any more.
     */
    public function pdpChanged(Pdp $pdp, ?int $actorId, string $title, string $message, ?string $url): void
    {
        if ($pdp->is_draft) {
            return;
        }
        $people = $pdp->curators()->pluck('users.id')->map(fn ($id) => (int) $id)
            ->push((int) $pdp->user_id)
            ->unique()
            ->reject(fn (int $id) => $id === $actorId || $id === 0);
        foreach ($people as $id) {
            $this->send($id, $title, $message, 'info', $url);
        }
    }

    /** "Petro removed you from the mentors of “QA Plan”": no link, it isn't theirs to open any more. */
    public function removedAsMentor(Pdp $pdp, int $mentorId, User $actor): void
    {
        if ($pdp->is_draft || $mentorId === (int) $actor->id) {
            return;
        }
        $this->send($mentorId, 'No longer a mentor', ($actor->name ?: 'The owner')." removed you from the mentors of “{$pdp->title}”", 'info');
    }

    /** Someone else (a moderator, an admin) changed what is shown about you: your level, your roles. */
    public function forPerson(int $userId, User $actor, string $title, string $message, ?string $url = null): void
    {
        if ($userId === (int) $actor->id) {
            return;
        }
        $this->send($userId, $title, $message, 'info', $url);
    }
}
