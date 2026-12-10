<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_moderator',
        'pro_level_key',
        'current_level_key',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'google_id',
    ];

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
            'is_moderator' => 'boolean',
            // Whether the user is a global super admin
            'super_admin' => 'boolean',
            // When the user finished or dismissed the product tour ("do not offer again")
            'tour_seen_at' => 'datetime',
        ];
    }

    /**
     * Check if the user has Super Admin privileges.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) ($this->super_admin ?? false);
    }

    protected static function booted(): void
    {
        // Files of its progress entries leave the disk with it (rows go by cascade)
        \App\Support\ProgressFiles::bind(self::class, 'user');
    }
}
