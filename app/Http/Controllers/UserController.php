<?php

namespace App\Http\Controllers;

use App\Models\Bonus;
use App\Models\Branch;
use App\Models\ChMessage;
use App\Models\Discount;
use App\Models\Payroll;
use App\Models\SalaryIncrease;
use App\Models\TerminationLog;
use App\Models\User;
use App\Models\VacationLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;
use Illuminate\Validation\Rules;

class UserController extends Controller
{
    public function index(Request $request)
    {
        // Obtenemos el término de búsqueda y los filtros existentes
        $filters = $request->only('search');

        $users = User::query()
            // Aplicamos el filtro solo si 'search' tiene un valor (búsqueda desde la vista)
            ->when($request->input('search'), function ($query, $search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('id', 'like', "%{$search}%");

                    // Permite buscar por "activo" o "inactivo"
                    if (strtolower($search) === 'activo') {
                        $subQuery->orWhere('is_active', 1);
                    } elseif (strtolower($search) === 'inactivo') {
                        $subQuery->orWhere('is_active', 0);
                    }
                });
            })
            ->with('roles:id,name')
            ->where('id', '>', 3)
            ->latest() // Opcional: ordenar por los más recientes
            ->paginate(30)
            // Importante: mantiene los parámetros de búsqueda en los enlaces de paginación
            ->withQueryString();

        $performance = app(\App\Services\EmployeePerformanceService::class);
        $performance->syncCurrentMonthIfStale();

        return inertia('User/Index', [
            'users' => $users,
            'filters' => $filters, // Pasamos los filtros a la vista
            'performanceHalos' => $performance->avatarHalosForMonth(now()->startOfMonth()),
        ]);
    }

    public function create()
    {
        return Inertia::render('User/Create', [
            'roles' => Role::all(),
            'bonuses' => Bonus::all(),
            'discounts' => Discount::all(),
        ]);
    }

    public function show(User $user)
    {
        // Los Super Administradores y quienes tengan el permiso "Ver perfiles
        // de personal" pueden consultar perfiles ajenos; el resto solo el suyo.
        $authUser = Auth::user();
        $canManage = (bool) $authUser?->hasRole('Super Administrador');
        $canViewAnyProfile = $canManage
            || (bool) $authUser?->getAllPermissions()->contains('name', 'Ver perfiles de personal');

        abort_unless(
            $canViewAnyProfile || (int) $authUser?->id === (int) $user->id,
            403,
            'Solo puedes consultar tu propio perfil.'
        );

        $user->load('employeeDetail.bonuses', 'employeeDetail.discounts', 'roles');

        $vacationLogs = collect();
        $salaryIncreases = collect();
        $workYears = [];
        $age = null;
        $seniority = null;

        if ($user->employeeDetail) {
            $vacationLogs = VacationLog::with('creator:id,name')
                ->where('employee_detail_id', $user->employeeDetail->id)
                ->latest('date')
                ->get();

            $salaryIncreases = SalaryIncrease::with('creator:id,name')
                ->where('employee_detail_id', $user->employeeDetail->id)
                ->latest('increase_date')
                ->get();

            if ($user->employeeDetail->birthdate) {
                $age = Carbon::parse($user->employeeDetail->birthdate)->age;
            }
            if ($user->employeeDetail->join_date) {
                $seniority = Carbon::parse($user->employeeDetail->join_date)->diffInYears(Carbon::now());
                $workYears = $this->buildWorkYears($user->employeeDetail->join_date, $vacationLogs);
            } elseif ($vacationLogs->isNotEmpty()) {
                // Si no hay fecha de ingreso pero sí hay logs de vacaciones,
                // usamos la fecha del log más antiguo como referencia
                $earliestLogDate = $vacationLogs->min('date');
                $workYears = $this->buildWorkYears($earliestLogDate, $vacationLogs);
            }
        }

        // Cargar el historial de bajas
        $terminationLogs = TerminationLog::with('terminator:id,name')
            ->where('user_id', $user->id)
            ->latest('termination_date')
            ->get();

        $totalVacations = $vacationLogs->sum('days');
        $takenVacations = $vacationLogs->where('type', 'taken')->sum('days');

        return inertia('User/Show', [
            'user' => $user,
            'vacation_logs' => $vacationLogs,
            'salary_increases' => $salaryIncreases,
            'work_years' => $workYears,
            'termination_logs' => $terminationLogs,
            'vacation_summary' => [
                'available' => $totalVacations,
                'taken' => abs($takenVacations),
            ],
            'performance_medals' => app(\App\Services\EmployeePerformanceService::class)->medalsForUser($user),
            'performance_halo' => app(\App\Services\EmployeePerformanceService::class)->haloForUser($user, now()->startOfMonth()),
            // El perfil es de solo lectura salvo para Super Administradores.
            'canManage' => $canManage,
            'age' => number_format($age, 0),
            'seniority' => number_format($seniority, 2),
        ]);
    }

    /**
     * Muestra la vista de finiquito para un usuario.
     */
    public function settlement(User $user)
    {
        // El finiquito contiene información salarial sensible: solo lo consulta
        // quien administra al personal.
        $authUser = Auth::user();
        $canViewSettlements = (bool) $authUser?->hasRole('Super Administrador')
            || (bool) $authUser?->getAllPermissions()->contains('name', 'Editar personal');

        abort_unless(
            $canViewSettlements,
            403,
            'No tienes permiso para consultar finiquitos.'
        );

        $user->load('employeeDetail');

        if (!$user->employeeDetail || !$user->employeeDetail->join_date) {
            return redirect()->route('users.show', $user)->with('error', 'El empleado no tiene fecha de ingreso registrada.');
        }

        $employee = $user->employeeDetail;
        $joinDate = Carbon::parse($employee->join_date)->startOfDay();
        $generatedAt = Carbon::now();

        // La liquidación se calcula con la fecha de baja registrada, no con la
        // fecha en que se consulta el finiquito.
        $terminationLog = TerminationLog::where('user_id', $user->id)
            ->whereNull('reinstated_at')
            ->latest('termination_date')
            ->first()
            ?? TerminationLog::where('user_id', $user->id)->latest('termination_date')->first();

        $terminationDate = $terminationLog
            ? Carbon::parse($terminationLog->termination_date)->startOfDay()
            : $generatedAt->copy()->startOfDay();

        // El salario semanal cubre los 7 días de la semana (6 laborables y 1 de
        // descanso), por lo que el salario diario siempre se obtiene entre 7.
        $workingDays = collect($employee->work_days ?? [])
            ->filter(fn ($day) => ! empty($day['works']))
            ->values()
            ->all();
        $dailySalary = ((float) $employee->week_salary) / 7;

        // ---- Vacaciones pendientes ----
        $vacationLogs = VacationLog::where('employee_detail_id', $employee->id)->get();
        $workYears = $this->buildWorkYears($employee->join_date, $vacationLogs, $terminationDate);
        $currentPeriod = collect($workYears)->firstWhere('is_current', true) ?? collect($workYears)->first();

        $completedYears = (int) $joinDate->diffInYears($terminationDate);
        $currentPeriodStart = $currentPeriod
            ? Carbon::parse($currentPeriod['start_date'])->startOfDay()
            : $joinDate->copy()->addYears($completedYears);
        $currentPeriodEnd = $currentPeriodStart->copy()->addYear()->subDay();
        $currentPeriodEnd = $currentPeriodEnd->lt($terminationDate) ? $currentPeriodEnd : $terminationDate->copy();
        $daysInCurrentPeriod = $currentPeriodStart->lte($currentPeriodEnd)
            ? $currentPeriodStart->diffInDays($currentPeriodEnd) + 1
            : 0;

        $annualVacationDays = $this->getAnnualVacationDays($completedYears);
        $proportionalVacationDays = $annualVacationDays * ($daysInCurrentPeriod / 365);

        $takenDaysCurrentPeriod = abs($vacationLogs->filter(function ($log) use ($currentPeriodStart, $terminationDate) {
            return Carbon::parse($log->date)->between($currentPeriodStart, $terminationDate->copy()->endOfDay());
        })->where('type', 'taken')->sum('days'));

        $currentPeriodAvailable = max(
            $proportionalVacationDays - $takenDaysCurrentPeriod,
            (float) ($currentPeriod['available_days'] ?? 0)
        );

        $priorAvailableDays = collect($workYears)
            ->reject(fn ($period) => $currentPeriod && $period['start_date'] === $currentPeriod['start_date'])
            ->sum('available_days');

        $availableDays = $priorAvailableDays + $currentPeriodAvailable;
        $vacationPay = max(0, $availableDays * $dailySalary);
        $vacationPremium = $vacationPay * 0.25;

        // ---- Parte proporcional de aguinaldo ----
        $lastAnniversary = Carbon::create($terminationDate->year, $joinDate->month, $joinDate->day)->startOfDay();
        if ($lastAnniversary->gt($terminationDate)) {
            $lastAnniversary->subYear();
        }
        // Se cuentan los días completos desde la última anualidad hasta la baja.
        $daysSinceAnniversary = $lastAnniversary->diffInDays($terminationDate) + 1;
        $aguinaldoProportional = 15 * $dailySalary * ($daysSinceAnniversary / 365);

        // ---- Días laborados no pagados ----
        // Se toma el periodo de nómina que contiene la fecha de baja y se cuentan
        // únicamente los días laborables trabajados desde su inicio.
        $payrollPeriod = Payroll::whereDate('start_date', '<=', $terminationDate->toDateString())
            ->whereDate('end_date', '>=', $terminationDate->toDateString())
            ->latest('start_date')
            ->first();

        if ($payrollPeriod) {
            $pendingPeriodStart = Carbon::parse($payrollPeriod->start_date)->startOfDay();
        } else {
            $lastPayroll = Payroll::whereDate('end_date', '<', $terminationDate->toDateString())
                ->latest('end_date')
                ->first();
            $pendingPeriodStart = $lastPayroll
                ? Carbon::parse($lastPayroll->end_date)->addDay()->startOfDay()
                : $terminationDate->copy();
        }

        $pendingPeriodEnd = $terminationDate->copy();
        $pendingWorkedDays = $this->countWorkingDays($pendingPeriodStart, $pendingPeriodEnd, $workingDays);
        $pendingPayroll = $pendingWorkedDays * $dailySalary;

        // ---- Totales ----
        $subtotalSettlement = $vacationPay + $vacationPremium + $aguinaldoProportional + $pendingPayroll;
        $adjustment = round(ceil(round($subtotalSettlement, 2)) - round($subtotalSettlement, 2), 2);
        $totalSettlement = round($subtotalSettlement + $adjustment, 2);

        return inertia('User/Settlement', [
            'user' => $user,
            'settlement' => [
                'weekly_salary'           => round((float) $employee->week_salary, 2),
                'daily_salary'            => round($dailySalary, 2),
                'join_date'               => $joinDate->toDateString(),
                'termination_date'        => $terminationDate->toDateString(),
                'generated_at'            => $generatedAt->toDateString(),
                'current_date'            => $generatedAt->toDateString(),
                'years_of_service'        => round($joinDate->floatDiffInYears($terminationDate), 2),
                'available_vacation_days' => round($availableDays, 2),
                'proportional_vacation_days' => round($proportionalVacationDays, 2),
                'vacation_pay'            => round($vacationPay, 2),
                'vacation_premium'        => round($vacationPremium, 2),
                'days_since_anniversary'  => $daysSinceAnniversary,
                'aguinaldo_proportional'  => round($aguinaldoProportional, 2),
                'pending_worked_days'     => $pendingWorkedDays,
                'pending_period_start'    => $pendingPeriodStart->toDateString(),
                'pending_period_end'      => $pendingPeriodEnd->toDateString(),
                'pending_payroll'         => round($pendingPayroll, 2),
                'payroll_week'            => [
                    'start_date' => $pendingPeriodStart->toDateString(),
                    'end_date'   => $pendingPeriodEnd->toDateString(),
                ],
                'subtotal'                => round($subtotalSettlement, 2),
                'adjustment'              => $adjustment,
                'total_settlement'        => $totalSettlement,
            ],
        ]);
    }

    /**
     * Muestra el formato imprimible de cálculo de vacaciones para un usuario.
     */
    public function vacationFormat(User $user)
    {
        $authUser = Auth::user();
        $canView = (bool) $authUser?->hasRole('Super Administrador')
            || (bool) $authUser?->getAllPermissions()->contains('name', 'Editar personal');

        abort_unless(
            $canView,
            403,
            'No tienes permiso para consultar formatos de vacaciones.'
        );

        $user->load('employeeDetail');

        if (!$user->employeeDetail || !$user->employeeDetail->join_date) {
            return redirect()->route('users.show', $user)->with('error', 'El empleado no tiene fecha de ingreso registrada.');
        }

        $employee = $user->employeeDetail;
        $joinDate = Carbon::parse($employee->join_date)->startOfDay();
        $referenceDate = Carbon::now()->startOfDay();

        // El salario semanal cubre los 7 días de la semana (incluidos los de
        // descanso), por eso el salario diario siempre se divide entre 7.
        $weeklySalary = (float) $employee->week_salary;
        $dailySalary = $weeklySalary / 7;

        $vacationLogs = VacationLog::where('employee_detail_id', $employee->id)->get();
        $workYears = $this->buildWorkYears($employee->join_date, $vacationLogs, $referenceDate);
        $currentPeriod = collect($workYears)->firstWhere('is_current', true) ?? collect($workYears)->first();

        $yearsWorked = (int) ($currentPeriod['year_number'] ?? ($joinDate->diffInYears($referenceDate) + 1));
        $completedYears = max(0, $yearsWorked - 1);
        $annualVacationDays = $this->getAnnualVacationDays($completedYears);

        $availableDays = max(0, (float) ($currentPeriod['available_days'] ?? 0));
        $vacationDays = (int) floor($availableDays);
        $dailyPay = $vacationDays * $dailySalary;
        $vacationPay = floor($dailyPay);
        $vacationPremium = floor($dailyPay * 0.25);
        $pendingDays = max(0, $annualVacationDays - $vacationDays);

        return inertia('User/VacationFormat', [
            'user' => $user,
            'vacation' => [
                'join_date' => $joinDate->toDateString(),
                'date' => $referenceDate->toDateString(),
                'year' => $referenceDate->year,
                'week_salary' => round($weeklySalary, 2),
                'days_of_week' => 7,
                'daily_salary' => round($dailySalary, 7),
                'years_worked' => $yearsWorked,
                'annual_vacation_days' => $annualVacationDays,
                'available_days' => round($availableDays, 2),
                'vacation_days' => $vacationDays,
                'pending_days' => $pendingDays,
                'vacation_pay' => $vacationPay,
                'vacation_premium' => $vacationPremium,
                'total' => $vacationPay + $vacationPremium,
            ],
        ]);
    }

    /**
     * Cuenta los días laborables entre dos fechas (inclusive) según el horario
     * semanal del empleado.
     */
    private function countWorkingDays(Carbon $start, Carbon $end, array $workingDays): int
    {
        if ($end->lt($start)) {
            return 0;
        }

        $dayMap = [
            'Domingo' => Carbon::SUNDAY,
            'Lunes' => Carbon::MONDAY,
            'Martes' => Carbon::TUESDAY,
            'Miércoles' => Carbon::WEDNESDAY,
            'Jueves' => Carbon::THURSDAY,
            'Viernes' => Carbon::FRIDAY,
            'Sábado' => Carbon::SATURDAY,
        ];

        $activeWeekdays = collect($workingDays)
            ->map(fn ($day) => $dayMap[$day['day'] ?? ''] ?? null)
            ->filter(fn ($day) => $day !== null)
            ->unique()
            ->values()
            ->all();

        if (empty($activeWeekdays)) {
            $activeWeekdays = [Carbon::MONDAY, Carbon::TUESDAY, Carbon::WEDNESDAY, Carbon::THURSDAY, Carbon::FRIDAY];
        }

        $days = 0;

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (in_array($date->dayOfWeek, $activeWeekdays, true)) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            'password' => ['required', Rules\Password::defaults()],
            'role' => 'required|string|exists:roles,name',
            'job_position' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'week_salary' => 'required|numeric|min:0',
            'birthdate' => 'required|date',
            'join_date' => 'required|date',
            // Validación para el horario de trabajo
            'work_schedule' => 'present|array|size:7',
            'work_schedule.*.works' => 'required|boolean',
            'work_schedule.*.start_time' => 'nullable|required_if:work_schedule.*.works,true',
            'work_schedule.*.end_time' => 'nullable|required_if:work_schedule.*.works,true|after:work_schedule.*.start_time',
            'work_schedule.*.break_minutes' => 'nullable|required_if:work_schedule.*.works,true|integer|min:0',
        ], [
            // Mensajes de error personalizados
            'work_schedule.*.start_time.required_if' => 'La hora de entrada es obligatoria para días laborales.',
            'work_schedule.*.end_time.required_if' => 'La hora de salida es obligatoria para días laborales.',
            'work_schedule.*.end_time.after' => 'La hora de salida debe ser posterior a la de entrada.',
            'work_schedule.*.break_minutes.required_if' => 'El tiempo de comida es obligatorio para días laborales.',
        ]);

        DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            $user->assignRole($request->role);

            $totalHours = $this->calculateWeeklyHours($request->work_schedule ?? []);

            $employeeDetail = $user->employeeDetail()->create([
                'job_position' => $request->job_position,
                'department' => $request->department,
                'week_salary' => $request->week_salary,
                'birthdate' => $request->birthdate,
                'join_date' => $request->join_date,
                'work_days' => $request->work_schedule,
                'hours_per_week' => $totalHours,
            ]);

            $employeeDetail->bonuses()->sync($request->selected_bonuses);
            $employeeDetail->discounts()->sync($request->selected_discounts);
        });

        return redirect()->route('users.index');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        // Cargar las relaciones para pasarlas como props
        $user->load('roles', 'employeeDetail.bonuses', 'employeeDetail.discounts');

        return Inertia::render('User/Edit', [
            'user' => $user,
            'roles' => Role::all(),
            'bonuses' => Bonus::all(),
            'discounts' => Discount::all(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255',
            // 'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => ['nullable', Rules\Password::defaults()],
            'role' => 'required|string|exists:roles,name',
            'job_position' => 'required|string|max:255',
            'department' => 'required|string|max:255',
            'week_salary' => 'required|numeric|min:0',
            'birthdate' => 'required|date',
            'join_date' => 'required|date',
            // Validación para el horario de trabajo
            'work_schedule' => 'present|array|size:7',
            'work_schedule.*.works' => 'required|boolean',
            'work_schedule.*.start_time' => 'nullable|required_if:work_schedule.*.works,true',
            // 'work_schedule.*.end_time' => 'nullable|required_if:work_schedule.*.works,true|after:work_schedule.*.start_time',
            'work_schedule.*.break_minutes' => 'nullable|required_if:work_schedule.*.works,true|integer|min:0',
        ], [
            // Mensajes de error personalizados
            'work_schedule.*.start_time.required_if' => 'La hora de entrada es obligatoria para días laborales.',
            // 'work_schedule.*.end_time.required_if' => 'La hora de salida es obligatoria para días laborales.',
            // 'work_schedule.*.end_time.after' => 'La hora de salida debe ser posterior a la de entrada.',
            'work_schedule.*.break_minutes.required_if' => 'El tiempo de comida es obligatorio para días laborales.',
        ]);

        DB::transaction(function () use ($request, $user) {
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
            ]);

            if ($request->filled('password')) {
                $user->update(['password' => Hash::make($request->password)]);
            }

            $user->syncRoles([$request->role]);

            $totalHours = $this->calculateWeeklyHours($request->work_schedule ?? []);

            $user->employeeDetail()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'job_position' => $request->job_position,
                    'department' => $request->department,
                    'week_salary' => $request->week_salary,
                    'birthdate' => $request->birthdate,
                    'join_date' => $request->join_date,
                    'work_days' => $request->work_schedule,
                    'hours_per_week' => $totalHours,
                ]
            );

            $user->employeeDetail->bonuses()->sync($request->selected_bonuses);
            $user->employeeDetail->discounts()->sync($request->selected_discounts);
        });

        return redirect()->route('users.index');
    }

    /**
     * Calculate total weekly hours from a work schedule array.
     */
    private function calculateWeeklyHours(array $workSchedule): float
    {
        $totalMinutes = 0;

        foreach ($workSchedule as $day) {
            if (isset($day['works']) && $day['works'] && !empty($day['start_time']) && !empty($day['end_time'])) {
                // Create Carbon instances from time strings for a consistent base date.
                $startTime = Carbon::createFromTimeString($day['start_time']);
                $endTime = Carbon::createFromTimeString($day['end_time']);

                // If end time is earlier than start time, it's an overnight shift.
                // We add a day to the end time to calculate the duration correctly across midnight.
                if ($endTime->lt($startTime)) {
                    $endTime->addDay();
                }

                // Calculate the difference directly from timestamps to avoid potential issues with diffInMinutes.
                // This ensures the duration is always a positive value.
                $diffInMinutes = ($endTime->getTimestamp() - $startTime->getTimestamp()) / 60;

                $breakMinutes = isset($day['break_minutes']) ? (int)$day['break_minutes'] : 0;

                $totalMinutes += ($diffInMinutes - $breakMinutes);
            }
        }

        return round($totalMinutes / 60, 2); // Returns the total in hours with two decimals
    }

    /**
     * Build work-year periods based on the employee's join date and assign
     * vacation logs to their corresponding period.
     */
    private function buildWorkYears($joinDate, $vacationLogs, ?Carbon $referenceDate = null): array
    {
        // Acepta tanto Carbon como string; normaliza a Carbon con fecha pura (sin hora)
        $joinDate = Carbon::parse($joinDate)->startOfDay();
        $now = $referenceDate
            ? Carbon::parse($referenceDate)->startOfDay()
            : Carbon::now()->startOfDay();

        $periodStart = $joinDate->copy();
        $yearNumber = 1;
        $workYears = [];

        while ($periodStart->lte($now)) {
            $periodEnd = $periodStart->copy()->addYear()->subDay()->startOfDay();
            if ($periodEnd->gt($now)) {
                $periodEnd = $now->copy();
            }

            $completedYearsAtStart = $yearNumber - 1;
            $maxDays = $this->getAnnualVacationDays($completedYearsAtStart);

            // Filter logs that fall within this work-year period
            $periodLogs = $vacationLogs->filter(function ($log) use ($periodStart, $periodEnd) {
                $logDate = Carbon::parse($log->date);
                return $logDate->between($periodStart, $periodEnd);
            })->values();

            // Accrued: positive contributions (earned, initial_balance, and positive manual adjustments)
            $accrued = $periodLogs->whereIn('type', ['earned', 'initial_balance'])->sum('days')
                + $periodLogs->where('type', 'manual_adjustment')->where('days', '>', 0)->sum('days');

            // Negative adjustments
            $negativeAdjustments = $periodLogs->where('type', 'manual_adjustment')->where('days', '<', 0)->sum('days');

            // Taken days (stored as negative values)
            $taken = abs($periodLogs->where('type', 'taken')->sum('days'));

            $workYears[] = [
                'year_number'        => $yearNumber,
                'start_date'         => $periodStart->toDateString(),
                'end_date'           => $periodEnd->toDateString(),
                'max_days_by_law'    => $maxDays,
                'accrued_days'       => round($accrued, 2),
                'negative_adjustments' => round(abs($negativeAdjustments), 2),
                'taken_days'         => round($taken, 2),
                'available_days'     => round($accrued + $negativeAdjustments - $taken, 2),
                'is_current'         => $periodEnd->isToday() || $periodEnd->isFuture(),
                'logs'               => $periodLogs,
            ];

            $periodStart = $periodEnd->copy()->addDay();
            $yearNumber++;
        }

        // Reverse: most recent period first
        return array_reverse($workYears);
    }

    /**
     * Devuelve el número de días de vacaciones anuales según los años de servicio cumplidos.
     * Basado en la Ley Federal del Trabajo de México (reforma "Vacaciones Dignas" 2023).
     */
    private function getAnnualVacationDays(int $completedYears): int
    {
        if ($completedYears >= 30) return 32;
        if ($completedYears >= 25) return 30;
        if ($completedYears >= 20) return 28;
        if ($completedYears >= 15) return 26;
        if ($completedYears >= 10) return 24;
        if ($completedYears >= 5) return 22;

        return 12 + (2 * $completedYears);
    }

    public function changeStatus(Request $request, User $user)
    {
        if ($user->is_active) {
            // Lógica para dar de baja
            $request->validate([
                'disabled_at' => 'required|date',
                'reason' => 'nullable|string|max:1000',
            ]);

            DB::transaction(function () use ($request, $user) {
                // Desvincular clientes
                Branch::where('account_manager_id', $user->id)->update(['account_manager_id' => null]);

                // Crear el log de baja
                TerminationLog::create([
                    'user_id' => $user->id,
                    'termination_date' => $request->disabled_at,
                    'reason' => $request->reason,
                    'terminated_by' => auth()->id(),
                ]);

                // Desactivar al usuario
                $user->update([
                    'is_active' => false,
                    'disabled_at' => $request->disabled_at,
                ]);
            });
        } else {
            // Lógica para reactivar
            DB::transaction(function () use ($user) {
                // Buscar el último log de baja que no haya sido reactivado
                $lastLog = TerminationLog::where('user_id', $user->id)
                    ->whereNull('reinstated_at')
                    ->latest('termination_date')
                    ->first();

                if ($lastLog) {
                    $lastLog->update(['reinstated_at' => now()]);
                }

                // Reactivar al usuario
                $user->update([
                    'is_active' => true,
                    'disabled_at' => null,
                ]);
            });
        }
    }

    /**
     * Activa o desactiva el modo rígido de horario para un empleado.
     * En modo rígido, el tiempo efectivo (pagado) sólo cuenta dentro del
     * horario establecido en su configuración de días de trabajo.
     */
    public function toggleRigidSchedule(Request $request, User $user)
    {
        $request->validate([
            'rigid_schedule' => 'required|boolean',
        ]);

        if ($user->employeeDetail) {
            $user->employeeDetail->update([
                'rigid_schedule' => $request->boolean('rigid_schedule'),
            ]);
        }

        return back();
    }

    public function getUnseenMessages()
    {
        $unseen_messages = ChMessage::where('to_id', auth()->id())->where('seen', 0)->get()->count();

        return response()->json(['count' => $unseen_messages]);
    }
}
