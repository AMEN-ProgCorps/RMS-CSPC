<?php

use App\Http\Controllers\ChatController;
use App\Helpers\OfficeIntakeHelper;
use App\Helpers\CalendarHelper;
use App\Helpers\DistributionOfficeGroupHelper;
use App\Helpers\RegisterPersistHelper;
use App\Helpers\RegisterQueryHelper;
use App\Helpers\RegisterUpdateHelper;
use App\Helpers\ReportHelper;
use App\Helpers\ReportTemplateHelper;
use App\Services\RegisterScanService;
use App\Services\StampService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

// Block direct access to internal Chatify backend folders, ws-server, or server.js
Route::any('/{subsystem}/{folder}/{any?}', function () {
    abort(403, 'Access forbidden: internal service.');
})->where('subsystem', 'chatify|messify')
  ->where('folder', 'ws-server|config|core|storage')
  ->where('any', '.*');

Route::any('/ws-server/{any?}', function () {
    abort(403, 'Access forbidden: internal service.');
})->where('any', '.*');

// Login
Volt::route('/', 'pages.portal.login')
    ->name('login');
Route::post('/', fn () => redirect()->route('login'));

// Google OAuth SSO
// Helper closure to resolve SSO credentials from DB (Admin Console) → config → env
$resolveGoogleSsoCredentials = function () {
    $sysSettingsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
    $clientId = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_sso_client_id')->value('value')
        ?: config('services.google.client_id')
        ?: env('GOOGLE_CLIENT_ID');

    $clientSecret = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_sso_client_secret')->value('value')
        ?: config('services.google.client_secret')
        ?: env('GOOGLE_CLIENT_SECRET');

    $dbRedirect = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_sso_redirect_uri')->value('value');
    $envRedirect = $dbRedirect ?: env('GOOGLE_REDIRECT_URI');
    $redirectUrl = (!empty($envRedirect) && $envRedirect !== 'dynamic')
        ? $envRedirect
        : url('/auth/google/callback');

    return compact('clientId', 'clientSecret', 'redirectUrl');
};

Route::get('/auth/google', function () use ($resolveGoogleSsoCredentials) {
    ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'redirectUrl' => $redirectUrl] = $resolveGoogleSsoCredentials();

    if (empty($clientId) || empty($clientSecret)) {
        return redirect('/')->with('error', 'Google Auth credentials (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET) are missing. Configure them in Admin Console → Settings.');
    }

    return \Laravel\Socialite\Facades\Socialite::buildProvider(
        \Laravel\Socialite\Two\GoogleProvider::class,
        [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect'      => $redirectUrl,
        ]
    )->stateless()->redirect();
})->name('auth.google');

Route::get('/auth/google/callback', function () use ($resolveGoogleSsoCredentials) {
    try {
        ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'redirectUrl' => $redirectUrl] = $resolveGoogleSsoCredentials();

        $googleUser = \Laravel\Socialite\Facades\Socialite::buildProvider(
            \Laravel\Socialite\Two\GoogleProvider::class,
            [
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect'      => $redirectUrl,
            ]
        )->stateless()->user();
        $email = strtolower(trim($googleUser->getEmail()));

        // Lookup account in sys_account_details by email
        $accDetailsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $secStatusTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_status') ? 'sys_security_status' : 'security_status';
        $secLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
        $accountTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account';

        $accountDetail = \Illuminate\Support\Facades\DB::table($accDetailsTbl)->whereRaw('LOWER(email) = ?', [$email])->first();

        // Safe security log helper
        $logSecurityEvent = function ($statusId, $accountId = null) use ($secStatusTbl, $secLogsTbl) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable($secStatusTbl)) {
                    if (!\Illuminate\Support\Facades\DB::table($secStatusTbl)->where('status_id', $statusId)->exists()) {
                        (new \App\Services\BackupService())->ensureEssentialLookups();
                    }
                }
                \Illuminate\Support\Facades\DB::table($secLogsTbl)->insert([
                    'status'      => $statusId,
                    'account'     => $accountId,
                    'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
                    'time'        => now(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Security log insert notice: ' . $e->getMessage());
            }
        };

        if (!$accountDetail) {
            $bootstrapAdminEmail = strtolower(trim((string) config('app.admin_email', '')));
            if ($bootstrapAdminEmail !== '' && $email === $bootstrapAdminEmail && \Illuminate\Support\Facades\DB::table($accountTbl)->count() === 0) {
                $condKeyTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
                $condDetTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';

                $superAdminRoleId = \Illuminate\Support\Facades\DB::table($condKeyTbl . ' as k')
                    ->join($condDetTbl . ' as d', 'd.key_id', '=', 'k.modifier_key')
                    ->where('d.is_sadm', true)
                    ->orderBy('k.id')
                    ->value('k.id');

                if (!$superAdminRoleId) {
                    $superAdminRoleId = \Illuminate\Support\Facades\DB::table($condKeyTbl)
                        ->whereRaw('LOWER(key_name) = ?', ['super admin'])
                        ->value('id')
                        ?? \Illuminate\Support\Facades\DB::table($condKeyTbl)->orderBy('id')->value('id');
                }

                $rawUser = $googleUser->getRaw();
                $givenName = trim((string) ($rawUser['given_name'] ?? $googleUser->getName() ?? ''));
                $familyName = trim((string) ($rawUser['family_name'] ?? ''));
                $username = preg_replace('/[^a-zA-Z0-9._-]/', '', explode('@', $email)[0] ?? '') ?: 'admin';

                \Illuminate\Support\Facades\DB::transaction(function () use (
                    $accountTbl,
                    $accDetailsTbl,
                    $username,
                    $superAdminRoleId,
                    $givenName,
                    $familyName,
                    $email
                ) {
                    if (\Illuminate\Support\Facades\DB::table($accountTbl)->count() > 0) {
                        return;
                    }

                    $newAccountId = \Illuminate\Support\Facades\DB::table($accountTbl)->insertGetId([
                        'username'       => $username,
                        'password'       => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                        'account_status' => 1,
                        'account_active' => true,
                        'account_role'   => $superAdminRoleId,
                        'date_created'   => now(),
                        'date_updated'   => now(),
                    ]);

                    \Illuminate\Support\Facades\DB::table($accDetailsTbl)->insert([
                        'account_id'          => $newAccountId,
                        'first_name'          => $givenName !== '' ? $givenName : 'Admin',
                        'last_name'           => $familyName !== '' ? $familyName : 'Administrator',
                        'middle_name'         => null,
                        'office_id'           => null,
                        'email'               => $email,
                        'contact_number'      => null,
                        'is_currently_online' => true,
                        'last_online_time'    => now(),
                    ]);
                });

                $accountDetail = \Illuminate\Support\Facades\DB::table($accDetailsTbl)->whereRaw('LOWER(email) = ?', [$email])->first();
            }
        }

        $unregisteredCacheKey = 'rms_unregistered_login:' . sha1($email);

        if (!$accountDetail) {
            $logSecurityEvent(2, null); // Failed Login
            \Illuminate\Support\Facades\Cache::put($unregisteredCacheKey, true, now()->addDays(30));

            return redirect('/')->with('error', "No registered RMS account found for '{$email}'. Please contact your administrator.");
        }

        // Verify account is active
        $account = \Illuminate\Support\Facades\DB::table($accountTbl)->where('id', $accountDetail->account_id)->first();
        if (!$account || !$account->account_active) {
            $logSecurityEvent(2, $accountDetail->account_id); // Failed Login

            return redirect('/')->with('error', 'Your account is deactivated. Please contact your administrator.');
        }

        // If this user previously attempted login before the admin registered their account,
        // show a one-time confirmation notice on the login page first; the next login enters the portal.
        if (\Illuminate\Support\Facades\Cache::pull($unregisteredCacheKey)) {
            return redirect('/')->with(
                'account_ready',
                "Your RMS account for '{$email}' has been registered by the administrator. Please click Login with Google again to access the portal."
            );
        }

        // Authenticate user
        Auth::loginUsingId($accountDetail->account_id);
        session()->regenerate();
        // Mark this browser session so a stale admin force-logout flag cannot
        // immediately bounce a brand-new login back to the login page.
        session(['rms_login_at' => now()->timestamp]);

        // Log successful login
        $logSecurityEvent(1, $accountDetail->account_id); // Login Successful

        // Auto-sync Google Cloud CDN Avatar URL & Names (Approach 1)
        $avatarUrl = $googleUser->getAvatar();
        if ($avatarUrl && str_contains($avatarUrl, '=s96-c')) {
            $avatarUrl = str_replace('=s96-c', '=s256-c', $avatarUrl);
        }

        $rawUser = $googleUser->getRaw();
        $givenName = trim($rawUser['given_name'] ?? $googleUser->getName() ?? '');
        $familyName = trim($rawUser['family_name'] ?? '');

        $updateData = [
            'is_currently_online' => true,
            'last_online_time'    => now(),
            // Consume any pending admin force-logout so a successful SSO login sticks.
            'force_logout_at'     => null,
        ];

        if (!empty($avatarUrl)) {
            $updateData['avatar_url'] = $avatarUrl;
        }

        if (empty($accountDetail->first_name) || $accountDetail->first_name === 'Pending' || $accountDetail->first_name === 'Google Sync') {
            if (!empty($givenName)) {
                $updateData['first_name'] = $givenName;
            }
        }
        if (empty($accountDetail->last_name) || $accountDetail->last_name === 'Google Sync' || $accountDetail->last_name === 'Pending') {
            if (!empty($familyName)) {
                $updateData['last_name'] = $familyName;
            }
        }

        \Illuminate\Support\Facades\DB::table($accDetailsTbl)
            ->where('account_id', $accountDetail->account_id)
            ->update($updateData);

        try {
            $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                ? public_path('chatify/core/WsPush.php')
                : public_path('messify/core/WsPush.php');
            if (is_file($wsPushFile)) {
                require_once $wsPushFile;
                if (class_exists('WsPush')) {
                    \WsPush::broadcast('presence', [
                        'account_id' => (int) $accountDetail->account_id,
                        'status'     => 'online',
                        'timestamp'  => time(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }

        return redirect('/portal');
    } catch (\Throwable $e) {
        $msg = $e->getMessage() ?: get_class($e);
        \Illuminate\Support\Facades\Log::error('Google Auth Error: ' . $msg . "\n" . $e->getTraceAsString());
        return redirect('/')->with('error', 'Google authentication failed: ' . $msg);
    }
})->name('auth.google.callback');

// ── Google OAuth SSO for Public Document Tracking ───────────────────────────
$resolveGoogleTrackingSsoCredentials = function () {
    $sysSettingsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
    $clientId = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_tracking_sso_client_id')->value('value')
        ?: config('services.google_tracking.client_id')
        ?: env('GOOGLE_TRACKING_CLIENT_ID')
        ?: \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_sso_client_id')->value('value')
        ?: config('services.google.client_id')
        ?: env('GOOGLE_CLIENT_ID');

    $clientSecret = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_tracking_sso_client_secret')->value('value')
        ?: config('services.google_tracking.client_secret')
        ?: env('GOOGLE_TRACKING_CLIENT_SECRET')
        ?: \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_sso_client_secret')->value('value')
        ?: config('services.google.client_secret')
        ?: env('GOOGLE_CLIENT_SECRET');

    $dbRedirect = \Illuminate\Support\Facades\DB::table($sysSettingsTbl)->where('key', 'google_tracking_sso_redirect_uri')->value('value');
    $envRedirect = $dbRedirect ?: env('GOOGLE_TRACKING_REDIRECT_URI');
    $redirectUrl = (!empty($envRedirect) && $envRedirect !== 'dynamic')
        ? $envRedirect
        : url('/auth/google/track/callback');

    return compact('clientId', 'clientSecret', 'redirectUrl');
};

Route::get('/auth/google/track', function (Request $request) use ($resolveGoogleTrackingSsoCredentials) {
    ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'redirectUrl' => $redirectUrl] = $resolveGoogleTrackingSsoCredentials();

    if (empty($clientId) || empty($clientSecret)) {
        return redirect()->route('track-document')->with('error', 'Google Auth credentials for document tracking are not configured.');
    }

    if ($request->filled('number')) {
        session(['tracking_target_number' => trim($request->query('number'))]);
    }

    return \Laravel\Socialite\Facades\Socialite::buildProvider(
        \Laravel\Socialite\Two\GoogleProvider::class,
        [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect'      => $redirectUrl,
        ]
    )->stateless()->redirect();
})->name('auth.google.track');

$handleTrackingCallback = function () use ($resolveGoogleTrackingSsoCredentials) {
    try {
        ['clientId' => $clientId, 'clientSecret' => $clientSecret, 'redirectUrl' => $redirectUrl] = $resolveGoogleTrackingSsoCredentials();

        $googleUser = \Laravel\Socialite\Facades\Socialite::buildProvider(
            \Laravel\Socialite\Two\GoogleProvider::class,
            [
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect'      => $redirectUrl,
            ]
        )->stateless()->user();

        $email = strtolower(trim($googleUser->getEmail()));
        $trackingNumber = session('tracking_target_number');

        // Store verified email in session for tracking verification
        session([
            'verified_tracker_email'     => $email,
            'verified_tracker_name'      => $googleUser->getName() ?? '',
            'verified_tracker_avatar'    => $googleUser->getAvatar() ?? '',
            'verified_tracker_auth_type' => 'google',
        ]);

        if (!empty($trackingNumber)) {
            return redirect()->route('tracked', ['number' => $trackingNumber]);
        }

        return redirect()->route('track-document');
    } catch (\Throwable $e) {
        $msg = $e->getMessage() ?: get_class($e);
        \Illuminate\Support\Facades\Log::error('Google Tracking Auth Error: ' . $msg . "\n" . $e->getTraceAsString());
        return redirect()->route('track-document')->with('error', 'Google verification failed: ' . $msg);
    }
};

Route::get('/auth/google/track/callback', $handleTrackingCallback)->name('auth.google.track.callback');
Route::get('/auth/google/tracking/callback', $handleTrackingCallback);

// Public document tracking
Volt::route('/track-document', 'pages.portal.track-document')
    ->name('track-document');
Volt::route('/tracked', 'pages.portal.tracked')
    ->name('tracked');

// Auto-capture client error popouts (auth required; rate-limited)
Route::post('/api/errors/auto-capture', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'reference' => 'nullable|string|max:32',
        'title' => 'nullable|string|max:240',
        'message' => 'nullable|string|max:5000',
        'kind' => 'nullable|string|max:32',
        'http_status' => 'nullable|integer',
        'url' => 'nullable|string|max:2000',
        'file' => 'nullable|string|max:500',
        'line' => 'nullable|integer',
        'context' => 'nullable|array',
    ]);

    $ip = $request->ip();
    $rateKey = 'error_auto_capture:'.$ip;
    if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($rateKey, 40)) {
        return response()->json(['status' => 'rate_limited'], 429);
    }
    \Illuminate\Support\Facades\RateLimiter::hit($rateKey, 60);

    $context = $data['context'] ?? [];
    $context['ip'] = $ip;
    $context['captured_via'] = 'client_error_popout';

    $ticket = \App\Services\ErrorTicketRecorder::recordAuto([
        'reference' => $data['reference'] ?? null,
        'title' => $data['title'] ?? 'Client error popout',
        'message' => $data['message'] ?? 'An error popout occurred on the client.',
        'kind' => $data['kind'] ?? 'popout',
        'http_status' => $data['http_status'] ?? 500,
        'url' => $data['url'] ?? $request->headers->get('referer') ?? $request->fullUrl(),
        'file' => $data['file'] ?? null,
        'line' => $data['line'] ?? null,
        'context' => $context,
    ]);

    return response()->json([
        'ok' => true,
        'ticket_number' => $ticket?->ticket_number ?? ($data['reference'] ?? null),
        'source' => $ticket?->source ?? 'auto',
    ]);
})->middleware('auth')->name('api.errors.auto-capture');

