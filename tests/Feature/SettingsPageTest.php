<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SettingsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('Ver configuraciones', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_settings_page_requires_the_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertForbidden();
    }

    public function test_settings_page_is_available_with_the_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver configuraciones');

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk();
    }

    public function test_multiple_invoice_files_setting_can_be_toggled(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver configuraciones');

        $this->assertTrue(Setting::getBool(Setting::ALLOW_MULTIPLE_INVOICE_FILES, true));

        $this->actingAs($user)
            ->put(route('settings.update', Setting::ALLOW_MULTIPLE_INVOICE_FILES), ['value' => 0])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Setting::getBool(Setting::ALLOW_MULTIPLE_INVOICE_FILES, true));

        $this->actingAs($user)
            ->put(route('settings.update', Setting::ALLOW_MULTIPLE_INVOICE_FILES), ['value' => 1])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Setting::getBool(Setting::ALLOW_MULTIPLE_INVOICE_FILES, true));
    }

    public function test_performance_module_can_be_disabled(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver configuraciones');

        $this->assertTrue(Setting::getBool(Setting::PERFORMANCE_FEATURES_ENABLED, true));

        $this->actingAs($user)
            ->put(route('settings.update', Setting::PERFORMANCE_FEATURES_ENABLED), ['value' => 0])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Setting::getBool(Setting::PERFORMANCE_FEATURES_ENABLED, true));
    }

    public function test_oce_request_evidence_setting_can_be_toggled(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver configuraciones');

        $this->assertTrue(Setting::getBool(Setting::REQUIRE_OCE_REQUEST_EVIDENCE, true));

        $this->actingAs($user)
            ->put(route('settings.update', Setting::REQUIRE_OCE_REQUEST_EVIDENCE), ['value' => 0])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Setting::getBool(Setting::REQUIRE_OCE_REQUEST_EVIDENCE, true));
    }

    public function test_unknown_setting_key_is_rejected(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver configuraciones');

        $this->actingAs($user)
            ->put(route('settings.update', 'not_a_setting'), ['value' => 1])
            ->assertNotFound();
    }
}
