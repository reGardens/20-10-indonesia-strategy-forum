<?php

namespace App\Support;

/**
 * Validasi alamat email registrasi di luar pengecekan sintaks RFC dasar.
 *
 * Mencegah domain webmail yang salah ketik (mis. gmail.cm, gmail.con, gamil.com),
 * ekstensi TLD typo yang tidak valid, serta memeriksa ketersediaan DNS MX record
 * domain penerima email saat runtime memiliki akses DNS.
 */
class EmailAddressValidator
{
    /**
     * Pemetaan domain salah ketik umum ke domain yang benar.
     *
     * @var array<string, string>
     */
    public const COMMON_TYPO_DOMAINS = [
        // Gmail typos
        'gmail.cm' => 'gmail.com',
        'gmail.con' => 'gmail.com',
        'gmail.co' => 'gmail.com',
        'gmail.om' => 'gmail.com',
        'gmail.cmo' => 'gmail.com',
        'gmail.cpm' => 'gmail.com',
        'gmail.cim' => 'gmail.com',
        'gmail.vom' => 'gmail.com',
        'gmail.xom' => 'gmail.com',
        'gmail.comm' => 'gmail.com',
        'gmail.ocm' => 'gmail.com',
        'gmai.com' => 'gmail.com',
        'gamil.com' => 'gmail.com',
        'gmial.com' => 'gmail.com',
        'gnail.com' => 'gmail.com',
        'gmal.com' => 'gmail.com',
        'gimail.com' => 'gmail.com',
        'gmaill.com' => 'gmail.com',
        'gmaik.com' => 'gmail.com',

        // Yahoo typos
        'yahoo.cm' => 'yahoo.com',
        'yahoo.con' => 'yahoo.com',
        'yahoo.om' => 'yahoo.com',
        'yahoo.cmo' => 'yahoo.com',
        'yahoo.cpm' => 'yahoo.com',
        'yahoo.comm' => 'yahoo.com',
        'yaho.com' => 'yahoo.com',
        'yahooo.com' => 'yahoo.com',
        'yhoo.com' => 'yahoo.com',
        'yaoo.com' => 'yahoo.com',
        'yahho.com' => 'yahoo.com',
        'yahoo.co.cm' => 'yahoo.co.id',
        'yahoo.co.con' => 'yahoo.co.id',
        'yahoo.co.om' => 'yahoo.co.id',

        // Hotmail / Outlook / Live / iCloud typos
        'hotmail.cm' => 'hotmail.com',
        'hotmail.con' => 'hotmail.com',
        'hotmail.om' => 'hotmail.com',
        'hotmail.cmo' => 'hotmail.com',
        'hotmai.com' => 'hotmail.com',
        'hotmal.com' => 'hotmail.com',
        'outlook.cm' => 'outlook.com',
        'outlook.con' => 'outlook.com',
        'outlook.om' => 'outlook.com',
        'outlook.cmo' => 'outlook.com',
        'outlok.com' => 'outlook.com',
        'outllok.com' => 'outlook.com',
        'icloud.cm' => 'icloud.com',
        'icloud.con' => 'icloud.com',
        'icloud.om' => 'icloud.com',
        'iclod.com' => 'icloud.com',
        'live.cm' => 'live.com',
        'live.con' => 'live.com',
    ];

    /**
     * Ekstensi TLD tidak valid akibat salah ketik umum.
     *
     * @var array<int, string>
     */
    public const INVALID_TYPO_TLDS = [
        'con',
        'cmo',
        'cpm',
        'vom',
        'xom',
        'cim',
        'comm',
        'ocm',
        'coom',
        'cmom',
    ];

    /**
     * Mengembalikan pesan error berbahasa Indonesia jika email tidak valid, atau null jika valid.
     */
    public static function validate(string $email): ?string
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return 'Alamat email wajib diisi.';
        }

        if (! filter_var($normalized, FILTER_VALIDATE_EMAIL) || str_contains($normalized, '..')) {
            return 'Format alamat email tidak valid.';
        }

        $parts = explode('@', $normalized);
        if (count($parts) !== 2) {
            return 'Format alamat email tidak valid.';
        }

        [$local, $domain] = $parts;
        if ($local === '' || $domain === '' || ! str_contains($domain, '.')) {
            return 'Format domain email tidak valid.';
        }

        $domainParts = explode('.', $domain);
        $tld = end($domainParts);
        if (! is_string($tld) || ! preg_match('/^[a-z]{2,}$/', $tld)) {
            return 'Format ekstensi domain email tidak valid.';
        }

        if (isset(self::COMMON_TYPO_DOMAINS[$domain])) {
            $suggestion = self::COMMON_TYPO_DOMAINS[$domain];

            return "Domain email '{$domain}' tidak valid atau salah ketik. Maksud Anda @{$suggestion}?";
        }

        if (in_array($tld, self::INVALID_TYPO_TLDS, true)) {
            return "Ekstensi domain email '.{$tld}' tidak valid. Periksa kembali penulisan email Anda.";
        }

        if (! self::hasValidMxRecord($domain)) {
            return "Domain email '{$domain}' tidak ditemukan atau tidak dapat menerima email. Pastikan alamat email Anda benar.";
        }

        return null;
    }

    /**
     * Memeriksa ketersediaan DNS MX record saat bukan environment testing dan DNS aktif.
     */
    protected static function hasValidMxRecord(string $domain): bool
    {
        if (function_exists('app') && method_exists(app(), 'environment') && app()->environment('testing')) {
            return true;
        }

        if (! function_exists('checkdnsrr') || ! function_exists('getmxrr')) {
            return true;
        }

        $mxHosts = [];
        $hasMx = @getmxrr($domain . '.', $mxHosts);
        if ($hasMx && is_array($mxHosts)) {
            $validHosts = array_filter(
                $mxHosts,
                static fn ($host) => is_string($host) && trim($host, ". \t\n\r\0\x0B") !== ''
            );
            if (count($validHosts) > 0) {
                return true;
            }
        }

        // Jangan memblokir registrasi jika server lokal tidak punya koneksi internet/DNS sama sekali.
        $dnsAvailable = @checkdnsrr('gmail.com.', 'MX');
        if (! $dnsAvailable) {
            return true;
        }

        return false;
    }
}
