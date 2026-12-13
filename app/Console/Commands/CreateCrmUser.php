<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreateCrmUser extends Command
{
    protected $signature = 'crm:user {email} {password} {role?} {name?}';

    protected $description = 'Buat atau perbarui akun CRM';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $password = (string) $this->argument('password');
        $role = $this->argument('role');
        $name = trim((string) $this->argument('name'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Format email tidak valid.');

            return self::FAILURE;
        }
        if (strlen($password) < 10 || strlen($password) > 72) {
            $this->error('Password harus 10 sampai 72 karakter.');

            return self::FAILURE;
        }
        if ($role !== null && ! in_array($role, ['admin', 'superadmin'], true)) {
            $this->error('Role harus admin atau superadmin.');

            return self::FAILURE;
        }

        $existing = DB::table('users')->where('email', $email)->first();
        $values = [
            'password_hash' => Hash::make($password),
            'token_version' => DB::raw('token_version + 1'),
        ];
        if ($name !== '') {
            $values['name'] = mb_substr($name, 0, 100);
        }
        if (! $existing) {
            $values['email'] = $email;
            $values['name'] = mb_substr($name, 0, 100);
            $values['role'] = $role ?? 'admin';
            $values['token_version'] = 0;
            $values['created_at'] = now();
            DB::table('users')->insert($values);
        } else {
            if ($role !== null) {
                $values['role'] = $role;
            }
            DB::table('users')->where('id', $existing->id)->update($values);
        }

        $this->info('Akun tersimpan: '.$email.' ['.($role ?? $existing->role ?? 'admin').']');

        return self::SUCCESS;
    }
}
