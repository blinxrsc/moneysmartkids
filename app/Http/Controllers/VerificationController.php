<?php

namespace App\Http\Controllers;

use App\Services\VerificationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** FR-003: verify email / phone with a one-time code. */
class VerificationController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Auth/Verify', [
            'email' => $user->email,
            'phone' => $user->phone,
            'emailVerified' => (bool) $user->email_verified_at,
            'phoneVerified' => (bool) $user->phone_verified_at,
            'testMode' => (bool) config('services.verification_test_mode'),
        ]);
    }

    public function send(Request $request, VerificationService $verification)
    {
        $channel = $request->validate(['channel' => 'required|in:email,phone'])['channel'];
        $code = $verification->send($request->user(), $channel);
        $where = $channel === 'email' ? 'your email' : 'your phone';
        $msg = "We sent a 6-digit code to {$where}.";
        if (config('services.verification_test_mode')) {
            $msg .= " (Test mode: the code is {$code}.)";
        }

        return back()->with('success', $msg)->with('codeSent', $channel);
    }

    public function confirm(Request $request, VerificationService $verification)
    {
        $data = $request->validate(['channel' => 'required|in:email,phone', 'code' => 'required|digits:6']);
        $verification->verify($request->user(), $data['channel'], $data['code']);

        return redirect()->route('parent.dashboard')->with('success', 'Verified! Now add your children.')->with('celebrate', true);
    }

    /** Lets a parent fix a mistyped phone number before verifying it. */
    public function updatePhone(Request $request)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', function ($attr, $value, $fail) {
            if (! VerificationService::normalisePhone($value)) {
                $fail('Enter a Malaysian mobile number, e.g. 012-345 6789.');
            }
        }]]);
        $request->user()->forceFill(['phone' => $data['phone'], 'phone_verified_at' => null])->save();

        return back()->with('success', 'Phone number updated.');
    }
}
