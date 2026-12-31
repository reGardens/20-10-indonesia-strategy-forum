<?php

namespace App\Services\Isf;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan sinkronisasi indeks IHSG (^JKSE) dan kurs USD/IDR (IDR=X) secara real-time/harian
 * menggunakan Yahoo Finance Chart API (gratis tanpa API key).
 * Mendukung fallback ke cache terakhir dan nilai bawaan jika koneksi eksternal gagal.
 */
class SectorsIhsgService
{
    public const CACHE_KEY = 'isf:sectors:ihsg_latest';

    public const YAHOO_CHART_URL = 'https://query1.finance.yahoo.com/v8/finance/chart/%5EJKSE';

    public const YAHOO_USD_IDR_URL = 'https://query1.finance.yahoo.com/v8/finance/chart/IDR%3DX';

    public static function defaultData(): array
    {
        return [
            'ihsg_value' => '7.450',
            'ihsg_change' => '+0.3%',
            'ihsg_trend' => 'up',
            'usd_idr_value' => '15.620',
            'usd_idr_change' => '0.0%',
            'usd_idr_trend' => 'flat',
            'updated_date' => null,
            'is_live' => false,
        ];
    }

    public function getLatest(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && isset($cached['ihsg_value'], $cached['ihsg_change'], $cached['ihsg_trend'], $cached['usd_idr_value'])) {
            return $cached;
        }

        $freshIhsg = $this->fetchFromYahooFinance(self::YAHOO_CHART_URL, 'IHSG (^JKSE)');
        $freshUsd = $this->fetchFromYahooFinance(self::YAHOO_USD_IDR_URL, 'USD/IDR (IDR=X)');

        $stale = Cache::get(self::CACHE_KEY . ':stale');
        $defaults = self::defaultData();

        if ($freshIhsg !== null || $freshUsd !== null) {
            $merged = [
                'ihsg_value' => $freshIhsg['ihsg_value'] ?? ($stale['ihsg_value'] ?? $defaults['ihsg_value']),
                'ihsg_change' => $freshIhsg['ihsg_change'] ?? ($stale['ihsg_change'] ?? $defaults['ihsg_change']),
                'ihsg_trend' => $freshIhsg['ihsg_trend'] ?? ($stale['ihsg_trend'] ?? $defaults['ihsg_trend']),
                'usd_idr_value' => $freshUsd['ihsg_value'] ?? ($stale['usd_idr_value'] ?? $defaults['usd_idr_value']),
                'usd_idr_change' => $freshUsd['ihsg_change'] ?? ($stale['usd_idr_change'] ?? $defaults['usd_idr_change']),
                'usd_idr_trend' => $freshUsd['ihsg_trend'] ?? ($stale['usd_idr_trend'] ?? $defaults['usd_idr_trend']),
                'updated_date' => $freshIhsg['updated_date'] ?? $freshUsd['updated_date'] ?? ($stale['updated_date'] ?? null),
                'is_live' => $freshIhsg !== null || $freshUsd !== null,
            ];

            Cache::put(self::CACHE_KEY, $merged, now()->addMinutes(10));
            Cache::put(self::CACHE_KEY . ':stale', $merged, now()->addHours(12));

            return $merged;
        }

        if (is_array($stale) && isset($stale['ihsg_value'], $stale['ihsg_change'], $stale['ihsg_trend'])) {
            return array_merge($defaults, $stale);
        }

