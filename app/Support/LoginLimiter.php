<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Five tries a minute from one place, and twenty an hour for one account from anywhere. */
final class LoginLimiter
{
    private array $keys;

    public function __construct(string $account, ?string $ip)
    {
        $this->keys = [["login:$account|$ip", 5, 60], ["login:$account", 20, 3600]];
    }

    public function check(string $field = 'email'): void
    {
        foreach ($this->keys as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
                throw ValidationException::withMessages([$field => "Too many attempts. Try again in $minutes ".($minutes === 1 ? 'minute.' : 'minutes.')]);
            }
        }
    }

    public function fail(string $field = 'email', string $message = 'The email or password is not correct.'): never
    {
        foreach ($this->keys as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
        throw ValidationException::withMessages([$field => $message]);
    }

    public function clear(): void
    {
        foreach ($this->keys as [$key]) {
            RateLimiter::clear($key);
        }
    }
}
