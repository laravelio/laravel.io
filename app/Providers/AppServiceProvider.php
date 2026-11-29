<?php

namespace App\Providers;

use App\Models\Article;
use App\Models\Reply;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\SlowQueryLogged;
use App\Observers\UserObserver;
use App\Policies\NotificationPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request as RequestFacade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/user';

    public function boot(): void
    {
        $this->bootEloquentMorphs();
        $this->bootMacros();
        $this->bootSlowQueryLogging();

        $this->bootEvent();
        $this->bootRoute();
        $this->bootPolicies();

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim(config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ], false));
    }

    private function bootEloquentMorphs()
    {
        Relation::morphMap([
            Article::TABLE => Article::class,
            Thread::TABLE => Thread::class,
            Reply::TABLE => Reply::class,
            User::TABLE => User::class,
        ]);
    }

    public function bootMacros()
    {
        require base_path('resources/macros/blade.php');
    }

    private function bootSlowQueryLogging()
    {
        DB::whenQueryingForLongerThan(300000, function (Connection $connection, QueryExecuted $event) {
            if (! Cache::add('alerts:slow-query', true, now()->addMinutes(5))) {
                return;
            }

            Notification::send(
                new AnonymousNotifiable,
                new SlowQueryLogged(
                    $event->sql,
                    $event->time,
                    RequestFacade::url(),
                ),
            );
        });
    }

    public function bootEvent(): void
    {
        User::observe(UserObserver::class);
    }

    public function bootRoute(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(6);
        });

        require base_path('routes/bindings.php');
    }

    public function bootPolicies(): void
    {
        Gate::policy(DatabaseNotification::class, NotificationPolicy::class);
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }
}
