<?php

namespace App\Http\Controllers\Growth;

use App\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use App\Models\OrderStatusHistory;
use App\Models\PrintOrder;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderAssignmentController extends Controller
{
    public function __invoke(Request $request, PrintOrder $order, EntitlementService $entitlements): RedirectResponse
    {
        $entitlements->assertGrowth($request->user()->company);
        $this->authorize('assign', $order);

        $data = $request->validate([
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $assigneeId = $data['assigned_to_user_id'] ?? null;
        if ($assigneeId !== null) {
            $assignee = User::query()->findOrFail($assigneeId);
            abort_unless((int) $assignee->company_id === (int) $order->tenant_id, 403);
            if (! $request->user()->isShopOwner()) {
                abort_unless((int) $assignee->branch_id === (int) $order->branch_id, 403);
            }
            abort_unless($assignee->branch_id === null || (int) $assignee->branch_id === (int) $order->branch_id, 403);
            abort_if($assignee->hasRole(RoleSlug::ShopOwner), 422);
        }

        $duplicateKey = 'order-assign:'.$request->user()->id.':'.$order->id.':'.md5((string) json_encode($data));
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return redirect()
                ->to(route('orders.show', $order).'#details')
                ->with('error', 'This looks like a duplicate, it was already saved.');
        }

        $order->forceFill(['assigned_to_user_id' => $assigneeId])->save();

        OrderStatusHistory::query()->create([
            'tenant_id' => $order->tenant_id,
            'print_order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'changed_by_user_id' => $request->user()->id,
            'note' => $assigneeId
                ? 'Assigned to staff #'.$assigneeId
                : 'Assignment cleared',
        ]);

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Job assignment updated.');
    }
}
