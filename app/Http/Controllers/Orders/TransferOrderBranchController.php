<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PrintOrder;
use App\Services\Orders\OrderWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransferOrderBranchController extends Controller
{
    public function __invoke(
        Request $request,
        PrintOrder $order,
        OrderWorkflowService $workflow,
    ): RedirectResponse {
        abort_unless($request->user()?->isShopOwner(), 403);
        $this->authorize('update', $order);

        $data = $request->validate([
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('tenant_id', (int) $order->tenant_id),
            ],
        ]);

        $branch = Branch::query()->findOrFail((int) $data['branch_id']);
        $workflow->transferBranch($order, $branch, $request->user());

        return redirect()
            ->to(route('orders.show', $order).'#details')
            ->with('success', 'Order moved to '.$branch->name.'.');
    }
}
