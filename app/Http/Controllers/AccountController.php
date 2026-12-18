<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function password(Request $request)
    {
        return Inertia::render('Account/Password', ['forced' => (bool) $request->user()->must_change_password]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);
        $user = $request->user();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        AuditLog::record('user.password_changed', $user);

        return redirect()->route($user->homeRoute())->with('success', 'Password updated.');
    }
}
