<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'facebook_id',
        'avatar',
        'password',
        'is_super_admin',
        'wallet_balance',
        'free_ai_balance',
        'notification_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'wallet_balance' => 'decimal:4',
            'free_ai_balance' => 'decimal:4',
            'notification_preferences' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription()
    {
        return $this->hasOne(Subscription::class)
            ->whereIn('status', ['active', 'trial'])
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->latestOfMany();
    }

    public function businesses()
    {
        return $this->hasMany(Business::class);
    }

    public function teamMembers()
    {
        return $this->hasMany(TeamMember::class);
    }

    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function walletTopupRequests()
    {
        return $this->hasMany(WalletTopupRequest::class);
    }

    public function totalAiAvailable(): float
    {
        return round((float) $this->free_ai_balance + (float) $this->wallet_balance, 4);
    }

    public function deviceTokens()
    {
        return $this->morphMany(DeviceToken::class, 'tokenable');
    }

    public function appNotifications()
    {
        return $this->morphMany(AppNotification::class, 'notifiable');
    }

    /**
     * @return array<string, bool>
     */
    public function resolvedNotificationPreferences(): array
    {
        $stored = is_array($this->notification_preferences) ? $this->notification_preferences : [];
        $resolved = [];

        foreach (DeviceToken::DEFAULT_PREFERENCES as $key => $default) {
            $resolved[$key] = array_key_exists($key, $stored) ? (bool) $stored[$key] : $default;
        }

        return $resolved;
    }

    public function canCreateBusiness(): bool
    {
        $activeSub = $this->activeSubscription;

        // إذا كان المستخدم جديد بدون اشتراك، نعتبر له صلاحية إنشاء بيزنس تجريبي
        if (! $activeSub || ! $activeSub->plan) {
            return $this->businesses()->count() < 1; // بيزنس تجريبي واحد مجاناً
        }

        $max = $activeSub->plan->max_businesses;
        if (is_null($max)) {
            return true; // unlimited
        }

        $extraLimit = (int) ($activeSub->extra_businesses_limit ?? 0);

        return $this->businesses()->count() < ($max + $extraLimit);
    }
}
