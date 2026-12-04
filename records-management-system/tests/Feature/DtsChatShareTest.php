<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DtsChatShareService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DtsChatShareTest extends TestCase
{
    use DatabaseTransactions;

    public function test_builds_dts_notification_style_redirect_url(): void
    {
        $url = DtsChatShareService::buildTransactionUrl('TXN-2026-0042');
        $this->assertStringEndsWith('/dts?open=TXN-2026-0042', $url);
        $this->assertMatchesRegularExpression('#^https?://#', $url);
    }

    public function test_get_recipients_excludes_current_user_and_filters_by_search(): void
    {
        $users = User::query()->limit(2)->get();
        $this->assertGreaterThanOrEqual(2, $users->count(), 'Expected at least 2 users in database');

        $sender = $users[0];
        $target = $users[1];

        $initial = DtsChatShareService::getRecipients((int) $sender->id, '', 20);
        $this->assertContains($initial['section'], ['Recent', 'Suggested']);
        $ids = array_column($initial['users'], 'id');
        $this->assertNotContains((int) $sender->id, $ids);

        $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $targetFirst = (string) DB::table($detailsTbl)->where('account_id', $target->id)->value('first_name');
        if (trim($targetFirst) !== '') {
            $searchResult = DtsChatShareService::getRecipients((int) $sender->id, $targetFirst, 20);
            $this->assertSame('Search Results', $searchResult['section']);
            $searchIds = array_column($searchResult['users'], 'id');
            $this->assertContains((int) $target->id, $searchIds);
            $this->assertNotContains((int) $sender->id, $searchIds);
        }
    }

    public function test_rejects_invalid_or_self_share_and_delivers_dm_to_chatify(): void
    {
        $users = User::query()->limit(2)->get();
        $this->assertGreaterThanOrEqual(2, $users->count());

        $sender = $users[0];
        $target = $users[1];

        $selfResult = DtsChatShareService::sendTransactionLink((int) $sender->id, (int) $sender->id, 'TXN-TEST-1');
        $this->assertFalse($selfResult['success']);

        $emptyTx = DtsChatShareService::sendTransactionLink((int) $sender->id, (int) $target->id, '');
        $this->assertFalse($emptyTx['success']);

        // Send a real DM via Chatify's ConversationManager and verify it is persisted
        $sent = DtsChatShareService::sendTransactionLink((int) $sender->id, (int) $target->id, 'TXN-SHARE-TEST-99');
        $this->assertTrue($sent['success'], $sent['error'] ?? 'Expected Chatify DM send to succeed');
        $this->assertNotEmpty($sent['message_id'] ?? null);
        $this->assertStringEndsWith('/dts?open=TXN-SHARE-TEST-99', $sent['url'] ?? '');

        // Clean up the Chatify row (written on Chatify's own PDO connection outside Laravel's test transaction)
        if (! empty($sent['message_id']) && Schema::hasTable('messify_chat_messages')) {
            DB::table('messify_chat_messages')->where('msg_uuid', $sent['message_id'])->delete();
        }
    }

    public function test_includes_user_office_gc_and_delivers_link_to_channel(): void
    {
        $detailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $row = DB::table($detailsTbl)->whereNotNull('office_id')->where('office_id', '>', 0)->first();
        $this->assertNotNull($row, 'Expected at least one user with an office_id');

        $senderId = (int) $row->account_id;
        $officeId = (int) $row->office_id;
        $expectedConvId = 'office_' . $officeId;

        $recipients = DtsChatShareService::getRecipients($senderId, '', 10);
        $this->assertArrayHasKey('items', $recipients);
        $this->assertArrayHasKey('groups', $recipients);
        $this->assertLessThanOrEqual(10, count($recipients['items']));
        $convIds = array_column($recipients['groups'], 'conv_id');
        $this->assertContains($expectedConvId, $convIds);
        $officeGroup = collect($recipients['groups'])->firstWhere('conv_id', $expectedConvId);
        $this->assertStringContainsString('cspc.webp', (string) ($officeGroup['avatar'] ?? ''));

        // Invalid channel is rejected
        $bad = DtsChatShareService::sendTransactionLinkToChannel($senderId, 'global', 'TXN-GC-1', false);
        $this->assertFalse($bad['success']);

        // Valid Office GC delivery succeeds
        $sent = DtsChatShareService::sendTransactionLinkToChannel($senderId, $expectedConvId, 'TXN-GC-TEST-77', false);
        $this->assertTrue($sent['success'], $sent['error'] ?? 'Expected Office GC send to succeed');
        $this->assertSame($expectedConvId, $sent['conv_id'] ?? null);
        $this->assertStringEndsWith('/dts?open=TXN-GC-TEST-77', $sent['url'] ?? '');

        if (! empty($sent['message_id']) && Schema::hasTable('messify_chat_messages')) {
            DB::table('messify_chat_messages')->where('msg_uuid', $sent['message_id'])->delete();
        }
    }

    public function test_share_modal_volt_component_opens_and_closes(): void
    {
        $user = User::first();
        $this->assertNotNull($user);
        $this->actingAs($user);

        Volt::test('components.dts-share-transaction-modal')
            ->assertSet('isOpen', false)
            ->call('openModal', 'TXN-2026-0001', 'INT-2026-0001', 'Sample Memorandum')
            ->assertSet('isOpen', true)
            ->assertSet('transactionId', 'TXN-2026-0001')
            ->assertSet('controlNumber', 'INT-2026-0001')
            ->assertSee('Share')
            ->assertSee('INT-2026-0001')
            ->call('closeModal')
            ->assertSet('isOpen', false);
    }

    public function test_dts_modals_and_layout_wire_share_button_and_modal(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/dts.blade.php'));
        $this->assertStringContainsString('<livewire:components.dts-share-transaction-modal />', $layout);

        $views = [
            'views/pages/dts/index.blade.php',
            'views/pages/dts/list/internal.blade.php',
            'views/pages/dts/list/external.blade.php',
            'views/pages/dts/list/application-letters.blade.php',
            'views/pages/dts/list/issuances.blade.php',
        ];

        foreach ($views as $view) {
            $content = file_get_contents(resource_path($view));
            $this->assertStringContainsString('open-dts-share-modal', $content, "{$view} is missing Share button");
        }
    }
}
