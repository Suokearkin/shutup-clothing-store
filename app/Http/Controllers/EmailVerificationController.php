<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    /** "Please verify your email" page, with a resend button. */
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('account.show');
        }

        return view('auth.verify-email');
    }

    /**
     * The signed link from the email. fulfill() marks the email verified and fires
     * the Verified event, which links earlier guest orders (App\Listeners\LinkGuestOrders).
     * EmailVerificationRequest only authorises the link for the logged-in user it was sent to.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('account.show')->with('status', 'Your email is already verified.');
        }

        $request->fulfill();

        return redirect()->route('account.show')->with('status', 'Thanks, your email is verified.');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('account.show');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'We sent a new verification link to '.$request->user()->email.'.');
    }
}
