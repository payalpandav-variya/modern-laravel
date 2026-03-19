<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class SuperGlobalAdminSeeder extends Seeder
{
    /**
     * Seeds the database with a super global admin user
     * and dumps it to the console.
     */
    public function run(): void
    {
        $superGlobalAdmin = User::create([
            'role' => UserRole::GlobalSuperAdmin,
        ]);

        $token = $superGlobalAdmin->createToken('default', User::PERMISSION_GLOBAL_SUPER_ADMIN);
        $superGlobalAdmin->api_key = $token->plainTextToken;

        dump('*** SUPER GLOBAL ADMIN API KEY *** '.$superGlobalAdmin->api_key);
    }
}
