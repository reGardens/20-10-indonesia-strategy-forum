<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

/**
 * Custom Symfony Mailer Transport untuk Twilio Native Email API
 * (https://comms.twilio.com/v1/Emails) menggunakan Account SID + Auth Token
 * atau API Key SID + API Key Secret.
 */
class TwilioEmailTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $username,
        private readonly string $secret,
        private readonly string $endpoint = 'https://comms.twilio.com/v1/Emails',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (trim($this->username) === '' || trim($this->secret) === '') {
            throw new TransportException(
                'Kredensial Twilio Email belum dikonfigurasi (isi TWILIO_ACCOUNT_SID & TWILIO_AUTH_TOKEN atau TWILIO_API_KEY & TWILIO_API_SECRET di .env).'
            );
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $fromAddress = $email->getFrom()[0] ?? null;
        $from = [
            'address' => $fromAddress?->getAddress() ?: (string) config('mail.from.address', 'noreply@example.com'),
            'name' => $fromAddress?->getName() ?: (string) config('mail.from.name', config('app.name')),
        ];

        $formatAddresses = static fn (array $addresses): array => array_values(array_map(
            static function (Address $addr): array {
                $item = ['address' => $addr->getAddress()];
                if ($addr->getName() !== '') {
                    $item['name'] = $addr->getName();
                }

                return $item;
            },
            $addresses
        ));

        $htmlBody = $email->getHtmlBody();
        $textBody = $email->getTextBody();

        $content = [
            'subject' => (string) ($email->getSubject() ?? ''),
        ];
        if (is_string($htmlBody) && $htmlBody !== '') {
            $content['html'] = $htmlBody;
        }
        if (is_string($textBody) && $textBody !== '') {
            $content['text'] = $textBody;
        } elseif (! empty($content['html'])) {
            $content['text'] = trim(strip_tags((string) $content['html'])) ?: $content['subject'];
        }

        $payload = [
            'from' => $from,
            'to' => $formatAddresses($email->getTo()),
            'content' => $content,
        ];

        $cc = $formatAddresses($email->getCc());
        if (! empty($cc)) {
            $payload['cc'] = $cc;
        }

        $bcc = $formatAddresses($email->getBcc());
        if (! empty($bcc)) {
            $payload['bcc'] = $bcc;
        }

        $replyTo = $email->getReplyTo()[0] ?? null;
        if ($replyTo) {
            $payload['reply_to'] = array_filter([
                'address' => $replyTo->getAddress(),
                'name' => $replyTo->getName() !== '' ? $replyTo->getName() : null,
            ]);
        }

        $response = Http::withBasicAuth($this->username, $this->secret)
            ->acceptJson()
            ->timeout(15)
            ->post($this->endpoint, $payload);

        if (! $response->successful()) {
            throw new TransportException(
                sprintf('Twilio Email API error (%d): %s', $response->status(), $response->body())
            );
        }
    }

    public function __toString(): string
    {
        return 'twilio';
    }
}
