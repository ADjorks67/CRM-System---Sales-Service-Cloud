<?php

namespace App\Http\Controllers\Privacy;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class PrivacyController extends Controller
{
    public function privacy(): View
    {
        return view('legal.privacy', [
            'version' => config('relata.legal.privacy.version'),
            'updatedOn' => config('relata.legal.privacy.updated_on'),
        ]);
    }

    public function terms(): View
    {
        return view('legal.terms', [
            'version' => config('relata.legal.terms.version'),
            'updatedOn' => config('relata.legal.terms.updated_on'),
        ]);
    }

    public function dataRequests(): View
    {
        return view('legal.data-requests', [
            'version' => config('relata.legal.privacy.version'),
            'updatedOn' => config('relata.legal.privacy.updated_on'),
        ]);
    }
}
