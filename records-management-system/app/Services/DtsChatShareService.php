<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DtsChatShareService
{
    private static bool $chatifyBootstrapped = false;

    /**
     * Check whether the Chatify / Messify subsystem is active.
     */
    public static function isChatifyActive(): bool
    {
        try {
            $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

            return DB::table($subsystemsTbl)
                ->whereIn('subsystem_name', ['Chatify', 'Messify'])
                ->where('is_active', true)
                ->exists();
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Build the DTS redirect URL (same format used by DTS Notifications so Chatify
     * automatically converts it into its link card / clickable template).
     */
    public static function buildTransactionUrl(string $transactionId): string
    {
        return url('/dts?open=' . urlencode(trim($transactionId)));
    }

    /**
     * Return recipient list for the Messenger-style Share modal.
     * - Empty search: Recent DM partners from messify_chat_conversations (falling back to suggested accounts).
     * - Non-empty search: Matching active accounts by name, email, username, or office.
     *
     * @return array{section: string, users: array<int, array<string, mixed>>}
     */
    public static function getRecipients(int $currentUserId, string $search = '', int $limit = 15): array
    {
        $accountTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $officeTbl  = Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $hasAvatarCol = Schema::hasColumn($detailsTbl, 'avatar_url');
        $hasPicCol    = Schema::hasColumn($detailsTbl, 'profile_picture');
        $hasActiveCol = Schema::hasColumn($accountTbl, 'is_active');

        $search = trim($search);

        $selectCols = [
            'ad.account_id as id',
            'ad.first_name',
            'ad.last_name',
            'ad.email',
            'a.username',
            'o.office_code',
            'o.office_name',
        ];
        if ($hasAvatarCol) {
            $selectCols[] = 'ad.avatar_url';
        }
        if ($hasPicCol) {
            $selectCols[] = 'ad.profile_picture';
        }

        // 1. Search mode
        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';

            $query = DB::table($detailsTbl . ' as ad')
                ->leftJoin($accountTbl . ' as a', 'a.id', '=', 'ad.account_id')
                ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
                ->select($selectCols)
                ->where('ad.account_id', '!=', $currentUserId);

            if ($hasActiveCol) {
                $query->where(function ($q) {
                    $q->where('a.is_active', true)->orWhereNull('a.is_active');
                });
            }

            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(COALESCE(ad.first_name, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(ad.last_name, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(TRIM(COALESCE(ad.first_name, \'\') || \' \' || COALESCE(ad.last_name, \'\'))) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(ad.email, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(a.username, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(o.office_code, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(o.office_name, \'\')) LIKE ?', [$like]);
            });

            $rows = $query
                ->orderBy('ad.first_name')
                ->orderBy('ad.last_name')
                ->limit($limit)
                ->get();

            return [
                'section' => 'Search Results',
                'users'   => self::formatUserRows($rows),
            ];
        }

        // 2. Recent DM partners from Chatify
        $recentIds = [];
        try {
            if (Schema::hasTable('messify_chat_conversations')) {
                $convs = DB::table('messify_chat_conversations')
                    ->select('user_1', 'user_2', 'last_message_time')
                    ->where(function ($q) use ($currentUserId) {
                        $q->where('user_1', $currentUserId)
                            ->orWhere('user_2', $currentUserId);
                    })
                    ->where('is_active', true)
                    ->orderByDesc('last_message_time')
                    ->limit($limit)
                    ->get();

                foreach ($convs as $conv) {
                    $partnerId = ((int) $conv->user_1 === $currentUserId)
                        ? (int) $conv->user_2
                        : (int) $conv->user_1;
                    if ($partnerId > 0 && $partnerId !== $currentUserId) {
                        $recentIds[] = $partnerId;
                    }
                }
                $recentIds = array_values(array_unique($recentIds));
            }
        } catch (\Throwable $e) {
            Log::debug('DtsChatShareService recent partners lookup skipped: ' . $e->getMessage());
        }

        if (! empty($recentIds)) {
            $query = DB::table($detailsTbl . ' as ad')
                ->leftJoin($accountTbl . ' as a', 'a.id', '=', 'ad.account_id')
                ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
                ->select($selectCols)
                ->whereIn('ad.account_id', $recentIds);

            if ($hasActiveCol) {
                $query->where(function ($q) {
                    $q->where('a.is_active', true)->orWhereNull('a.is_active');
                });
            }

            $rowsById = $query->get()->keyBy('id');
            $ordered = [];
            foreach ($recentIds as $rid) {
                if ($rowsById->has($rid)) {
                    $ordered[] = $rowsById->get($rid);
                }
            }

            if (! empty($ordered)) {
                return [
                    'section' => 'Recent',
                    'users'   => self::formatUserRows($ordered),
                ];
            }
        }

        // 3. Fallback: Suggested active accounts (prioritize same office)
        $myOfficeId = DB::table($detailsTbl)->where('account_id', $currentUserId)->value('office_id');
        $query = DB::table($detailsTbl . ' as ad')
            ->leftJoin($accountTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
            ->select($selectCols)
            ->where('ad.account_id', '!=', $currentUserId);

        if ($hasActiveCol) {
            $query->where(function ($q) {
                $q->where('a.is_active', true)->orWhereNull('a.is_active');
            });
        }

        if ($myOfficeId) {
            $query->orderByRaw('CASE WHEN ad.office_id = ? THEN 0 ELSE 1 END', [$myOfficeId]);
        }

        $rows = $query
            ->orderBy('ad.first_name')
            ->orderBy('ad.last_name')
            ->limit($limit)
            ->get();

        return [
            'section' => 'Suggested',
            'users'   => self::formatUserRows($rows),
        ];
    }

    /**
     * Send a DTS transaction redirect link to a recipient account via Chatify DM.
     *
     * @return array{success: bool, error?: string, url?: string, message_id?: string}
     */
    public static function sendTransactionLink(int $senderId, int $targetUserId, string $transactionId): array
    {
        $transactionId = trim($transactionId);
        if ($transactionId === '') {
            return ['success' => false, 'error' => 'Invalid transaction ID.'];
        }

        if ($targetUserId <= 0 || $targetUserId === $senderId) {
            return ['success' => false, 'error' => 'Please select a valid recipient account.'];
        }

        if (! self::isChatifyActive()) {
            return ['success' => false, 'error' => 'Chatify is currently disabled.'];
        }

        $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $targetExists = DB::table($detailsTbl)->where('account_id', $targetUserId)->exists();
        if (! $targetExists) {
            return ['success' => false, 'error' => 'Recipient account not found.'];
        }

        $url = self::buildTransactionUrl($transactionId);

        try {
            self::bootstrapChatify();

            $result = \ConversationManager::addTextMessage($senderId, $targetUserId, $url, null);
            if ($result === false || empty($result['id'])) {
                return ['success' => false, 'error' => 'Failed to deliver message to Chatify.'];
            }

            // Best-effort live WebSocket push & audit log (never fails the share)
            self::dispatchLivePush($senderId, $targetUserId, $result, $url);

            return [
                'success'    => true,
                'url'        => $url,
                'message_id' => (string) $result['id'],
            ];
        } catch (\Throwable $e) {
            Log::error('DtsChatShareService::sendTransactionLink failed: ' . $e->getMessage());

            return ['success' => false, 'error' => 'Unable to send message right now.'];
        }
    }

    /**
     * Load only Chatify's pure core classes (avoiding bootstrap.php headers and Auth class collision).
     */
    private static function bootstrapChatify(): void
    {
        if (self::$chatifyBootstrapped) {
            return;
        }

        $chatDir = is_dir(public_path('chatify')) ? public_path('chatify') : public_path('messify');

        // Align Chatify's DB env with Laravel's active pgsql connection (critical for PHPUnit testing DB)
        $dbName = config('database.connections.pgsql.database');
        if (! empty($dbName)) {
            putenv('DB_DATABASE=' . $dbName);
            $_ENV['DB_DATABASE'] = $dbName;
        }

        $files = [
            $chatDir . '/config/db.php',
            $chatDir . '/config/encryption.php',
            $chatDir . '/core/Encryption.php',
            $chatDir . '/core/Database.php',
            $chatDir . '/core/SelfHealCache.php',
            $chatDir . '/core/UserResolver.php',
            $chatDir . '/core/WsPush.php',
            $chatDir . '/core/ConversationManager.php',
            $chatDir . '/log_chat_action.php',
        ];

        foreach ($files as $file) {
            if (is_file($file)) {
                require_once $file;
            }
        }

        self::$chatifyBootstrapped = true;
    }

    /**
     * Push the new DM over Chatify's WebSocket server so open chat widgets update immediately.
     */
    private static function dispatchLivePush(int $senderId, int $targetUserId, array $msgData, string $plaintext): void
    {
        try {
            $convId = \ConversationManager::convId($senderId, $targetUserId);
            $recipientUnread = \ConversationManager::unreadCount($convId, $targetUserId);

            $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
            $senderRow = DB::table($detailsTbl)->where('account_id', $senderId)->first();
            $senderName = $senderRow
                ? trim(($senderRow->first_name ?? '') . ' ' . ($senderRow->last_name ?? ''))
                : '';

            $payload = [
                'id'                => $msgData['id'],
                'msg_uuid'          => $msgData['id'],
                'conv_id'           => $convId,
                'chat_type'         => 'private',
                'sender_id'         => $senderId,
                'sender_name'       => $senderName,
                'sender_avatar'     => $senderRow->avatar_url ?? ($senderRow->profile_picture ?? null),
                'recipient_id'      => $targetUserId,
                'message'           => $plaintext,
                'upload_file'       => $plaintext,
                'created_at'        => date('c'),
                'has_upload'        => false,
                'reply_to_msg_uuid' => null,
                'reply_snippet'     => null,
                'unread_count'      => $recipientUnread,
            ];

            $pushRecipients = array_values(array_unique([$targetUserId, $senderId]));

            if (class_exists('\WsPush')) {
                \WsPush::push($pushRecipients, 'message', $payload);
            }

            if (class_exists('\ChatAuditLogger')) {
                \ChatAuditLogger::log($senderId, 'send_dm', $msgData['id'] ?? null, [
                    'recipient_id' => $targetUserId,
                    'has_text'     => true,
                    'has_file'     => false,
                    'file_count'   => 0,
                    'source'       => 'dts_share',
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug('DtsChatShareService live push skipped: ' . $e->getMessage());
        }
    }

    /**
     * Normalize DB rows into clean UI recipient items.
     *
     * @param iterable<int, object> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function formatUserRows(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $first = trim((string) ($row->first_name ?? ''));
            $last  = trim((string) ($row->last_name ?? ''));
            $name  = trim($first . ' ' . $last);
            if ($name === '') {
                $name = (string) ($row->username ?? $row->email ?? ('User #' . $row->id));
            }

            $initials = '';
            if ($first !== '') {
                $initials .= mb_strtoupper(mb_substr($first, 0, 1));
            }
            if ($last !== '') {
                $initials .= mb_strtoupper(mb_substr($last, 0, 1));
            }
            if ($initials === '') {
                $initials = mb_strtoupper(mb_substr($name, 0, 2));
            }

            $avatar = $row->avatar_url ?? ($row->profile_picture ?? null);
            $office = trim((string) ($row->office_code ?? ''));
            if ($office === '' && ! empty($row->office_name)) {
                $office = trim((string) $row->office_name);
            }

            $out[] = [
                'id'       => (int) $row->id,
                'name'     => $name,
                'email'    => (string) ($row->email ?? ''),
                'office'   => $office,
                'avatar'   => is_string($avatar) && trim($avatar) !== '' ? trim($avatar) : null,
                'initials' => $initials,
            ];
        }

        return $out;
    }
}
