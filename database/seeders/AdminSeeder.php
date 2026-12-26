<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@example.com');
        $password = env('ADMIN_PASSWORD');

        if (! $password) {
            throw new RuntimeException('Set ADMIN_PASSWORD in your .env file first.');
        }

        // Reuses the account if it exists, so running twice makes no duplicate
        $admin = User::firstOrNew(['email' => $email]);

        $admin->first_name = 'Admin';
        $admin->last_name = 'Admin';
        $admin->phone_number = '0555000000';
        $admin->password = $password; // hashed by the cast in the User model
        $admin->role = 'admin';       // set directly: role is not fillable
        $admin->save();
    }
}
