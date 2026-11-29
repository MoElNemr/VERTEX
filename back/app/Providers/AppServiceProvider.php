<?php

namespace App\Providers;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Policies\BusinessPolicy;
use App\Policies\ContactPolicy;
use App\Policies\ConversationPolicy;
use App\Services\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Contact::class, ContactPolicy::class);

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $frontendUrl = rtrim((string) config('services.frontend_url', 'http://localhost:5173'), '/');

            return "{$frontendUrl}/reset-password/{$token}?email=".urlencode((string) $notifiable->getEmailForPasswordReset());
        });

        if (app()->environment('local', 'testing') && empty(ini_get('curl.cainfo'))) {
            Http::globalOptions([
                'verify' => false,
            ]);
        }
    }
}
