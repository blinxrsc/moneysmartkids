<?php

namespace App\Providers;

use App\Services\Payments\BillplzGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SimulatedGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\Sms\SmsSender::class, fn () => match (config('services.sms.driver')) {
            default => new \App\Services\Sms\LogSmsSender,
        });
        $this->app->bind(PaymentGateway::class, fn () => match (config('services.payment_gateway')) {
            'billplz' => new BillplzGateway,
            default => new SimulatedGateway,
        });
    }

    public function boot(): void
    {
        //
    }
}
