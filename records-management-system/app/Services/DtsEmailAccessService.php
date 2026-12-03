<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtsEmailAccessService
{
    /**
     * Normalize, deduplicate, and split one or more email inputs (array or comma/semicolon/newline string).
     *
     * @param string|array<int, string>|null $raw
     * @return array{valid: array<int, string>, invalid: array<int, string>}
     */
    public static function parseEmails(string|array|null $raw): array
    {
        $items = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_string($entry)) {
                    foreach (preg_split('/[\s,;]+/', trim($entry)) ?: [] as $part) {
                        if ($part !== '') {
                            $items[] = $part;
                        }
                    }
                }
            }
        } elseif (is_string($raw) && trim($raw) !== '') {
            foreach (preg_split('/[\s,;]+/', trim($raw)) ?: [] as $part) {
                if ($part !== '') {
                    $items[] = $part;
                }
            }
        }

        $valid = [];
        $invalid = [];
        $seen = [];

        foreach ($items as $email) {
            $normalized = strtolower(trim($email));
            if ($normalized === '' || isset($seen[$normalized])) {
                continue;
            }
            $seen[$normalized] = true;

            if (filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false) {
                $valid[] = $normalized;
            } else {
                $invalid[] = $email;
            }
        }

        return [
            'valid'   => $valid,
            'invalid' => $invalid,
        ];
    }

    /**
     * Upsert emails into dts_email_access, sync the dts_transaction_email_access pivot table,
     * and return the primary (first) email_access_id for backward compatibility with
     * dts_transaction_details.email_access.
     *
     * @param array<int, string> $emails
     */
    public static function syncEmailsForTransaction(string $transactionId, array $emails): ?int
    {
        $parsed = self::parseEmails($emails)['valid'];
        $hasPivot = Schema::hasTable('dts_transaction_email_access');

        if (empty($parsed)) {
            if ($hasPivot) {
                DB::table('dts_transaction_email_access')
                    ->where('transaction_id', $transactionId)
                    ->delete();
            }

            return null;
        }

        $ids = [];
        foreach ($parsed as $email) {
            $existing = DB::table('dts_email_access')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if ($existing) {
                $ids[] = (int) $existing->id;
            } else {
                $ids[] = (int) DB::table('dts_email_access')->insertGetId([
                    'email'        => $email,
                    'is_active'    => true,
                    'date_created' => now(),
                ]);
            }
        }

        $ids = array_values(array_unique($ids));

        if ($hasPivot) {
            DB::table('dts_transaction_email_access')
                ->where('transaction_id', $transactionId)
                ->whereNotIn('email_access_id', $ids)
                ->delete();

            foreach ($ids as $emailId) {
                DB::table('dts_transaction_email_access')->updateOrInsert(
                    [
                        'transaction_id'  => $transactionId,
                        'email_access_id' => $emailId,
                    ],
                    [
                        'created_at' => now(),
                    ]
                );
            }
        }

        return $ids[0] ?? null;
    }

    /**
     * Fetch all active authorized emails for a transaction (pivot table + legacy single FK).
     *
     * @return array<int, string>
     */
    public static function getEmailsForTransaction(string $transactionId, ?int $legacyEmailAccessId = null): array
    {
        $emails = [];

        if (Schema::hasTable('dts_transaction_email_access')) {
            $pivotEmails = DB::table('dts_transaction_email_access as p')
                ->join('dts_email_access as dea', 'dea.id', '=', 'p.email_access_id')
                ->where('p.transaction_id', $transactionId)
                ->where(function ($q) {
                    $q->where('dea.is_active', true)->orWhereNull('dea.is_active');
                })
                ->orderBy('p.id')
                ->pluck('dea.email')
                ->all();

            foreach ($pivotEmails as $e) {
                $norm = strtolower(trim((string) $e));
                if ($norm !== '') {
                    $emails[$norm] = $norm;
                }
            }
        }

        if ($legacyEmailAccessId !== null && $legacyEmailAccessId > 0) {
            $legacy = DB::table('dts_email_access')
                ->where('id', $legacyEmailAccessId)
                ->where(function ($q) {
                    $q->where('is_active', true)->orWhereNull('is_active');
                })
                ->value('email');

            if (! empty($legacy)) {
                $norm = strtolower(trim((string) $legacy));
                if ($norm !== '') {
                    $emails[$norm] = $norm;
                }
            }
        }

        return array_values($emails);
    }

    /**
     * Check whether a given email address is authorized to track a transaction.
     */
    public static function isEmailAuthorized(string $transactionId, string $email, ?int $legacyEmailAccessId = null): bool
    {
        $needle = strtolower(trim($email));
        if ($needle === '') {
            return false;
        }

        $allowed = self::getEmailsForTransaction($transactionId, $legacyEmailAccessId);
        if (empty($allowed)) {
            return true;
        }

        return in_array($needle, $allowed, true);
    }
}
