<?php

namespace App\Console\Commands;

use App\Models\PlatformUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create a platform account (BE-022, DEC-040; docs/PLATFORM_CONTRACT.md).
 * This interactive command is the bootstrap/recovery path for the
 * Platform Console realm — there is no registration endpoint and no
 * default password anywhere — so only someone with server access can
 * create the first account. The old `super-admin:create` name stays as
 * an alias so existing runbooks keep working; it creates a
 * `super_admin` account unless --role says otherwise.
 */
class CreatePlatformUser extends Command
{
    protected $signature = 'platform:create {--role=super_admin : Platform role (super_admin, platform_admin, customer_service)}';

    /** @var string[] */
    protected $aliases = ['super-admin:create'];

    protected $description = 'Create a Platform Console account interactively';

    public function handle(): int
    {
        $data = [
            'name' => $this->ask('Name'),
            'email' => $this->ask('Email'),
            'password' => $this->secret('Password'),
        ];

        $data['role'] = $this->option('role');

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('platform_users', 'email')],
            'password' => ['required', 'string', Password::min(8)],
            'role' => ['required', Rule::in(PlatformUser::ROLES)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        // The model's `hashed` cast hashes the plain password.
        $user = PlatformUser::create($data);

        $this->info("Platform account created: {$user->email} (id {$user->id}, role {$user->role}).");

        return self::SUCCESS;
    }
}
