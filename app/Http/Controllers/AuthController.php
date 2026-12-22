<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Those credentials do not match our records.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        // Back to the page that sent them to log in (e.g. an email verification link).
        return redirect()->intended(route('account.show'));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // Guest orders are NOT linked here: anyone can type any email at
        // registration. They are linked once the email is verified (see
        // App\Listeners\LinkGuestOrders).
        try {
            event(new Registered($user));
        } catch (\Throwable $e) {
            // The account exists; the user can use "Resend verification email".
            Log::error('Verification email could not be sent.', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        Auth::login($user);

        return redirect()->route('account.show')
            ->with('status', 'Account created. Check your email for a link to verify your address.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showAccount()
    {
        $orders = auth()->user()->orders()->with('items')->latest()->get();

        return view('auth.account', compact('orders'));
    }
}
