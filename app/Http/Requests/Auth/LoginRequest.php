<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $inputEmail = strtolower(trim($this->input('email')));

        $credentials = [
            'email_address' => $inputEmail,
            'password' => $this->input('password'),
            'is_active' => 1,
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            // Log failed attempt in sys_auth_logs
            try {
                DB::table('sys_auth_logs')->insert([
                    'email_address' => $this->input('email'),
                    'action_type' => 'LOGIN_FAILURE',
                    'ip_address' => $this->ip(),
                    'user_agent' => $this->userAgent(),
                    'status' => 'failed',
                    'details' => 'Invalid email or password',
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Silently ignore logging failures during auth
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();

        // Check employment status
        if ($user && !in_array($user->employment_status, ['active', 'probation'], true)) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => 'Your account status is "'.$user->employment_status.'". Please contact the administrator.',
            ]);
        }

        // Record successful login in sys_auth_logs and update last_login
        try {
            DB::table('sys_auth_logs')->insert([
                'fk_employee_id' => $user->pk_employee_id,
                'email_address' => $user->email_address,
                'full_name' => $user->full_name,
                'role_name' => $user->role_name,
                'role_key' => $user->role_key,
                'action_type' => 'LOGIN_SUCCESS',
                'ip_address' => $this->ip(),
                'user_agent' => $this->userAgent(),
                'status' => 'success',
                'details' => 'Standard Portal Login',
                'created_at' => now(),
            ]);

            $user->update(['last_login' => now()]);
        } catch (\Throwable $e) {
            // Silently ignore logging failures during auth
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
