<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'organisation_id'
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }

    public function requests()
    {
        return $this->hasMany(DataRequest::class, 'user_id');
    }

    public function approvedRequests()
    {
        return $this->hasMany(DataRequest::class, 'approved_by');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    // Role check helpers
    public function isSuperAdmin() { return $this->role === 'super_admin'; }
    public function isOrgAdmin() { return $this->role === 'org_admin'; }
    public function isDPO() { return $this->role === 'dpo'; }
    public function isStaff() { return $this->role === 'staff'; }
}