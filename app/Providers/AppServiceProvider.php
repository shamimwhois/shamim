<?php

namespace App\Providers;

use App\Models\Post;
use App\Observers\PostObserver;
use App\Services\SiteSettings;
use App\Support\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Seo::class);
        $this->app->scoped(SiteSettings::class);
    }

    public function boot(): void
    {
        Post::observe(PostObserver::class);

        $this->configureDefaults();
        $this->configureRateLimiters();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(app()->isProduction());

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

        ResetPassword::createUrlUsing(
            static fn (object $notifiable, string $token): string => url('/reset-password/'.$token.'?email='.urlencode(
                method_exists($notifiable, 'getEmailForPasswordReset') ? (string) $notifiable->getEmailForPasswordReset() : '',
            )),
        );
    }

    protected function configureRateLimiters(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by((string) ($user !== null ? $user->id : $request->ip()));
        });

        RateLimiter::for('auth', function (Request $request): array {
            $email = strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(10)->by($email.'|'.$request->ip()),
                Limit::perMinute(30)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('public-writes', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(12)->by((string) ($user !== null ? $user->id : $request->ip()));
        });

        RateLimiter::for('editor-ai', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(10)->by('ai:'.($user !== null ? $user->id : $request->ip()));
        });

        RateLimiter::for('editor-ai-image', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(3)->by('ai-img:'.($user !== null ? $user->id : $request->ip()));
        });

        RateLimiter::for('assistant-upload', function (Request $request): Limit {
            $publicId = (string) $request->route('publicId', '');

            return Limit::perMinute(5)->by('ai-upload:'.$request->ip().'|'.$publicId);
        });

        RateLimiter::for('assistant-read', function (Request $request): Limit {
            return Limit::perMinute(45)->by('ai-read:'.$request->ip());
        });
    }
}
