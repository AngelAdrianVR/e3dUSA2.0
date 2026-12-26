<?php

namespace Tests\Feature;

use App\Models\DesignCategory;
use App\Models\DesignOrder;
use App\Models\PerformanceAward;
use App\Models\Setting;
use App\Models\User;
use App\Services\EmployeePerformanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PerformanceAwardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'Diseñador',
            'Jefe de Diseño',
            'Vendedor',
            'Auxiliar de producción',
            'Jefe de producción',
            'Samuel',
            'Super Administrador',
        ] as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_design_points_reward_speed_and_on_time_delivery(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñador rápido');

        $fast = $this->makeDesignOrder($designer, now()->subHours(2), now()->subHours(0), now()->addDay());
        $slow = $this->makeDesignOrder($designer, now()->subHours(8), now()->subHours(0), null);

        $this->assertSame(80, $service->designOrderPoints($fast), '2 horas + entrega a tiempo = 30 base + 40 rapidez + 10 puntualidad');
        $this->assertSame(50, $service->designOrderPoints($slow), '8 horas = 30 base + 20 rapidez');
    }

    public function test_design_points_discount_pauses_and_ignore_impossible_timings(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñador con pausas');

        $order = $this->makeDesignOrder($designer, now()->subHours(8), now()->subHours(0), null);
        $order->pauses()->create([
            'paused_at' => now()->subHours(7),
            'resumed_at' => now()->subHours(1),
        ]);

        // 7 horas de pausa: el tiempo activo queda en 1 hora y conserva el
        // bono completo de rapidez.
        $this->assertSame(70, $service->designOrderPoints($order->fresh('pauses')));

        $cheating = $this->makeDesignOrder($designer, now()->subSeconds(30), now(), null);
        $this->assertSame(0, $service->designOrderPoints($cheating));
    }

    public function test_only_the_first_designs_of_the_day_get_the_full_speed_bonus(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñador productivo');
        $order = $this->makeDesignOrder($designer, now()->subHours(2), now(), null);

        $this->assertSame(70, $service->designOrderPoints($order, true));
        $this->assertSame(44, $service->designOrderPoints($order, false));
    }

    public function test_monthly_sync_assigns_gold_silver_and_bronze_per_category(): void
    {
        $service = app(EmployeePerformanceService::class);

        $top = $this->makeDesigner('Diseñadora top');
        $second = $this->makeDesigner('Diseñador segundo');
        $third = $this->makeDesigner('Diseñador tercero');
        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole('Diseñador');

        $this->makeDesignOrder($top, now()->subHours(2), now(), null);
        $this->makeDesignOrder($top, now()->subHours(2), now(), null);
        $this->makeDesignOrder($second, now()->subHours(2), now(), null);
        $this->makeDesignOrder($third, now()->subHours(8), now(), null);
        $this->makeDesignOrder($inactive, now()->subSeconds(20), now(), null);

        $service->syncMonth(now()->startOfMonth());

        $awards = PerformanceAward::where('category', EmployeePerformanceService::CATEGORY_DESIGN)
            ->orderBy('position')
            ->get();

        $this->assertSame([1, 2, 3], $awards->pluck('position')->all());
        $this->assertSame($top->id, $awards[0]->user_id);
        $this->assertSame($second->id, $awards[1]->user_id);
        $this->assertSame($third->id, $awards[2]->user_id);
    }

    public function test_hall_of_fame_keeps_users_that_are_now_inactive(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñadora histórica');
        $this->makeDesignOrder($designer, now()->subHours(2), now(), null);

        $designer->update(['is_active' => false]);
        $service->syncMonth(now()->startOfMonth());

        $hall = $service->hallOfFame(now()->startOfMonth());
        $winner = $hall[EmployeePerformanceService::CATEGORY_DESIGN]['winners'][0];

        $this->assertSame($designer->id, $winner['id']);
        $this->assertFalse($winner['is_active']);
        $this->assertSame('gold', $winner['medal']);
    }

    public function test_medals_for_user_counts_each_position(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñador con medallas');

        PerformanceAward::create([
            'user_id' => $designer->id,
            'user_name' => $designer->name,
            'category' => EmployeePerformanceService::CATEGORY_DESIGN,
            'year' => now()->year,
            'month' => now()->month,
            'position' => 1,
            'points' => 80,
        ]);
        PerformanceAward::create([
            'user_id' => $designer->id,
            'user_name' => $designer->name,
            'category' => EmployeePerformanceService::CATEGORY_DESIGN,
            'year' => now()->subMonth()->year,
            'month' => now()->subMonth()->month,
            'position' => 1,
            'points' => 75,
        ]);
        PerformanceAward::create([
            'user_id' => $designer->id,
            'user_name' => $designer->name,
            'category' => EmployeePerformanceService::CATEGORY_DESIGN,
            'year' => now()->subMonth()->year,
            'month' => now()->subMonth()->month,
            'position' => 3,
            'points' => 50,
        ]);

        $medals = $service->medalsForUser($designer);

        $this->assertSame(2, $medals['gold']);
        $this->assertSame(0, $medals['silver']);
        $this->assertSame(1, $medals['bronze']);
        $this->assertSame(3, $medals['total']);
        $this->assertSame('Diseño', $medals['items'][0]['category_label']);
        $this->assertSame(1, $medals['items'][0]['position']);
    }

    public function test_vip_halo_is_reserved_for_super_admins(): void
    {
        $service = app(EmployeePerformanceService::class);
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrador');

        $halo = $service->haloForUser($admin, now()->startOfMonth());

        $this->assertSame('diamond', $halo['medal']);

        $avatarHalos = $service->avatarHalosForMonth(now()->startOfMonth());
        $this->assertSame('diamond', $avatarHalos[$admin->id]['medal']);
    }

    public function test_disabling_the_module_hides_awards_and_medals(): void
    {
        Setting::set(Setting::PERFORMANCE_FEATURES_ENABLED, '0');

        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñador desactivado');
        $this->makeDesignOrder($designer, now()->subHours(2), now(), null);

        $service->syncMonth(now()->startOfMonth());

        $this->assertFalse($service->enabled());
        $this->assertSame(0, PerformanceAward::count());
        $this->assertNull($service->medalsForUser($designer));
        $this->assertNull($service->haloForUser($designer, now()->startOfMonth()));

        $this->actingAs($designer)
            ->get(route('performance.hall-of-fame'))
            ->assertNotFound();
    }

    public function test_any_authenticated_user_can_open_the_hall_of_fame_and_filter_by_month(): void
    {
        $service = app(EmployeePerformanceService::class);
        $designer = $this->makeDesigner('Diseñadora finalista');
        $this->makeDesignOrder($designer, now()->subHours(2), now(), null);
        $service->syncMonth(now()->startOfMonth());

        $viewer = User::factory()->create();

        $this->actingAs($viewer)
            ->get(route('performance.hall-of-fame'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Performance/HallOfFame')
                ->where('selectedMonth', now()->format('Y-m'))
                ->has('categories.design.winners', 1)
            );

        $this->actingAs($viewer)
            ->get(route('performance.hall-of-fame', ['month' => now()->subMonth()->format('Y-m')]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedMonth', now()->subMonth()->format('Y-m'))
                ->has('categories.design.winners', 0)
            );
    }

    public function test_user_profile_exposes_the_medals_tab_data(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Administrador');
        $designer = $this->makeDesigner('Diseñadora con perfil');

        PerformanceAward::create([
            'user_id' => $designer->id,
            'user_name' => $designer->name,
            'category' => EmployeePerformanceService::CATEGORY_DESIGN,
            'year' => now()->subMonths(2)->year,
            'month' => now()->subMonths(2)->month,
            'position' => 2,
            'points' => 65,
        ]);

        $this->actingAs($admin)
            ->get(route('users.show', $designer))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Show')
                ->where('performance_medals.silver', 1)
                ->where('performance_medals.total', 1)
            );
    }

    public function test_regular_users_can_only_view_their_own_profile(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->get(route('users.show', $owner))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Show')
                ->where('canManage', false)
            );

        $this->actingAs($owner)
            ->get(route('users.show', $other))
            ->assertForbidden();
    }

    public function test_users_with_profile_permission_can_view_other_profiles(): void
    {
        $viewer = User::factory()->create();
        $other = User::factory()->create();

        $permission = Permission::findOrCreate('Ver perfiles de personal', 'web');
        $viewer->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($viewer)
            ->get(route('users.show', $other))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Show')
                ->where('canManage', false)
            );
    }

    public function test_regular_users_cannot_open_someone_elses_settlement(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->get(route('users.settlement', $other))
            ->assertForbidden();
    }

    private function makeDesigner(string $name): User
    {
        $designer = User::factory()->create([
            'name' => $name,
            'is_active' => true,
        ]);
        $designer->assignRole('Diseñador');

        return $designer;
    }

    private function makeDesignOrder(User $designer, $startedAt, $finishedAt, $dueDate): DesignOrder
    {
        $category = DesignCategory::firstOrCreate(
            ['name' => 'Bordado'],
            ['complexity' => 'Medio']
        );

        return DesignOrder::create([
            'order_title' => 'Diseño de prueba',
            'specifications' => 'Especificaciones de prueba',
            'status' => 'Terminada',
            'requester_id' => User::factory()->create()->id,
            'designer_id' => $designer->id,
            'design_category_id' => $category->id,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
            'due_date' => $dueDate,
        ]);
    }
}
