<?php

namespace Tests\Feature;

use App\Models\EmployeeDetail;
use App\Models\Payroll;
use App\Models\TerminationLog;
use App\Models\User;
use App\Models\VacationLog;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SettlementCalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_settlement_uses_weekly_salary_divisor_and_termination_date(): void
    {
        $user = User::factory()->create();

        $employee = EmployeeDetail::factory()->create([
            'user_id' => $user->id,
            'week_salary' => 3000,
            'join_date' => '2026-10-16',
            'work_days' => [
                ['day' => 'Lunes', 'works' => true],
                ['day' => 'Martes', 'works' => true],
                ['day' => 'Miércoles', 'works' => true],
                ['day' => 'Jueves', 'works' => true],
                ['day' => 'Viernes', 'works' => true],
                ['day' => 'Sábado', 'works' => false],
                ['day' => 'Domingo', 'works' => false],
            ],
        ]);

        TerminationLog::create([
            'user_id' => $user->id,
            'termination_date' => '2026-11-02',
        ]);

        VacationLog::create([
            'employee_detail_id' => $employee->id,
            'type' => 'earned',
            'days' => 0.23,
            'date' => '2026-10-23',
        ]);

        VacationLog::create([
            'employee_detail_id' => $employee->id,
            'type' => 'earned',
            'days' => 0.23,
            'date' => '2026-10-30',
        ]);

        Payroll::create([
            'week_number' => 174,
            'start_date' => '2026-10-30',
            'end_date' => '2026-11-05',
            'status' => 'Cerrada',
        ]);

        Role::findOrCreate('Super Administrador', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole('Super Administrador');

        $this->actingAs($admin)
            ->get(route('users.settlement', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Settlement')
                ->where('settlement.weekly_salary', 3000)
                ->where('settlement.daily_salary', 428.57)
                ->where('settlement.termination_date', '2026-11-02')
                ->where('settlement.years_of_service', 0.05)
                ->where('settlement.available_vacation_days', 0.59)
                ->where('settlement.vacation_pay', 253.62)
                ->where('settlement.vacation_premium', 63.41)
                ->where('settlement.days_since_anniversary', 18)
                ->where('settlement.aguinaldo_proportional', 317.03)
                ->where('settlement.pending_worked_days', 2)
                ->where('settlement.pending_period_start', '2026-10-30')
                ->where('settlement.pending_period_end', '2026-11-02')
                ->where('settlement.pending_payroll', 857.14)
                ->where('settlement.adjustment', 0.81)
                ->where('settlement.total_settlement', 1492)
            );
    }

    public function test_vacation_format_counts_all_week_days(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');

        $user = User::factory()->create();
        $employee = EmployeeDetail::factory()->create([
            'user_id' => $user->id,
            'week_salary' => 4250,
            'join_date' => '2015-03-08',
        ]);

        VacationLog::create([
            'employee_detail_id' => $employee->id,
            'type' => 'earned',
            'days' => 10.94,
            'date' => '2026-12-01',
        ]);

        Role::findOrCreate('Super Administrador', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $admin = User::factory()->create();
        $admin->assignRole('Super Administrador');

        $this->actingAs($admin)
            ->get(route('users.vacation-format', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/VacationFormat')
                ->where('vacation.week_salary', 4250)
                ->where('vacation.days_of_week', 7)
                ->where('vacation.years_worked', 12)
                ->where('vacation.annual_vacation_days', 24)
                ->where('vacation.vacation_days', 10)
                ->where('vacation.pending_days', 14)
                ->where('vacation.vacation_pay', 6071)
                ->where('vacation.vacation_premium', 1517)
                ->where('vacation.total', 7588)
            );

        Carbon::setTestNow();
    }
}
