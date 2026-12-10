<?php

namespace App\Support;

/**
 * Blocked needs "Why is it blocked?" (PDPs and skills). A status that comes without
 * a reason — from a template or an imported file — can't be Blocked: it starts as
 * Planned. Any other status has no reason.
 */
class BlockedStatus
{
    /** @return array{status: string, blocked_reason: ?string} */
    public static function normalize(?string $status, ?string $reason = null): array
    {
        $status = (string) ($status ?: 'Planned');
        $reason = trim((string) $reason);
        if ($status === 'Blocked' && $reason === '') {
            $status = 'Planned';
        }

        return ['status' => $status, 'blocked_reason' => $status === 'Blocked' ? $reason : null];
    }
}
