<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OpenNotificationController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $model = $request->user()
            ->notifications()
            ->where('id', $notification)
            ->firstOrFail();

        $model->markAsRead();

        return redirect()->to($model->data['url'] ?? route('orders.index'));
    }
}
