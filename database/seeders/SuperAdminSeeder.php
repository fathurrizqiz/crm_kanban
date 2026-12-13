<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) env('SUPERADMIN_EMAIL', 'admin@example.com')));
        $password = (string) env('SUPERADMIN_PASSWORD', 'admin123456');
        $name = trim((string) env('SUPERADMIN_NAME', 'Super Admin'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('SUPERADMIN_EMAIL harus berupa alamat email yang valid.');
        }

        if (strlen($password) < 10 || strlen($password) > 72) {
            throw new \InvalidArgumentException('SUPERADMIN_PASSWORD harus terdiri dari 10 sampai 72 karakter.');
        }

        $existing = DB::table('users')->where('email', $email)->first();
        $values = [
            'password_hash' => Hash::make($password),
            'role' => 'superadmin',
        ];

        if (Schema::hasColumn('users', 'name')) {
            $values['name'] = mb_substr($name ?: 'Super Admin', 0, 100);
        }

        if ($existing) {
            $values['token_version'] = $existing->token_version + 1;
            DB::table('users')->where('id', $existing->id)->update($values);

            return;
        }

        DB::table('users')->insert($values + [
            'email' => $email,
            'token_version' => 0,
            'created_at' => now(),
        ]);
    }
}
