<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Organisation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    // Super Admin: Create another Super Admin
    public function storeSuperAdmin(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:6',
        ]);
        
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'super_admin',
            'organisation_id' => null,
        ]);
        
        return response()->json($user, 201);
    }
    
    // Super Admin: Create Org Admin for a specific organisation
    public function storeOrgAdmin(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:6',
            'organisation_id' => 'required|exists:organisations,id'
        ]);
        
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'org_admin',
            'organisation_id' => $validated['organisation_id'],
        ]);
        
        return response()->json($user->load('organisation'), 201);
    }
    
    // Org Admin: Create Staff for their organisation
    public function storeStaff(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:6',
        ]);
        
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'staff',
            'organisation_id' => $request->user()->organisation_id,
        ]);
        
        return response()->json($user, 201);
    }
    
    // Org Admin: Create DPO for their organisation
    public function storeDPO(Request $request)
    {
        // Check if organisation already has a DPO
        $existingDPO = User::where('organisation_id', $request->user()->organisation_id)
            ->where('role', 'dpo')
            ->first();
            
        if ($existingDPO) {
            return response()->json([
                'message' => 'This organisation already has a DPO. Only one DPO allowed per organisation.'
            ], 422);
        }
        
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:6',
        ]);
        
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'dpo',
            'organisation_id' => $request->user()->organisation_id,
        ]);
        
        return response()->json($user, 201);
    }
    
    // Get users for Org Admin (only their organisation's staff & DPO)
    public function orgUsers(Request $request)
    {
        $users = User::where('organisation_id', $request->user()->organisation_id)
            ->whereIn('role', ['staff', 'dpo'])
            ->latest()
            ->get();
        
        return response()->json($users);
    }
    
    // Get all users for Super Admin (with filters)
    public function allUsers(Request $request)
    {
        $query = User::with('organisation');
        
        // Filter by role
        if ($request->has('role') && $request->role !== 'all') {
            $query->where('role', $request->role);
        }
        
        // Filter by organisation
        if ($request->has('organisation_id') && $request->organisation_id !== 'all') {
            $query->where('organisation_id', $request->organisation_id);
        }
        
        // Search by name or email
        if ($request->has('search') && $request->search) {
            $query->where(function($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }
        
        $users = $query->latest()->paginate(20);
        
        return response()->json($users);
    }
    
    // Super Admin: Update any admin user (super_admin or org_admin)
    public function updateAdmin(Request $request, User $user)
    {
        // Only allow updating admin roles
        if (!in_array($user->role, ['super_admin', 'org_admin'])) {
            return response()->json([
                'message' => 'You can only edit admin users (Super Admin or Org Admin)'
            ], 403);
        }
        
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
            'password' => 'sometimes|string|min:6',
            'role' => 'sometimes|in:super_admin,org_admin',
            'organisation_id' => 'required_if:role,org_admin|nullable|exists:organisations,id'
        ]);
        
        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        }
        
        $user->update($validated);
        
        return response()->json($user->load('organisation'));
    }
    
    // Super Admin: Delete any user
    // Org Admin: Delete only staff from their organisation
    public function destroyUser(Request $request, User $user)
    {
        $currentUser = $request->user();
        
        // Super admin can delete anyone except themselves
        if ($currentUser->role === 'super_admin') {
            if ($user->id === $currentUser->id) {
                return response()->json(['message' => 'You cannot delete yourself'], 403);
            }
            $user->delete();
            return response()->json(['message' => 'User deleted successfully']);
        }
        
        // Org admin can only delete staff from their organisation
        if ($currentUser->role === 'org_admin') {
            if ($user->organisation_id !== $currentUser->organisation_id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
            if ($user->role !== 'staff') {
                return response()->json(['message' => 'Org admin can only delete staff users'], 403);
            }
            $user->delete();
            return response()->json(['message' => 'Staff deleted successfully']);
        }
        
        return response()->json(['message' => 'Unauthorized'], 403);
    }
    
    // Get all organisations (for Super Admin dropdown)
    public function getOrganisationsList()
    {
        $organisations = Organisation::select('id', 'name')->orderBy('name')->get();
        return response()->json($organisations);
    }
    
    // Get single user details (with permissions check)
    public function show(User $user)
    {
        $currentUser = auth()->user();
        
        // Super admin can view any user
        if ($currentUser->role === 'super_admin') {
            return response()->json($user->load('organisation'));
        }
        
        // Org admin can only view users from their organisation
        if ($currentUser->role === 'org_admin') {
            if ($user->organisation_id === $currentUser->organisation_id) {
                return response()->json($user->load('organisation'));
            }
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        return response()->json(['message' => 'Unauthorized'], 403);
    }
}