// Active automated error guards for client-side circuit breaking and modal interception
Route::get('/api/errors/active-guards', function () {
    return response()->json(\App\Services\ErrorTicketRecorder::getActiveGuards());
})->middleware('auth')->name('api.errors.active-guards');

// Successful page render clears the circuit-breaker for that path (page was fixed / recovered).
// GET+POST: some clients/proxies reject POST here with 405; clearing a guard is idempotent.
// Only the Referer path (the page the user actually loaded) may be cleared — not an arbitrary query path.
Route::match(['GET', 'POST'], '/api/errors/clear-page-guard', function () {
    $referer = request()->headers->get('Referer');
    $refererPath = '';
    if (is_string($referer) && $referer !== '') {
        $refererPath = (string) (parse_url($referer, PHP_URL_PATH) ?: '');
    }

    $clientPath = request()->input('path');
    if (is_string($clientPath) && str_contains($clientPath, '://')) {
        $clientPath = parse_url($clientPath, PHP_URL_PATH) ?: '';
    }
    $clientPath = is_string($clientPath) ? $clientPath : '';

    // Reject forged clears: client path must match the page that made the request.
    if ($refererPath !== '' && $clientPath !== '' && $refererPath !== $clientPath) {
        return response()->json([
            'ok' => true,
            'resolved' => 0,
            'guards' => \App\Services\ErrorTicketRecorder::getActiveGuards(),
        ]);
    }

    $path = $refererPath !== '' ? $refererPath : $clientPath;
    $resolved = \App\Services\ErrorTicketRecorder::resolveGuardsForPath($path !== '' ? $path : null);

    return response()->json([
        'ok' => true,
        'resolved' => $resolved,
        'guards' => \App\Services\ErrorTicketRecorder::getActiveGuards(),
    ]);
})->middleware('auth')->name('api.errors.clear-page-guard');

