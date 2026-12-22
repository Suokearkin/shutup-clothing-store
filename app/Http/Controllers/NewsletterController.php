<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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

    /**
     * Both methods sit behind the `signed` middleware, so only someone holding a
     * link we generated can reach them. GET only asks for confirmation (mail
     * scanners prefetch links and must not unsubscribe people); the POST, which
     * mail clients also use for one-click unsubscribe, does the removal.
     */
    public function showUnsubscribe(int $subscriber): View
    {
        $found = Subscriber::find($subscriber);

        return view('newsletter.unsubscribe', ['subscriber' => $found, 'done' => $found === null]);
    }

    public function unsubscribe(int $subscriber): View
    {
        // Plain id (not model binding) so a link used twice, or after an admin
        // removed the row, still gets a friendly page rather than a 404.
        Subscriber::whereKey($subscriber)->delete();

        return view('newsletter.unsubscribe', ['subscriber' => null, 'done' => true]);
    }
}
