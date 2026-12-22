<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'logo',
        'order_webhook_url',
        'free_ai_balance',
        'paid_ai_balance',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'free_ai_balance' => 'decimal:4',
            'paid_ai_balance' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Business $business): void {
            if (! array_key_exists('free_ai_balance', $business->getAttributes()) && ! empty($business->user_id)) {
                $hasExistingBusiness = static::withTrashed()
                    ->where('user_id', $business->user_id)
                    ->exists();

                if (! $hasExistingBusiness) {
                    $activeSub = Subscription::where('user_id', $business->user_id)
                        ->whereIn('status', ['active', 'trial'])
                        ->where(function ($q): void {
                            $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                        })
                        ->with('plan')
                        ->latest('id')
                        ->first();

                    if ($activeSub) {
                        $business->free_ai_balance = round(max(0.0, (float) ($activeSub->plan?->included_ai_credit_egp ?? 50.0000)), 4);
                    }
                }
            }
        });
    }

    public function totalAiBalance(): float
    {
        return round((float) $this->free_ai_balance + (float) $this->paid_ai_balance, 4);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function teamMembers()
    {
        return $this->belongsToMany(TeamMember::class, 'business_team_member')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function whatsappAccount()
    {
        return $this->hasOne(WhatsappAccount::class)->withoutGlobalScopes();
    }

    public function facebookAccount()
    {
        return $this->hasOne(FacebookAccount::class)->withoutGlobalScopes();
    }

    public function instagramAccount()
    {
        return $this->hasOne(InstagramAccount::class)->withoutGlobalScopes();
    }

    public function telegramAccount()
    {
        return $this->hasOne(TelegramAccount::class)->withoutGlobalScopes();
    }

    public function tiktokAccount()
    {
        return $this->hasOne(TiktokAccount::class)->withoutGlobalScopes();
    }

    public function autoReplyRules()
    {
        return $this->hasMany(AutoReplyRule::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function quickReplies()
    {
        return $this->hasMany(QuickReply::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function aiSetting()
    {
        return $this->hasOne(BusinessAiSetting::class);
    }

    public function aiUsageLogs()
    {
        return $this->hasMany(AiUsageLog::class, 'tenant_id');
    }
}
