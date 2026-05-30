<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DataRequest extends Model
{
    use HasFactory;

    protected $table = 'data_requests';

    protected $fillable = [
        'title', 'description', 'type', 'status', 'is_public_comments',
        'user_id', 'organisation_id', 'rejection_reason', 'revision_feedback'
    ];

    protected $casts = [
        'is_public_comments' => 'boolean',
        'approved_at' => 'datetime',
        'dpo_viewed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function dpoViewer()
    {
        return $this->belongsTo(User::class, 'dpo_viewed_by');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class)->latest();
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    public function approve($userId)
    {
        $this->status = 'approved';
        $this->approved_by = $userId;
        $this->approved_at = now();
        $this->rejection_reason = null;
        $this->revision_feedback = null;
        $this->save();
        
        return $this;
    }

    public function reject($reason)
    {
        $this->status = 'rejected';
        $this->rejection_reason = $reason;
        $this->save();
        
        return $this;
    }

    public function requestRevision($feedback)
    {
        $this->status = 'needs_revision';
        $this->revision_feedback = $feedback;
        $this->save();
        
        return $this;
    }

    public function markUnderReview($userId)
    {
        $this->status = 'under_review';
        $this->dpo_viewed_by = $userId;
        $this->dpo_viewed_at = now();
        $this->save();
        
        return $this;
    }

    public function getStatusBadgeClass()
    {
        return match($this->status) {
            'pending' => 'badge-pending',
            'under_review' => 'badge-info',
            'approved' => 'badge-approved',
            'rejected' => 'badge-rejected',
            'needs_revision' => 'badge-warning',
            default => 'badge-secondary',
        };
    }

    public function getStatusText()
    {
        return match($this->status) {
            'pending' => 'Pending Review',
            'under_review' => 'Under Review',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'needs_revision' => 'Needs Revision',
            default => ucfirst($this->status),
        };
    }
}