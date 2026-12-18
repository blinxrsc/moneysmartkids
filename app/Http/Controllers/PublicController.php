<?php

namespace App\Http\Controllers;

use App\Models\LearningModule;
use App\Models\Plan;
use Inertia\Inertia;

class PublicController extends Controller
{
    public function home()
    {
        return Inertia::render('Welcome', [
            'modules' => LearningModule::where('is_published', true)->orderBy('number')->get(['number', 'title', 'emoji', 'tier', 'summary', 'color']),
            'plans' => Plan::where('is_active', true)->orderBy('sort')->get(),
        ]);
    }

    public function pricing()
    {
        return Inertia::render('Pricing', ['plans' => Plan::where('is_active', true)->orderBy('sort')->get()]);
    }
}
