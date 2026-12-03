<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\StaffNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MarkNotificationsReadController extends Controller
{
    public function __construct(private readonly StaffNotificationService $notifications) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $this->notifications->markAllRead($request->user());

        return back();
    }
}
