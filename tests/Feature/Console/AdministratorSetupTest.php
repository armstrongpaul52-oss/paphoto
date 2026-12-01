<?php

use App\Models\Gallery;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

describe('the make-admin command', function () {
    test('creates an administrator account', function () {
        $this->artisan('portfolio:make-admin', [
            'email' => 'Paul@Example.com',
            '--name' => 'Paul Armstrong',
            '--password' => 'a-long-secret',
        ])->assertSuccessful();

        $admin = User::query()->where('email', 'paul@example.com')->sole();

        expect($admin->is_admin)->toBeTrue()
            ->and($admin->name)->toBe('Paul Armstrong')
            ->and($admin->email_verified_at)->not->toBeNull()
            ->and(Hash::check('a-long-secret', $admin->password))->toBeTrue();
    });

    test('promotes an existing account instead of creating a second one', function () {
        $member = User::factory()->unverified()->create(['email' => 'paul@example.com']);

        $this->artisan('portfolio:make-admin', ['email' => 'paul@example.com'])->assertSuccessful();

        expect($member->refresh()->is_admin)->toBeTrue()
            ->and($member->email_verified_at)->not->toBeNull()
            ->and(User::query()->count())->toBe(1);
    });

    test('refuses a weak password', function () {
        $this->artisan('portfolio:make-admin', [
            'email' => 'paul@example.com',
            '--name' => 'Paul Armstrong',
            '--password' => 'short',
        ])->assertFailed();

        expect(User::query()->count())->toBe(0);
    });

    test('refuses an invalid email address', function () {
        $this->artisan('portfolio:make-admin', [
            'email' => 'not-an-email',
            '--name' => 'Paul Armstrong',
            '--password' => 'a-long-secret',
        ])->assertFailed();

        expect(User::query()->count())->toBe(0);
    });

    test('asks for the email address when none is given', function () {
        $this->artisan('portfolio:make-admin', ['--name' => 'Paul Armstrong', '--password' => 'a-long-secret'])
            ->expectsQuestion('Email address', 'Paul@Example.com')
            ->assertSuccessful();

        expect(User::query()->where('email', 'paul@example.com')->sole()->is_admin)->toBeTrue();
    });

    test('explains what to pass when it cannot ask for the email address', function () {
        $this->artisan('portfolio:make-admin', ['--no-interaction' => true])
            ->expectsOutputToContain('Pass the email address')
            ->assertFailed();

        expect(User::query()->count())->toBe(0);
    });
});

describe('the database seeder', function () {
    beforeEach(function () {
        config([
            'portfolio.admin.email' => 'paul@example.com',
            'portfolio.admin.password' => 'a-long-secret',
        ]);
    });

    test('creates the three galleries and the administrator', function () {
        $this->seed(DatabaseSeeder::class);

        expect(Gallery::query()->orderBy('sort_order')->pluck('name', 'code')->all())
            ->toBe(['PEO' => 'People', 'WLD' => 'Wildlife', 'TRV' => 'Travel'])
            ->and(Gallery::query()->listed()->count())->toBe(3)
            ->and(User::query()->admins()->sole()->email)->toBe('paul@example.com');
    });

    test('keeps edited galleries and changed passwords when it runs again', function () {
        $this->seed(DatabaseSeeder::class);

        Gallery::query()->where('code', 'WLD')->update(['name' => 'Wild Animals']);
        User::query()->admins()->sole()->forceFill(['password' => 'a-changed-password'])->save();

        $this->seed(DatabaseSeeder::class);

        expect(Gallery::query()->count())->toBe(3)
            ->and(Gallery::query()->where('code', 'WLD')->value('name'))->toBe('Wild Animals')
            ->and(User::query()->count())->toBe(1)
            ->and(Hash::check('a-changed-password', User::query()->admins()->sole()->password))->toBeTrue();
    });

    test('does not create an administrator without credentials', function () {
        config(['portfolio.admin.email' => null, 'portfolio.admin.password' => null]);

        $this->seed(DatabaseSeeder::class);

        expect(User::query()->count())->toBe(0)
            ->and(Gallery::query()->count())->toBe(3);
    });
});
