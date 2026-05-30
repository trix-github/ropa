<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class RequestController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $query = DataRequest::with(['user', 'attachments', 'comments.user', 'approver', 'dpoViewer']);
        
        if ($user->role === 'staff') {
            // Staff sees their own requests (including needs_revision)
            $query->where('user_id', $user->id);
        } elseif (in_array($user->role, ['org_admin', 'dpo'])) {
            $query->where('organisation_id', $user->organisation_id);
        }
        
        // No status filter here - all statuses are returned
        $requests = $query->latest()->paginate(15);
        return response()->json($requests);
    }
    
    // IMPORTANT: Use implicit binding - parameter name must be 'dataRequest' or match route
    public function show($id)
    {
        $user = auth()->user();
        
        \Log::info('=== REQUEST DETAIL DEBUG ===');
        \Log::info('Received ID: ' . $id);
        \Log::info('User ID: ' . $user->id);
        \Log::info('User Role: ' . $user->role);
        \Log::info('User Org ID: ' . $user->organisation_id);
        
        // Try to find the request
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            \Log::error('Request NOT found for ID: ' . $id);
            
            // List all requests for debugging
            $allRequests = DataRequest::all();
            \Log::info('All request IDs in DB: ' . $allRequests->pluck('id')->implode(', '));
            
            return response()->json([
                'message' => 'Request not found',
                'debug' => [
                    'requested_id' => $id,
                    'available_ids' => $allRequests->pluck('id')
                ]
            ], 404);
        }
        
        \Log::info('Request found - ID: ' . $dataRequest->id . ', Title: ' . $dataRequest->title);
        
        // Load relationships
        $dataRequest->load(['user', 'attachments', 'comments.user', 'organisation', 'approver', 'dpoViewer']);
        
        // If DPO is viewing, mark as under review if it's pending
        if ($user->role === 'dpo' && $dataRequest->status === 'pending') {
            $dataRequest->markUnderReview($user->id);
            $dataRequest->refresh();
            $dataRequest->load(['user', 'attachments', 'comments.user', 'organisation', 'approver', 'dpoViewer']);
        }
        
        return response()->json($dataRequest);
    }
    
    public function store(Request $request)
    {
        \Log::info('Store request received', [
            'all_data' => $request->all(),
            'has_files' => $request->hasFile('attachments'),
            'files_count' => $request->hasFile('attachments') ? count($request->file('attachments')) : 0
        ]);
        
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'type' => 'required|in:concept,product',
            'attachments.*' => 'nullable|file|max:10240|mimes:pdf,doc,docx,xlsx,jpg,png,jpeg'
        ]);
        
        $dataRequest = DataRequest::create([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'type' => $validated['type'],
            'user_id' => $request->user()->id,
            'organisation_id' => $request->user()->organisation_id,
            'status' => 'pending'
        ]);
        
        // Handle file uploads
        if ($request->hasFile('attachments')) {
            $files = $request->file('attachments');
            
            // Make sure it's an array
            if (!is_array($files)) {
                $files = [$files];
            }
            
            foreach ($files as $file) {
                if ($file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $path = $file->store('attachments/' . $dataRequest->id, 'public');
                    
                    Attachment::create([
                        'data_request_id' => $dataRequest->id,
                        'filename' => basename($path),
                        'original_name' => $originalName,
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'path' => $path
                    ]);
                    
                    \Log::info('File uploaded', [
                        'original_name' => $originalName,
                        'path' => $path,
                        'size' => $file->getSize()
                    ]);
                } else {
                    \Log::error('Invalid file upload', [
                        'error' => $file->getError(),
                        'original_name' => $file->getClientOriginalName()
                    ]);
                }
            }
        }
        
        return response()->json($dataRequest->load('attachments', 'user'), 201);
    }
    
    public function approve(Request $request, $id)
    {
        $user = auth()->user();
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Request not found'], 404);
        }
        
        if ($user->role !== 'dpo') {
            return response()->json(['message' => 'Only DPO can approve requests'], 403);
        }
        
        if ($user->organisation_id !== $dataRequest->organisation_id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        $dataRequest->status = 'approved';
        $dataRequest->approved_by = $user->id;
        $dataRequest->approved_at = now();
        $dataRequest->save();
        
        return response()->json(['message' => 'Request approved successfully']);
    }

    // Change reject method
    public function reject(Request $request, $id)
    {
        $user = auth()->user();
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Request not found'], 404);
        }
        
        if ($user->role !== 'dpo') {
            return response()->json(['message' => 'Only DPO can reject requests'], 403);
        }
        
        $request->validate([
            'reason' => 'required|string'
        ]);
        
        $dataRequest->status = 'rejected';
        $dataRequest->rejection_reason = $request->reason;
        $dataRequest->save();
        
        return response()->json(['message' => 'Request rejected successfully']);
    }

    // Change requestRevision method
    public function requestRevision(Request $request, $id)
    {
        $user = auth()->user();
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Request not found'], 404);
        }
        
        if ($user->role !== 'dpo') {
            return response()->json(['message' => 'Only DPO can request revisions'], 403);
        }
        
        $request->validate([
            'feedback' => 'required|string'
        ]);
        
        $dataRequest->status = 'needs_revision';
        $dataRequest->revision_feedback = $request->feedback;
        $dataRequest->save();
        
        return response()->json(['message' => 'Revision requested']);
    }

    // Change update method
    public function update(Request $request, $id)
    {
        $user = $request->user();
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Request not found'], 404);
        }
        
        // Check if user owns the request
        if ($user->id !== $dataRequest->user_id) {
            return response()->json(['message' => 'You can only edit your own requests'], 403);
        }
        
        // Check if request status allows editing
        if (!in_array($dataRequest->status, ['pending', 'needs_revision'])) {
            return response()->json(['message' => 'You can only edit pending requests or requests needing revision'], 403);
        }
        
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'type' => 'required|in:concept,product',
            'attachments.*' => 'nullable|file|max:10240|mimes:pdf,doc,docx,xlsx,jpg,png,jpeg'
        ]);
        
        // Update the request
        $dataRequest->update([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'type' => $validated['type'],
        ]);
        
        // If status was needs_revision, change back to pending
        if ($dataRequest->status === 'needs_revision') {
            $dataRequest->status = 'pending';
            $dataRequest->revision_feedback = null;
            $dataRequest->save();
        }
        
        // Add new attachments if any
        if ($request->hasFile('attachments')) {
            $files = $request->file('attachments');
            if (!is_array($files)) {
                $files = [$files];
            }
            
            foreach ($files as $file) {
                if ($file->isValid()) {
                    $path = $file->store('attachments/' . $dataRequest->id, 'public');
                    \App\Models\Attachment::create([
                        'data_request_id' => $dataRequest->id,
                        'filename' => basename($path),
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'path' => $path
                    ]);
                }
            }
        }
        
        return response()->json($dataRequest->load('attachments', 'user'));
    }
    
    public function togglePublicComments(DataRequest $dataRequest)
    {
        $user = auth()->user();
        
        if ($user->role !== 'dpo') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        $dataRequest->update(['is_public_comments' => !$dataRequest->is_public_comments]);
        return response()->json(['message' => 'Public comments toggled', 'is_public_comments' => $dataRequest->is_public_comments]);
    }
    
    public function allRequestsForSuperAdmin(Request $request)
    {
        $user = $request->user();
        
        if ($user->role !== 'super_admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        $query = DataRequest::with(['user', 'organisation', 'attachments']);
        
        if ($request->has('organisation_id')) {
            $query->where('organisation_id', $request->organisation_id);
        }
        
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }
        
        if ($request->has('search')) {
            $query->where(function($q) use ($request) {
                $q->where('title', 'like', '%' . $request->search . '%')
                  ->orWhere('description', 'like', '%' . $request->search . '%');
            });
        }
        
        return response()->json($query->latest()->paginate(20));
    }

    public function deleteAttachment(Attachment $attachment)
    {
        $user = auth()->user();
        $request = $attachment->request;
        
        // Check if user owns the request or is admin
        if ($user->id !== $request->user_id && $user->role !== 'super_admin' && $user->role !== 'org_admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        // Delete file from storage
        Storage::disk('public')->delete($attachment->path);
        
        // Delete database record
        $attachment->delete();
        
        return response()->json(['message' => 'Attachment deleted successfully']);
    }

    public function downloadAttachment(Attachment $attachment)
    {
        $user = auth()->user();
        $request = $attachment->request;
        
        // Check if user has permission to download
        $hasPermission = false;
        
        if ($user->role === 'super_admin') {
            $hasPermission = true;
        }
        elseif ($user->role === 'dpo' && $user->organisation_id === $request->organisation_id) {
            $hasPermission = true;
        }
        elseif ($user->role === 'org_admin' && $user->organisation_id === $request->organisation_id) {
            $hasPermission = true;
        }
        elseif ($user->id === $request->user_id) {
            $hasPermission = true;
        }
        
        if (!$hasPermission) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        
        // Get the file path
        $filePath = storage_path('app/public/' . $attachment->path);
        
        if (!file_exists($filePath)) {
            return response()->json(['message' => 'File not found'], 404);
        }
        
        // Return file download with original name
        return response()->download($filePath, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => 'attachment; filename="' . $attachment->original_name . '"'
        ]);
    }
}