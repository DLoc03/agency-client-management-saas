<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create a Super Admin account (BE-016, docs/SYSTEM_ADMIN_CONTRACT.md
 * D2). This interactive command is the ONLY way a Super Admin comes
 * into existence — there is no registration endpoint and no default
 * password anywhere — so only someone with server access can create
 * one.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'super-admin:create';

    protected $description = 'Create a System Admin (Super Admin) account interactively';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Name'),
            'email' => $this->ask('Email'),
            'password' => $this->secret('Password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('super_admins', 'email')],
            'password' => ['required', 'string', Password::min(8)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        // The model's `hashed` cast hashes the plain password.
        $admin = SuperAdmin::create($data);

        $this->info("Super Admin created: {$admin->email} (id {$admin->id}).");

        return self::SUCCESS;
    }
}
