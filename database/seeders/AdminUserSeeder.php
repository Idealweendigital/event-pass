<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->where('role', 'admin')->where('username', '!=', 'admin')->delete();
        $admin = User::firstOrNew(['username' => 'admin']);
        $admin->forceFill(['first_name' => 'مدیر', 'last_name' => 'سیستم', 'name' => 'مدیر سیستم', 'email' => 'admin@local.invalid', 'password' => 'idealadpass', 'role' => 'admin'])->save();
    }
}
