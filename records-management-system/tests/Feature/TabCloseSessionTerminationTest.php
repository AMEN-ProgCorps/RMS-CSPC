<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TabCloseSessionTerminationTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private string $accDetailsTable;
    private string $secLogsTable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);

        $this->accDetailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $this->secLogsTable = Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';

        $this->user = User::firstOrFail();

        DB::table($this->accDetailsTable)
            ->where('account_id', $this->user->id)
            ->update([
                'is_currently_online' => true,
                'last_online_time' => Carbon::now(),
                'force_logout_at' => null,
            ]);
    }

    public function test_closing_tab_terminates_session_and_reopen_redirects_to_login(): void
    {
        // 1. User opens an authenticated page (e.g. /portal)
        $portalResponse = $this->actingAs($this->user)->get(route('portal'));
        $portalResponse->assertOk();

        $navSeq = (int) session('rms_nav_seq', 0);
        $this->assertGreaterThan(0, $navSeq);

        // 2. User closes the tab -> pagehide sends beacon with matching nav_seq
        $beaconResponse = $this->post('/api/session/tab-closed', [
            'nav_seq' => $navSeq,
        ]);

        $beaconResponse->assertOk();
        $beaconResponse->assertJson([
            'status' => 'closed',
            'terminated' => true,
        ]);

        // 3. Session must be terminated and user marked offline
        $this->assertFalse(Auth::check());

        $isOnline = DB::table($this->accDetailsTable)
            ->where('account_id', $this->user->id)
            ->value('is_currently_online');
        $this->assertFalse((bool) $isOnline);

        $log = DB::table($this->secLogsTable)
            ->where('account', $this->user->id)
            ->whereIn('status', [3, 8])
            ->orderBy('time', 'desc')
            ->first();
        $this->assertNotNull($log);

        // 4. Simulate Ctrl+Shift+T reopening the last page -> must redirect to login
        $reopenResponse = $this->get(route('portal'));
        $reopenResponse->assertRedirect(route('login'));
    }

    public function test_stale_tab_closed_beacon_during_reload_or_navigation_does_not_terminate_session(): void
    {
        // 1. User loads /portal (nav_seq = 1)
        $firstPage = $this->actingAs($this->user)->get(route('portal'));
        $firstPage->assertOk();
        $firstSeq = (int) session('rms_nav_seq', 0);
        $this->assertSame(1, $firstSeq);

        // 2. User reloads or navigates to /profile (nav_seq = 2)
        $secondPage = $this->get(route('profile'));
        $secondPage->assertOk();
        $secondSeq = (int) session('rms_nav_seq', 0);
        $this->assertSame(2, $secondSeq);

        // 3. Old document's pagehide beacon arrives with stale nav_seq = 1
        $staleBeacon = $this->post('/api/session/tab-closed', [
            'nav_seq' => $firstSeq,
        ]);

        $staleBeacon->assertOk();
        $staleBeacon->assertJson([
            'status' => 'ignored',
            'reason' => 'navigation_in_progress',
        ]);

        // 4. User must remain logged in
        $this->assertTrue(Auth::check());
        $this->get(route('portal'))->assertOk();
    }

    public function test_background_polls_and_prewarm_do_not_advance_nav_seq(): void
    {
        $this->actingAs($this->user)->get(route('portal'))->assertOk();
        $initialSeq = (int) session('rms_nav_seq', 0);
        $this->assertSame(1, $initialSeq);

        // Background polls & prewarm requests must not advance nav_seq
        $this->getJson(route('chat.unread-count'))->assertOk();
        $this->getJson(route('systems.refresh-token'))->assertOk();
        $this->get(route('portal'), ['X-RMS-Prewarm' => '1'])->assertOk();

        $this->assertSame($initialSeq, (int) session('rms_nav_seq', 0));

        // Closing the tab afterward with initialSeq still terminates the session
        $this->post('/api/session/tab-closed', ['nav_seq' => $initialSeq])
            ->assertOk()
            ->assertJson(['status' => 'closed', 'terminated' => true]);

        $this->assertFalse(Auth::check());
    }

    public function test_authenticated_html_pages_include_no_store_cache_headers(): void
    {
        $response = $this->actingAs($this->user)->get(route('portal'));
        $response->assertOk();

        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('no-cache', strtolower((string) $response->headers->get('Pragma', '')));
    }

    public function test_session_expire_on_close_is_enabled_by_default(): void
    {
        $this->assertTrue((bool) config('session.expire_on_close'));
    }

    public function test_session_guard_renders_nav_seq_and_tab_closed_endpoint(): void
    {
        $response = $this->actingAs($this->user)->get(route('portal'));
        $response->assertOk();
        $response->assertSee('/api/session/tab-closed', false);
        $response->assertSee('const navSeq = 1;', false);
    }

    public function test_tab_closed_deletes_database_session_record(): void
    {
        if (! Schema::hasTable('sessions')) {
            $this->markTestSkipped('sessions table does not exist.');
        }

        // Simulate the exact database session row tied to the active session ID
        $this->actingAs($this->user)->get(route('portal'))->assertOk();
        $sessionId = session()->getId();
        $navSeq = (int) session('rms_nav_seq', 0);

        DB::table('sessions')->updateOrInsert(
            ['id' => $sessionId],
            [
                'user_id' => $this->user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode(serialize([])),
                'last_activity' => time(),
            ]
        );

        $this->assertTrue(DB::table('sessions')->where('id', $sessionId)->exists());

        $this->withCookie(config('session.cookie'), $sessionId)
            ->post('/api/session/tab-closed', ['nav_seq' => $navSeq])
            ->assertOk()
            ->assertJson(['status' => 'closed', 'terminated' => true]);

        $this->assertFalse(DB::table('sessions')->where('id', $sessionId)->exists());
        $this->assertFalse(Auth::check());
    }
}
