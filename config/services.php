<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more.
    |
    */

    /*
    | WhatsApp (Issue #42 — verifikasi Nomor WhatsApp Aktif).
    | driver "fonnte": kirim lewat Fonnte (nomor WhatsApp biasa di-scan QR di dashboard Fonnte).
    | driver "log"   : tidak mengirim, pesan ditulis ke log (default bila FONNTE_TOKEN kosong).
    | verification   : alur verifikasi OTP. Default MATI → Nomor WhatsApp hanya input biasa,
    |                  Fonnte tidak dipanggil sama sekali. Aktifkan dengan WHATSAPP_VERIFICATION=true.
    */
    'whatsapp' => [
        'verification' => (bool) env('WHATSAPP_VERIFICATION', false),
        'driver' => env('WHATSAPP_DRIVER') ?: (env('FONNTE_TOKEN') ? 'fonnte' : 'log'),
    ],

    'fonnte' => [
        'token' => env('FONNTE_TOKEN'),
        'endpoint' => env('FONNTE_ENDPOINT', 'https://api.fonnte.com/send'),
    ],

    // Twilio Native Email API (https://comms.twilio.com/v1/Emails)
    'twilio_email' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'api_key' => env('TWILIO_API_KEY'),
        'api_secret' => env('TWILIO_API_SECRET'),
        'endpoint' => env('TWILIO_EMAIL_ENDPOINT', 'https://comms.twilio.com/v1/Emails'),
    ],

    // Sectors Financial API (https://sectors.app/api-for-idx) — data IHSG real-time/harian
    'sectors' => [
        'api_key' => env('SECTORS_API_KEY'),
        'endpoint' => env('SECTORS_API_ENDPOINT', 'https://api.sectors.app/v1'),
    ],

];