        return $defaults;
    }

    protected function fetchFromYahooFinance(string $url = self::YAHOO_CHART_URL, string $label = 'IHSG (^JKSE)'): ?array
    {
        try {
            $response = Http::timeout(5)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                ])
                ->get($url, [
                    'range' => '5d',
                    'interval' => '1d',
                ]);

            if (! $response->successful()) {
                Log::warning("Yahoo Finance {$label} returned HTTP " . $response->status());

                return null;
            }

            return $this->parseYahooChartPayload($response->json());
        } catch (\Throwable $e) {
            Log::warning("Yahoo Finance {$label} fetch failed: " . $e->getMessage());

            return null;
        }
    }

    public function parseYahooChartPayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $result = $payload['chart']['result'][0] ?? null;
        if (! is_array($result)) {
            return null;
        }

        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $timestamps = is_array($result['timestamp'] ?? null) ? $result['timestamp'] : [];
        $closes = is_array($result['indicators']['quote'][0]['close'] ?? null)
            ? $result['indicators']['quote'][0]['close']
            : [];

        $bars = [];
        foreach ($closes as $idx => $rawClose) {
            if (is_numeric($rawClose) && (float) $rawClose > 0) {
                $ts = isset($timestamps[$idx]) && is_numeric($timestamps[$idx]) ? (int) $timestamps[$idx] : null;
                $bars[] = [
                    'close' => (float) $rawClose,
                    'ts' => $ts,
                    'date' => $ts ? Carbon::createFromTimestamp($ts, 'Asia/Jakarta')->format('Y-m-d') : null,
                ];
            }
        }

        $rawPrice = $meta['regularMarketPrice'] ?? (! empty($bars) ? $bars[count($bars) - 1]['close'] : null);
        if (! is_numeric($rawPrice) || (float) $rawPrice <= 0) {
            return null;
        }
        $price = (float) $rawPrice;

        $marketTs = isset($meta['regularMarketTime']) && is_numeric($meta['regularMarketTime'])
            ? (int) $meta['regularMarketTime']
            : (! empty($bars) ? ($bars[count($bars) - 1]['ts'] ?? null) : null);
        $marketDate = $marketTs ? Carbon::createFromTimestamp($marketTs, 'Asia/Jakarta')->format('Y-m-d') : null;

        $prevPrice = null;
        if (count($bars) >= 2) {
            $lastBar = $bars[count($bars) - 1];
            if ($marketDate !== null && $lastBar['date'] === $marketDate) {
                $prevPrice = $bars[count($bars) - 2]['close'];
            } else {
                $prevPrice = $lastBar['close'];
            }
        } elseif (count($bars) === 1 && $marketDate !== null && $bars[0]['date'] !== $marketDate) {
            $prevPrice = $bars[0]['close'];
        }

        if ($prevPrice === null) {
            foreach (['regularMarketPreviousClose', 'previousClose', 'chartPreviousClose'] as $metaKey) {
                if (isset($meta[$metaKey]) && is_numeric($meta[$metaKey]) && (float) $meta[$metaKey] > 0) {
                    $prevPrice = (float) $meta[$metaKey];
                    break;
                }
            }
        }

        $pct = ($prevPrice !== null && $prevPrice > 0)
            ? (($price - $prevPrice) / $prevPrice) * 100
            : 0.0;

        $trend = 'flat';
        if ($pct > 0.005) {
            $trend = 'up';
        } elseif ($pct < -0.005) {
            $trend = 'down';
        }
        $sign = $pct > 0.005 ? '+' : '';

        return [
            'ihsg_value' => number_format((int) round($price), 0, ',', '.'),
            'ihsg_change' => $sign . number_format($pct, 1, '.', '') . '%',
            'ihsg_trend' => $trend,
            'updated_date' => $marketDate ?? (! empty($bars) ? $bars[count($bars) - 1]['date'] : null),
            'is_live' => true,
        ];
    }

    public function parsePayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $rows = [];
        if (array_is_list($payload)) {
            $rows = $payload;
        } elseif (isset($payload['data']) && is_array($payload['data']) && array_is_list($payload['data'])) {
            $rows = $payload['data'];
        } elseif (isset($payload['price']) || isset($payload['close'])) {
            $rows = [$payload];
        }

        $rows = array_values(array_filter($rows, fn ($r) => is_array($r)));
        if (count($rows) === 0) {
            return null;
        }

        usort($rows, function (array $a, array $b) {
            $da = (string) ($a['date'] ?? '');
            $db = (string) ($b['date'] ?? '');

            return strcmp($db, $da);
        });

        $latest = $rows[0];
        $rawPrice = $latest['price'] ?? $latest['close'] ?? $latest['value'] ?? null;
        if (! is_numeric($rawPrice) || (float) $rawPrice <= 0) {
            return null;
        }
        $price = (float) $rawPrice;

        $pct = null;
        foreach (['percentage_change', 'pct_change', 'change_pct'] as $pctKey) {
            if (isset($latest[$pctKey]) && is_numeric($latest[$pctKey])) {
                $pct = (float) $latest[$pctKey];
                break;
            }
        }

        if ($pct === null && isset($rows[1])) {
            $prevRaw = $rows[1]['price'] ?? $rows[1]['close'] ?? $rows[1]['value'] ?? null;
            if (is_numeric($prevRaw) && (float) $prevRaw > 0) {
                $prevPrice = (float) $prevRaw;
                $pct = (($price - $prevPrice) / $prevPrice) * 100;
            }
        }

        if ($pct === null && isset($latest['change']) && is_numeric($latest['change'])) {
            $chg = (float) $latest['change'];
            $prevPrice = $price - $chg;
            $pct = $prevPrice > 0 ? ($chg / $prevPrice) * 100 : 0.0;
        }

        $pct = $pct ?? 0.0;
        $trend = 'flat';
        if ($pct > 0.005) {
            $trend = 'up';
        } elseif ($pct < -0.005) {
            $trend = 'down';
        }

        $sign = $pct > 0.005 ? '+' : '';

        return [
            'ihsg_value' => number_format((int) round($price), 0, ',', '.'),
            'ihsg_change' => $sign . number_format($pct, 1, '.', '') . '%',
            'ihsg_trend' => $trend,
            'updated_date' => isset($latest['date']) ? (string) $latest['date'] : null,
            'is_live' => true,
        ];
    }
}
