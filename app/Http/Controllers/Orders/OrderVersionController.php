<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\PrintOrder;
use App\Services\Orders\OrderVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrderVersionController extends Controller
{
    public function __invoke(Request $request, PrintOrder $order, OrderVersionService $versions): JsonResponse|Response
    {
        $this->authorize('view', $order);

        return $this->respond($request, $versions->forOrder((int) $order->tenant_id, (int) $order->id));
    }

    /**
     * @param  array{version: string, status: string}|null  $data
     */
    private function respond(Request $request, ?array $data): JsonResponse|Response
    {
        abort_if($data === null, 404);

        $etag = '"'.md5($data['version'].'|'.$data['status']).'"';

        if ($request->header('If-None-Match') === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        return response()
            ->json(['version' => $data['version'], 'status' => $data['status']])
            ->header('ETag', $etag)
            ->header('Cache-Control', 'no-store');
    }
}
