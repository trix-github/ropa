<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\Subscription;
use App\Models\Payment;
use Illuminate\Http\Request;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;

class SubscriptionController extends Controller
{
    // Create Stripe checkout session with dynamic pricing
    public function createCheckoutSession(Request $request, Organisation $organisation)
    {
        // Set Stripe API key directly here
        Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
        
        $plan = $request->plan; // monthly or yearly
        
        $prices = [
            'monthly' => 2900,  // $29.00 in cents
            'yearly' => 29000,  // $290.00 in cents
        ];
        
        $amount = $prices[$plan] ?? 2900;
        
        try {
            $checkoutSession = StripeSession::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => "ROPA System - " . ucfirst($plan) . " Subscription",
                            'description' => "Access to ROPA Data Protection System for " . ($plan === 'yearly' ? '1 year' : '1 month'),
                        ],
                        'unit_amount' => $amount,
                        'recurring' => [
                            'interval' => $plan === 'yearly' ? 'year' : 'month',
                        ],
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'subscription',
                'success_url' => env('FRONTEND_URL') . '/payment-success?session_id={CHECKOUT_SESSION_ID}&organisation_id=' . $organisation->id,
                'cancel_url' => env('FRONTEND_URL') . '/payment-cancelled',
                'metadata' => [
                    'organisation_id' => $organisation->id,
                    'plan' => $plan
                ],
            ]);
            
            return response()->json([
                'session_id' => $checkoutSession->id,
                'checkout_url' => $checkoutSession->url
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Stripe checkout failed: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create payment session: ' . $e->getMessage()], 500);
        }
    }
    
    // Verify payment and activate subscription
    public function verifyPayment(Request $request)
    {
        // Set Stripe API key directly here
        Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
        
        $sessionId = $request->session_id;
        $organisationId = $request->organisation_id;
        
        try {
            $session = StripeSession::retrieve($sessionId);
            
            if ($session->payment_status === 'paid') {
                $organisation = Organisation::find($organisationId);
                $plan = $session->metadata->plan;
                $duration = $plan === 'yearly' ? 12 : 1;
                $amount = $session->amount_total / 100;
                
                // Get the subscription ID from the session
                $subscriptionId = $session->subscription;
                
                // Get the payment intent ID - for subscriptions, it might be in the subscription object
                $paymentIntentId = null;
                if ($subscriptionId) {
                    $subscription = \Stripe\Subscription::retrieve($subscriptionId);
                    if ($subscription->latest_invoice) {
                        $invoice = \Stripe\Invoice::retrieve($subscription->latest_invoice);
                        $paymentIntentId = $invoice->payment_intent;
                    }
                }
                
                // If still null, use a fallback
                if (!$paymentIntentId) {
                    $paymentIntentId = 'sub_' . uniqid();
                }
                
                // Update organisation subscription
                $organisation->update([
                    'subscription_status' => 'active',
                    'subscription_plan' => $plan,
                    'subscription_starts_at' => now(),
                    'subscription_ends_at' => now()->addMonths($duration),
                    'stripe_customer_id' => $session->customer,
                    'stripe_subscription_id' => $subscriptionId,
                ]);
                
                // Create subscription record
                Subscription::create([
                    'organisation_id' => $organisation->id,
                    'plan' => $plan,
                    'stripe_subscription_id' => $subscriptionId,
                    'stripe_customer_id' => $session->customer,
                    'amount' => $amount,
                    'currency' => $session->currency,
                    'start_date' => now(),
                    'end_date' => now()->addMonths($duration),
                    'status' => 'active'
                ]);
                
                // Create payment record
                Payment::create([
                    'organisation_id' => $organisation->id,
                    'stripe_payment_intent_id' => $paymentIntentId ?? 'payment_' . uniqid(),
                    'amount' => $amount,
                    'currency' => $session->currency,
                    'status' => 'succeeded',
                    'plan' => $plan
                ]);
                
                return response()->json([
                    'success' => true,
                    'message' => 'Subscription activated successfully'
                ]);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'Payment not completed'
            ]);
            
        } catch (\Exception $e) {
            \Log::error('Payment verification failed: ' . $e->getMessage());
            return response()->json(['message' => 'Verification failed: ' . $e->getMessage()], 500);
        }
    }
    
    // Check subscription status
    public function checkSubscriptionStatus(Organisation $organisation)
    {
        $isActive = $organisation->subscription_status === 'active' && 
                   ($organisation->subscription_ends_at === null || 
                    $organisation->subscription_ends_at > now());
        
        return response()->json([
            'is_active' => $isActive,
            'status' => $organisation->subscription_status,
            'plan' => $organisation->subscription_plan,
            'ends_at' => $organisation->subscription_ends_at,
            'days_remaining' => $organisation->subscription_ends_at 
                ? now()->diffInDays($organisation->subscription_ends_at, false)
                : 0
        ]);
    }
    
    // Get payment history
    public function paymentHistory(Organisation $organisation)
    {
        $payments = Payment::where('organisation_id', $organisation->id)
            ->orderBy('created_at', 'desc')
            ->get();
            
        return response()->json($payments);
    }
}