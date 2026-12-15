<?php

namespace App\Http\Controllers;

class PageController extends Controller
{
    public function shipping()
    {
        return view('pages.shipping');
    }

    public function terms()
    {
        return view('pages.terms');
    }

    public function contact()
    {
        return view('pages.contact');
    }
}
