<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_admin
 * @property int $ai_generations_used
 * @property int $ai_generations_limit
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Mirrors the column default, so new instances are non-admin before they are reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
        'ai_generations_used' => 0,
        'ai_generations_limit' => 2,
    ];

    /**
     * Emails to users (verification, password reset) are in Azerbaijani,
     * whatever the app locale; texts are in lang/az.json.
     */
    public function preferredLocale(): string
    {
        return 'az';
    }

    /**
     * A mail server failure must not break registration: Fortify sends this
     * before logging the new user in, so an exception would leave a created
     * account behind a 500 page. The error is reported and the user can use
     * "resend" on the verify-email page.
     */
    public function sendEmailVerificationNotification(): void
    {
        try {
            parent::sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $e) {
            report($e);
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'ai_generations_used' => 'integer',
            'ai_generations_limit' => 'integer',
        ];
    }

    /**
     * AI generations this account may still use (2 after registration).
     *
     * @return array{used: int, limit: int, remaining: int}
     */
    public function aiAllowance(): array
    {
        return [
            'used' => $this->ai_generations_used,
            'limit' => $this->ai_generations_limit,
            'remaining' => max(0, $this->ai_generations_limit - $this->ai_generations_used),
        ];
    }

    public function isAdmin(): bool
    {
        return $this->is_admin;
    }
}
