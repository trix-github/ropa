<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckSubscription
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        
        // Super admin always has access
        if ($user->role === 'super_admin') {
            return $next($request);
        }
        
        // Org admin always has access (to manage subscription)
        if ($user->role === 'org_admin') {
            return $next($request);
        }
        
        // For staff and DPO, check if organisation subscription is active
        if ($user->organisation_id) {
            $organisation = $user->organisation;
            
            // Check if subscription exists and is active
            $isSubscribed = $organisation && 
                           $organisation->subscription_status === 'active' && 
                           ($organisation->subscription_ends_at === null || 
                            $organisation->subscription_ends_at > now());
            
            if (!$isSubscribed) {
                return response()->json([
                    'message' => 'Your organisation subscription has expired or is not active. Please contact your organisation administrator to renew the subscription.',
                    'code' => 'SUBSCRIPTION_EXPIRED'
                ], 403);
            }
        }
        
        return $next($request);
    }
}