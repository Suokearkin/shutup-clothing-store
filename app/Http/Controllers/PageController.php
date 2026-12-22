<?php

namespace App\Http\Controllers;

use App\Services\StripeGateway;

class PageController extends Controller
{
    public function shipping()
    {
        return view('pages.shipping');
    }

    public function terms(StripeGateway $stripe)
    {
        return view('pages.terms', ['payByCard' => $stripe->enabled()]);
    }

    public function contact()
    {
        return view('pages.contact');
    }
}
