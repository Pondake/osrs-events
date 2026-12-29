<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Discord\DiscordExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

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
        // Registers the "discord" driver with Socialite — it's not a
        // first-party Socialite provider, socialiteproviders/discord adds it
        // via this event instead of Socialite's own service provider.
        Event::listen(SocialiteWasCalled::class, [DiscordExtendSocialite::class, 'handle']);

        // The URL and expiry are built the same way ResetPassword does it.
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject(trans('mail.reset_subject'))
                ->greeting(trans('notifications.greeting', ['name' => $notifiable->displayName()]))
                ->line(trans('mail.reset_line'))
                ->action(trans('mail.reset_action'), $url)
                ->line(trans('mail.reset_expiry', ['minutes' => $minutes]))
                ->line(trans('mail.reset_ignore'))
                ->markdown('mail.notice', [
                    'hero' => [
                        'tone' => 'account',
                        'label' => trans('mail.reset_label'),
                        'title' => trans('mail.reset_title'),
                    ],
                    'preheader' => trans('mail.reset_expiry', ['minutes' => $minutes]),
                    'reason' => trans('mail.reset_footer'),
                ]);
        });

        RateLimiter::for('runelite-plugin', fn (Request $request) => Limit::perMinute(60)
            ->by($request->attributes->get('plugin_token_id') ?? $request->ip()));

        // Answers with a form error instead of the 429 page, which would throw away what somebody typed.
        RateLimiter::for('feedback', fn (Request $request) => Limit::perMinutes(10, 5)
            ->by($request->user()?->id ?? $request->ip())
            ->response(fn () => back()->withErrors(['message' => trans('feedback.too_many')])));
    }
}
