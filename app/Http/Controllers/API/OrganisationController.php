<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use Illuminate\Http\Request;

class OrganisationController extends Controller
{
    public function index()
    {
        return response()->json(Organisation::withCount('users')->latest()->paginate(15));
    }
    
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'registration_number' => 'required|string|unique:organisations',
            'industry' => 'required|string',
            'email' => 'required|email|unique:organisations',
            'phone' => 'required|string',
            'address' => 'required|string',
        ]);
        
        $organisation = Organisation::create($validated);
        
        return response()->json($organisation, 201);
    }
    
    public function show(Organisation $organisation)
    {
        return response()->json($organisation->load('users'));
    }
    
    public function update(Request $request, Organisation $organisation)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'registration_number' => 'sometimes|string|unique:organisations,registration_number,' . $organisation->id,
            'industry' => 'sometimes|string',
            'email' => 'sometimes|email|unique:organisations,email,' . $organisation->id,
            'phone' => 'sometimes|string',
            'address' => 'sometimes|string',
            'is_active' => 'sometimes|boolean'
        ]);
        
        $organisation->update($validated);
        
        return response()->json($organisation);
    }
    
    public function destroy(Organisation $organisation)
    {
        $organisation->delete();
        return response()->json(['message' => 'Organisation deleted successfully']);
    }
    
    public function toggleStatus(Organisation $organisation)
    {
        $organisation->update(['is_active' => !$organisation->is_active]);
        return response()->json(['message' => 'Status updated', 'is_active' => $organisation->is_active]);
    }
}