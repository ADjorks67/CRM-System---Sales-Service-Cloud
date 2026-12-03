<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Services\Orders\OrderVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrderTrackingVersionController extends Controller
{
    public function __invoke(string $shop, string $token, Request $request, OrderVersionService $versions): JsonResponse|Response
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        $order = PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('tracking_token', $token)
            ->first(['id', 'tenant_id']);

        abort_if($order === null, 404);

        $data = $versions->forOrder((int) $company->id, (int) $order->id);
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
