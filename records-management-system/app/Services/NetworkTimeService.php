<?php

namespace App\Services;

use Carbon\Carbon as BaseCarbon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Keeps Laravel's Carbon/now() synced to authoritative network time (RFC 7231 HTTP Date header)
 * so tampering with or drifting the host/client OS clock does not affect system dates or times.
 */
class NetworkTimeService
{
    private const CACHE_KEY = 'rms.network_time_sync.v1';

    private const CACHE_TTL_SECONDS = 300;

    private const OFFLINE_RETRY_SECONDS = 60;

    /** @var list<string> */
    private const PROBE_URLS = [
        'https://www.google.com',
        'https://1.1.1.1',
    ];

    /**
     * Syncs Carbon's current clock to authoritative network time (cached, with OS clock-jump detection).
     */
    public static function apply(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $unix = self::authoritativeUnixTimestamp();
        if ($unix === null) {
            return;
        }

        $tz = (string) config('app.timezone', 'Asia/Manila');
        $now = Carbon::createFromTimestamp($unix, $tz);
        Carbon::setTestNow($now);
        BaseCarbon::setTestNow(BaseCarbon::createFromTimestamp($unix, $tz));
    }

    /**
     * Returns the current authoritative Unix timestamp, or null when offline / unreachable.
     */
    public static function authoritativeUnixTimestamp(): ?int
    {
        $localNow = time();

        try {
            $cached = Cache::get(self::CACHE_KEY);
        } catch (\Throwable) {
            $cached = null;
        }

        if (is_array($cached)) {
            if (! empty($cached['offline'])) {
                $offlineAt = (int) ($cached['local_ts'] ?? 0);
                $elapsed = $localNow - $offlineAt;
                // Re-probe immediately if the OS clock jumped while marked offline.
                if ($elapsed >= -2 && $elapsed <= self::OFFLINE_RETRY_SECONDS) {
                    return null;
                }
            } elseif (isset($cached['network_ts'], $cached['local_ts'])) {
                $elapsed = $localNow - (int) $cached['local_ts'];
                // If the local OS clock jumped backwards or forwards beyond the cache window,
                // ignore the stale offset and re-sync immediately.
                if ($elapsed >= -2 && $elapsed <= self::CACHE_TTL_SECONDS + 10) {
                    return (int) $cached['network_ts'] + max(0, $elapsed);
                }
            }
        }

        $networkTs = self::fetchNetworkUnixTimestamp();
        if ($networkTs !== null) {
            try {
                Cache::put(self::CACHE_KEY, [
                    'network_ts' => $networkTs,
                    'local_ts' => time(),
                ], now()->addSeconds(self::CACHE_TTL_SECONDS));
            } catch (\Throwable) {
                // Non-fatal if cache store is unavailable.
            }

            return $networkTs;
        }

        try {
            Cache::put(self::CACHE_KEY, [
                'offline' => true,
                'local_ts' => $localNow,
            ], now()->addSeconds(self::OFFLINE_RETRY_SECONDS));
        } catch (\Throwable) {
            // Non-fatal.
        }

        return null;
    }

    /**
     * Fetches the UTC Unix timestamp from an authoritative HTTP Date header.
     */
    private static function fetchNetworkUnixTimestamp(): ?int
    {
        foreach (self::PROBE_URLS as $url) {
            try {
                $response = Http::connectTimeout(1.2)
                    ->timeout(1.8)
                    ->withoutRedirecting()
                    ->head($url);

                $dateHeader = trim((string) $response->header('Date'));
                if ($dateHeader !== '') {
                    $parsed = strtotime($dateHeader);
                    if ($parsed !== false && $parsed > 1700000000) {
                        return (int) $parsed;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
