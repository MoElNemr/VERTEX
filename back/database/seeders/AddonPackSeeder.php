<?php

namespace Database\Seeders;

use App\Models\AddonPack;
use Illuminate\Database\Seeder;

class AddonPackSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $packs = [
            [
                'slug' => 'ai-replies-500',
                'name' => '+500 AI Replies',
                'type' => 'ai_quota',
                'quantity' => 500,
                'price' => 150.00,
                'is_active' => true,
            ],
            [
                'slug' => 'ai-replies-2000',
                'name' => '+2,000 AI Replies',
                'type' => 'ai_quota',
                'quantity' => 2000,
                'price' => 450.00,
                'is_active' => true,
            ],
            [
                'slug' => 'messages-2000',
                'name' => '+2,000 Regular Messages',
                'type' => 'message_quota',
                'quantity' => 2000,
                'price' => 200.00,
                'is_active' => true,
            ],
            [
                'slug' => 'extra-store-1',
                'name' => '+1 Extra Store Slot',
                'type' => 'extra_business',
                'quantity' => 1,
                'price' => 250.00,
                'is_active' => true,
            ],
            [
                'slug' => 'ai-wallet-50',
                'name' => 'شحن محفظة AI (+50 ج.م)',
                'type' => 'ai_wallet',
                'quantity' => 50,
                'price' => 50.00,
                'is_active' => true,
            ],
            [
                'slug' => 'ai-wallet-200',
                'name' => 'شحن محفظة AI (+200 ج.م)',
                'type' => 'ai_wallet',
                'quantity' => 200,
                'price' => 200.00,
                'is_active' => true,
            ],
        ];

        foreach ($packs as $pack) {
            AddonPack::updateOrCreate(
                ['slug' => $pack['slug']],
                $pack
            );
        }
    }
}
