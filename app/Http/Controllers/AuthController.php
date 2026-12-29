<?php

namespace App\Http\Controllers;

use App\Models\Child;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        return Inertia::render('Auth/Login', ['as' => $request->query('as', 'parent')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required', 'remember' => 'boolean']);
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password']], $data['remember'] ?? false)) {
            return back()->withErrors(['email' => 'That email and password don\'t match.']);
        }
        $user = Auth::user();
        if (! $user->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'This account has been disabled. Please contact your centre or Money Smart Kids HQ.']);
        }
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        \App\Models\AuditLog::record('auth.login', $user);

        return $user->role === \App\Models\User::PARENT
            ? redirect()->intended(route('parent.dashboard'))
            : redirect()->route($user->homeRoute());
    }

    public function kidLogin(Request $request)
    {
        $code = Str::upper(str_replace(' ', '', $request->validate(['code' => 'required|string|max:10'])['code']));
        if (strlen($code) === 6) {
            $code = substr($code, 0, 3).'-'.substr($code, 3);
        }
        $child = Child::with('parent')->where('access_code', $code)->first();
        if (! $child) {
            return back()->withErrors(['code' => 'Hmm, that code doesn\'t work. Check with your parent!']);
        }
        if (! $child->parent->activeSubscription()) {
            return back()->withErrors(['code' => 'Your family\'s subscription has ended. Ask your parent to renew it!']);
        }
        $request->session()->regenerate();
        $request->session()->put('child_id', $child->id);

        return redirect()->route('kid.home');
    }

    public function kidLogout(Request $request)
    {
        $request->session()->forget('child_id');

        return Auth::check() ? redirect()->route('parent.dashboard') : redirect()->route('login', ['as' => 'kid']);
    }

    /** Version of the privacy notice parents accept. Change it when the notice changes. */
    public const CONSENT_VERSION = '2026-12';

    public function showRegister()
    {
        return Inertia::render('Auth/Register', [
            'centres' => \App\Models\Centre::openForRegistration()->orderBy('state')->orderBy('name')->get(['id', 'name', 'city', 'state']),
        ]);
    }

    /** FR-003: parent registers, chooses a licensee centre and accepts the privacy notice. */
    public function register(Request $request)
    {
        $centresOpen = \App\Models\Centre::openForRegistration()->exists();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190|unique:users',
            'phone' => ['required', 'string', 'max:30', function ($attr, $value, $fail) {
                if (! \App\Services\VerificationService::normalisePhone($value)) {
                    $fail('Enter a Malaysian mobile number, e.g. 012-345 6789.');
                }
            }],
            'centre_id' => [$centresOpen ? 'required' : 'nullable', 'integer', function ($attr, $value, $fail) {
                if ($value && ! \App\Models\Centre::openForRegistration()->whereKey($value)->exists()) {
                    $fail('Please choose a centre from the list.');
                }
            }],
            'password' => ['required', 'confirmed', Password::min(8)],
            'consent' => 'accepted',
        ], ['consent.accepted' => 'Please agree to the terms and the privacy notice.', 'centre_id.required' => 'Please choose your centre.']);
        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'],
            'password' => $data['password'],
            'role' => User::PARENT,
            'centre_id' => $data['centre_id'] ?? null,
        ]);
        $user->forceFill(['consent_version' => self::CONSENT_VERSION, 'consented_at' => now()])->save();
        \App\Models\AuditLog::record('parent.registered', $user, ['centre_id' => $user->centre_id, 'consent_version' => self::CONSENT_VERSION]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verify.show')->with('success', 'Welcome to Money Smart Kids! Please verify your email or phone.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
