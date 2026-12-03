<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\StaffNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NotificationPollController extends Controller
{
    public function __construct(private readonly StaffNotificationService $notifications) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $user = $request->user();
        $after = (string) $request->query('after', '');

        $counts = $this->notifications->badgeCounts($user);
        $unread = $this->notifications->unreadCount($user);

        $events = $user->notifications()
            ->where('created_at', '>=', now()->subDays(30))
            ->when($after !== '', fn ($query) => $query->where('created_at', '>=', $after))
            ->latest('created_at')
            ->limit(20)
            ->get();

        $latest = $user->notifications()->max('created_at');
        $signature = md5(implode('|', [
            $user->id,
            $after,
            $counts['orders'],
            $counts['payments'],
            $unread,
            (string) $latest,
            $events->pluck('id')->implode(','),
        ]));
        $etag = '"'.$signature.'"';

        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        return response()->json([
            'orders' => $counts['orders'],
            'payments' => $counts['payments'],
            'unread' => $unread,
            'latest' => $latest,
            'events' => $events->map(fn ($notification): array => [
                'id' => $notification->id,
                'kind' => $notification->data['kind'] ?? null,
                'message' => $notification->data['message'] ?? '',
                'reference' => $notification->data['reference'] ?? null,
                'url' => $notification->data['url'] ?? null,
                'open_url' => route('notifications.open', $notification->id),
                'time' => $notification->created_at?->diffForHumans(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->values(),
        ])->header('ETag', $etag)->header('Cache-Control', 'no-store');
    }
}
