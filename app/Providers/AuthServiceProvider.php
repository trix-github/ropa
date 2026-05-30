<?php

namespace App\Providers;

use App\Models\DataRequest;
use App\Policies\DataRequestPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        DataRequest::class => DataRequestPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();
        
        // Gate for role checks (optional)
        Gate::define('super-admin', function ($user) {
            return $user->role === 'super_admin';
        });
        
        Gate::define('dpo', function ($user) {
            return $user->role === 'dpo';
        });
        
        Gate::define('org-admin', function ($user) {
            return $user->role === 'org_admin';
        });
    }
}