<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function stats(Request $request)
    {
        $user = $request->user();
        
        $query = DataRequest::query();
        
        // Filter by organisation based on user role
        if ($user->role === 'staff') {
            $query->where('user_id', $user->id);
        } elseif (in_array($user->role, ['org_admin', 'dpo'])) {
            $query->where('organisation_id', $user->organisation_id);
        }
        // Super admin sees all
        
        $total = $query->count();
        $pending = (clone $query)->where('status', 'pending')->count();
        $approved = (clone $query)->where('status', 'approved')->count();
        $rejected = (clone $query)->where('status', 'rejected')->count();
        
        $complianceRate = $total > 0 ? round(($approved / $total) * 100, 2) : 0;
        
        return response()->json([
            'total' => $total,
            'pending' => $pending,
            'approved' => $approved,
            'rejected' => $rejected,
            'complianceRate' => $complianceRate,
        ]);
    }
}