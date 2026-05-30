<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\DataRequest;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(Request $request, $id)
    {
        \Log::info('Comment store - Request ID: ' . $id);
        
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Data request not found'], 404);
        }
        
        $validated = $request->validate([
            'content' => 'required|string',
            'parent_id' => 'nullable|exists:comments,id'
        ]);
        
        $comment = Comment::create([
            'content' => $validated['content'],
            'user_id' => $request->user()->id,
            'data_request_id' => $dataRequest->id,
            'parent_id' => $validated['parent_id'] ?? null
        ]);
        
        return response()->json($comment->load('user'), 201);
    }
    
    public function index($id)
    {
        \Log::info('Comment index - Request ID: ' . $id);
        
        $dataRequest = DataRequest::find($id);
        
        if (!$dataRequest) {
            return response()->json(['message' => 'Data request not found'], 404);
        }
        
        // Get all comments for this request
        $allComments = Comment::where('data_request_id', $dataRequest->id)
            ->with('user')
            ->orderBy('created_at', 'asc')
            ->get();
        
        // Build nested tree structure
        $commentsTree = $this->buildCommentTree($allComments);
        
        return response()->json($commentsTree);
    }
    
    private function buildCommentTree($comments, $parentId = null)
    {
        $result = [];
        
        foreach ($comments as $comment) {
            if ($comment->parent_id == $parentId) {
                // Get replies for this comment
                $replies = $this->buildCommentTree($comments, $comment->id);
                if (!empty($replies)) {
                    $comment->replies = $replies;
                } else {
                    $comment->replies = [];
                }
                $result[] = $comment;
            }
        }
        
        return $result;
    }
    
    public function destroy(Comment $comment)
    {
        $user = auth()->user();
        
        if ($user->role === 'super_admin' || $user->id === $comment->user_id) {
            $comment->delete();
            return response()->json(['message' => 'Comment deleted']);
        }
        
        return response()->json(['message' => 'Unauthorized'], 403);
    }
}