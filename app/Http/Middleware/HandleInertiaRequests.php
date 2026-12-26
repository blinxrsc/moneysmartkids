<?php

namespace App\Http\Middleware;

use App\Models\Child;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $childId = $request->session()->get('child_id');

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'role_label' => \App\Models\User::ROLE_LABELS[$user->role] ?? $user->role] : null,
            ],
            'kid' => fn () => $childId ? Child::find($childId)?->summary() : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'celebrate' => fn () => $request->session()->get('celebrate'),
                'quizResult' => fn () => $request->session()->get('quizResult'),
                'tempPassword' => fn () => $request->session()->get('tempPassword'),
                'codeSent' => fn () => $request->session()->get('codeSent'),
            ],
        ]);
    }
}
