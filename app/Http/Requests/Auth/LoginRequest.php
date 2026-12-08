<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends FormRequest
{
    // Nombre d'échecs autorisés par minute et par IP.
    private const int MAX_ATTEMPTS = 5;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Vérifie le mot de passe partagé ; lève une erreur de validation en cas d'échec ou de blocage.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! $this->passwordMatches()) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages(['password' => __('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    private function passwordMatches(): bool
    {
        $hash = (string) config('ytd.password_hash');

        if ($hash === '') {
            Log::warning('YTD_PASSWORD_HASH est vide : connexion impossible. Lancez `php artisan ytd:password`.');

            return false;
        }

        return Hash::check($this->string('password')->toString(), $hash);
    }

    /** @throws ValidationException */
    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'password' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($this->throttleKey())]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'login|'.$this->ip();
    }
}
