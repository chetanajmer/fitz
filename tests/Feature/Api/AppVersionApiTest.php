<?php

namespace Tests\Feature\Api;

use App\Livewire\Platform\AppVersions;
use App\Models\AppVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AppVersionApiTest extends TestCase
{
    use RefreshDatabase;

    /** What the live member app sends today. */
    protected const MEMBER_APP_REQUEST = '/api/v1/app/version?platform=android&version=1.0.0';

    protected function row(string $app, string $platform = 'android'): AppVersion
    {
        return AppVersion::where('app', $app)->where('platform', $platform)->sole();
    }

    /** @return array<string, mixed> */
    protected function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/app-version-member-android-1.0.0.json')), true);
    }

    /** @param  array<string, mixed>  $expected */
    protected function assertSameShape(array $expected, array $actual, string $path = ''): void
    {
        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $actual, "Missing key {$path}{$key}");
            $this->assertSame(get_debug_type($value), get_debug_type($actual[$key]), "Type changed for {$path}{$key}");

            if (is_array($value)) {
                $this->assertSameShape($value, $actual[$key], "{$path}{$key}.");
            }
        }
    }

    // ---- Backward compatibility of the live member app ---------------------------------------------

    public function test_the_member_apps_current_request_gets_every_old_key_with_the_same_types_and_values(): void
    {
        $fixture = $this->fixture();
        $response = $this->getJson(self::MEMBER_APP_REQUEST)->assertOk()->json();

        $this->assertSameShape($fixture, $response);

        // Same values, except the store link, which now points to the published app.
        $old = $fixture['data'];
        $new = $response['data'];
        $this->assertSame($fixture['message'], $response['message']);
        $this->assertSame(collect($old)->except('store_url')->all(), collect($new)->only(array_keys($old))->except('store_url')->all());
        $this->assertSame('https://play.google.com/store/apps/details?id=in.fitnix.app', $new['store_url']);

        // Only new keys were added.
        $this->assertSame(['min_version', 'app', 'current_build', 'latest_build', 'min_supported_build'], array_values(array_diff(array_keys($new), array_keys($old))));
        $this->assertSame('member', $new['app']);
        $this->assertSame('1.0.0', $new['min_version']);
        $this->assertNull($new['current_build']);
    }

    public function test_the_migration_copies_the_live_member_settings_unchanged(): void
    {
        Schema::drop('app_versions');
        foreach ([
            'android_latest_version' => '1.2.0',
            'android_min_version' => '1.1.0',
            'android_release_notes' => 'Faster check-in',
            'ios_latest_version' => '1.0.3',
            'ios_store_url' => 'https://apps.apple.com/app/id1',
            'app_maintenance_mode' => '1',
            'app_maintenance_message' => 'Back at 6',
        ] as $key => $value) {
            DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        (require database_path('migrations/2026_12_01_184422_create_app_versions_table.php'))->up();
        Cache::flush();

        $this->getJson('/api/v1/app/version?platform=android&version=1.0.5')->assertOk()
            ->assertJsonPath('data.latest_version', '1.2.0')
            ->assertJsonPath('data.min_supported_version', '1.1.0')
            ->assertJsonPath('data.force_update', true)
            ->assertJsonPath('data.release_notes', 'Faster check-in')
            ->assertJsonPath('data.maintenance', ['enabled' => true, 'message' => 'Back at 6'])
            ->assertJsonPath('message', 'A required update is available. Please update the app to continue.');

        $this->getJson('/api/v1/app/version?platform=ios&version=1.0.0')->assertOk()
            ->assertJsonPath('data.latest_version', '1.0.3')
            ->assertJsonPath('data.min_supported_version', '1.0.0')
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.force_update', false)
            ->assertJsonPath('data.store_url', 'https://apps.apple.com/app/id1');

        $this->assertSame(4, AppVersion::count());
        $this->assertFalse($this->row('admin')->maintenance_enabled);
        $this->assertSame('https://play.google.com/store/apps/details?id=in.fitnix.admin', $this->row('admin')->store_url);
    }

    public function test_old_validation_errors_are_unchanged(): void
    {
        $this->getJson('/api/v1/app/version?platform=windows&version=abc')->assertStatus(422)->assertJsonValidationErrors(['platform', 'version']);
        $this->getJson('/api/v1/app/version?version=1.0.0')->assertOk()->assertJsonPath('data.platform', 'android');
    }

    // ---- Which app is asking ------------------------------------------------------------------------

    public function test_the_app_is_found_from_app_then_package_then_defaults_to_member(): void
    {
        $this->row('admin')->update(['latest_version' => '2.0.0']);
        $this->row('member')->update(['latest_version' => '1.5.0']);

        foreach (['app=admin', 'package=in.fitnix.admin', 'app=admin&package=in.fitnix.app'] as $query) {
            $this->getJson("/api/v1/app/version?platform=android&version=1.0.0&{$query}")->assertOk()
                ->assertJsonPath('data.app', 'admin')->assertJsonPath('data.latest_version', '2.0.0');
        }

        foreach (['package=in.fitnix.app', 'package=com.gymai.member', 'app=member', 'app=nonsense', 'package=other.app', ''] as $query) {
            $this->getJson("/api/v1/app/version?platform=android&version=1.0.0&{$query}")->assertOk()
                ->assertJsonPath('data.app', 'member')->assertJsonPath('data.latest_version', '1.5.0');
        }
    }

    public function test_each_apps_minimum_only_affects_that_app(): void
    {
        $this->row('member')->update(['latest_version' => '1.1.0', 'min_supported_version' => '1.1.0']);

        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.force_update', true);
        $this->getJson(self::MEMBER_APP_REQUEST.'&app=admin')->assertJsonPath('data.force_update', false)->assertJsonPath('data.update_available', false);

        $this->row('member')->update(['latest_version' => '1.0.0', 'min_supported_version' => '1.0.0']);
        $this->row('admin')->update(['latest_version' => '1.1.0', 'min_supported_version' => '1.1.0']);

        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.force_update', false);
        $this->getJson(self::MEMBER_APP_REQUEST.'&app=admin')->assertJsonPath('data.force_update', true);
    }

    // ---- Version and build rules ----------------------------------------------------------------------

    public function test_force_update_and_build_rules(): void
    {
        $admin = $this->row('admin');
        $url = fn (string $version, ?int $build = null) => "/api/v1/app/version?app=admin&platform=android&version={$version}".($build ? "&build={$build}" : '');

        $admin->update(['latest_version' => '1.2.0', 'min_supported_version' => '1.1.0']);
        $this->getJson($url('1.0.9'))->assertJsonPath('data.force_update', true)->assertJsonPath('message', 'A required update is available. Please update the app to continue.');
        $this->getJson($url('1.1.0'))->assertJsonPath('data.force_update', false)->assertJsonPath('data.update_available', true)->assertJsonPath('message', 'A new version of the app is available.');

        // The flag forces everyone behind, but never someone already on the latest version.
        $admin->update(['force_update' => true]);
        $this->getJson($url('1.1.0'))->assertJsonPath('data.force_update', true);
        $this->getJson($url('1.2.0'))->assertJsonPath('data.force_update', false)->assertJsonPath('data.update_available', false)->assertJsonPath('message', 'App is up to date.');

        // Builds count only when sent and the versions are equal.
        $admin->update(['force_update' => false, 'latest_build' => 26120118, 'min_supported_build' => 26120110]);
        $this->getJson($url('1.2.0', 26120116))->assertJsonPath('data.update_available', true)->assertJsonPath('data.force_update', false)
            ->assertJsonPath('data.current_build', 26120116)->assertJsonPath('data.latest_build', 26120118);
        $this->getJson($url('1.2.0', 26120118))->assertJsonPath('data.update_available', false);
        $this->getJson($url('1.2.0'))->assertJsonPath('data.update_available', false)->assertJsonPath('data.current_build', null);
        $this->getJson($url('1.3.0', 1))->assertJsonPath('data.update_available', false);

        $admin->update(['latest_version' => '1.1.0', 'min_supported_version' => '1.1.0', 'latest_build' => 26120118, 'min_supported_build' => 26120118]);
        $this->getJson($url('1.1.0', 26120116))->assertJsonPath('data.force_update', true);
        $this->getJson($url('1.1.0'))->assertJsonPath('data.force_update', false);
        $this->getJson($url('1.1.0').'&build=abc')->assertOk()->assertJsonPath('data.force_update', false);
    }

    public function test_maintenance_is_per_app(): void
    {
        $this->row('admin')->update(['maintenance_enabled' => true, 'maintenance_message' => 'Staff app upgrade']);

        $this->getJson(self::MEMBER_APP_REQUEST.'&app=admin')->assertJsonPath('data.maintenance', ['enabled' => true, 'message' => 'Staff app upgrade']);
        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.maintenance', ['enabled' => false, 'message' => null]);
    }

    // ---- Never lock users out ------------------------------------------------------------------------

    public function test_a_missing_row_or_table_answers_200_with_no_update_and_no_maintenance(): void
    {
        $this->row('admin')->delete();
        $this->getJson(self::MEMBER_APP_REQUEST.'&app=admin')->assertOk()
            ->assertJsonPath('data.force_update', false)->assertJsonPath('data.update_available', false)
            ->assertJsonPath('data.maintenance.enabled', false)->assertJsonPath('data.latest_version', '1.0.0');

        Schema::drop('app_versions');
        Cache::flush();

        $this->getJson(self::MEMBER_APP_REQUEST)->assertOk()
            ->assertJsonPath('data.force_update', false)->assertJsonPath('data.maintenance.enabled', false)->assertJsonPath('data.app', 'member');
        $this->getJson(self::MEMBER_APP_REQUEST.'&app=admin')->assertOk()
            ->assertJsonPath('data.force_update', false)->assertJsonPath('data.maintenance.enabled', false);
    }

    public function test_saved_rows_are_cached_and_the_cache_is_cleared_on_save(): void
    {
        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.latest_version', '1.0.0');

        DB::table('app_versions')->where('app', 'member')->where('platform', 'android')->update(['latest_version' => '9.0.0']);
        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.latest_version', '1.0.0');

        $this->row('member')->update(['latest_version' => '1.0.1']);
        $this->getJson(self::MEMBER_APP_REQUEST)->assertJsonPath('data.latest_version', '1.0.1');
    }

    // ---- Super Admin page ----------------------------------------------------------------------------

    public function test_the_super_admin_edits_each_app_separately_and_changes_are_logged(): void
    {
        Log::spy();
        $admin = User::factory()->create(['name' => 'Platform Boss']);
        $admin->assignRole('super_admin');
        $this->actingAs($admin);

        $this->get(route('platform.app-versions'))->assertOk()->assertSee('Fitnix (member app)')->assertSee('Fitnix Admin');

        Livewire::test(AppVersions::class)
            ->set('forms.admin.android.latest_version', '1.0')
            ->set('forms.admin.android.latest_build', '-4')
            ->set('forms.admin.android.store_url', 'not a link')
            ->call('save', 'admin', 'android')
            ->assertHasErrors(['forms.admin.android.latest_version', 'forms.admin.android.latest_build', 'forms.admin.android.store_url'])
            ->set('forms.admin.android.latest_version', '1.0.1')
            ->set('forms.admin.android.latest_build', '26120116')
            ->set('forms.admin.android.store_url', 'https://play.google.com/store/apps/details?id=in.fitnix.admin')
            ->set('forms.admin.android.min_supported_version', '1.0.2')
            ->call('save', 'admin', 'android')
            ->assertHasErrors(['forms.admin.android.min_supported_version'])
            ->assertSee('The minimum is higher than the latest release')
            ->set('forms.admin.android.min_supported_version', '1.0.1')
            ->set('forms.admin.android.force_update', true)
            ->call('save', 'admin', 'android')
            ->assertHasNoErrors()
            ->assertSet('showConfirm', false)
            ->assertSee('Force update is ON: users below 1.0.1 (build 26120116) must update.');

        $row = $this->row('admin');
        $this->assertSame(['1.0.1', 26120116, true, $admin->id], [$row->latest_version, $row->latest_build, $row->force_update, $row->updated_by]);
        $this->assertSame('1.0.0', $this->row('member')->latest_version);

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'App version settings changed'
            && $context['app'] === 'admin' && $context['by_user_id'] === $admin->id
            && $context['changes']['latest_version'] === ['from' => '1.0.0', 'to' => '1.0.1'])->once();
    }

    public function test_blocking_the_member_app_needs_a_confirmation(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin);

        $page = Livewire::test(AppVersions::class)
            ->set('forms.member.android.maintenance_enabled', true)
            ->set('forms.member.android.maintenance_message', 'Back soon')
            ->call('save', 'member', 'android')
            ->assertSet('showConfirm', true)
            ->assertSee('Block the live member app?');
        $this->assertFalse($this->row('member')->maintenance_enabled);

        $page->call('save', 'member', 'android', true)->assertSet('showConfirm', false);
        $this->assertTrue($this->row('member')->maintenance_enabled);

        // Already on: saving again (e.g. a new message) does not ask again.
        $page->set('forms.member.android.maintenance_message', 'Back at 6')->call('save', 'member', 'android')->assertSet('showConfirm', false);
        $this->assertSame('Back at 6', $this->row('member')->maintenance_message);
    }

    public function test_only_the_super_admin_opens_the_page(): void
    {
        $this->actingAs($this->createGymOwner())->get(route('platform.app-versions'))->assertForbidden();
    }
}
