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
        'is_suspended',
        'suspended_reason',
        'logo',
        'order_webhook_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_suspended' => 'boolean',
        ];
    }

    public function totalAiBalance(): float
    {
        return $this->user ? $this->user->totalAiAvailable() : 0.0;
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
