<?php

namespace App\Providers;

use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Policies\BusinessPolicy;
use App\Policies\ContactPolicy;
use App\Policies\ConversationPolicy;
use App\Services\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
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

        Vite::prefetch(concurrency: 3);

        if (app()->environment('local', 'testing') && empty(ini_get('curl.cainfo'))) {
            Http::globalOptions([
                'verify' => false,
            ]);
        }
    }
}
