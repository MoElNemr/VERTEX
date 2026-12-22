<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DeviceToken extends Model
{
    public const PLATFORMS = ['android', 'ios', 'web'];

    /**
     * @var array<string, bool>
     */
    public const DEFAULT_PREFERENCES = [
        'messages' => true,
        'escalations' => true,
        'orders' => true,
        'billing' => true,
        'broadcasts' => true,
    ];

    /**
     * @var array<string, string>
     */
    public const TYPE_TO_CHANNEL = [
        'message' => 'messages',
        'escalation' => 'escalations',
        'order' => 'orders',
        'billing' => 'billing',
        'broadcast' => 'broadcasts',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tokenable_type',
        'tokenable_id',
        'token',
        'platform',
        'device_name',
        'preferences',
        'last_used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'preferences' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    public function tokenable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, bool>
     */
    public function resolvedPreferences(): array
    {
        $stored = is_array($this->preferences) ? $this->preferences : [];
        $resolved = [];

        foreach (self::DEFAULT_PREFERENCES as $key => $default) {
            $resolved[$key] = array_key_exists($key, $stored) ? (bool) $stored[$key] : $default;
        }

        return $resolved;
    }

    public function allowsChannel(string $channelOrType): bool
    {
        $channel = self::TYPE_TO_CHANNEL[$channelOrType] ?? $channelOrType;
        $prefs = $this->resolvedPreferences();

        return (bool) ($prefs[$channel] ?? true);
    }
}
