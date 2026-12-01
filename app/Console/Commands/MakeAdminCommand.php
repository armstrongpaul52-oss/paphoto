<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('portfolio:make-admin {email? : The email address of the administrator} {--name= : The name, used when a new account is created} {--password= : The password, used when a new account is created}')]
#[Description('Create an administrator account, or promote an existing user to administrator')]
class MakeAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->argument('email');

        if (blank($email)) {
            if (! $this->input->isInteractive()) {
                $this->components->error('Pass the email address of the administrator, for example: php artisan portfolio:make-admin paul@example.com');

                return self::FAILURE;
            }

            $email = text(label: 'Email address', required: true);
        }

        $email = Str::lower(trim((string) $email));

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            $user->forceFill([
                'is_admin' => true,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            $this->components->info("{$user->email} is now an administrator.");

            return self::SUCCESS;
        }

        return $this->createAdministrator($email);
    }

    private function createAdministrator(string $email): int
    {
        $name = $this->option('name') ?: text(label: 'Name', default: (string) config('portfolio.admin.name'), required: true);
        $password = $this->option('password') ?: password(label: 'Password', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'string', Password::min(8)],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        User::query()->newModelInstance()->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_admin' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->components->info("Administrator {$email} created.");

        return self::SUCCESS;
    }
}
