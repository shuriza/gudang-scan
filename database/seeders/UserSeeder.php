<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Operator awal untuk login PIN. Ganti PIN setelah instalasi.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['name' => 'Admin Gudang'],
            ['pin' => '1234', 'role' => User::ROLE_ADMIN],
        );

        User::firstOrCreate(
            ['name' => 'Operator Gudang'],
            ['pin' => '5678', 'role' => User::ROLE_OPERATOR],
        );
    }
}
