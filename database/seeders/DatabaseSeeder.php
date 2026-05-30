<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => 'Super Admin',
            'email' => 'superadmin@ropa.com',
            'password' => Hash::make('password123'),
            'role' => 'super_admin',
            'organisation_id' => null,
        ]);
    }
}