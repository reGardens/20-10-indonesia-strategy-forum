<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Pengirim WhatsApp (Issue #42): Fonnte bila dikonfigurasi, selain itu driver log.
        $this->app->bind(\App\Services\WhatsApp\WhatsAppSender::class, function () {
            $token = (string) config('services.fonnte.token');

            if (config('services.whatsapp.driver') === 'fonnte' && $token !== '') {
                return new \App\Services\WhatsApp\FonnteSender($token, (string) config('services.fonnte.endpoint'));
            }

            return new \App\Services\WhatsApp\LogSender();
        });

        // WebPush client binding
        $this->app->singleton(\Minishlink\WebPush\WebPush::class, function () {
            $config = config('webpush');
            $auth = [];
            $publicKey = $config['vapid']['public_key'] ?? null;
            $privateKey = $config['vapid']['private_key'] ?? null;

            if (!empty($publicKey) && !empty($privateKey)) {
                $auth['VAPID'] = [
                    'subject' => $config['vapid']['subject'] ?? url('/'),
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ];
            }

            return (new \Minishlink\WebPush\WebPush(
                $auth,
                [],
                new \GuzzleHttp\Client([
                    'timeout' => 15,
                    'connect_timeout' => 10,
                    'curl' => [
                        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                    ],
                    ...($config['client_options'] ?? []),
                ]),
                new \GuzzleHttp\Psr7\HttpFactory(),
                new \GuzzleHttp\Psr7\HttpFactory()
            ))
            ->setReuseVAPIDHeaders(true)
            ->setAutomaticPadding($config['automatic_padding'] ?? true);
        });
    }

    public function boot(): void
    {
        if (str_contains(request()->url(), 'trycloudflare.com') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        \Illuminate\Support\Facades\Mail::extend('twilio', function () {
            $username = (string) (config('services.twilio_email.api_key') ?: config('services.twilio_email.account_sid') ?: '');
            $secret = (string) (config('services.twilio_email.api_secret') ?: config('services.twilio_email.auth_token') ?: '');
            $endpoint = (string) config('services.twilio_email.endpoint', 'https://comms.twilio.com/v1/Emails');

            return new \App\Mail\Transports\TwilioEmailTransport($username, $secret, $endpoint);
        });

        $observedModels = [
            \App\Models\User::class,
            \App\Models\Isf\Article::class,
            \App\Models\Isf\Letter::class,
            \App\Models\Isf\TokohReview::class,
            \App\Models\Isf\SurveyResponse::class,
            \App\Models\Isf\MemberReport::class,
            \App\Models\Isf\MemberInteraction::class,
            \App\Models\Isf\Tokoh::class,
            \App\Models\Isf\KategoriLembaga::class,
            \App\Models\Isf\SosokIssue::class,
            \App\Models\Isf\SosokPolicy::class,
            \App\Models\Isf\Survey::class,
            \App\Models\Isf\Infographic::class,
            \App\Models\Isf\Banner::class,
            \App\Models\Isf\Category::class,
            \App\Models\Isf\Alert::class,
            \App\Models\Isf\Briefing::class,
            \App\Models\Isf\PolicyBrief::class,
            \App\Models\Isf\PolicySector::class,
            \App\Models\Isf\PolicyTracker::class,
            \App\Models\Isf\DatabasePeraturan::class,
            \App\Models\Isf\LegalGlossary::class,
            \App\Models\Isf\LegalTerm::class,
            \App\Models\Isf\CaseTimeline::class,
            \App\Models\Isf\CaseEvent::class,
            \App\Models\Isf\ParliamentSeat::class,
            \App\Models\Isf\Chart::class,
            \App\Models\Isf\PublicQuote::class,
            \App\Models\Isf\ReaderPoll::class,
            \App\Models\Isf\Ad::class,
            \App\Models\Isf\Qris::class,
            \App\Models\Isf\Setting::class,
        ];

        foreach ($observedModels as $modelClass) {
            $modelClass::observe(\App\Observers\IsfActivityObserver::class);
        }
    }
}
