<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountPermission;
use App\Models\Post;
use App\Observers\PostObserver;
use App\Services\SiteSettings;
use App\Support\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        /*
         * SEO metadata is scoped, not shared: every Livewire request gets a
         * fresh instance, so a page can never inherit the previous page's
         * share card.
         */
        $this->app->scoped(Seo::class);
        $this->app->scoped(SiteSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Post::observe(PostObserver::class);

        Livewire::addPersistentMiddleware([
            EnsureAccountPermission::class,
            EnsureEmailIsVerified::class,
            RequirePassword::class,
        ]);

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        $trustedProxies = config('app.trusted_proxies');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            TrustProxies::at(trim($trustedProxies));
        }

        $trustedHosts = config('app.trusted_hosts');

        if (is_array($trustedHosts) && $trustedHosts !== []) {
            /** @var list<string> $hosts */
            $hosts = array_values(array_filter($trustedHosts, 'is_string'));
            TrustHosts::at(fn (): array => $hosts);
        }

        Password::defaults(function (): Password {
            if (app()->environment(['production', 'staging'])) {
                return Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised();
            }

            return Password::min(8);
        });
    }
}
