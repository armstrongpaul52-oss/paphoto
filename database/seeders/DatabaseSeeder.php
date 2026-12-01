<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(GallerySeeder::class);

        $this->seedAdministrator();
    }

    /**
     * Create the administrator when ADMIN_EMAIL and ADMIN_PASSWORD are configured.
     *
     * The password is only used when the account is created, so seeding again
     * never resets a password that was changed since.
     */
    private function seedAdministrator(): void
    {
        $email = config('portfolio.admin.email');
        $password = config('portfolio.admin.password');

        if (blank($email) || blank($password)) {
            $this->command?->warn('No administrator seeded. Set ADMIN_EMAIL and ADMIN_PASSWORD, or run "php artisan portfolio:make-admin".');

            return;
        }

        $admin = User::query()->firstOrNew(['email' => $email]);

        if (! $admin->exists) {
            $admin->forceFill([
                'name' => config('portfolio.admin.name'),
                'password' => $password,
                'email_verified_at' => now(),
            ]);
        }

        $admin->forceFill(['is_admin' => true])->save();
    }
}
