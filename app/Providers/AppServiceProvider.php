<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (PHP_VERSION_ID >= 80600 && ! $this->app->runningUnitTests()) {
            $previousHandler = set_error_handler(null);
            set_error_handler(static function (int $level, string $message, string $file = '', int $line = 0) use ($previousHandler) {
                if (
                    $level === E_WARNING
                    && str_contains($message, 'SessionHandlerInterface is missing the ')
                    && str_contains($message, 'which will be required in PHP 9.0')
                ) {
                    return true;
                }

                return $previousHandler ? $previousHandler($level, $message, $file, $line) : false;
            });
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
