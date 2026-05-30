<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\OrganisationController;
use App\Http\Controllers\API\UserManagementController;
use App\Http\Controllers\API\RequestController;
use App\Http\Controllers\API\CommentController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\SubscriptionController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    
    // Public routes
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout']);
    
    // Test route
    Route::get('/test', function () {
        return response()->json(['message' => 'API is working!']);
    });
    
    // Protected routes
    Route::middleware(['auth:sanctum', 'subscription'])->group(function () {

        // Get authenticated user
        Route::get('/user', function (Request $request) {
            return $request->user()->load('organisation');
        });
        
        // Dashboard
        Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
        
        // Requests - Use explicit routes for better control
        Route::get('/requests', [RequestController::class, 'index']);
        Route::post('/requests', [RequestController::class, 'store']);
        Route::get('/requests/{id}', [RequestController::class, 'show']);
        Route::put('/requests/{id}', [RequestController::class, 'update']);
        Route::delete('/requests/{id}', [RequestController::class, 'destroy']);
        
        // Request additional actions
        Route::put('/requests/{id}/public-comments', [RequestController::class, 'togglePublicComments']);
        
        // Comments routes
        Route::post('/requests/{id}/comments', [CommentController::class, 'store']);
        Route::get('/requests/{id}/comments', [CommentController::class, 'index']);
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);
        
        // Attachment routes
        Route::delete('/attachments/{attachment}', [RequestController::class, 'deleteAttachment']);
        Route::get('/attachments/download/{attachment}', [RequestController::class, 'downloadAttachment']);
        
        // DPO only routes
        Route::middleware('role:dpo')->group(function () {
            Route::patch('/requests/{id}/approve', [RequestController::class, 'approve']);
            Route::patch('/requests/{id}/reject', [RequestController::class, 'reject']);
            Route::patch('/requests/{id}/request-revision', [RequestController::class, 'requestRevision']);
        });
        
        // Organisation Admin routes
        Route::middleware('role:org_admin')->group(function () {
            Route::post('/organisation/staff', [UserManagementController::class, 'storeStaff']);
            Route::post('/organisation/dpo', [UserManagementController::class, 'storeDPO']);
            Route::get('/organisation/users', [UserManagementController::class, 'orgUsers']);
            Route::delete('/organisation/users/{user}', [UserManagementController::class, 'destroyUser']);
    
            Route::post('/organisations/{organisation}/create-checkout', [SubscriptionController::class, 'createCheckoutSession']);
            Route::get('/organisations/{organisation}/subscription-status', [SubscriptionController::class, 'checkSubscriptionStatus']);
            Route::get('/organisations/{organisation}/payment-history', [SubscriptionController::class, 'paymentHistory']);
        });
        
        // Super Admin only routes
        Route::middleware('role:super_admin')->group(function () {
            // Organisation management
            Route::apiResource('organisations', OrganisationController::class);
            Route::patch('/organisations/{organisation}/toggle-status', [OrganisationController::class, 'toggleStatus']);
            
            // Super Admin user management
            Route::post('/super-admin/users', [UserManagementController::class, 'storeSuperAdmin']);
            Route::post('/org-admin/users', [UserManagementController::class, 'storeOrgAdmin']);
            Route::get('/all-users', [UserManagementController::class, 'allUsers']);
            Route::put('/admin-users/{user}', [UserManagementController::class, 'updateAdmin']);
            Route::delete('/users/{user}', [UserManagementController::class, 'destroyUser']);
            Route::get('/user/{user}', [UserManagementController::class, 'show']);
            
            // Get organisations list for dropdown
            Route::get('/organisations-list', [UserManagementController::class, 'getOrganisationsList']);
            
            // All requests view for super admin
            Route::get('/all-requests', [RequestController::class, 'allRequestsForSuperAdmin']);
        });
    });
        
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.reset');
});

Route::get('/verify-payment', [SubscriptionController::class, 'verifyPayment']);

// Handle preflight requests
Route::options('/{any}', function () {
    return response('', 200)
        ->header('Access-Control-Allow-Origin', 'http://localhost:3000')
        ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
        ->header('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With')
        ->header('Access-Control-Allow-Credentials', 'true');
})->where('any', '.*');