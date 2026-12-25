<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = AppNotification::query()
            ->where(function ($q) use ($user): void {
                $q->where('recipient_id', $user->id)
                    ->orWhere(function ($q2) use ($user): void {
                        $q2->whereNull('recipient_id')
                            ->where('role_target', $user->role);
                    });
            })
            ->latest();

        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $items = $query->limit(10)->get()->map(fn (AppNotification $n): array => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'action_url' => $n->action_url,
            'is_read' => $n->read_at !== null,
            'created_at_human' => $n->created_at?->diffForHumans(),
        ]);

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $items,
        ]);
    }

    public function markRead(Request $request, AppNotification $notification): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        $allowed = $notification->recipient_id === $user->id
            || ($notification->recipient_id === null && $notification->role_target === $user->role);

        abort_unless($allowed, 403);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return $notification->action_url
            ? redirect($notification->action_url)
            : back();
    }

    public function markAllRead(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        AppNotification::query()
            ->whereNull('read_at')
            ->where(function ($q) use ($user): void {
                $q->where('recipient_id', $user->id)
                    ->orWhere(function ($q2) use ($user): void {
                        $q2->whereNull('recipient_id')
                            ->where('role_target', $user->role);
                    });
            })
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Seluruh notifikasi ditandai sudah dibaca.');
    }
}
