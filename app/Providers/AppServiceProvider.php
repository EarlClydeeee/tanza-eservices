<?php

namespace App\Providers;

use App\Contracts\FileScanner;
use App\Contracts\PaymentGateway;
use App\Contracts\SmsSender;
use App\Drivers\BasicScanner;
use App\Drivers\FakeGateway;
use App\Drivers\LogSms;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /** Add a real provider here, then name it in .env. */
    public const DRIVERS = [
        'payments' => [PaymentGateway::class, ['fake' => FakeGateway::class]],
        'sms' => [SmsSender::class, ['log' => LogSms::class]],
        'scanner' => [FileScanner::class, ['basic' => BasicScanner::class]],
    ];

    public const TEST_ONLY = [FakeGateway::class, LogSms::class, BasicScanner::class];

    public function register(): void
    {
        foreach (self::DRIVERS as $key => [$contract, $drivers]) {
            $this->app->singleton($contract, function ($app) use ($key, $drivers) {
                $class = $drivers[config("tanza.$key.driver")] ?? throw new RuntimeException("Unknown $key driver.");
                if ($app->isProduction() && in_array($class, self::TEST_ONLY, true)) {
                    throw new RuntimeException("The $key driver is for testing only and cannot run in production.");
                }

                return new $class;
            });
        }
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(fn () => $this->app->isProduction() ? Password::min(8)->uncompromised() : Password::min(8));

        RateLimiter::for('lookup', fn (Request $r) => [Limit::perMinute(10)->by('m'.$r->ip()), Limit::perHour(60)->by('h'.$r->ip())]);
        RateLimiter::for('account', fn (Request $r) => Limit::perMinute(6)->by($r->user()?->id ?: $r->ip()));
    }
}
