<?php

namespace Tests\Feature;

use App\Helpers\UiScalingHelper;
use App\Models\PersonalSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UiResponsiveScalingTest extends TestCase
{
    use DatabaseTransactions;

    protected string $sysTable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        UiScalingHelper::clearCache();
    }

    protected function tearDown(): void
    {
        UiScalingHelper::clearCache();
        parent::tearDown();
    }

    public function test_helper_defaults_to_enabled_and_respects_toggle(): void
    {
        DB::table($this->sysTable)->where('key', UiScalingHelper::SETTING_KEY)->delete();
        UiScalingHelper::clearCache();
        $this->assertTrue(UiScalingHelper::isEnabled());

        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'false']
        );
        UiScalingHelper::clearCache();
        $this->assertFalse(UiScalingHelper::isEnabled());

        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'true']
        );
        UiScalingHelper::clearCache();
        $this->assertTrue(UiScalingHelper::isEnabled());
    }

    public function test_viewport_scaler_component_reflects_setting(): void
    {
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'true']
        );
        UiScalingHelper::clearCache();
        $htmlEnabled = Blade::render('<x-ui-viewport-scaler />');
        $this->assertStringContainsString('var enabled = true;', $htmlEnabled);
        $this->assertStringContainsString('RMS_SET_VIEWPORT_SCALING', $htmlEnabled);
        $this->assertStringContainsString('MIN_DESKTOP_WIDTH = 1024', $htmlEnabled);
        $this->assertStringContainsString('pointer: coarse', $htmlEnabled);

        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'false']
        );
        UiScalingHelper::clearCache();
        $htmlDisabled = Blade::render('<x-ui-viewport-scaler />');
        $this->assertStringContainsString('var enabled = false;', $htmlDisabled);
    }

    public function test_user_can_disable_scaling_personally_and_admin_master_switch_overrides(): void
    {
        $user = User::first();
        $this->assertNotNull($user, 'Expected at least one user in database');

        // System enabled + user has no explicit opt-out -> enabled
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'true']
        );
        UiScalingHelper::clearCache();

        $setting = PersonalSetting::firstOrCreate(['user' => $user->id]);
        $setting->ui_responsive_scaling = true;
        $setting->save();
        $this->assertTrue(UiScalingHelper::isEnabledForUser($user->fresh()));

        // System enabled + user disables personally -> disabled for this user
        $setting->ui_responsive_scaling = false;
        $setting->save();
        $this->assertFalse(UiScalingHelper::isEnabledForUser($user->fresh()));

        // System disabled + user has it enabled -> still disabled (admin master switch wins)
        $setting->ui_responsive_scaling = true;
        $setting->save();
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => UiScalingHelper::SETTING_KEY],
            ['value' => 'false']
        );
        UiScalingHelper::clearCache();
        $this->assertFalse(UiScalingHelper::isEnabledForUser($user->fresh()));
    }

    public function test_desktop_layouts_use_viewport_scaler_without_invalid_css_zoom(): void
    {
        $layouts = ['admin', 'dts', 'rdp', 'dashboard', 'profile'];

        foreach ($layouts as $layout) {
            $content = file_get_contents(resource_path("views/layouts/{$layout}.blade.php"));
            $this->assertStringContainsString('<x-ui-viewport-scaler />', $content, "Layout {$layout} missing <x-ui-viewport-scaler />");
            $this->assertStringNotContainsString('zoom: clamp(0.72, calc(100vw / 1920), 1)', $content, "Layout {$layout} still has invalid CSS zoom");
        }
    }
}
