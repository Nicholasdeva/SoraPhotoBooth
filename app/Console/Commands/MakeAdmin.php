<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class MakeAdmin extends Command
{
    protected $signature = 'app:make-admin';

    protected $description = 'Create the first Sora Photobooth administrator interactively';

    public function handle(): int
    {
        if (User::query()->where('role', User::ROLE_ADMIN)->exists()) {
            $this->error('An administrator already exists. This command only creates the first administrator.');

            return self::FAILURE;
        }

        $username = Str::lower(trim($this->ask('Admin username') ?? ''));
        $name = trim($this->ask('Admin name') ?? '');
        $email = mb_strtolower(trim($this->ask('Admin email') ?? ''));
        $password = $this->secret('Password (at least 12 characters with mixed case, numbers, and symbols)');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'username' => $username,
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:30', 'unique:users,username'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ], [], [
            'password' => 'password',
        ]);

        $validator->setData(array_merge($validator->getData(), [
            'password_confirmation' => $passwordConfirmation,
        ]));

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        User::query()->create([
            'username' => $username,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->info('Administrator account created.');

        return self::SUCCESS;
    }
}
