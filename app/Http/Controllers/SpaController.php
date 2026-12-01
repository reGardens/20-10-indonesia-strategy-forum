<?php

namespace App\Http\Controllers;

use App\Services\Isf\IsfSeoService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SpaController extends Controller
{
    public function index(?Request $request = null): View
    {
        $seo = app(IsfSeoService::class)->forRequest($request ?? request());

        return view('spa', ['seo' => $seo]);
    }
}
