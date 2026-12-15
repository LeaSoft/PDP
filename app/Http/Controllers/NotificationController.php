<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;


class NotificationController extends Controller
{
    public function unread()
    {
        return Notification::where('user_id', auth()->id())
            ->where('read', false)
            ->orderByDesc('id')
            ->get();
    }

    /** The bell's badge: how many are unread, without sending them all */
    public function unreadCount()
    {
        return response()->json([
            'count' => Notification::where('user_id', auth()->id())->where('read', false)->count(),
        ]);
    }

    public function all()
    {
        return Notification::where('user_id', auth()->id())
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function markAsRead($id)
    {
        Notification::where('id', $id)
            ->where('user_id', auth()->id())
            ->where('read', false)
            ->update(['read' => true, 'read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }

    public function markAllRead(Request $request)
    {
        // Up to the newest one the panel showed: what came after it stays unread
        $upTo = $request->validate(['up_to' => ['nullable', 'integer']])['up_to'] ?? null;

        Notification::where('user_id', $request->user()->id)
            ->where('read', 0)
            ->when($upTo !== null, fn ($q) => $q->where('id', '<=', $upTo))
            ->update([
                'read'    => 1,
                'read_at' => now(),
            ]);

        return response()->json(['status' => 'ok']);
    }
}
