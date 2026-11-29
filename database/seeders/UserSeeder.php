<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'full_name' => 'Admin User',
                'username' => 'admin',
                'staff_id' => 'STF-0001',
                'email' => 'admin@pos.test',
                'password' => 'password',
                'role' => User::ROLE_ADMIN,
            ],
            [
                'full_name' => 'Manager User',
                'username' => 'manager',
                'staff_id' => 'STF-0002',
                'email' => 'manager@pos.test',
                'password' => 'password',
                'role' => User::ROLE_MANAGER,
            ],
            [
                'full_name' => 'Cashier User',
                'username' => 'cashier',
                'staff_id' => 'STF-0003',
                'email' => 'cashier@pos.test',
                'password' => 'password',
                'role' => User::ROLE_CASHIER,
            ],
        ];

        foreach ($users as $user) {
            User::firstOrCreate(
                ['email' => $user['email']],
                [
                    'full_name' => $user['full_name'],
                    'username' => $user['username'],
                    'staff_id' => $user['staff_id'],
                    'password' => Hash::make($user['password']),
                    'status' => true,
                    'role_id' => Role::firstOrCreate(
                        ['code' => $user['role']],
                        ['name' => ucfirst($user['role']), 'status' => true]
                    )->id,
                ]
            );
        }
    }
}
