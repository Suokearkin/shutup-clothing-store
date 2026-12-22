<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email|max:190',
        ]);

        $email = strtolower($data['email']);

        $subscriber = Subscriber::createOrFirst(['email' => $email], ['source' => 'footer']);

        return back()->with('status', $subscriber->wasRecentlyCreated ? 'Subscribed successfully.' : 'You are already subscribed.');
    }
}
