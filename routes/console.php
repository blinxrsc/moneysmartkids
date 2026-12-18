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

// Needs a cron entry on the server: * * * * * php artisan schedule:run
Schedule::command('msk:weekly-interest')->weeklyOn(1, '00:05')->timezone('Asia/Kuala_Lumpur');
Schedule::command('msk:tick')->hourly();
