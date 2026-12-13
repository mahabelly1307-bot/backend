<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn (\App\Models\User $user, string $token): string => rtrim(config('app.frontend_url'), '/').'/reset-password?'
                .http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]),
        );

    Gate::policy(
        \App\Models\Priority::class,
        \App\Policies\PriorityPolicy::class
    );

    Gate::policy(
        \App\Models\Status::class,
        \App\Policies\StatusPolicy::class
    );

    Gate::policy(
        \App\Models\SlaPolicy::class,
        \App\Policies\SlaPolicyPolicy::class
    );
        RateLimiter::for('login', function (Request $request) {

            $email = Str::lower(
                (string) $request->input('email')
            );

            return [
                Limit::perMinute(5)
                    ->by($email.'|'.$request->ip()),

                Limit::perMinute(30)
                    ->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request) {

            return Limit::perMinute(3)
                ->by($request->ip());
        });

        Gate::policy(
    \App\Models\User::class,
    \App\Policies\UserPolicy::class
);

Gate::policy(
    \App\Models\Ticket::class,
    \App\Policies\TicketPolicy::class
);

Gate::policy(
    \App\Models\Rating::class,
    \App\Policies\RatingPolicy::class
);

Gate::policy(
    \App\Models\Comment::class,
    \App\Policies\CommentPolicy::class
);

Gate::policy(
    \App\Models\Attachment::class,
    \App\Policies\AttachmentPolicy::class
);

Gate::policy(
    \App\Models\Category::class,
    \App\Policies\CategoryPolicy::class
);
    }
    
}