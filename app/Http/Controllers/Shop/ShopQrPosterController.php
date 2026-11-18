<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Support\QrSvg;
use Illuminate\View\View;

class ShopQrPosterController extends Controller
{
    public function __invoke(): View
    {
        $company = auth()->user()?->company;
        abort_unless($company !== null && filled($company->slug), 404);

        $orderUrl = route('public.orders.create', $company->slug);

        return view('shop.qr-poster', [
            'company' => $company,
            'orderUrl' => $orderUrl,
            'qrImageUrl' => QrSvg::imageUrl($orderUrl, 320),
        ]);
    }
}
