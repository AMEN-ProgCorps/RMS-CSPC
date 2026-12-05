<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DtsChatShareService
{
    private static bool $chatifyBootstrapped = false;

    /**
     * Cached table/column metadata so we never hit information_schema on every open or keystroke.
     *
     * @return array<string, mixed>
     */
    private static function schemaMeta(): array
    {
        return Cache::remember('dts_chat_share:schema_meta_v1', 600, function (): array {
            $accountTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
            $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
            $officeTbl  = Schema::hasTable('sys_office') ? 'sys_office' : 'office';

            return [
                'account_tbl'       => $accountTbl,
                'details_tbl'       => $detailsTbl,
                'office_tbl'        => $officeTbl,
                'has_avatar'        => Schema::hasColumn($detailsTbl, 'avatar_url'),
                'has_pic'           => Schema::hasColumn($detailsTbl, 'profile_picture'),
                'has_active'        => Schema::hasColumn($accountTbl, 'is_active'),
                'has_conversations' => Schema::hasTable('messify_chat_conversations'),
                'has_messages'      => Schema::hasTable('messify_chat_messages'),
                'has_custom_groups' => Schema::hasTable('messify_chat_custom_groups')
                    && Schema::hasTable('messify_chat_custom_group_members'),
            ];
        });
    }

    /**
     * Check whether the Chatify / Messify subsystem is active (cached 60s).
     */
    public static function isChatifyActive(): bool
    {
        try {
            return (bool) Cache::remember('dts_chat_share:chatify_active_v1', 60, function (): bool {
                $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

                return DB::table($subsystemsTbl)
                    ->whereIn('subsystem_name', ['Chatify', 'Messify'])
                    ->where('is_active', true)
                    ->exists();
            });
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
     * Return recipient list (unified groups + people) for the Messenger-style Share modal.
     * - Empty search: Unified Recent list merging Office GC, Custom GCs, and Recent DM partners
     *   sorted by latest activity timestamp DESC (capped at $limit for future-proofing).
     * - Non-empty search: Unified Search Results merging matching GCs + matching active accounts.
     *
     * @return array{
     *     section: string,
     *     items: array<int, array<string, mixed>>,
     *     groups: array<int, array<string, mixed>>,
     *     users: array<int, array<string, mixed>>
     * }
     */
    public static function getRecipients(int $currentUserId, string $search = '', int $limit = 15): array
    {
        $meta = self::schemaMeta();
        $accountTbl = $meta['account_tbl'];
        $detailsTbl = $meta['details_tbl'];
        $officeTbl  = $meta['office_tbl'];

        $search = trim($search);
        $groups = self::getGroupsForUser($currentUserId, $search);

        $selectCols = [
            'ad.account_id as id',
            'ad.first_name',
            'ad.last_name',
            'ad.email',
            'a.username',
            'o.office_code',
            'o.office_name',
        ];
        if ($meta['has_avatar']) {
            $selectCols[] = 'ad.avatar_url';
        }
        if ($meta['has_pic']) {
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

            if ($meta['has_active']) {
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

            $users = self::formatUserRows($rows);
            $items = self::mergeAndSortItems($groups, $users, $limit);

            return [
                'section' => 'Search Results',
                'items'   => $items,
                'groups'  => $groups,
                'users'   => $users,
            ];
        }

        // 2. Recent DM partners from Chatify (with last_message_time for unified sorting)
        $recentTimestamps = [];
        if ($meta['has_conversations']) {
            try {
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
                    if ($partnerId > 0 && $partnerId !== $currentUserId && ! isset($recentTimestamps[$partnerId])) {
                        $recentTimestamps[$partnerId] = ! empty($conv->last_message_time)
                            ? (int) strtotime((string) $conv->last_message_time)
                            : 0;
                    }
                }
            } catch (\Throwable $e) {
                Log::debug('DtsChatShareService recent partners lookup skipped: ' . $e->getMessage());
            }
        }

        $recentIds = array_keys($recentTimestamps);
        if (! empty($recentIds)) {
            $query = DB::table($detailsTbl . ' as ad')
                ->leftJoin($accountTbl . ' as a', 'a.id', '=', 'ad.account_id')
                ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
                ->select($selectCols)
                ->whereIn('ad.account_id', $recentIds);

            if ($meta['has_active']) {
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
                $users = self::formatUserRows($ordered, $recentTimestamps);
                $items = self::mergeAndSortItems($groups, $users, $limit);

                return [
                    'section' => 'Recent',
                    'items'   => $items,
                    'groups'  => $groups,
                    'users'   => $users,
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

        if ($meta['has_active']) {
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

        $users = self::formatUserRows($rows);
        $items = self::mergeAndSortItems($groups, $users, $limit);

        return [
            'section' => ! empty($groups) ? 'Recent' : 'Suggested',
            'items'   => $items,
            'groups'  => $groups,
            'users'   => $users,
        ];
    }

    /**
     * Fetch the user's Office GC and Custom Group Chats directly on Laravel's DB connection
     * (no extra PDO connection or DDL self-heal overhead).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getGroupsForUser(int $currentUserId, string $search = ''): array
    {
        $meta = self::schemaMeta();
        $groups = [];
        $searchLower = mb_strtolower(trim($search));
        $gcLogoUrl = is_file(public_path('chatify/cspc.webp'))
            ? asset('chatify/cspc.webp')
            : asset('images/cspc.webp');

        $detailsTbl = $meta['details_tbl'];
        $officeTbl  = $meta['office_tbl'];

        // 1. User's Office Group Chat (single join query)
        try {
            $office = DB::table($detailsTbl . ' as ad')
                ->join($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
                ->select('o.id', 'o.office_code', 'o.office_name')
                ->where('ad.account_id', $currentUserId)
                ->first();

            if ($office && (int) $office->id > 0) {
                $code = trim((string) ($office->office_code ?? ''));
                $name = trim((string) ($office->office_name ?? ''));
                $displayName = $code !== '' ? $code : ($name !== '' ? $name : 'Office Group Chat');

                $matches = $searchLower === ''
                    || str_contains(mb_strtolower($code), $searchLower)
                    || str_contains(mb_strtolower($name), $searchLower)
                    || str_contains('office group chat gc', $searchLower);

                if ($matches) {
                    $convId = 'office_' . (int) $office->id;
                    $groups[] = [
                        'kind'           => 'office_gc',
                        'key'            => 'channel:' . $convId,
                        'conv_id'        => $convId,
                        'type'           => 'office_gc',
                        'name'           => $displayName,
                        'subtitle'       => $name !== '' && $name !== $displayName ? $name : 'Office Group Chat',
                        'badge'          => 'Office GC',
                        'avatar'         => $gcLogoUrl,
                        'initials'       => 'GC',
                        'last_timestamp' => 0,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::debug('DtsChatShareService office GC lookup skipped: ' . $e->getMessage());
        }

        // 2. User's Custom Group Chats (single query on Laravel DB connection)
        if ($meta['has_custom_groups']) {
            try {
                $gcQuery = DB::table('messify_chat_custom_groups as g')
                    ->join('messify_chat_custom_group_members as my', function ($join) use ($currentUserId) {
                        $join->on('my.group_id', '=', 'g.id')
                            ->where('my.account_id', '=', $currentUserId);
                    })
                    ->select(
                        'g.id',
                        'g.name',
                        'g.created_at',
                        DB::raw('(SELECT COUNT(*) FROM messify_chat_custom_group_members m WHERE m.group_id = g.id) as member_count')
                    );

                if ($searchLower !== '' && ! str_contains('group chat gc', $searchLower)) {
                    $gcQuery->whereRaw('LOWER(g.name) LIKE ?', ['%' . $searchLower . '%']);
                }

                $customRows = $gcQuery->limit(50)->get();

                foreach ($customRows as $cg) {
                    $gcId = (int) $cg->id;
                    $gcName = trim((string) ($cg->name ?? ''));
                    if ($gcId <= 0 || $gcName === '') {
                        continue;
                    }

                    $convId = 'gc_' . $gcId;
                    $memberCount = (int) ($cg->member_count ?? 0);
                    $createdTs = ! empty($cg->created_at) ? (int) strtotime((string) $cg->created_at) : 0;

                    $groups[] = [
                        'kind'           => 'custom_gc',
                        'key'            => 'channel:' . $convId,
                        'conv_id'        => $convId,
                        'type'           => 'custom_gc',
                        'name'           => $gcName,
                        'subtitle'       => $memberCount > 0 ? ($memberCount . ' members') : 'Group Chat',
                        'badge'          => 'GC',
                        'avatar'         => $gcLogoUrl,
                        'initials'       => 'GC',
                        'last_timestamp' => $createdTs,
                    ];
                }
            } catch (\Throwable $e) {
                Log::debug('DtsChatShareService custom GC lookup skipped: ' . $e->getMessage());
            }
        }

        // 3. Batch-fetch latest message timestamp for all candidate group channels in 1 single query
        if (! empty($groups) && $meta['has_messages']) {
            try {
                $convIds = array_column($groups, 'conv_id');
                $latestByConv = DB::table('messify_chat_messages')
                    ->select('conv_id', DB::raw('MAX(created_at) as last_at'))
                    ->whereIn('conv_id', $convIds)
                    ->groupBy('conv_id')
                    ->pluck('last_at', 'conv_id');

                foreach ($groups as &$g) {
                    $cid = $g['conv_id'];
                    if (isset($latestByConv[$cid]) && ! empty($latestByConv[$cid])) {
                        $msgTs = (int) strtotime((string) $latestByConv[$cid]);
                        if ($msgTs > $g['last_timestamp']) {
                            $g['last_timestamp'] = $msgTs;
                        }
                    }
                }
                unset($g);
            } catch (\Throwable $e) {
                Log::debug('DtsChatShareService channel timestamps lookup skipped: ' . $e->getMessage());
            }
        }

        return $groups;
    }

    /**
     * Merge Group Chats and DM users into one unified list sorted by recency (newest first),
     * capped at $limit so users with many Custom GCs still get a fast, clean Recent list.
     *
     * @param array<int, array<string, mixed>> $groups
     * @param array<int, array<string, mixed>> $users
     * @return array<int, array<string, mixed>>
     */
    private static function mergeAndSortItems(array $groups, array $users, int $limit): array
    {
        $combined = array_merge($groups, $users);

        usort($combined, function (array $a, array $b): int {
            $tsA = (int) ($a['last_timestamp'] ?? 0);
            $tsB = (int) ($b['last_timestamp'] ?? 0);

            if ($tsA !== $tsB) {
                return $tsB <=> $tsA;
            }

            return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
        });

        return array_slice($combined, 0, max(1, $limit));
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

        $detailsTbl = self::schemaMeta()['details_tbl'];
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

            // Defer synchronous WebSocket HTTP push & audit log until after HTTP response flushes
            app()->terminating(function () use ($senderId, $targetUserId, $result, $url): void {
                self::dispatchLivePush($senderId, $targetUserId, $result, $url);
            });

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
     * Send a DTS transaction redirect link to an Office GC (office_{id}) or Custom GC (gc_{id}).
     *
     * @return array{success: bool, error?: string, url?: string, message_id?: string, conv_id?: string}
     */
    public static function sendTransactionLinkToChannel(
        int $senderId,
        string $convId,
        string $transactionId,
        bool $isSuperAdmin = false
    ): array {
        $transactionId = trim($transactionId);
        $convId = trim($convId);

        if ($transactionId === '') {
            return ['success' => false, 'error' => 'Invalid transaction ID.'];
        }

        $isOfficeGc = str_starts_with($convId, 'office_');
        $isCustomGc = str_starts_with($convId, 'gc_');
        if (! $isOfficeGc && ! $isCustomGc) {
            return ['success' => false, 'error' => 'Invalid group chat selected.'];
        }

        if (! self::isChatifyActive()) {
            return ['success' => false, 'error' => 'Chatify is currently disabled.'];
        }

        try {
            $meta = self::schemaMeta();
            $targetOfficeId = null;
            $customGcId = 0;

            if ($isOfficeGc) {
                $targetOfficeId = (int) substr($convId, 7);
                $myOfficeId = (int) (DB::table($meta['details_tbl'])->where('account_id', $senderId)->value('office_id') ?? 0);

                if ($targetOfficeId <= 0 || (! $isSuperAdmin && $myOfficeId !== $targetOfficeId)) {
                    return ['success' => false, 'error' => 'You do not belong to this office group chat.'];
                }
            } else {
                $customGcId = (int) substr($convId, 3);
                $isMember = $customGcId > 0 && $meta['has_custom_groups'] && DB::table('messify_chat_custom_group_members')
                    ->where('group_id', $customGcId)
                    ->where('account_id', $senderId)
                    ->exists();

                if ($customGcId <= 0 || (! $isSuperAdmin && ! $isMember)) {
                    return ['success' => false, 'error' => 'You are not a member of this group chat.'];
                }
            }

            self::bootstrapChatify();

            $url = self::buildTransactionUrl($transactionId);
            $result = \GlobalChatManager::addTextMessage($senderId, $url, null, [], $convId);
            if ($result === false || empty($result['id'])) {
                return ['success' => false, 'error' => 'Failed to deliver message to group chat.'];
            }

            // Defer synchronous WebSocket HTTP push & audit log until after HTTP response flushes
            app()->terminating(function () use ($senderId, $convId, $isOfficeGc, $targetOfficeId, $isCustomGc, $customGcId, $result, $url): void {
                self::dispatchChannelLivePush($senderId, $convId, $isOfficeGc, $targetOfficeId, $isCustomGc, $customGcId, $result, $url);
            });

            return [
                'success'    => true,
                'url'        => $url,
                'message_id' => (string) $result['id'],
                'conv_id'    => $convId,
            ];
        } catch (\Throwable $e) {
            Log::error('DtsChatShareService::sendTransactionLinkToChannel failed: ' . $e->getMessage());

            return ['success' => false, 'error' => 'Unable to send message to group chat right now.'];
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
            $chatDir . '/core/GlobalChatManager.php',
            $chatDir . '/core/OfficeChatManager.php',
            $chatDir . '/core/ConversationManager.php',
            $chatDir . '/core/CustomGroupManager.php',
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

            $detailsTbl = self::schemaMeta()['details_tbl'];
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
                'source'            => 'dts_share',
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
     * Push a new Office GC or Custom GC message over Chatify's WebSocket server.
     */
    private static function dispatchChannelLivePush(
        int $senderId,
        string $convId,
        bool $isOfficeGc,
        ?int $targetOfficeId,
        bool $isCustomGc,
        int $customGcId,
        array $msgData,
        string $plaintext
    ): void {
        try {
            $detailsTbl = self::schemaMeta()['details_tbl'];
            $senderRow = DB::table($detailsTbl)->where('account_id', $senderId)->first();
            $senderName = $senderRow
                ? trim(($senderRow->first_name ?? '') . ' ' . ($senderRow->last_name ?? ''))
                : '';

            $payload = [
                'chat_type'         => $isOfficeGc ? 'office_gc' : 'custom_gc',
                'conv_id'           => $convId,
                'office_id'         => $targetOfficeId,
                'sender_id'         => $senderId,
                'sender_name'       => $senderName,
                'sender_avatar'     => $senderRow->avatar_url ?? ($senderRow->profile_picture ?? null),
                'msg_uuid'          => $msgData['id'],
                'message'           => $plaintext,
                'upload_file'       => $plaintext,
                'created_at'        => date('c'),
                'has_upload'        => false,
                'reply_to_msg_uuid' => null,
                'reply_snippet'     => null,
                'source'            => 'dts_share',
            ];

            if (class_exists('\WsPush')) {
                $targetIds = [$senderId];
                if ($isCustomGc && $customGcId > 0) {
                    $memberIds = DB::table('messify_chat_custom_group_members')
                        ->where('group_id', $customGcId)
                        ->pluck('account_id')
                        ->all();
                    $targetIds = array_merge($targetIds, $memberIds);
                } elseif ($isOfficeGc && $targetOfficeId) {
                    $memberIds = DB::table($detailsTbl)
                        ->where('office_id', $targetOfficeId)
                        ->pluck('account_id')
                        ->all();
                    $targetIds = array_merge($targetIds, $memberIds);
                }
                $targetIds = array_values(array_unique(array_map('intval', $targetIds)));
                \WsPush::push($targetIds, 'message', $payload);
            }

            if (class_exists('\ChatAuditLogger')) {
                \ChatAuditLogger::log($senderId, 'send_message', $msgData['id'] ?? null, [
                    'chat_type'  => $isOfficeGc ? 'office_gc' : 'custom_gc',
                    'conv_id'    => $convId,
                    'office_id'  => $targetOfficeId,
                    'has_text'   => true,
                    'has_file'   => false,
                    'file_count' => 0,
                    'source'     => 'dts_share',
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug('DtsChatShareService channel live push skipped: ' . $e->getMessage());
        }
    }

    /**
     * Normalize DB rows into clean UI recipient items.
     *
     * @param iterable<int, object> $rows
     * @param array<int, int> $timestampsMap Optional account_id => unix timestamp map
     * @return array<int, array<string, mixed>>
     */
    private static function formatUserRows(iterable $rows, array $timestampsMap = []): array
    {
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $first = trim((string) ($row->first_name ?? ''));
            $last  = trim((string) ($row->last_name ?? ''));
            $name  = trim($first . ' ' . $last);
            if ($name === '') {
                $name = (string) ($row->username ?? $row->email ?? ('User #' . $id));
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
                'kind'           => 'dm',
                'key'            => 'dm:' . $id,
                'id'             => $id,
                'name'           => $name,
                'email'          => (string) ($row->email ?? ''),
                'office'         => $office,
                'badge'          => $office,
                'subtitle'       => (string) ($row->email ?? ''),
                'avatar'         => is_string($avatar) && trim($avatar) !== '' ? trim($avatar) : null,
                'initials'       => $initials,
                'last_timestamp' => (int) ($timestampsMap[$id] ?? 0),
            ];
        }

        return $out;
    }
}
