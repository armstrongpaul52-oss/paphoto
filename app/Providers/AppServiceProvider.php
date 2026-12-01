<?php

namespace App\Providers;

use App\Models\Gallery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Only administrators can manage galleries, images and notifications.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('access-admin', fn (User $user): bool => $user->is_admin);
    }

    /**
     * Store images on the default disk when that is an S3 (R2) disk, which is the
     * bucket Laravel Cloud attaches to an environment. Without such a default
     * disk the "s3" disk from the AWS_* settings in .env is used, and a disk
     * named in MEDIA_DISK always wins.
     */
    protected function configureMediaDisk(): void
    {
        if (filled(config('portfolio.media.disk'))) {
            return;
        }

        $default = (string) config('filesystems.default');

        if (config("filesystems.disks.{$default}.driver") === 's3') {
            config(['media-library.disk_name' => $default]);
        }
    }

    /**
     * Share the data that the site layouts need on every page.
     */
    protected function configureViews(): void
    {
        View::composer('layouts::public', function (ViewContract $view): void {
            $view->with('navGalleries', Gallery::query()->listed()->ordered()->get(['id', 'name', 'slug']));
        });

        View::composer('layouts::app', function (ViewContract $view): void {
            $user = Auth::user();

            $view->with('unreadNotificationCount', $user?->is_admin ? $user->unreadNotifications()->count() : 0);
        });
    }
}
