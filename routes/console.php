<?php

use App\Models\Redemption;
use App\Services\PointsService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('msk:weekly-interest', function (PointsService $points) {
    $this->info('Interest paid to '.$points->payWeeklyInterest().' children.');
})->purpose('Pay weekly Savings Vault interest');

Artisan::command('msk:tick', function (PointsService $points) {
    $matured = $points->matureLocks();
    Redemption::where('status', 'cooling_off')->where('cooling_ends_at', '<=', now())->update(['status' => 'awaiting_parent']);
    $this->info("Matured {$matured} goal locks.");
})->purpose('Mature goal locks and move finished cooling-off requests to parents');

Artisan::command('msk:renew-subscriptions', function (\App\Services\RenewalService $renewals) {
    $r = $renewals->run();
    $this->info("Renewed {$r['renewed']}, failed {$r['failed']}, reminders sent {$r['reminded']}.");
})->purpose('Charge saved cards for plans that are ending, and remind parents who pay by hand');

// Needs a cron entry on the server: * * * * * php artisan schedule:run
Schedule::command('msk:weekly-interest')->weeklyOn(1, '00:05')->timezone('Asia/Kuala_Lumpur');
Schedule::command('msk:tick')->hourly();
Schedule::command('msk:renew-subscriptions')->dailyAt('09:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping();

Artisan::command('msk:prune-evidence', function (\App\Services\HomeActionService $actions) {
    $this->info('Deleted '.$actions->pruneEvidence().' old home action photos.');
})->purpose('Delete home action photos after the retention period');
Schedule::command('msk:prune-evidence')->dailyAt('03:30')->timezone('Asia/Kuala_Lumpur');

Artisan::command('msk:live-class-reminders', function (\App\Services\LiveSessionService $live) {
    $this->info('Reminders sent for '.$live->sendReminders().' live classes.');
})->purpose('Email parents the day before a live class');
Schedule::command('msk:live-class-reminders')->hourly()->withoutOverlapping();
