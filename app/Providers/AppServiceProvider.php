<?php

namespace App\Providers;

use App\Models\Gallery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureBlockedAccounts();
        $this->configureMediaDisk();
        $this->configureViews();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Model::preventLazyLoading(! app()->isProduction());

        Password::defaults(function (): Password {
            $rule = Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Only unblocked administrators can manage the admin area.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('access-admin', fn (User $user): bool => $user->is_admin && ! $user->is_blocked);
    }

    /**
     * Keep blocked accounts out of authentication lookups and passkey logins.
     */
    protected function configureBlockedAccounts(): void
    {
        Auth::provider('blocked-eloquent', function (Application $app, array $config): EloquentUserProvider {
            return (new EloquentUserProvider($app['hash'], $config['model']))
                ->withQuery(static fn (Builder $query) => $query->where('is_blocked', false));
        });

        Passkeys::authorizeLoginUsing(static fn (Request $request, PasskeyUser $user, Passkey $passkey): bool => $user instanceof User && ! $user->is_blocked
        );
    }

    /**
     * Store images on the default disk when that is an S3 (R2) disk, which is the
     * bucket Laravel Cloud attaches to an environment. When the default disk is
     * something else, any other bucket disk that has been attached is used, then
     * the "s3" disk from the AWS_* settings in .env. A disk named in MEDIA_DISK
     * always wins.
     */
    protected function configureMediaDisk(): void
    {
        if (filled(config('portfolio.media.disk'))) {
            return;
        }

        $default = (string) config('filesystems.default');

        if (config("filesystems.disks.{$default}.driver") === 's3') {
            config(['media-library.disk_name' => $default]);

            return;
        }

        if (filled(config('filesystems.disks.s3.bucket'))) {
            return;
        }

        foreach ((array) config('filesystems.disks') as $name => $disk) {
            if (($disk['driver'] ?? null) === 's3' && filled($disk['bucket'] ?? null)) {
                config(['media-library.disk_name' => (string) $name]);

                return;
            }
        }
    }

    /**
     * Share the data that the site layouts need on every page.
     */
    protected function configureViews(): void
    {
        $navGalleries = null;

        View::composer(['layouts::public', 'components.menu-footer'], function (ViewContract $view) use (&$navGalleries): void {
            $navGalleries ??= Gallery::query()->listed()->ordered()->get(['id', 'name', 'slug']);

            $view->with('navGalleries', $navGalleries);
        });

        View::composer('layouts::app', function (ViewContract $view): void {
            $user = Auth::user();

            $view->with('unreadNotificationCount', $user?->is_admin ? $user->unreadNotifications()->count() : 0);
        });
    }
}
