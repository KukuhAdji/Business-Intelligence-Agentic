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
            ->forUser($user)
            ->latest();

        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $items = $query->limit(10)->get()->map(fn (AppNotification $n): array => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'action_url' => $this->resolveSafeActionUrl($n->action_url),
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

        $safeUrl = $this->resolveSafeActionUrl($notification->action_url);

        return $safeUrl !== null ? redirect($safeUrl) : back();
    }

    public function markAllRead(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        AppNotification::query()
            ->forUser($user)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Seluruh notifikasi ditandai sudah dibaca.');
    }

    private function resolveSafeActionUrl(?string $rawUrl): ?string
    {
        $url = trim((string) $rawUrl);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        $parsed = parse_url($url);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (in_array($scheme, ['http', 'https'], true) && $appHost && $host === strtolower((string) $appHost)) {
            $path = (string) ($parsed['path'] ?? '/');
            $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';
            $fragment = isset($parsed['fragment']) ? '#'.$parsed['fragment'] : '';

            return $path.$query.$fragment;
        }

        return null;
    }
}
