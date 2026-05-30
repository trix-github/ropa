<?php

namespace App\Policies;

use App\Models\User;
use App\Models\DataRequest;

class DataRequestPolicy
{
    public function view(User $user, DataRequest $dataRequest)
    {
        // TEMPORARILY ALLOW ALL AUTHENTICATED USERS
        return true;
    }
    
    public function approve(User $user, DataRequest $dataRequest)
    {
        return $user->role === 'dpo';
    }
    
    public function update(User $user, DataRequest $dataRequest)
    {
        return $user->role === 'dpo';
    }
    
    public function delete(User $user, DataRequest $dataRequest)
    {
        return $user->role === 'super_admin';
    }
}