<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DuplicateUserEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_share_the_same_email_regardless_of_their_status(): void
    {
        Role::findOrCreate('Vendedor', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();

        User::factory()->create([
            'email' => 'compartido@example.com',
            'is_active' => true,
        ]);
        User::factory()->create([
            'email' => 'compartido@example.com',
            'is_active' => false,
        ]);

        $workSchedule = collect(['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'])
            ->map(function (string $day) {
                $works = $day === 'Lunes';

                return [
                    'day' => $day,
                    'works' => $works,
                    'start_time' => $works ? '09:00' : null,
                    'end_time' => $works ? '18:00' : null,
                    'break_minutes' => $works ? 60 : 0,
                ];
            })
            ->all();

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'Usuario con correo compartido',
                'email' => 'compartido@example.com',
                'password' => 'Password123!',
                'role' => 'Vendedor',
                'job_position' => 'Vendedor',
                'department' => 'Ventas',
                'week_salary' => 1000,
                'birthdate' => '1990-01-01',
                'join_date' => '2026-01-01',
                'selected_bonuses' => [],
                'selected_discounts' => [],
                'work_schedule' => $workSchedule,
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(
            3,
            User::where('email', 'compartido@example.com')->count()
        );
    }
}
