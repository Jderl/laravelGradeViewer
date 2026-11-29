<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'admin:create {email : Administrator sign-in email}';

    protected $description = 'Create a ScoreViewer administrator with a hidden password prompt';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run this command in an interactive terminal.');

            return self::FAILURE;
        }

        $email = strtolower(trim($this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255', 'unique:users']])->fails()) {
            $this->error('Use a valid email address that is not already registered.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (14–72 bytes)', false);
        $confirmation = $this->secret('Confirm password', false);

        if (! is_string($password) || strlen($password) < 14 || strlen($password) > 72 ||
            str_contains($password, "\0") || $password !== $confirmation) {
            $this->error('Use matching passwords between 14 and 72 bytes.');

            return self::FAILURE;
        }

        $user = new User(['name' => 'ScoreViewer administrator', 'email' => $email, 'password' => $password]);
        $user->is_admin = true;

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('This email address is already registered.');

            return self::FAILURE;
        }

        $this->info('Administrator created. Sign in at /admin.');

        return self::SUCCESS;
    }
}