// Secured routes (behind auth middleware)
Route::middleware(['auth'])
    ->group(function () {
    Route::get('/open-chat', [ChatController::class, 'openChat'])->name('open-chat');
    Route::get('/chatify', [ChatController::class, 'openChat'])->name('chatify');
    Route::get('/chatify/open-chat', [ChatController::class, 'openChat'])->name('chatify.open-chat');
    Route::get('/messify', [ChatController::class, 'openChat'])->name('messify');
    Route::get('/messify/open-chat', [ChatController::class, 'openChat'])->name('messify.open-chat');
    Route::get('/chat/unread-count', function () {
        $user = Auth::user();
        if (!$user) {
            return response()->json([
                'unread' => 0,
                'chat_unread' => 0,
                'system_unread' => 0,
                'total_unread' => 0,
            ]);
        }

        $userId = $user->id;

        // 1. Chatify / Messify unread count (DMs + Custom GCs + Office GC)
        $chatUnread = 0;
        try {
            // A. Direct 1-on-1 conversations unread
            $dmUnread = 0;
            if (\Illuminate\Support\Facades\Cache::remember('tbl_has_messify_chat_conversations', 3600, fn () =>
                \Illuminate\Support\Facades\Schema::hasTable('messify_chat_conversations')
            )) {
                $totalDm = \Illuminate\Support\Facades\DB::table('messify_chat_conversations')
                    ->where('is_active', true)
                    ->where(function ($q) use ($userId) {
                        $q->where('user_1', $userId)
                          ->orWhere('user_2', $userId);
                    })
                    ->selectRaw('COALESCE(SUM(CASE WHEN user_1 = ? THEN unread_user_1 ELSE unread_user_2 END), 0) AS total', [$userId])
                    ->value('total');
                $dmUnread = (int) ($totalDm ?? 0);
            } elseif (\Illuminate\Support\Facades\Schema::hasTable('view_user_unread_chats')) {
                $totalDm = \Illuminate\Support\Facades\DB::table('view_user_unread_chats')
                    ->where('account_id', $userId)
                    ->value('total_unread');
                $dmUnread = (int) ($totalDm ?? 0);
            }

            // B. Custom Group Chats unread
            $gcUnread = 0;
            if (\Illuminate\Support\Facades\Schema::hasTable('messify_chat_custom_group_members') && \Illuminate\Support\Facades\Schema::hasTable('messify_chat_messages')) {
                $totalGc = \Illuminate\Support\Facades\DB::table('messify_chat_custom_group_members as m')
                    ->join('messify_chat_messages as msg', function ($join) use ($userId) {
                        $join->on('msg.conv_id', '=', \Illuminate\Support\Facades\DB::raw("('gc_' || m.group_id)"))
                             ->where('msg.status', '=', 'active')
                             ->where('msg.sender_id', '!=', $userId)
                             ->where(function ($w) {
                                 $w->where(function ($q1) {
                                     $q1->where('m.last_read_msg_id', '>', 0)
                                        ->whereColumn('msg.id', '>', 'm.last_read_msg_id');
                                 })->orWhere(function ($q2) {
                                     $q2->where(function ($qNull) {
                                         $qNull->whereNull('m.last_read_msg_id')
                                               ->orWhere('m.last_read_msg_id', '<=', 0);
                                     })
                                     ->whereNotNull('m.joined_at')
                                     ->whereColumn('msg.created_at', '>=', 'm.joined_at');
                                 });
                             });
                    })
                    ->where('m.account_id', $userId)
                    ->count();
                $gcUnread = (int) ($totalGc ?? 0);
            }

            // C. Office Group Chat unread
            $officeGcUnread = 0;
            if (\Illuminate\Support\Facades\Schema::hasTable('messify_chat_office_gc_reads') && \Illuminate\Support\Facades\Schema::hasTable('messify_chat_messages')) {
                $accDetailsTbl = \Illuminate\Support\Facades\Cache::remember('tbl_acc_details', 3600, fn () =>
                    \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details'
                );
                $officeId = \Illuminate\Support\Facades\DB::table($accDetailsTbl)
                    ->where('account_id', $userId)
                    ->value('office_id');

                if ($officeId) {
                    $officeConvId = 'office_' . (int) $officeId;
                    $lastRead = \Illuminate\Support\Facades\DB::table('messify_chat_office_gc_reads')
                        ->where('account_id', $userId)
                        ->where('office_id', $officeId)
                        ->value('last_read_msg_id');

                    if ($lastRead !== null && $lastRead !== false) {
                        $officeGcUnread = (int) \Illuminate\Support\Facades\DB::table('messify_chat_messages')
                            ->where('conv_id', $officeConvId)
                            ->where('status', 'active')
                            ->where('sender_id', '!=', $userId)
                            ->where('id', '>', (int) $lastRead)
                            ->count();
                    }
                }
            }

            $chatUnread = $dmUnread + $gcUnread + $officeGcUnread;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('chat.unread-count error: ' . $e->getMessage());
            $chatUnread = 0;
        }

        // 2. RMS Office & System notifications unread count
        $systemUnread = 0;
        try {
            $accDetailsTbl = \Illuminate\Support\Facades\Cache::remember('tbl_acc_details', 3600, fn () =>
                \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details'
            );
            $officeTbl = \Illuminate\Support\Facades\Cache::remember('tbl_office', 3600, fn () =>
                \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office'
            );

            $office = \Illuminate\Support\Facades\DB::table($accDetailsTbl)
                ->join($officeTbl, "{$accDetailsTbl}.office_id", '=', "{$officeTbl}.id")
                ->where("{$accDetailsTbl}.account_id", $userId)
                ->select("{$officeTbl}.office_code")
                ->first();

            if ($office) {
                $perms = $user->permissions;
                $allowedSubsystems = ['Profile Manager'];
                if ($perms) {
                    if ($perms->is_sadm) {
                        $allowedSubsystems[] = 'Document Tracking System';
                        $allowedSubsystems[] = 'Records Disposition Program';
                        $allowedSubsystems[] = 'Document Control System';
                        $allowedSubsystems[] = 'Admin Console';
                    } else {
                        if ($perms->can_access_dts) {
                            $allowedSubsystems[] = 'Document Tracking System';
                        }
                        if ($perms->can_access_rdp) {
                            $allowedSubsystems[] = 'Records Disposition Program';
                        }
                        if ($perms->can_access_dcs) {
                            $allowedSubsystems[] = 'Document Control System';
                        }
                    }
                }

                $allowedSubsystems = \App\Helpers\RegisterQueryHelper::scopeBellSubsystemsForRequest($allowedSubsystems);

                $systemUnread = \App\Helpers\RegisterQueryHelper::countVisibleUnreadNotifications(
                    (int) $userId,
                    (string) $office->office_code,
                    $allowedSubsystems,
                    excludeMuted: true
                );

                $rawSystemUnread = \App\Helpers\RegisterQueryHelper::countVisibleUnreadNotifications(
                    (int) $userId,
                    (string) $office->office_code,
                    $allowedSubsystems,
                    excludeMuted: false
                );

                $latestSystemNotif = null;
                if ($systemUnread > 0) {
                    $latestSystemNotif = \App\Helpers\RegisterQueryHelper::latestVisibleUnreadNotification(
                        (int) $userId,
                        (string) $office->office_code,
                        $allowedSubsystems,
                        excludeMuted: true
                    );
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('chat.unread-count error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
            $systemUnread = 0;
            $rawSystemUnread = 0;
            $latestSystemNotif = null;
        }

        $totalUnread = $chatUnread + $systemUnread;

        return response()->json([
            'unread' => $chatUnread,
            'chat_unread' => $chatUnread,
            'system_unread' => $systemUnread,
            'total_system_unread' => $rawSystemUnread ?? $systemUnread,
            'total_unread' => $totalUnread,
            'latest_system_notification' => $latestSystemNotif ?? null,
        ]);
    })->name('chat.unread-count');

    // User-submitted error / problem tickets (also used by the standalone diagnosed error page)
    Route::post('/api/error-tickets', function (\Illuminate\Http\Request $request) {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $data = $request->validate([
            'title' => 'required|string|min:3|max:240',
            'description' => 'required|string|min:10|max:5000',
            'reference' => 'nullable|string|max:32',
            'url' => 'nullable|string|max:2000',
        ]);

        $key = 'error_ticket_report:user_'.$user->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = \Illuminate\Support\Facades\RateLimiter::availableIn($key);

            return response()->json([
                'message' => "Too many reports. Try again in {$seconds} second(s).",
            ], 429);
        }

        try {
            $ticket = \App\Services\ErrorTicketRecorder::recordUser([
                'title' => $data['title'],
                'description' => $data['description'],
                'reference' => $data['reference'] ?? null,
                'url' => $data['url'] ?? $request->headers->get('referer') ?? $request->fullUrl(),
                'priority' => 'medium',
            ]);
            \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);

            return response()->json([
                'ok' => true,
                'ticket_number' => $ticket->ticket_number,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Could not submit the report.'], 500);
        }
    })->name('api.error-tickets.store');

    // Session Heartbeat & Tab Closure Beacon
    Route::post('/api/session/ping', function () {
        if ($user = Auth::user()) {
            $accDetailsTbl = \Illuminate\Support\Facades\Cache::remember('tbl_acc_details', 3600, fn () =>
                \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details'
            );
            \Illuminate\Support\Facades\DB::table($accDetailsTbl)
                ->where('account_id', $user->id)
                ->update([
                    'is_currently_online' => true,
                    'last_online_time' => now(),
                ]);
        }
        return response()->json(['status' => 'active']);
    });

    Route::post('/api/session/tab-closed', function (\Illuminate\Http\Request $request) {
        if ($user = Auth::user()) {
            $clientNavSeq = $request->input('nav_seq');
            $sessionId = (string) $request->session()->getId();
            $navSeqCacheKey = $sessionId !== '' ? ('rms_nav_seq_' . $sessionId) : null;
            $serverNavSeq = max(
                (int) $request->session()->get('rms_nav_seq', 0),
                $navSeqCacheKey !== null ? (int) \Illuminate\Support\Facades\Cache::get($navSeqCacheKey, 0) : 0
            );

            // If the client sent a navigation sequence that no longer matches the
            // session's latest rendered page, a reload or in-app navigation already
            // committed — ignore this stale pagehide beacon so the user stays signed in.
            if ($clientNavSeq !== null && $clientNavSeq !== '' && (int) $clientNavSeq !== $serverNavSeq) {
                return response()->json([
                    'status' => 'ignored',
                    'reason' => 'navigation_in_progress',
                ]);
            }

            if ($navSeqCacheKey !== null) {
                try {
                    \Illuminate\Support\Facades\Cache::forget($navSeqCacheKey);
                } catch (\Throwable) {}
            }

            $now = now();
            $accDetailsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
            $secLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
            $secStatusTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_status') ? 'sys_security_status' : 'security_status';

            $statusId = 3;
            try {
                if (\Illuminate\Support\Facades\DB::table($secStatusTbl)->where('status_id', 8)->exists()) {
                    $statusId = 8; // Session Timeout / Tab Closure
                }
            } catch (\Throwable) {}

            try {
                \Illuminate\Support\Facades\DB::table($secLogsTbl)->insert([
                    'status'      => $statusId,
                    'account'     => $user->id,
                    'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
                    'time'        => $now,
                ]);
            } catch (\Throwable) {}

            try {
                \Illuminate\Support\Facades\DB::table($accDetailsTbl)
                    ->where('account_id', $user->id)
                    ->update([
                        'is_currently_online' => false,
                        'last_online_time'    => $now,
                    ]);
            } catch (\Throwable) {}

            $sessionId = $request->session()->getId();
            try {
                if ($sessionId !== '' && \Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                    \Illuminate\Support\Facades\DB::table('sessions')->where('id', $sessionId)->delete();
                }
            } catch (\Throwable) {}

            try {
                $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                    ? public_path('chatify/core/WsPush.php')
                    : public_path('messify/core/WsPush.php');
                if (is_file($wsPushFile)) {
                    require_once $wsPushFile;
                    if (class_exists('WsPush')) {
                        \WsPush::forceDisconnect((int) $user->id, 'logged_out');
                    }
                }
            } catch (\Throwable) {}

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json([
                'status' => 'closed',
                'terminated' => true,
            ])->withoutCookie('rms_client_active');
        }

        return response()->json([
            'status' => 'closed',
            'terminated' => false,
        ]);
    })->name('api.session.tab-closed');

    // Current subsystem activation token — polled by the session guard so every
    // open tab soft-refreshes shortly after an activate/deactivate action.
    Route::get('/api/systems/refresh-token', function () {
        return response()->json([
            'token' => \App\Helpers\SubsystemHelper::refreshToken(),
        ]);
    })->name('systems.refresh-token');


    Volt::route('/portal', 'pages.portal.access-page')
        ->name('portal');

    // Embedded External Subsystems (iframe wrapper with RMS header, notifications & widgets)
    Volt::route('/subsystem/{slug}', 'pages.portal.external-subsystem')
        ->where('slug', '[a-z0-9\-]+')
        ->name('portal.subsystem');

    // Profile Manager
    Volt::route('/profile', 'pages.profile.index')->name('profile');
    Volt::route('/profile/settings', 'pages.profile.settings')->name('profile.settings');
    Volt::route('/profile/security-logs', 'pages.profile.security-logs')->name('profile.security-logs');
    Volt::route('/profile/notification-manager', 'pages.profile.notification-manager')->name('profile.notification-manager');
    Volt::route('/profile/patch-notes', 'pages.profile.patch-notes')->name('profile.patch-notes');

    // Inline PDF Page Manuals viewer
    Route::get('/manuals/pdf/{path}', function (string $path) {
        $fullPath = \App\Services\ManualService::resolveFullPath($path);
        if (! $fullPath || strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) !== 'pdf') {
            abort(404);
        }

        return response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . basename($fullPath) . '"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    })->where('path', '.*')->name('manuals.pdf');
    
    // Admin Console (requires is_sadm)
    Route::middleware(['can.access.admin'])->group(function () {
        Volt::route('/admin/console', 'pages.admin.console.index')->name('admin.console');
        Volt::route('/admin/tickets', 'pages.admin.tickets.index')->name('admin.tickets');
        Volt::route('/admin/manuals', 'pages.admin.manuals.index')->name('admin.manuals.index');
        Volt::route('/admin/nas', 'pages.admin.nas.index')->name('admin.nas.index');

        Volt::route('/admin/accounts/users', 'pages.admin.accounts.users')->name('admin.accounts.users');
        Volt::route('/admin/accounts/roles', 'pages.admin.accounts.roles')->name('admin.accounts.roles');
        Volt::route('/admin/accounts/offices', 'pages.admin.accounts.offices')->name('admin.accounts.offices');
        Volt::route('/admin/edit-requests', 'pages.admin.accounts.edit-requests')->name('admin.edit-requests');

        // Head Console (Office-scoped Lite Admin Console for Office Heads & Admin preview)
        Volt::route('/head/console', 'pages.head.console.index')->name('head.console');
        Volt::route('/head/requests', 'pages.head.requests.index')->name('head.requests');
        Volt::route('/head/tasks', 'pages.head.tasks.index')->name('head.tasks');
        Volt::route('/head/activity', 'pages.head.activity.index')->name('head.activity');
        Volt::route('/head/staff', 'pages.head.staff.index')->name('head.staff');

        Volt::route('/admin/activity/logins', 'pages.admin.activity.logins')->name('admin.activity.logins');
        Volt::route('/admin/activity/account-changes', 'pages.admin.activity.account-changes')->name('admin.activity.account-changes');
        Volt::route('/admin/activity/file-uploads', 'pages.admin.activity.file-uploads')->name('admin.activity.file-uploads');
        Volt::route('/admin/activity/notifications', 'pages.admin.activity.notifications')->name('admin.activity.notifications');
        Volt::route('/admin/activity/dts/transaction-logs', 'pages.admin.activity.dts.transaction-logs')->name('admin.activity.dts.transaction-logs');
        Volt::route('/admin/activity/dts/update-logs', 'pages.admin.activity.dts.update-logs')->name('admin.activity.dts.update-logs');
        Volt::route('/admin/activity/dts/flow-logs', 'pages.admin.activity.dts.flow-logs')->name('admin.activity.dts.flow-logs');
        Volt::route('/admin/activity/rdp/records-logs', 'pages.admin.activity.rdp.records-logs')->name('admin.activity.rdp.records-logs');
        Volt::route('/admin/activity/rdp/volume-conversion-logs', 'pages.admin.activity.rdp.volume-conversion-logs')->name('admin.activity.rdp.volume-conversion-logs');
        Volt::route('/admin/activity/rdp/update-logs', 'pages.admin.activity.rdp.update-logs')->name('admin.activity.rdp.update-logs');
        Volt::route('/admin/activity/rdp/record-series-logs', 'pages.admin.activity.rdp.record-series-logs')->name('admin.activity.rdp.record-series-logs');
        Volt::route('/admin/activity/dcs/activity-logs', 'pages.admin.activity.dcs.activity-logs')->name('admin.activity.dcs.activity-logs');
        Volt::route('/admin/activity/chat-audit', 'pages.admin.activity.chat-audit')->name('admin.activity.chat-audit');


        Volt::route('/admin/dts/action-options', 'pages.admin.dts.action-options')->name('admin.dts.action-options');
        Volt::route('/admin/dts/transaction-flows', 'pages.admin.dts.transaction-flows')->name('admin.dts.transaction-flows');

        Route::redirect('/admin/rdp', '/admin/activity/rdp/records-logs')->name('admin.rdp.index');
        Volt::route('/admin/rdp/conversions', 'pages.admin.rdp.conversions')->name('admin.rdp.conversions');
        Volt::route('/admin/rdp/record-series', 'pages.admin.rdp.record-series')->name('admin.rdp.record-series');
        Volt::route('/admin/rdp/brackets', 'pages.admin.rdp.brackets')->name('admin.rdp.brackets');
        Volt::route('/admin/rdp/remark-key-triggers', 'pages.admin.rdp.remark-key-triggers')->name('admin.rdp.remark-key-triggers');

        Route::redirect('/admin/dcs', '/admin/dcs/settings')->name('admin.dcs.index');
        Volt::route('/admin/dcs/settings', 'pages.dcs.settings.index')->name('admin.dcs.settings');
        Volt::route('/admin/dcs/signatories', 'pages.dcs.settings.index')->name('admin.dcs.signatories');
        Volt::route('/admin/dcs/form-templates', 'pages.admin.dcs.form-templates')->name('admin.dcs.form-templates');
        Volt::route('/admin/dcs/audit-history', 'pages.admin.dcs.audit-history')->name('admin.dcs.audit-history');
        Volt::route('/admin/dcs/compliance-health', 'pages.admin.dcs.compliance-health')->name('admin.dcs.compliance-health');
        Route::get('/admin/dcs/form-templates/live-preview', function () {
            $perms = auth()->user()?->permissions;
            if (! $perms || (! $perms->is_sadm && ! ($perms->can_access_dcs_admin ?? false))) {
                abort(403);
            }
            $html = session('dcs_print_tpl_live_preview_html');
            if (! is_string($html) || trim($html) === '') {
                return response(
                    '<!DOCTYPE html><html><body style="font-family:Arial;padding:24px;color:#64748b">No preview yet. Open the Preview tab again.</body></html>',
                    200,
                    ['Content-Type' => 'text/html; charset=UTF-8']
                );
            }

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ]);
        })->name('admin.dcs.form-templates.live-preview');

        Route::get('/admin/dcs/form-templates/{key}/preview', function (string $key) {
            $perms = auth()->user()?->permissions;
            if (! $perms || (! $perms->is_sadm && ! ($perms->can_access_dcs_admin ?? false))) {
                abort(403);
            }
            $tpl = \App\Helpers\DcsPrintTemplateHelper::get($key);
            // Blank preview only — distribute grid / ruled lines still render empty cells.
            $sample = [
                'request_no' => '',
                'drf_date' => '',
                'originator' => '',
                'doc_title' => '',
                'doc_type' => '',
                'description' => '',
                'distribute_to' => '',
                'prepared_by_name' => '',
                'reviewed_by_name' => '',
                'approved_by_name' => '',
                'dcn_no' => '',
                'document_no' => '',
                'document_title' => '',
                'change_from' => '',
                'change_to' => '',
                'justification' => '',
                'department' => '',
                'reviewed_by' => '',
                'approved_by' => '',
            ];

            return response()->view('pages.dcs.reports.print-layout-renderer', [
                'tpl' => $tpl,
                'values' => $sample,
                'preview' => true,
                'hideToolbar' => true,
                'embed' => true,
            ]);
        })->where('key', '^(?!live-preview$).+')->name('admin.dcs.form-templates.preview');

        Volt::route('/admin/subsystems/manage', 'pages.admin.subsystems.manage')->name('admin.subsystems.manage');
        Route::get('/admin/subsystems/add', fn (\Illuminate\Http\Request $request) => redirect()->route('admin.subsystems.manage', array_filter([
            'edit' => $request->query('edit'),
        ])))->name('admin.subsystems.add');
        Route::get('/admin/subsystems/activate', fn () => redirect()->route('admin.subsystems.manage', ['tab' => 'active']))->name('admin.subsystems.activate');
        Route::get('/admin/subsystems/deactivate', fn () => redirect()->route('admin.subsystems.manage', ['tab' => 'deactivated']))->name('admin.subsystems.deactivate');
        Volt::route('/admin/subsystems/changes-logs', 'pages.admin.subsystems.changes-logs')->name('admin.subsystems.changes-logs');
        Volt::route('/admin/subsystems/patch-notes', 'pages.admin.subsystems.patch-notes')->name('admin.subsystems.patch-notes');
        Volt::route('/admin/subsystems/manuals', 'pages.admin.manuals.index')->name('admin.subsystems.manuals');
        Volt::route('/admin/settings', 'pages.admin.settings.index')->name('admin.settings.index');
        Volt::route('/admin/backup', 'pages.admin.backup.index')->name('admin.backup.index');
        Route::get('/admin/backup/download/{filename}', function ($filename) {
            abort_unless(auth()->user()?->permissions?->is_sadm, 403, 'Only Super Administrators may download database backups.');

            $filename = basename($filename);
            $safeFilename = preg_replace('/["\r\n\\\\]/', '_', $filename);
            $localPath = "backups/{$filename}";
            $googlePath = "backup/{$filename}";
            $contentType = str_ends_with(strtolower($filename), '.zip')
                ? 'application/zip'
                : 'application/json';

            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($localPath)) {
                return \Illuminate\Support\Facades\Storage::disk('local')->download($localPath, $safeFilename, [
                    'Content-Type' => $contentType,
                ]);
            }

            try {
                if (config('filesystems.disks.s3.bucket') && \Illuminate\Support\Facades\Storage::disk('s3')->exists($localPath)) {
                    $stream = \Illuminate\Support\Facades\Storage::disk('s3')->readStream($localPath);
                    return response()->stream(function () use ($stream) {
                        fpassthru($stream);
                        if (is_resource($stream)) {
                            fclose($stream);
                        }
                    }, 200, [
                        'Content-Type' => $contentType,
                        'Content-Disposition' => 'attachment; filename="' . $safeFilename . '"',
                    ]);
                }
            } catch (\Throwable) {}

            if (\Illuminate\Support\Facades\Storage::disk('google')->exists($googlePath)) {
                $stream = \Illuminate\Support\Facades\Storage::disk('google')->readStream($googlePath);
                return response()->stream(function () use ($stream) {
                    fpassthru($stream);
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }, 200, [
                    'Content-Type' => $contentType,
                    'Content-Disposition' => 'attachment; filename="' . $safeFilename . '"',
                ]);
            }

            abort(404, "Requested backup file [{$filename}] could not be found.");
        })->name('admin.backup.download');
        Volt::route('/admin/recycle-bin', 'pages.admin.recycle-bin')->name('admin.recycle-bin');

        // Server Settings (/admin/server-settings/*)
        Volt::route('/admin/server-settings/current-server', 'pages.admin.server-settings.current-server')->name('admin.server-settings.current');
        // Draft: Multi-Server temporarily removed from active routing
        // Volt::route('/admin/server-settings/multi-server', 'pages.admin.server-settings.multi-server')->name('admin.server-settings.multi-server');
        Volt::route('/admin/server-settings/server-diagnostic', 'pages.admin.server-settings.site-diagnostic')->name('admin.server-settings.diagnostic');
        Volt::route('/admin/server-settings/terminal', 'pages.admin.server-settings.terminal')->name('admin.server-settings.terminal');

        // Backward compatibility redirects
        Route::redirect('/server-settings/current-server', '/admin/server-settings/current-server');
        Route::redirect('/server-settings/adds-on-servers', '/admin/server-settings/current-server');
        Route::redirect('/server-settings/multi-server', '/admin/server-settings/current-server');
        Route::redirect('/admin/server-settings/site-diagnostic', '/admin/server-settings/server-diagnostic');
        Route::redirect('/server-settings/server-diagnostic', '/admin/server-settings/server-diagnostic');
        Route::redirect('/server-settings/terminal', '/admin/server-settings/terminal');
        Route::redirect('/admin/server-settings/adds-on-servers', '/admin/server-settings/current-server')->name('admin.server-settings.addons');
    });

    // RDP — Records Disposition Program (requires can_access_rdp or is_sadm)
    Route::middleware(['can.access.rdp'])->group(function () {
        Volt::route('/rdp', 'pages.rdp.index')->name('rdp');
        Volt::route('/rdp/manage-files', 'pages.rdp.manage-files')->name('rdp.manage-files');

        Volt::route('/rdp/received-documents', 'pages.rdp.received-documents.dts')->name('rdp.received-documents.index');
        Volt::route('/rdp/received-documents/dts', 'pages.rdp.received-documents.dts')->name('rdp.received-documents.dts');
        Volt::route('/rdp/received-documents/dcs', 'pages.rdp.received-documents.dcs')->name('rdp.received-documents.dcs');
        Volt::route('/rdp/received-documents/record-requests', 'pages.rdp.received-documents.record-requests')->name('rdp.received-documents.record-requests');

        Volt::route('/rdp/add-records/inventory-and-appraisal', 'pages.rdp.add-records.inventory-and-appraisal')->name('rdp.add-records.inventory-and-appraisal');
        Volt::route('/rdp/add-records/records-and-disposition-schedule', 'pages.rdp.add-records.records-and-disposition-schedule')->name('rdp.add-records.records-and-disposition-schedule');

        Volt::route('/rdp/reports/nap-form-1', 'pages.rdp.reports.nap-form-1')->name('rdp.reports.nap-form-1');
        Volt::route('/rdp/reports/nap-form-2', 'pages.rdp.reports.nap-form-2')->name('rdp.reports.nap-form-2');
        Volt::route('/rdp/reports/nap-form-3', 'pages.rdp.reports.nap-form-3')->name('rdp.reports.nap-form-3');
        Volt::route('/rdp/reports/master-lifecycle', 'pages.rdp.reports.master-lifecycle')->name('rdp.reports.master-lifecycle');

        Volt::route('/rdp/references/{type}', 'pages.rdp.references.show')->name('rdp.references.show');

        Route::get('/rdp/view-document', function (\Illuminate\Http\Request $request) {
            $path = $request->query('path');
            $docId = $request->query('id');

            if (!$path && $docId) {
                $docTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_document_data') ? 'sys_document_data' : 'document_data';
                $path = \Illuminate\Support\Facades\DB::table($docTbl)->where('document_id', $docId)->value('document_path');
            }

            if (!$path || !is_string($path)) {
                abort(404, 'File path not specified.');
            }

            $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');
            abort_if(
                str_contains($normalizedPath, '..')
                || str_contains($normalizedPath, "\0")
                || preg_match('#^(backups?|livewire-tmp|private|framework|logs|google-drive|\.)#i', $normalizedPath),
                403,
                'Access to this file path is prohibited.'
            );

            abort_if(
                \App\Services\DocumentStorageService::isDcsStoragePath($normalizedPath),
                403,
                'Document Control System files can only be opened in DCS.'
            );

            $content = \App\Services\DocumentStorageService::getFileContent($normalizedPath);

            if (!$content) {
                $uploadPath = str_starts_with($normalizedPath, 'uploads/') ? $normalizedPath : 'uploads/' . $normalizedPath;
                if (\Illuminate\Support\Facades\Storage::disk('local')->exists($uploadPath)) {
                    $content = \Illuminate\Support\Facades\Storage::disk('local')->get($uploadPath);
                } elseif (\Illuminate\Support\Facades\Storage::disk('public')->exists($normalizedPath)) {
                    $content = \Illuminate\Support\Facades\Storage::disk('public')->get($normalizedPath);
                }
            }

            if (!$content) {
                abort(404, 'Document file not found.');
            }

            $filename = preg_replace('/["\r\n\\\\]/', '_', basename($normalizedPath));
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            $mimeType = match ($ext) {
                'pdf' => 'application/pdf',
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml',
                'txt', 'log', 'sql', 'md' => 'text/plain; charset=utf-8',
                'csv' => 'text/csv; charset=utf-8',
                'json' => 'application/json',
                'html', 'htm' => 'text/html; charset=utf-8',
                default => 'application/octet-stream',
            };

            $disposition = $request->boolean('download') ? 'attachment' : 'inline';

            $response = response($content, 200)
                ->header('Content-Type', $mimeType)
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('X-Frame-Options', 'SAMEORIGIN')
                ->header('Content-Disposition', $disposition . '; filename="' . $filename . '"');

            if ($ext === 'pdf') {
                $response->header('Content-Security-Policy', "default-src 'self' blob: data:; script-src 'none'; object-src 'self';");
            } elseif (in_array($ext, ['html', 'htm'])) {
                $response->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; sandbox");
            } else {
                $response->header('Content-Security-Policy', "default-src 'self'; script-src 'none';");
            }

            return $response;
        })->name('rdp.view-document');

        // Pending Subsystem
        Volt::route('/rdp/pending/list', 'pages.rdp.pending.list')->name('rdp.pending.list');
        Volt::route('/rdp/pending/for-approval', 'pages.rdp.pending.for-approval')->name('rdp.pending.for-approval');

        // Draft Subsystem
        Volt::route('/rdp/draft/inventory-and-appraisal', 'pages.rdp.draft.inventory-and-appraisal')->name('rdp.draft.inventory-and-appraisal');
        Volt::route('/rdp/draft/records-and-disposition-schedule', 'pages.rdp.draft.records-and-disposition-schedule')->name('rdp.draft.records-and-disposition-schedule');
    });

    // RDP API Endpoints (requires RDP, DTS, DCS, or Super Admin clearance)
    Route::middleware(['auth'])->prefix('rdp/api')->group(function () {
        $ensureRdpApiAccess = function () {
            $perms = auth()->user()?->permissions;
            $allowed = $perms && (
                $perms->is_sadm
                || $perms->can_access_rdp
                || $perms->can_access_dts
                || $perms->can_access_dcs
            );
            abort_unless($allowed, 403, 'Insufficient subsystem clearance for RDP API.');
        };

        // Send / Intake Document to RDP
        Route::post('/intake', function (\Illuminate\Http\Request $request) {
            return \App\Services\RdpIntakeService::handleIntakeRequest($request);
        })->name('rdp.api.intake');

        // Check Document Status in RDP
        Route::get('/status/{code}', function (\Illuminate\Http\Request $request, string $code) use ($ensureRdpApiAccess) {
            $ensureRdpApiAccess();
            $statusQuery = \Illuminate\Support\Facades\DB::table('rdp_received_documents')
                ->where('document_code', $code);
            if ($request->filled('source_subsystem')) {
                $statusQuery->where('source_subsystem', $request->query('source_subsystem'));
            }
            if ($request->filled('target_office')) {
                $statusQuery->whereRaw('LOWER(target_office) = ?', [strtolower((string) $request->query('target_office'))]);
            }
            $doc = $statusQuery->orderByDesc('id')->first();

            if (!$doc) {
                return response()->json([
                    'found'   => false,
                    'message' => "Document '{$code}' not found in RDP intake.",
                ], 404);
            }

            return response()->json([
                'found'               => true,
                'id'                  => $doc->id,
                'source_subsystem'    => $doc->source_subsystem,
                'document_code'       => $doc->document_code,
                'document_title'      => $doc->document_title,
                'target_office'       => $doc->target_office,
                'status'              => $doc->status,
                'appraised_record_id' => $doc->appraised_record_id,
                'date_received'       => $doc->date_received,
                'created_at'          => $doc->created_at,
            ]);
        })->name('rdp.api.status');

        // List / Query Received Documents
        Route::get('/documents', function (\Illuminate\Http\Request $request) use ($ensureRdpApiAccess) {
            $ensureRdpApiAccess();
            $query = \Illuminate\Support\Facades\DB::table('rdp_received_documents');

            if ($request->filled('source')) {
                $query->where('source_subsystem', strtoupper($request->query('source')));
            }

            if ($request->filled('status')) {
                $query->where('status', $request->query('status'));
            }

            if ($request->filled('search')) {
                $s = '%' . trim($request->query('search')) . '%';
                $query->where(function($q) use ($s) {
                    $q->where('document_code', 'ilike', $s)
                      ->orWhere('document_title', 'ilike', $s)
                      ->orWhere('origin_office', 'ilike', $s);
                });
            }

            $docs = $query->orderBy('created_at', 'desc')->paginate((int)($request->query('per_page', 20)));

            return response()->json($docs);
        })->name('rdp.api.documents');
    });

    // Alias for legacy /rdp/intake/send route
    Route::post('/rdp/intake/send', function (\Illuminate\Http\Request $request) {
        return \App\Services\RdpIntakeService::handleIntakeRequest($request);
    })->middleware(['auth'])->name('rdp.intake.send');

    // DTS — Document Tracking System (requires can_access_dts or is_sadm)
    Route::middleware(['can.access.dts'])->group(function () {
        // Transactions Section Pages
        Volt::route('/dts', 'pages.dts.index')->name('dts');
        Volt::route('/dts/incoming', 'pages.dts.index')->name('dts.incoming');
        Volt::route('/dts/my-transactions', 'pages.dts.index')->name('dts.my-transactions');
        Volt::route('/dts/received', 'pages.dts.index')->name('dts.received');
        Volt::route('/dts/forwarded', 'pages.dts.index')->name('dts.forwarded');

        // Scanner Page
        Volt::route('/dts/scanner', 'pages.dts.scanner')->name('dts.scanner');
        Volt::route('/dts/receive', 'pages.dts.receive')->name('dts.receive');

        // Fast JSON endpoint for Revert / Delete / Return-for-Cancellation / Cancel (avoids full Livewire page re-render)
        Route::post('/dts/api/cancel-action', function (\Illuminate\Http\Request $request) {
            $mode = (string) $request->input('mode', 'cancel');
            $transactionId = trim((string) $request->input('transaction_id', ''));
            $reason = (string) $request->input('reason', '');

            if ($transactionId === '') {
                return response()->json(['ok' => false, 'message' => 'Missing transaction ID.'], 422);
            }

            try {
                if ($mode === 'revert') {
                    $res = \App\Services\DtsCancellationService::revertForwardedTransaction(
                        $transactionId,
                        auth()->id(),
                        $reason
                    );
                    $message = "Transaction {$res['control_number']} has been reverted back to Received Transactions.";
                } elseif ($mode === 'delete') {
                    $res = \App\Services\DtsCancellationService::deleteTransaction(
                        $transactionId,
                        auth()->id(),
                        $reason
                    );
                    $message = "Transaction {$res['control_number']} has been deleted.";
                } elseif ($mode === 'return_for_cancel') {
                    $res = \App\Services\DtsCancellationService::returnToOriginForCancellation(
                        $transactionId,
                        $reason,
                        auth()->id()
                    );
                    $message = "Transaction {$res['control_number']} has been returned to {$res['returned_to']} for cancellation.";
                } else {
                    $res = \App\Services\DtsCancellationService::cancelTransaction(
                        $transactionId,
                        $reason,
                        auth()->id()
                    );
                    $message = "Transaction {$res['control_number']} has been permanently cancelled.";
                }

                return response()->json([
                    'ok' => true,
                    'mode' => $mode,
                    'transaction_id' => $res['transaction_id'] ?? $transactionId,
                    'control_number' => $res['control_number'] ?? '',
                    'message' => $message,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
        })->name('dts.api.cancel-action');

        // Legacy sub-filter redirects
        Route::get('/dts/internal', fn () => redirect()->route('dts.incoming'))->name('dts.internal');
        Route::get('/dts/external', fn () => redirect()->route('dts.incoming'))->name('dts.external');
        Route::get('/dts/applications', fn () => redirect()->route('dts.incoming'))->name('dts.applications');
        Route::get('/dts/issuances', fn () => redirect()->route('dts.incoming'))->name('dts.issuances');

        // Create Section Pages
        Volt::route('/dts/create/internal', 'pages.dts.create.internal')->name('dts.create.internal');
        Volt::route('/dts/create/external', 'pages.dts.create.external')->name('dts.create.external');
        Volt::route('/dts/create/application-letters', 'pages.dts.create.application-letters')->name('dts.create.application-letters');
        Volt::route('/dts/create/issuances', 'pages.dts.create.issuances')->name('dts.create.issuances');

        // List of Transactions Section Pages (Completed Created Transactions)
        Volt::route('/dts/list/internal', 'pages.dts.list.internal')->name('dts.list.internal');
        Volt::route('/dts/list/external', 'pages.dts.list.external')->name('dts.list.external');
        Volt::route('/dts/list/application-letters', 'pages.dts.list.application-letters')->name('dts.list.application-letters');
        Volt::route('/dts/list/issuances', 'pages.dts.list.issuances')->name('dts.list.issuances');

        // Transaction History Section Pages (Passed Through Transactions from Other Offices)
        Volt::route('/dts/history/internal', 'pages.dts.history.internal')->name('dts.history.internal');
        Volt::route('/dts/history/external', 'pages.dts.history.external')->name('dts.history.external');
        Volt::route('/dts/history/application-letters', 'pages.dts.history.application-letters')->name('dts.history.application-letters');
        Volt::route('/dts/history/issuances', 'pages.dts.history.issuances')->name('dts.history.issuances');

        // DTS Document Logbook (CSPC-LB-REC-02) — Per-Category Pages (Clearance-Gated)
        Route::get('/dts/logbook', function () {
            if (! \App\Services\DtsLogbookService::canUserAccessLogbook()) {
                abort(403, 'You do not have clearance to access the DTS Document Logbook.');
            }
            return redirect()->route('dts.logbook.internal');
        })->name('dts.logbook');
        Volt::route('/dts/logbook/internal', 'pages.dts.logbook')->name('dts.logbook.internal');
        Volt::route('/dts/logbook/external', 'pages.dts.logbook')->name('dts.logbook.external');
        Volt::route('/dts/logbook/application-letters', 'pages.dts.logbook')->name('dts.logbook.application-letters');
        Volt::route('/dts/logbook/issuances', 'pages.dts.logbook')->name('dts.logbook.issuances');

        Route::get('/dts/logbook/export', function (\Illuminate\Http\Request $request) {
            if (! \App\Services\DtsLogbookService::canUserAccessLogbook()) {
                abort(403, 'You do not have clearance to export the DTS Document Logbook.');
            }
            $year = (int) $request->query('year', now()->year);
            $requestedOffice = trim((string) $request->query('office', 'ALL'));
            $category = trim((string) $request->query('category', 'internal'));

            $user = auth()->user();
            $perms = $user?->permissions;
            $userOffice = trim((string) ($user?->details?->office?->office_code ?? ''));
            $canSwitch = ($perms?->is_sadm ?? false)
                || ($perms?->can_dts_logbook_view_all_offices ?? false);

            $onlyOffice = $canSwitch
                ? (strtoupper($requestedOffice) === 'ALL' ? null : $requestedOffice)
                : ($userOffice !== '' ? $userOffice : null);

            $catMeta = \App\Services\DtsLogbookService::resolveCategory($category);
            $catPart = $catMeta ? ('_' . strtoupper(str_replace('-', '_', $catMeta['key']))) : '';

            $built = \App\Services\DtsLogbookService::buildYearlyWorkbook($year, $onlyOffice, $category);
            $downloadName = \App\Services\DtsLogbookService::FORM_CODE
                . "{$catPart}_Logbook_{$year}"
                . ($onlyOffice ? ('_' . strtoupper($onlyOffice)) : '_ALL_OFFICES')
                . '.xlsx';

            return response()->download($built['path'], $downloadName)->deleteFileAfterSend(true);
        })->name('dts.logbook.export');

        // DTS List of Transactions Printable Export Route
        Route::get('/dts/list/print', function (\Illuminate\Http\Request $request) {
            if (!\App\Helpers\DtsExportHelper::isExportEnabled()) {
                abort(403, 'Transaction export is currently disabled by administrator in System Settings.');
            }

            $category = $request->query('category', 'internal');
            $selectedIds = array_filter(explode(',', $request->query('ids', '')));
            $selectedColsParam = $request->query('cols', '');

            $rawSelectedCols = !empty($selectedColsParam) ? explode(',', $selectedColsParam) : [];
            $availableColumns = \App\Helpers\DtsExportHelper::resolveAllColumns($category, $rawSelectedCols);
            $selectedColumns = !empty($rawSelectedCols)
                ? array_values(array_intersect($rawSelectedCols, array_keys($availableColumns)))
                : array_keys(array_filter($availableColumns, fn($c) => $c['default']));

            $filters = [
                'sort_order'   => $request->query('sort_order', 'desc'),
                'status_order' => $request->query('status_order', 'ongoing_first'),
                'office'       => $request->query('office', 'all'),
            ];

            $rows = \App\Helpers\DtsExportHelper::fetchExportRecords($category, $filters, $selectedIds);

            $userOfficeName = auth()->user()?->details?->office?->office_name ?? 'Records and Freedom of Information Office';
            $filteredOfficeCode = $request->query('office', 'all');
            if ($filteredOfficeCode && $filteredOfficeCode !== 'all') {
                $filteredOfficeName = \Illuminate\Support\Facades\DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
                    ->where('office_code', $filteredOfficeCode)
                    ->value('office_name');
                if ($filteredOfficeName) {
                    $userOfficeName = $filteredOfficeName;
                }
            }

            $meta = [
                'title'            => \App\Helpers\DtsExportHelper::getCategoryTitle($category),
                'office_name'      => $userOfficeName,
                'scope_label'      => 'Selected Records (' . count($rows) . ')',
                'date_range_label' => '',
                'status_label'     => 'all',
                'priority_label'   => 'all',
                'prepared_by'      => $request->query('prepared_by', ''),
                'noted_by'         => $request->query('noted_by', ''),
            ];

            return view('pages.dts.list.export-print', compact('selectedColumns', 'availableColumns', 'rows', 'meta'));
        })->name('dts.list.print');

        Route::get('/dts/view-document', function (\Illuminate\Http\Request $request) {
            $path = $request->query('path');
            if (!$path || !is_string($path)) {
                abort(404);
            }

            $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');
            abort_if(
                str_contains($normalizedPath, '..')
                || str_contains($normalizedPath, "\0")
                || preg_match('#^(backups?|livewire-tmp|private|framework|logs|google-drive|\.)#i', $normalizedPath),
                403,
                'Access to this file path is prohibited.'
            );

            abort_if(
                \App\Services\DocumentStorageService::isDcsStoragePath($normalizedPath),
                403,
                'Document Control System files can only be opened in DCS.'
            );

            $content = \App\Services\DocumentStorageService::getFileContent($normalizedPath);
            if (!$content) {
                abort(404, 'Document file not found.');
            }

            abort_unless(
                is_string($content) && (str_starts_with($content, '%PDF-') || str_contains(substr($content, 0, 1024), '%PDF-')),
                415,
                'Only a valid PDF document can be opened.'
            );

            $filename = preg_replace('/["\r\n\\\\]/', '_', basename($normalizedPath));
            return response($content, 200)
                ->header('Content-Type', 'application/pdf')
                ->header('X-Content-Type-Options', 'nosniff')
                ->header('X-Frame-Options', 'SAMEORIGIN')
                ->header('Content-Security-Policy', "default-src 'self' blob: data:; script-src 'none'; object-src 'self';")
                ->header('Content-Disposition', 'inline; filename="' . $filename . '"');
        })->name('dts.view-document');
    });

    // =====================================================================
    // DCS ROUTE GROUP — Document Control System
    // Middleware aliases (bootstrap/app.php):
    //   can.access.dcs      → CanAccessDcs (desktop + can_access_dcs / Super Admin)
    //   dcs.intake.allowlist → EnforceDcsIntakeAllowlist (limited office users)
    //   dcs.full            → RequireFullDcs (block office users from Admin DCS)
    //   dcs.module:{key}    → RequireDcsModule (register, review, reports, …)
    // Pages: resources/views/pages/dcs/* (Livewire Volt)
    // DEBUG: portal bounce → CanAccessDcs; office 403 on new API → allowlist;
    //        module 403 → role flag + dcs.module param; logic → app/Helpers/*DCS*.
    // =====================================================================
    Route::middleware(['can.access.dcs', 'dcs.intake.allowlist'])->group(function () {
        Volt::route('/dcs', 'pages.dcs.index')->name('dcs');

        Route::prefix('dcs')->name('dcs.')->group(function () {
            Volt::route('/dashboard', 'pages.dcs.index')->name('dashboard');

            Route::get('/view-document/{downloadAs?}', function (\Illuminate\Http\Request $request, ?string $downloadAs = null) {
                // Relative signed URLs validate with absolute:false; absolute APP_URL
                // links use whileIgnoring(['v']). Accept either so local + deployed View both work.
                $signatureOk = $request->hasValidSignatureWhileIgnoring(['v'])
                    || $request->hasValidSignature(absolute: false);
                abort_unless(
                    $signatureOk,
                    403,
                    'This document link is invalid or has expired.'
                );

                $path = $request->query('path');
                if (! is_string($path) || trim($path) === '') {
                    abort(404);
                }

                $path = \App\Services\DocumentStorageService::normalizeDcsScanPath($path);
                abort_unless($path, 404);

                RegisterQueryHelper::assertCanAccessScanPath($path);
                $filename = \App\Services\DocumentStorageService::dcsDownloadFilename($downloadAs, $path);
                $disposition = \App\Services\DocumentStorageService::dcsInlineDisposition($filename);

                if (\App\Services\DocumentStorageService::isLegacyPublicScanPath($path)) {
                    abort_unless(\Illuminate\Support\Facades\Storage::disk('public')->exists($path), 404);
                    $legacyContent = \Illuminate\Support\Facades\Storage::disk('public')->get($path);
                    abort_unless(is_string($legacyContent) && str_starts_with($legacyContent, '%PDF-'), 415, 'Only a PDF document can be opened.');

                    return response($legacyContent, 200)
                        ->header('Content-Type', 'application/pdf')
                        ->header('X-Content-Type-Options', 'nosniff')
                        ->header('X-Frame-Options', 'SAMEORIGIN')
                        ->header('Content-Security-Policy', "default-src 'self' blob: data:; script-src 'none'; object-src 'self';")
                        ->header('Content-Disposition', $disposition);
                }

                $content = \App\Services\DocumentStorageService::getDcsScanContent($path);
                abort_unless($content, 404, 'Document file not found.');
                abort_unless(str_starts_with($content, '%PDF-'), 415, 'Only a PDF document can be opened.');

                return response($content, 200)
                    ->header('Content-Type', 'application/pdf')
                    ->header('X-Content-Type-Options', 'nosniff')
                    ->header('X-Frame-Options', 'SAMEORIGIN')
                    ->header('Content-Security-Policy', "default-src 'self' blob: data:; script-src 'none'; object-src 'self';")
                    ->header('Content-Disposition', $disposition);
            })->where('downloadAs', '[^/]+')->name('view-document');

            Route::get('/api/signed-scan-url', function (\Illuminate\Http\Request $request) {
                $path = $request->query('path');
                if (! is_string($path) || trim($path) === '') {
                    abort(404);
                }

                RegisterQueryHelper::assertCanAccessScanPath($path);

                $url = \App\Services\DocumentStorageService::dcsScanUrl($path);
                abort_unless($url, 404, 'Document file not found.');

                if ($request->boolean('redirect')) {
                    return redirect()->to($url);
                }

                return response()->json(['url' => $url]);
            })->name('api.signed-scan-url');

            // Office intake (Admin DCS users + Client/Office Intake roles)
            Volt::route('/office/incoming', 'pages.dcs.office.incoming')->name('office.incoming');
            Volt::route('/office/documents', 'pages.dcs.office.documents')->name('office.documents');
            Volt::route('/office/courses', 'pages.dcs.office.courses')->name('office.courses');
            Volt::route('/office/monitoring/syllabi-tos', 'pages.dcs.office.syllabi-monitoring')->name('office.monitoring.syllabi-tos');
            // Office Intake has no Random Check page — old links go to Office home.
            Route::redirect('/office/random-checks', '/dcs', 301);
            Route::get('/office/random-checks/{id}', fn () => redirect()->route('dcs', absolute: false))
                ->whereNumber('id');

            // Legacy Request URLs → under Document Registration
            Route::redirect('/requests', '/dcs/register/requests', 301);
            Route::get('/requests/{type}/{id}', function (string $type, $id) {
                return redirect()->route('dcs.requests.show', ['type' => $type, 'id' => $id], 301);
            })->whereIn('type', ['drf', 'dcn']);

            Volt::route('/office/drf', 'pages.dcs.office.drf-index')->name('office.drf.index');
            Volt::route('/office/drf/create', 'pages.dcs.office.drf-create')->name('office.drf.create');
            Route::post('/office/drf', fn (Request $request) => OfficeIntakeHelper::storeDrf($request))->name('office.drf.store');
            Route::get('/office/drf/preview', fn () => redirect()->route('dcs.office.drf.index'));
            Route::match(['post', 'put', 'patch'], '/office/drf/preview', fn (Request $request) => OfficeIntakeHelper::previewDrf($request))
                ->name('office.drf.preview');
            Volt::route('/office/drf/{id}/edit', 'pages.dcs.office.drf-edit')->whereNumber('id')->name('office.drf.edit');
            Volt::route('/office/drf/{id}', 'pages.dcs.office.drf-show')->whereNumber('id')->name('office.drf.show');
            Route::get('/office/drf/{id}/print', function (int $id) {
                OfficeIntakeHelper::assertCanAccessIntake();
                $drf = OfficeIntakeHelper::findOfficeDrf($id);
                abort_unless($drf, 404);
                OfficeIntakeHelper::assertOwnsDrf($drf);
                $viewerMode = request()->boolean('view');
                OfficeIntakeHelper::assertOfficeIntakePrintAllowed($drf, $viewerMode);
                $tpl = \App\Helpers\DcsPrintTemplateHelper::get('office_drf');
                $identity = \App\Helpers\DcsPrintTemplateHelper::identityVars($tpl);
                $logoSrc = $identity['logoSrc'] !== ''
                    ? $identity['logoSrc']
                    : (file_exists(public_path('images/logo.png'))
                        ? ('data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/logo.png'))))
                        : '');
                $sourceOffices = OfficeIntakeHelper::drfSourceOffices($id);
                $allowPrint = OfficeIntakeHelper::officeMayPrintIntake($drf);
                $printLockMessage = 'Print unlocks after RFIU confirms this form and notifies you to print and sign.';
                $blocks = \App\Helpers\DcsPrintTemplateHelper::layoutBlocks($tpl);
                $distributeOffices = OfficeIntakeHelper::drfDistributeOffices($drf);
                $batchItems = OfficeIntakeHelper::drfBatchItems($id, $drf);

                $renderSingle = function (object $targetDrf, bool $embedFlag, bool $previewFlag, bool $halfFlag) use (
                    $blocks, $tpl, $identity, $logoSrc, $sourceOffices, $distributeOffices,
                    $viewerMode, $allowPrint, $printLockMessage
                ) {
                    if ($blocks === []) {
                        $printFormCode = $identity['letterNumber'] !== '' ? $identity['letterNumber'] : 'CSPC-F-DCC-06';
                        $printFormTitle = $identity['formTitle'] !== '' ? $identity['formTitle'] : 'Document Request Form';
                        $printRepublic = $identity['republic'];
                        $printInstitution = $identity['institutionName'];
                        $printAddress = $identity['institutionAddress'];
                        $printFooterLeft = $identity['footerLeft'] !== '' ? $identity['footerLeft'] : 'Effectivity Date:';
                        $printFooterCenter = $identity['footerCenter'] !== '' ? $identity['footerCenter'] : 'Rev.';
                        $printFooterEffectivity = $identity['footerEffectivity'] !== '' ? $identity['footerEffectivity'] : 'January 2018';
                        $printFooterRev = $identity['footerRev'] !== '' ? $identity['footerRev'] : '0';

                        return view('pages.dcs.office.drf-print', [
                            'drf' => $targetDrf,
                            'logoSrc' => $logoSrc,
                            'sourceOffices' => $sourceOffices,
                            'viewerMode' => $viewerMode,
                            'allowPrint' => $allowPrint,
                            'printLockMessage' => $printLockMessage,
                            'hideToolbar' => $viewerMode || $embedFlag,
                            'embed' => $embedFlag,
                            'halfSheet' => $halfFlag,
                            'printFormCode' => $printFormCode,
                            'printFormTitle' => $printFormTitle,
                            'printRepublic' => $printRepublic,
                            'printInstitution' => $printInstitution,
                            'printAddress' => $printAddress,
                            'printFooterLeft' => $printFooterLeft,
                            'printFooterCenter' => $printFooterCenter,
                            'printFooterEffectivity' => $printFooterEffectivity,
                            'printFooterRev' => $printFooterRev,
                        ])->render();
                    }

                    $targetDrfId = (int) ($targetDrf->id ?? 0);
                    $singleMarkPrintedUrl = ($targetDrfId > 0 && ! $viewerMode && ! $embedFlag)
                        ? route('dcs.api.office-intake.printed', ['type' => 'drf', 'id' => $targetDrfId], false)
                        : '';

                    return view('pages.dcs.reports.print-layout-renderer', [
                        'tpl' => $tpl,
                        'values' => \App\Helpers\DcsPrintTemplateHelper::drfLayoutValues($targetDrf, $distributeOffices, $sourceOffices),
                        'distributeOffices' => $distributeOffices,
                        'logoSrcOverride' => $logoSrc,
                        'preview' => $previewFlag,
                        'halfSheet' => $halfFlag,
                        'hideToolbar' => $viewerMode || $embedFlag,
                        'embed' => $embedFlag,
                        'viewerMode' => $viewerMode,
                        'allowPrint' => $allowPrint,
                        'printLockMessage' => $printLockMessage,
                        'markPrintedUrl' => $singleMarkPrintedUrl,
                    ])->render();
                };

                if (count($batchItems) > 1) {
                    if ($blocks !== []) {
                        $batchItemsValues = [];
                        foreach ($batchItems as $bItem) {
                            $itemDrf = clone $drf;
                            $itemDrf->doc_title = (string) ($bItem['drfTitle'] ?? $drf->doc_title ?? '');
                            $itemDrf->originator_name = (string) ($bItem['originatorName'] ?? $drf->originator_name ?? '');
                            $itemDrf->description_reason = (string) ($bItem['descriptionReason'] ?? $drf->description_reason ?? '');
                            $batchItemsValues[] = \App\Helpers\DcsPrintTemplateHelper::drfLayoutValues($itemDrf, $distributeOffices, $sourceOffices);
                        }
                        $markPrintedUrl = ($id > 0 && ! $viewerMode)
                            ? route('dcs.api.office-intake.printed', ['type' => 'drf', 'id' => $id], false)
                            : '';

                        return response()->view('pages.dcs.reports.print-layout-renderer', [
                            'tpl' => $tpl,
                            'values' => $batchItemsValues[0],
                            'batchItemsValues' => $batchItemsValues,
                            'distributeOffices' => $distributeOffices,
                            'logoSrcOverride' => $logoSrc,
                            'preview' => true,
                            'halfSheet' => true,
                            'hideToolbar' => $viewerMode,
                            'embed' => false,
                            'viewerMode' => $viewerMode,
                            'allowPrint' => $allowPrint && ! $viewerMode,
                            'printLockMessage' => $printLockMessage,
                            'markPrintedUrl' => $markPrintedUrl,
                        ]);
                    }

                    $previews = [];
                    foreach ($batchItems as $bItem) {
                        $itemDrf = clone $drf;
                        $itemDrf->doc_title = (string) ($bItem['drfTitle'] ?? $drf->doc_title ?? '');
                        $itemDrf->originator_name = (string) ($bItem['originatorName'] ?? $drf->originator_name ?? '');
                        $itemDrf->description_reason = (string) ($bItem['descriptionReason'] ?? $drf->description_reason ?? '');
                        $previews[] = [
                            'title' => $itemDrf->doc_title,
                            'html' => $renderSingle($itemDrf, true, true, true),
                        ];
                    }

                    return response()->view('pages.dcs.office.drf-batch-preview', [
                        'previews' => $previews,
                        'viewerMode' => $viewerMode,
                        'allowPrint' => $allowPrint && ! $viewerMode,
                        'drfId' => $id,
                        'printLockMessage' => $printLockMessage,
                    ]);
                }

                return response($renderSingle($drf, false, true, false));
            })->name('office.drf.print');
            Route::match(['put', 'patch', 'post'], '/office/drf/{id}', function (Request $request, int $id) {
                return OfficeIntakeHelper::updateDrf($request, $id);
            })->whereNumber('id')->name('office.drf.update');

            // Dismiss suggested originator / signatory (Prepared By) autocomplete entries
            Route::post('/office/suggestions/dismiss', function (Request $request) {
                return OfficeIntakeHelper::dismissSuggestion($request);
            })->name('office.suggestions.dismiss');

            // Post-registration / controlled date-only edit request + Admin approval workflow
            Route::post('/office/{type}/{id}/date-edit/request', function (Request $request, string $type, int $id) {
                return OfficeIntakeHelper::requestDateEdit($request, $type, $id);
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('office.date-edit.request');
            Route::post('/office/{type}/{id}/date-edit/approve', function (Request $request, string $type, int $id) {
                return OfficeIntakeHelper::approveDateEdit($request, $type, $id);
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('office.date-edit.approve');
            Route::post('/office/{type}/{id}/date-edit/reject', function (Request $request, string $type, int $id) {
                return OfficeIntakeHelper::rejectDateEdit($request, $type, $id);
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('office.date-edit.reject');
            Route::post('/office/{type}/{id}/date-edit/apply', function (Request $request, string $type, int $id) {
                return OfficeIntakeHelper::applyApprovedDateEdit($request, $type, $id);
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('office.date-edit.apply');

            Volt::route('/office/dcn', 'pages.dcs.office.dcn-index')->name('office.dcn.index');
            Volt::route('/office/dcn/create', 'pages.dcs.office.dcn-create')->name('office.dcn.create');
            Route::post('/office/dcn', fn (Request $request) => OfficeIntakeHelper::storeDcn($request))->name('office.dcn.store');
            Route::get('/office/dcn/preview', fn () => redirect()->route('dcs.office.dcn.index'));
            Route::match(['post', 'put', 'patch'], '/office/dcn/preview', fn (Request $request) => OfficeIntakeHelper::previewDcn($request))
                ->name('office.dcn.preview');
            Volt::route('/office/dcn/{id}/edit', 'pages.dcs.office.dcn-edit')->whereNumber('id')->name('office.dcn.edit');
            Volt::route('/office/dcn/{id}', 'pages.dcs.office.dcn-show')->whereNumber('id')->name('office.dcn.show');

            // Form & Logbook Registration Requests (all office intake users — digital review, no print template)
            Volt::route('/office/form-requests', 'pages.dcs.office.form-requests-index')->name('office.form-requests.index');
            Volt::route('/office/form-requests/create', 'pages.dcs.office.form-requests-create')->name('office.form-requests.create');
            Route::post('/office/form-requests', fn (Request $request) => \App\Helpers\FormLogbookRequestHelper::store($request))->name('office.form-requests.store');
            Volt::route('/office/form-requests/{id}/edit', 'pages.dcs.office.form-requests-edit')->whereNumber('id')->name('office.form-requests.edit');
            Route::put('/office/form-requests/{id}', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::update($request, (int) $id))
                ->whereNumber('id')->name('office.form-requests.update');
            Route::post('/office/form-requests/{id}/resubmit', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::resubmitApplied($request, (int) $id))
                ->whereNumber('id')->name('office.form-requests.resubmit');
            Route::get('/office/form-requests/{id}/request-letter', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::serveRequestLetter((int) $id, $request->boolean('download')))
                ->whereNumber('id')->name('office.form-requests.request-letter');
            Volt::route('/office/form-requests/{id}', 'pages.dcs.office.form-requests-show')->whereNumber('id')->name('office.form-requests.show');

            // Controlled Copy Requests & Secure Soft-Copy Sharing (Office Intake)
            Volt::route('/office/copy-requests', 'pages.dcs.office.copy-requests')->name('office.copy-requests.index');
            Route::get('/office/copy-requests/{id}/download', function (int $id) {
                $payload = \App\Services\DcsCopyRequestService::buildProtectedPdfDownload($id);

                return response($payload['bytes'], 200)
                    ->header('Content-Type', 'application/pdf')
                    ->header('Content-Disposition', 'attachment; filename="' . addslashes($payload['filename']) . '"')
                    ->header('X-Content-Type-Options', 'nosniff')
                    ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            })->whereNumber('id')->name('office.copy-requests.download');
            Route::get('/office/copy-requests/{id}/incident', function (int $id) {
                return \App\Services\DcsCopyRequestService::streamIncidentAttachment($id);
            })->whereNumber('id')->name('office.copy-requests.incident');
            Route::get('/office/dcn/{id}/print', function (int $id) {
                OfficeIntakeHelper::assertCanAccessIntake();
                $dcn = OfficeIntakeHelper::findOfficeDcn($id);
                abort_unless($dcn, 404);
                OfficeIntakeHelper::assertOwnsDcn($dcn);
                $viewerMode = request()->boolean('view');
                OfficeIntakeHelper::assertOfficeIntakePrintAllowed($dcn, $viewerMode);
                $tpl = \App\Helpers\DcsPrintTemplateHelper::get('office_dcn');
                $identity = \App\Helpers\DcsPrintTemplateHelper::identityVars($tpl);
                $logoSrc = $identity['logoSrc'] !== ''
                    ? $identity['logoSrc']
                    : (file_exists(public_path('images/logo.png'))
                        ? ('data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/logo.png'))))
                        : '');
                $revisions = OfficeIntakeHelper::dcnRevisions($id);
                $sourceOffices = OfficeIntakeHelper::dcnSourceOffices($id);
                $allowPrint = OfficeIntakeHelper::officeMayPrintIntake($dcn);
                $printLockMessage = 'Print unlocks after RFIU confirms this form and notifies you to print and sign.';
                // Official live DCN form — branding + canvas overrides from Form Templates live_json.
                $printFormCode = $identity['letterNumber'] !== '' ? $identity['letterNumber'] : 'CSPC-F-DCC-01';
                $printFormTitle = $identity['formTitle'] !== '' ? $identity['formTitle'] : 'Document Change Notice';
                $printRepublic = $identity['republic'];
                $printInstitution = $identity['institutionName'];
                $printAddress = $identity['institutionAddress'];
                $printFooterLeft = $identity['footerLeft'] !== '' ? $identity['footerLeft'] : 'Effectivity Date:';
                $printFooterCenter = $identity['footerCenter'] !== '' ? $identity['footerCenter'] : 'Rev.';
                $printFooterEffectivity = $identity['footerEffectivity'] !== '' ? $identity['footerEffectivity'] : 'January 2018';
                $printFooterRev = $identity['footerRev'] !== '' ? $identity['footerRev'] : '1';
                // Official CSPC-F-DCC-01 blade + live canvas overrides (labels, moves, freeform tables).
                $layoutOverrides = \App\Helpers\DcsPrintTemplateHelper::dcnLiveLayoutOverrides();

                $hideToolbar = $viewerMode;
                $embed = false;

                return response()->view('pages.dcs.office.dcn-print', compact(
                    'dcn', 'logoSrc', 'revisions', 'sourceOffices', 'viewerMode', 'allowPrint', 'printLockMessage',
                    'hideToolbar', 'embed',
                    'printFormCode', 'printFormTitle', 'printRepublic', 'printInstitution', 'printAddress',
                    'printFooterLeft', 'printFooterCenter', 'printFooterEffectivity', 'printFooterRev',
                    'layoutOverrides'
                ));
            })->name('office.dcn.print');
            Route::match(['put', 'patch', 'post'], '/office/dcn/{id}', function (Request $request, int $id) {
                return OfficeIntakeHelper::updateDcn($request, $id);
            })->whereNumber('id')->name('office.dcn.update');

            // Document lookup for office DCN (and full Register) — available to all DCS users
            Route::get('/api/documents/search', fn (Request $request) => RegisterQueryHelper::searchDocuments($request));
            Route::get('/api/documents/revisions', fn (Request $request) => RegisterQueryHelper::documentRevisions($request));
            Route::get('/api/office/revisable-documents', function (Request $request) {
                return response()->json(OfficeIntakeHelper::searchRevisableDocuments($request));
            })->name('api.office.revisable-documents');
            Route::get('/api/office/originators', function (Request $request) {
                return response()->json(OfficeIntakeHelper::searchOriginators($request));
            })->name('api.office.originators');
            Route::get('/api/offices', fn () => response()->json(
                collect(RegisterQueryHelper::jsCatalog()['offices'] ?? [])->values()
            ));
            Route::get('/api/office-intake/{type}/print-ready', function (string $type, Request $request) {
                $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));

                return response()->json(OfficeIntakeHelper::officeIntakePrintReadyIds($type, $ids));
            })->whereIn('type', ['drf', 'dcn'])->name('api.office-intake.print-ready');

            Route::get('/api/office-intake/{type}/{id}', function (string $type, int $id) {
                OfficeIntakeHelper::assertCanAccessIntake();
                $payload = OfficeIntakeHelper::modalPayload($type, $id);
                abort_unless($payload, 404);

                return response()->json($payload);
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.show');

            Route::post('/api/office-intake/{type}/{id}/received', function (string $type, int $id) {
                return response()->json(OfficeIntakeHelper::markReceived($type, $id));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.received');

            Route::delete('/api/office-intake/{type}/{id}/received', function (string $type, int $id) {
                return response()->json(OfficeIntakeHelper::clearReceived($type, $id));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.received.clear');

            Route::post('/api/office-intake/{type}/{id}/begin-register', function (string $type, int $id) {
                return response()->json(OfficeIntakeHelper::beginRegister($type, $id));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.begin-register');

            Route::post('/api/office-intake/{type}/{id}/unlock-edit', function (string $type, int $id, Request $request) {
                $reason = (string) $request->input('reason', '');

                return response()->json(OfficeIntakeHelper::unlockForEdit($type, $id, $reason));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.unlock-edit');

            Route::post('/api/office-intake/{type}/{id}/notify-print-ready', function (string $type, int $id, Request $request) {
                return response()->json(OfficeIntakeHelper::notifyReadyForPrintSign($type, $id, (string) $request->input('remarks', '')));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.notify-print-ready');

            Route::post('/api/office-intake/dcn/{id}/approve-non-origin', function (int $id) {
                return response()->json(OfficeIntakeHelper::approveNonOriginatingDcn($id));
            })->whereNumber('id')->name('api.office-intake.dcn.approve-non-origin');

            Route::post('/api/office-intake/dcn/{id}/reject-non-origin', function (int $id, Request $request) {
                return response()->json(OfficeIntakeHelper::rejectNonOriginatingDcn($id, (string) $request->input('reason', '')));
            })->whereNumber('id')->name('api.office-intake.dcn.reject-non-origin');

            Route::post('/api/office-intake/{type}/{id}/printed', function (string $type, int $id) {
                return response()->json(OfficeIntakeHelper::markOfficeIntakePrinted($type, $id));
            })->whereIn('type', ['drf', 'dcn'])->whereNumber('id')->name('api.office-intake.printed');

            Route::get('/api/office-intake/attention', function (\Illuminate\Http\Request $request) {
                if ($request->boolean('fresh')) {
                    OfficeIntakeHelper::bumpOfficeInventoryCache();
                }

                return response()->json(OfficeIntakeHelper::officeDashboardAttentionPayload());
            })->name('api.office-intake.attention');

            Route::middleware(['dcs.full'])->group(function () {
                Route::get('/api/dashboard/request-attention', function () {
                    if (! RegisterQueryHelper::canBrowseAllOfficeIntake()) {
                        return response()->json(['total' => 0, 'items' => []], 403);
                    }

                    return response()->json([
                        'total' => OfficeIntakeHelper::pendingOfficeRequestTotal() + \App\Services\DcsCopyRequestService::pendingCount(),
                        'items' => array_slice(
                            array_merge(
                                \App\Services\DcsCopyRequestService::adminDashboardAttentionItems(6),
                                OfficeIntakeHelper::dashboardRequestAttentionItems(6)
                            ),
                            0,
                            6
                        ),
                    ]);
                })->name('api.dashboard.request-attention');

                Route::get('/api/documents/{id}/checklist/{type}', function (int $id, string $type) {
                    return response()->json(RegisterQueryHelper::documentChecklistPreview($id, $type));
                })->whereIn('type', ['drf', 'dcn', 'masterlist', 'approval', 'distribution', 'retrieval', 'file']);

                Route::post('/api/documents/{id}/verify-checksum', function (int $id) {
                    return response()->json(RegisterQueryHelper::verifyMasterlistChecksum($id));
                });

                Route::get('/api/documents/{id}/edit-history', function (int $id) {
                    return response()->json(RegisterQueryHelper::documentEditHistory($id));
                });

                // Dashboard calendar reads for all full DCS users; mutations need Settings.
                Route::get('/api/calendar/categories', fn () => CalendarHelper::categories());
                Route::get('/api/calendar/events', fn () => CalendarHelper::events());

                // Admin DCS Curriculum & Courses management (all colleges, including previous-year curricula)
                Volt::route('/curricula', 'pages.dcs.office.courses')->name('curricula');

                Route::middleware(['dcs.module:settings'])->group(function () {
                    Route::post('/api/calendar/categories', fn (Request $request) => CalendarHelper::storeCategory($request));
                    Route::put('/api/calendar/categories/{id}', fn (Request $request, int $id) => CalendarHelper::updateCategory($request, $id));
                    Route::delete('/api/calendar/categories/{id}', fn (int $id) => CalendarHelper::destroyCategory($id));
                    Route::post('/api/calendar/events', fn (Request $request) => CalendarHelper::storeEvent($request));
                    Route::put('/api/calendar/events/{id}', fn (Request $request, int $id) => CalendarHelper::updateEvent($request, $id));
                    Route::delete('/api/calendar/events/{id}', fn (int $id) => CalendarHelper::destroyEvent($id));
                    Route::get('/settings', fn () => redirect()->route('admin.dcs.settings'))->name('settings.index');
                });

                Route::middleware(['dcs.module:register'])->group(function () {
                    Route::get('/register/check-docno', fn (Request $request) => response()->json(RegisterQueryHelper::checkDocNo($request)))
                        ->name('register.checkDocNo');
                    Route::get('/register/suggest-form-no', fn (Request $request) => response()->json(
                        \App\Helpers\DocumentNumberSeriesHelper::suggestFormNo($request)
                    ))->name('register.suggestFormNo');
                    Route::get('/register/suggest-docno', fn (Request $request) => response()->json(
                        \App\Helpers\DocumentNumberSeriesHelper::suggestDocNo($request)
                    ))->name('register.suggestDocNo');
                    Route::get('/register/preview-docno-shift', fn (Request $request) => response()->json(
                        \App\Helpers\DocumentNumberSeriesHelper::previewInsertShift($request)
                    ))->name('register.previewDocNoShift');
                    Route::get('/register/check-drfno', fn (Request $request) => response()->json(RegisterQueryHelper::checkDrfNo($request)))
                        ->name('register.checkDrfNo');
                    Route::get('/register/check-revno', fn (Request $request) => response()->json(RegisterQueryHelper::checkRevNo($request)))
                        ->name('register.checkRevNo');
                    Route::get('/register/check-syllabi-context', fn (Request $request) => response()->json(RegisterQueryHelper::checkSyllabiContext($request)))
                        ->name('register.checkSyllabiContext');
                    Route::post('/register/ensure-faculty', fn (Request $request) => response()->json(RegisterPersistHelper::ensureFaculty($request)))
                        ->name('register.ensureFaculty');
                    Route::post('/register/extract-scan', fn (Request $request) => response()->json(RegisterScanService::extract($request)))
                        ->name('register.extractScan');
                    Route::get('/register/distribution-office-groups', fn () => response()->json([
                        'ok' => true,
                        'groups' => DistributionOfficeGroupHelper::listForCatalog(),
                    ]))->name('register.distributionOfficeGroups.index');
                    Route::post('/register/distribution-office-groups', fn (Request $request) => response()->json(
                        DistributionOfficeGroupHelper::store($request)
                    ))->name('register.distributionOfficeGroups.store');
                    Route::delete('/register/distribution-office-groups/{id}', fn (int $id) => response()->json(
                        DistributionOfficeGroupHelper::destroy($id)
                    ))->name('register.distributionOfficeGroups.destroy');
                    Volt::route('/register', 'pages.dcs.register.index')->name('register.create');
                    Route::post('/register', fn (Request $request) => RegisterPersistHelper::persist($request))->name('register.store');
                    Route::get('/register/revised', fn () => redirect()->route('dcs.register.create', ['type' => 'revised']))
                        ->name('register.revised');
                    Volt::route('/register/update', 'pages.dcs.register.update')->name('register.update');
                    Volt::route('/register/drafts', 'pages.dcs.register.drafts')->name('register.drafts');
                    Volt::route('/register/history/id/{requestId}', 'pages.dcs.register.history-by-request')
                        ->whereNumber('requestId')
                        ->name('register.historyByRequest');
                    Volt::route('/register/history/{docNo}', 'pages.dcs.register.history')->name('register.history');
                    Volt::route('/register/{id}/edit', 'pages.dcs.register.edit')->name('register.edit');
                    Route::put('/register/{id}', fn (Request $request, $id) => RegisterUpdateHelper::update($request, (int) $id))
                        ->name('register.updateDoc');
                });

                // Request queue lives under /register/requests (Document Registration nav)
                // but is not gated by dcs.module:register — RFIU review clearance is enough.
                Volt::route('/register/requests', 'pages.dcs.register.requests.index')->name('requests.index');
                Volt::route('/register/requests/form-request/{id}', 'pages.dcs.register.requests.form-request-show')
                    ->whereNumber('id')
                    ->name('requests.form-request.show');
                Route::post('/api/form-requests/{id}/remarks', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::sendRemarks($request, (int) $id))
                    ->whereNumber('id')
                    ->name('api.form-requests.remarks');
                Route::post('/api/form-requests/{id}/approve', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::approve($request, (int) $id))
                    ->whereNumber('id')
                    ->name('api.form-requests.approve');
                Route::post('/api/form-requests/{id}/complete', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::markCompleted($request, (int) $id))
                    ->whereNumber('id')
                    ->name('api.form-requests.complete');
                Route::post('/api/form-requests/{id}/begin-register', fn (Request $request, $id) => \App\Helpers\FormLogbookRequestHelper::beginRegister((int) $id, $request))
                    ->whereNumber('id')
                    ->name('api.form-requests.begin-register');
                Route::get('/api/requests/{type}/{id}/lock-status', fn (string $type, $id) => \App\Helpers\FormLogbookRequestHelper::lockStatusForRequest($type, (int) $id))
                    ->whereIn('type', ['drf', 'dcn', 'form_request'])
                    ->whereNumber('id')
                    ->name('api.requests.lock-status');
                Volt::route('/register/requests/{type}/{id}', 'pages.dcs.register.requests.show')
                    ->whereIn('type', ['drf', 'dcn'])
                    ->name('requests.show');

                Route::middleware(['dcs.module:review'])->group(function () {
                    Route::post('/api/drr/ocr-pages', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        if (! \App\Services\DcsGovernanceService::isOcrEnabled()) {
                            return response()->json(['ok' => false, 'message' => 'Scanned PDF OCR extraction is currently disabled by Admin Console policy.'], 403);
                        }
                        return response()->json(\App\Services\DrrOcrService::ocrPages($request));
                    })->name('drr.ocrPages');
                    Volt::route('/review', 'pages.dcs.review.index')->name('review');
                });

                // DCS Recycle Bin unified into Admin Console Recycle Bin.
                Route::redirect('/recycle-bin', '/admin/recycle-bin')->name('recycle-bin');

                Route::middleware(['dcs.module:reports'])->group(function () {
                    Volt::route('/reports/masterlist', 'pages.dcs.reports.show')->name('reports.masterlist');
                    Volt::route('/reports/opcr', 'pages.dcs.reports.show')->name('reports.opcr');
                    Volt::route('/reports/others', 'pages.dcs.reports.show')->name('reports.others');
                    // Monitoring is its own section, not a Generate Report page.
                    Route::redirect('/reports/monitoring', '/dcs/monitoring', 301);
                    Route::redirect('/reports/distribution-retrieval', '/dcs/monitoring/distribution-retrieval', 301);
                    Route::redirect('/reports/syllabi-tos', '/dcs/monitoring/syllabi-tos', 301);
                    Volt::route('/monitoring', 'pages.dcs.monitoring.index')->name('reports.monitoring');
                    Volt::route('/monitoring/distribution-retrieval', 'pages.dcs.monitoring.distribution-retrieval')->name('reports.distributionRetrieval');
                    Volt::route('/monitoring/syllabi-tos', 'pages.dcs.monitoring.syllabi-tos')->name('reports.syllabiTos');
                    Volt::route('/monitoring/copy-requests', 'pages.dcs.monitoring.copy-requests')->name('reports.copyRequests');
                    Route::get('/monitoring/copy-requests/{id}/incident', function (int $id) {
                        return \App\Services\DcsCopyRequestService::streamIncidentAttachment($id);
                    })->whereNumber('id')->name('reports.copyRequests.incident');
                    Route::get('/monitoring/copy-requests/export', function (Request $request) {
                        $payload = \App\Services\DcsCopyRequestService::adminMonitoringPayload();
                        $rows = $payload['requests'] ?? [];
                        $format = strtolower((string) $request->query('format', 'csv'));

                        if ($format === 'print') {
                            return response()->view('pages.dcs.monitoring.copy-requests-print', [
                                'requests' => $rows,
                                'stats' => $payload['stats'] ?? [],
                                'generatedAt' => now()->format('F d, Y h:i A'),
                            ]);
                        }

                        $filename = 'CSPC_DCS_Copy_Requests_Register_' . date('Ymd_His') . '.csv';
                        return response()->streamDownload(function () use ($rows) {
                            $out = fopen('php://output', 'w');
                            fwrite($out, "\xEF\xBB\xBF");
                            fputcsv($out, [
                                'Ref No.', 'Date Requested', 'Requester Name', 'Requester Email', 'Office',
                                'Document No.', 'Rev.', 'Document Title', 'Reason', 'Incident Details',
                                'Format', 'Status', 'Date Issued/Given', 'Processed By',
                                'Date Received / Last Download', 'Downloads', 'Hard Copy No.', 'Admin Remarks',
                            ]);
                            $csvDate = static fn (?string $val): string => ($val && $val !== '—') ? ' ' . $val : '—';
                            foreach ($rows as $r) {
                                fputcsv($out, [
                                    $r['reference_no'], $csvDate($r['created_at'] ?? null), $r['requested_by_name'], $r['requested_by_email'],
                                    $r['office_name'] ?: $r['office_code'], $r['document_no'], $r['revision_no'],
                                    $r['document_title'], $r['reason_label'], $r['incident_details'],
                                    $r['copy_format_label'], $r['status_label'], $csvDate($r['released_at'] ?? null),
                                    $r['processed_by_name'] ?: '—',
                                    $csvDate($r['copy_format'] === 'hard' ? ($r['received_at'] ?? null) : ($r['last_downloaded_at'] ?? null)),
                                    $r['copy_format'] === 'soft' ? $r['download_count'] : '—',
                                    $r['hard_copy_no'] ?: '—', $r['admin_remarks'] ?: '—',
                                ]);
                            }
                            fclose($out);
                        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
                    })->name('reports.copyRequests.export');
                    Route::get('/reports/export', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            $msg = \App\Services\DcsWorkingHoursService::restrictionMessage();
                            if ($request->expectsJson() || $request->ajax()) {
                                return response()->json(['ok' => false, 'message' => $msg], 423);
                            }
                            if ($request->boolean('preview') || $request->boolean('embed') || $request->input('format') === 'print') {
                                return response('<!DOCTYPE html><html><body style="font-family:Inter,system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f8fafc;color:#334155;padding:24px;text-align:center;"><div><h3 style="margin:0 0 8px;color:#0f172a;">Outside DCS Working Hours</h3><p style="margin:0;font-size:14px;color:#64748b;">' . e($msg) . '</p></div></body></html>', 423);
                            }
                            return back()->with('error', $msg);
                        }
                        return app(ReportHelper::class)->export($request);
                    })->name('reports.export');
                    Route::match(['get', 'post'], '/reports/distribution-template', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            $msg = \App\Services\DcsWorkingHoursService::restrictionMessage();
                            if ($request->expectsJson() || $request->ajax()) {
                                return response()->json(['ok' => false, 'message' => $msg], 423);
                            }
                            return back()->with('error', $msg);
                        }
                        return ReportTemplateHelper::render($request);
                    })->name('reports.distributionTemplate');
                });

                Route::middleware(['dcs.module:stamping'])->group(function () {
                    Volt::route('/stamping', 'pages.dcs.stamping.index')->name('stamping.index');
                    Route::get('/stamp/custom', fn () => app(StampService::class)->listCustomStamps())->name('stamp.custom.index');
                    Route::post('/stamp/custom', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        return app(StampService::class)->uploadCustomStamp($request);
                    })->name('stamp.custom.store');
                    Route::delete('/stamp/custom/{id}', function (string $id) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        return app(StampService::class)->deleteCustomStamp($id);
                    })->name('stamp.custom.destroy');
                    Route::get('/stamp/custom/{id}/image', fn (string $id) => app(StampService::class)->serveCustomStampImage($id))->name('stamp.custom.image');
                    Route::post('/stamp/apply', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        return app(StampService::class)->apply($request);
                    })->name('stamp.apply');
                    Route::post('/stamp/remove', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        return app(StampService::class)->remove($request);
                    })->name('stamp.remove');
                    Route::post('/stamp/download', function (Request $request) {
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return response()->json(['ok' => false, 'message' => \App\Services\DcsWorkingHoursService::restrictionMessage()], 423);
                        }
                        return app(StampService::class)->download($request);
                    })->name('stamp.download');
                    Route::post('/stamp/preview', fn (Request $request) => app(StampService::class)->preview($request))->name('stamp.preview');
                });

                Route::middleware(['dcs.module:database'])->group(function () {
                    Volt::route('/database', 'pages.dcs.database.index')->name('database.index');
                });

                Route::middleware(['dcs.module:manage_files'])->group(function () {
                    Volt::route('/manage-files', 'pages.dcs.manage-files')->name('manage-files');
                });

                Route::middleware(['dcs.module:random_check'])->group(function () {
                    Volt::route('/random-check', 'pages.dcs.random-check.index')->name('random-check');
                    Route::get('/random-check/{id}/report', function (\Illuminate\Http\Request $request, int $id) {
                        \App\Helpers\RandomCheckHelper::assertCanAccess();
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return back()->with('error', \App\Services\DcsWorkingHoursService::restrictionMessage());
                        }
                        $filter = in_array($request->input('filter'), ['all', 'actions', 'not_complied'], true)
                            ? $request->input('filter')
                            : 'actions';
                        $payload = \App\Helpers\RandomCheckHelper::reportPayload($id, $filter);
                        abort_unless($payload !== [], 404);
                        $logoPath = public_path('images/logo.png');
                        $logoSrc = is_file($logoPath)
                            ? ('data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)))
                            : '';

                        return response()->view('pages.dcs.reports.export-random-check', [
                            'check' => $payload,
                            'logoSrc' => $logoSrc,
                        ]);
                    })->name('random-check.report');
                    // Plain GET download — Livewire cannot return binary files (UTF-8 / middleware crash).
                    Route::get('/random-check/{id}/export-pdf', function (\Illuminate\Http\Request $request, int $id) {
                        \App\Helpers\RandomCheckHelper::assertCanAccess();
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return back()->with('error', \App\Services\DcsWorkingHoursService::restrictionMessage());
                        }
                        $filter = in_array($request->input('filter'), ['all', 'actions', 'not_complied'], true)
                            ? $request->input('filter')
                            : 'all';
                        $download = \App\Helpers\RandomCheckHelper::pdfDownload($id, $filter);
                        abort_unless($download !== null, 404);

                        return $download;
                    })->name('random-check.export-pdf');
                    Route::get('/random-check/{id}/export-excel', function (\Illuminate\Http\Request $request, int $id) {
                        \App\Helpers\RandomCheckHelper::assertCanAccess();
                        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                            return back()->with('error', \App\Services\DcsWorkingHoursService::restrictionMessage());
                        }
                        $filter = in_array($request->input('filter'), ['all', 'actions', 'not_complied'], true)
                            ? $request->input('filter')
                            : 'all';
                        $download = \App\Helpers\RandomCheckHelper::excelDownload($id, $filter);
                        abort_unless($download !== null, 404);

                        return $download;
                    })->name('random-check.export-excel');
                });
            });
        });
    });

});
Route::get('/url', function () {
    return redirect('/');
})->name('url');
// Logout
Route::get('/logout', function () {
    $user = Auth::user();
    if ($user) {
        // Log Logout
        $secLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
        $accDetailsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

        \Illuminate\Support\Facades\DB::table($secLogsTbl)->insert([
            'status'      => 3, // Logout
            'account'     => $user->id,
            'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
            'time'        => now(),
        ]);

        \Illuminate\Support\Facades\DB::table($accDetailsTbl)
            ->where('account_id', $user->id)
            ->update([
                'is_currently_online' => false,
                'last_online_time'    => now(),
            ]);

        try {
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
        } catch (\Throwable $e) {}

        // Immediately broadcast offline presence & force-disconnect all Messify WebSocket connections
        try {
            $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                ? public_path('chatify/core/WsPush.php')
                : public_path('messify/core/WsPush.php');
            if (is_file($wsPushFile)) {
                require_once $wsPushFile;
                if (class_exists('WsPush')) {
                    \WsPush::forceDisconnect((int) $user->id, 'logged_out');
                }
            }
        } catch (\Throwable $e) {
            // Non-fatal
        }

        // Also keep HTTP fallback for standalone setups
        try {
            $chatDir = is_dir(public_path('chatify')) ? 'chatify' : 'messify';
            $targetUrl = url($chatDir . '/invalidate_chat_session.php');
            \Illuminate\Support\Facades\Http::timeout(1)->post($targetUrl, [
                'account_id' => $user->id,
                'secret'     => (string) (config('services.chatify.shared_secret') ?: env('CHAT_SHARED_SECRET', '')),
            ]);
        } catch (\Throwable $e) {
            // Non-fatal — chat session already invalidated via WsPush above
        }
    }

    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->name('logout');

// Cluster Inter-Node API (token-authenticated)
Route::prefix('api/cluster')->group(function () {
    Route::get('/node-status', [\App\Http\Controllers\ClusterApiController::class, 'nodeStatus'])->name('api.cluster.status');
    Route::post('/remote-update', [\App\Http\Controllers\ClusterApiController::class, 'remoteUpdate'])->name('api.cluster.update');
});

// Global Fallback — Redirects any unmatched URL/404 directly to portal page
Route::fallback(function () {
    return redirect()->route('portal');
});
