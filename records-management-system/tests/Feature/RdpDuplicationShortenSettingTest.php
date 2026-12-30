<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RdpDuplicationShortenSettingTest extends TestCase
{
    private ?string $originalValue = null;
    private bool $hadOriginalRow = false;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::find(1);
        if ($admin) {
            Auth::login($admin);
        }

        $sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $row = DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->first();
        if ($row) {
            $this->hadOriginalRow = true;
            $this->originalValue = (string) $row->value;
        }
    }

    protected function tearDown(): void
    {
        $sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        if ($this->hadOriginalRow) {
            DB::table($sysTable)->updateOrInsert(
                ['key' => 'rdp_shorten_duplication_on_print'],
                ['value' => $this->originalValue, 'updated_at' => now()]
            );
        } else {
            DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->delete();
        }

        parent::tearDown();
    }

    public function test_site_settings_loads_and_persists_shorten_duplication_toggle(): void
    {
        $sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';

        // Default when enabled
        DB::table($sysTable)->updateOrInsert(
            ['key' => 'rdp_shorten_duplication_on_print'],
            ['value' => 'true', 'updated_at' => now()]
        );

        Volt::test('pages.admin.settings.index')
            ->assertSet('rdpShortenDuplicationOnPrint', true)
            ->set('rdpShortenDuplicationOnPrint', false)
            ->call('saveSettings');

        $this->assertSame(
            'false',
            DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->value('value')
        );

        Volt::test('pages.admin.settings.index')
            ->assertSet('rdpShortenDuplicationOnPrint', false)
            ->set('rdpShortenDuplicationOnPrint', true)
            ->call('saveSettings');

        $this->assertSame(
            'true',
            DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->value('value')
        );
    }

    public function test_nap_form_1_respects_shorten_duplication_setting(): void
    {
        $sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $sixOffices = ['ICT', 'HRMO', 'REG', 'ACC', 'BUD', 'CAS'];
        $fiveOffices = ['ICT', 'HRMO', 'REG', 'ACC', 'BUD'];

        // Enabled -> >5 becomes "Office Concern", <=5 lists all
        DB::table($sysTable)->updateOrInsert(
            ['key' => 'rdp_shorten_duplication_on_print'],
            ['value' => 'true', 'updated_at' => now()]
        );

        $compEnabled = Volt::test('pages.rdp.reports.nap-form-1');
        $compEnabled->assertSet('shortenDuplicationOnPrint', true);

        $instanceEnabled = $compEnabled->instance();
        $ref = new \ReflectionMethod($instanceEnabled, 'formatDuplication');
        $ref->setAccessible(true);

        $this->assertSame('Office Concern', $ref->invoke($instanceEnabled, $sixOffices));
        $this->assertSame('ICT, HRMO, REG, ACC, BUD', $ref->invoke($instanceEnabled, $fiveOffices));

        // Disabled -> >5 lists all offices
        DB::table($sysTable)->updateOrInsert(
            ['key' => 'rdp_shorten_duplication_on_print'],
            ['value' => 'false', 'updated_at' => now()]
        );

        $compDisabled = Volt::test('pages.rdp.reports.nap-form-1');
        $compDisabled->assertSet('shortenDuplicationOnPrint', false);

        $instanceDisabled = $compDisabled->instance();
        $refDisabled = new \ReflectionMethod($instanceDisabled, 'formatDuplication');
        $refDisabled->setAccessible(true);

        $this->assertSame('ICT, HRMO, REG, ACC, BUD, CAS', $refDisabled->invoke($instanceDisabled, $sixOffices));
    }

    public function test_pending_list_respects_shorten_duplication_setting(): void
    {
        $sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $sixOffices = ['ICT', 'HRMO', 'REG', 'ACC', 'BUD', 'CAS'];

        DB::table($sysTable)->updateOrInsert(
            ['key' => 'rdp_shorten_duplication_on_print'],
            ['value' => 'true', 'updated_at' => now()]
        );

        $pending = Volt::test('pages.rdp.pending.list');
        $instance = $pending->instance();
        $ref = new \ReflectionMethod($instance, 'compileDuplication');
        $ref->setAccessible(true);

        $this->assertSame('Office Concern', $ref->invoke($instance, $sixOffices));

        DB::table($sysTable)->updateOrInsert(
            ['key' => 'rdp_shorten_duplication_on_print'],
            ['value' => 'false', 'updated_at' => now()]
        );

        $this->assertSame('ICT, HRMO, REG, ACC, BUD, CAS', $ref->invoke($instance, $sixOffices));
    }
}
