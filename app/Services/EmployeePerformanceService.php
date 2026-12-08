<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\DesignOrder;
use App\Models\PerformanceAward;
use App\Models\ProductionTask;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Calcula el desempeño mensual por categoría y administra las medallas
 * históricas del programa "Sala de mejores empleados".
 *
 * Categorías:
 *  - production: minutos trabajados en tareas terminadas + puntualidad - merma.
 *  - sales: monto de órdenes autorizadas en el mes (USD convertido a MXN).
 *  - design: diseños terminados + bono por rapidez y entrega a tiempo.
 */
class EmployeePerformanceService
{
    public const CATEGORY_PRODUCTION = 'production';
    public const CATEGORY_SALES = 'sales';
    public const CATEGORY_DESIGN = 'design';

    public const CATEGORIES = [
        self::CATEGORY_PRODUCTION => 'Producción',
        self::CATEGORY_SALES => 'Ventas',
        self::CATEGORY_DESIGN => 'Diseño',
    ];

    public const PRODUCTION_ROLES = ['Auxiliar de producción', 'Jefe de producción', 'Samuel'];
    public const SALES_ROLES = ['Vendedor'];
    public const DESIGN_ROLES = ['Diseñador', 'Jefe de Diseño'];

    /**
     * Rol que recibe el halo de diamantes (usuario VIP).
     */
    public const VIP_ROLE = 'Super Administrador';

    /**
     * Minutos objetivo para terminar un diseño. A partir de aquí se considera
     * que el trabajo tomó el tiempo esperado (el bono por rapidez se reduce).
     */
    private const DESIGN_EXPECTED_MINUTES = 240;

    /**
     * Piso de tiempo por diseño para evitar que un registro con tiempos
     * irreales (por ejemplo, terminado en segundos) genere puntos de rapidez.
     */
    private const DESIGN_MINUTES_FLOOR = 30;

    /**
     * Diseños por día que reciben el bono completo de rapidez. Los demás
     * conservan una fracción, evitando que se acumulen puntos artificialmente.
     */
    private const DESIGN_SPEED_BONUS_PER_DAY = 2;

    public function enabled(): bool
    {
        return Setting::getBool(Setting::PERFORMANCE_FEATURES_ENABLED, true);
    }

    public function isVip(User $user): bool
    {
        return $user->hasRole(self::VIP_ROLE);
    }

    /**
     * Sincroniza las medallas del mes actual como máximo una vez por hora.
     */
    public function syncCurrentMonthIfStale(): void
    {
        if (! $this->enabled()) {
            return;
        }

        // El mes en curso se refresca cada hora y el anterior se cierra una vez
        // por semana, para conservar el historial aunque el planificador no se
        // ejecute.
        $current = now()->startOfMonth();

        foreach ([[$current, 3600], [$current->copy()->subMonth(), 604800]] as [$month, $ttl]) {
            $key = 'performance:sync:' . $month->format('Y-m');

            if (Cache::add($key, true, $ttl)) {
                $this->syncMonth($month);
            }
        }
    }

    /**
     * Recalcula y guarda los tres primeros lugares del mes y categoría.
     */
    public function syncMonth(Carbon $month): void
    {
        if (! $this->enabled()) {
            return;
        }

        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        foreach (array_keys(self::CATEGORIES) as $category) {
            $winners = $this->rankings($category, $start, $end)
                ->filter(fn (array $row) => $row['points'] > 0)
                ->take(3)
                ->values();

            DB::transaction(function () use ($category, $start, $winners) {
                PerformanceAward::query()
                    ->where('category', $category)
                    ->where('year', $start->year)
                    ->where('month', $start->month)
                    ->delete();

                foreach ($winners as $index => $winner) {
                    PerformanceAward::create([
                        'user_id' => $winner['id'],
                        'user_name' => $winner['name'],
                        'category' => $category,
                        'year' => $start->year,
                        'month' => $start->month,
                        'position' => $index + 1,
                        'points' => $winner['points'],
                    ]);
                }
            });
        }
    }

    /**
     * Ranking de una categoría para el periodo indicado.
     *
     * @return Collection<int, array{id:int,name:string,points:int,profile_photo_url:?string}>
     */
    public function rankings(string $category, Carbon $start, Carbon $end): Collection
    {
        return match ($category) {
            self::CATEGORY_PRODUCTION => $this->productionRankings($start, $end),
            self::CATEGORY_SALES => $this->salesRankings($start, $end),
            self::CATEGORY_DESIGN => $this->designRankings($start, $end),
            default => collect(),
        };
    }

    /**
     * Usuarios con alguno de los roles indicados. Se ignoran los roles que no
     * existan en la instalación para no romper el módulo.
     */
    private function usersWithRoles(array $roles): Collection
    {
        $existing = Role::query()->whereIn('name', $roles)->pluck('name')->all();

        if (empty($existing)) {
            return collect();
        }

        return User::role($existing)->get(['id', 'name', 'profile_photo_path']);
    }

    private function productionRankings(Carbon $start, Carbon $end): Collection
    {
        $existingRoles = Role::query()->whereIn('name', self::PRODUCTION_ROLES)->pluck('name')->all();

        if (empty($existingRoles)) {
            return collect();
        }

        $users = User::role($existingRoles)
            ->whereHas('employeeDetail')
            ->with('employeeDetail:id,user_id')
            ->get(['id', 'name', 'profile_photo_path']);

        if ($users->isEmpty()) {
            return collect();
        }

        $detailIds = $users->pluck('employeeDetail.id')->filter()->values();

        $attendanceByDetail = Attendance::query()
            ->whereIn('employee_detail_id', $detailIds)
            ->where('type', 'entry')
            ->whereBetween('timestamp', [$start, $end])
            ->get(['employee_detail_id', 'timestamp', 'late_minutes'])
            ->groupBy('employee_detail_id');

        $tasksByUser = ProductionTask::query()
            ->with('production:id,scrap')
            ->whereIn('operator_id', $users->pluck('id'))
            ->where('status', 'Terminada')
            ->whereNotNull('started_at')
            ->whereBetween('finished_at', [$start, $end])
            ->get(['id', 'operator_id', 'production_id', 'started_at', 'finished_at'])
            ->groupBy('operator_id');

        return $users->map(function (User $user) use ($attendanceByDetail, $tasksByUser) {
            $tasks = $tasksByUser->get($user->id, collect());

            $minutes = (int) $tasks->sum(function (ProductionTask $task) {
                $seconds = $task->finished_at->timestamp - $task->started_at->timestamp;

                return $seconds > 0 ? intdiv($seconds, 60) : 0;
            });

            $checkIns = $attendanceByDetail->get($user->employeeDetail?->id, collect());
            $punctuality = $checkIns->sum(fn ($row) => (int) $row->late_minutes > 0 ? -10 : 10);

            $scrapPoints = $tasks
                ->groupBy(fn (ProductionTask $task) => $task->finished_at->format('Y-m-d'))
                ->sum(function (Collection $dayTasks) {
                    $scrap = (int) $dayTasks->sum(fn (ProductionTask $task) => (int) ($task->production?->scrap ?? 0));

                    return $scrap > 0 ? -$scrap : 1;
                });

            return [
                'id' => $user->id,
                'name' => $user->name,
                'profile_photo_url' => $user->profile_photo_url,
                'points' => max(0, (int) $minutes + (int) $punctuality + (int) $scrapPoints),
            ];
        })->sortByDesc('points')->values();
    }

    private function salesRankings(Carbon $start, Carbon $end): Collection
    {
        $users = $this->usersWithRoles(self::SALES_ROLES);

        if ($users->isEmpty()) {
            return collect();
        }

        $salesByUser = Sale::query()
            ->whereNotNull('authorized_at')
            ->whereBetween('authorized_at', [$start, $end])
            ->whereIn('user_id', $users->pluck('id'))
            ->get(['id', 'user_id', 'authorized_at', 'total_amount', 'currency'])
            ->groupBy('user_id');

        return $users->map(function (User $user) use ($salesByUser) {
            $total = $salesByUser->get($user->id, collect())
                ->sum(fn (Sale $sale) => $sale->currency === 'USD' ? $sale->total_amount * 20 : $sale->total_amount);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'profile_photo_url' => $user->profile_photo_url,
                'points' => (int) round($total),
            ];
        })->sortByDesc('points')->values();
    }

    private function designRankings(Carbon $start, Carbon $end): Collection
    {
        $users = $this->usersWithRoles(self::DESIGN_ROLES);

        if ($users->isEmpty()) {
            return collect();
        }

        $ordersByUser = DesignOrder::query()
            ->with('pauses')
            ->whereIn('designer_id', $users->pluck('id'))
            ->where('status', 'Terminada')
            ->whereNotNull('started_at')
            ->whereNotNull('finished_at')
            ->whereBetween('finished_at', [$start, $end])
            ->get(['id', 'designer_id', 'started_at', 'finished_at', 'due_date'])
            ->groupBy('designer_id');

        return $users->map(function (User $user) use ($ordersByUser) {
            $orders = $ordersByUser->get($user->id, collect())
                ->sortBy(fn (DesignOrder $order) => $order->finished_at->timestamp);

            $points = 0;
            $finishedPerDay = [];

            foreach ($orders as $order) {
                $day = $order->finished_at->format('Y-m-d');
                $finishedPerDay[$day] = ($finishedPerDay[$day] ?? 0) + 1;

                $fullSpeedBonus = $finishedPerDay[$day] <= self::DESIGN_SPEED_BONUS_PER_DAY;
                $points += $this->designOrderPoints($order, $fullSpeedBonus);
            }

            return [
                'id' => $user->id,
                'name' => $user->name,
                'profile_photo_url' => $user->profile_photo_url,
                'points' => $points,
            ];
        })->sortByDesc('points')->values();
    }

    /**
     * Puntos de una orden de diseño terminada.
     *
     * - 30 puntos base por diseño terminado.
     * - Hasta 40 puntos adicionales por rapidez: entre menos tiempo activo
     *   (descontando pausas), mayor el bono.
     * - 10 puntos si se entregó antes de la fecha compromiso.
     *
     * Salvaguardas: se ignoran registros de menos de 10 minutos (tiempos
     * imposibles), el tiempo se mide con un piso de 30 minutos y solo los
     * primeros diseños del día reciben el bono completo de rapidez.
     */
    public function designOrderPoints(DesignOrder $order, bool $fullSpeedBonus = true): int
    {
        if (! $order->started_at || ! $order->finished_at) {
            return 0;
        }

        $seconds = $order->getActiveTimeInSeconds();

        if ($seconds < 600) {
            return 0;
        }

        $actualMinutes = max($seconds / 60, self::DESIGN_MINUTES_FLOOR);
        $efficiency = min(1, self::DESIGN_EXPECTED_MINUTES / $actualMinutes);
        $speedBonus = (int) round(40 * $efficiency);

        if (! $fullSpeedBonus) {
            $speedBonus = (int) round($speedBonus * 0.35);
        }

        $onTimeBonus = $order->due_date && $order->finished_at->lte($order->due_date) ? 10 : 0;

        return 30 + $speedBonus + $onTimeBonus;
    }

    /**
     * Medallas del mes indicado: user_id => datos de la medalla.
     *
     * @return array<int, array{category:string,position:int,medal:string,points:int}>
     */
    public function halosForMonth(Carbon $month): array
    {
        if (! $this->enabled()) {
            return [];
        }

        return PerformanceAward::query()
            ->where('year', $month->year)
            ->where('month', $month->month)
            ->get(['user_id', 'category', 'position', 'points'])
            ->mapWithKeys(fn (PerformanceAward $award) => [
                $award->user_id => [
                    'category' => $award->category,
                    'position' => $award->position,
                    'medal' => $award->medalKey(),
                    'points' => $award->points,
                ],
            ])
            ->all();
    }

    /**
     * Halos para pintar avatares en listados: incluye a los Super
     * Administradores con su distintivo VIP además de las medallas del mes.
     *
     * @return array<int, array{medal:string,category:?string,position:?int,points?:int}>
     */
    public function avatarHalosForMonth(Carbon $month): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $halos = $this->halosForMonth($month);

        $adminRole = Role::query()->where('name', self::VIP_ROLE)->first();

        if ($adminRole) {
            User::role(self::VIP_ROLE)
                ->pluck('id')
                ->each(function ($id) use (&$halos) {
                    $halos[$id] ??= [
                        'medal' => 'diamond',
                        'category' => null,
                        'position' => null,
                        'points' => 0,
                    ];
                });
        }

        return $halos;
    }

    /**
     * Halo del usuario para el avatar: VIP para Super Administrador o la
     * medalla del mes en curso.
     *
     * @return array{medal:string,category:?string,position:?int}|null
     */
    public function haloForUser(User $user, Carbon $month): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        if ($this->isVip($user)) {
            return ['medal' => 'diamond', 'category' => null, 'position' => null];
        }

        $halos = $this->halosForMonth($month);

        return $halos[$user->id] ?? null;
    }

    /**
     * Historial disponible para el filtro por mes, del más reciente al más antiguo.
     *
     * @return array<int, array{value:string,label:string}>
     */
    public function availableMonths(): array
    {
        $periods = PerformanceAward::query()
            ->selectRaw('year, month')
            ->distinct()
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        $current = now()->startOfMonth();
        $months = $periods->map(fn ($row) => Carbon::create((int) $row->year, (int) $row->month, 1));

        if (! $months->contains(fn (Carbon $month) => $month->isSameMonth($current))) {
            $months->prepend($current);
        }

        return $months
            ->sortByDesc(fn (Carbon $month) => $month->format('Y-m'))
            ->map(fn (Carbon $month) => [
                'value' => $month->format('Y-m'),
                'label' => ucfirst($month->isoFormat('MMMM [de] YYYY')),
            ])
            ->values()
            ->all();
    }

    /**
     * Sala de mejores empleados: tres primeros lugares por categoría del mes.
     *
     * @return array<string, array{label:string,winners:array<int, array<string, mixed>>}>
     */
    public function hallOfFame(Carbon $month): array
    {
        $awards = PerformanceAward::query()
            ->with(['user:id,name,profile_photo_path,is_active'])
            ->where('year', $month->year)
            ->where('month', $month->month)
            ->orderBy('category')
            ->orderBy('position')
            ->get()
            ->groupBy('category');

        $result = [];

        foreach (self::CATEGORIES as $category => $label) {
            $result[$category] = [
                'label' => $label,
                'winners' => $awards->get($category, collect())
                    ->map(fn (PerformanceAward $award) => [
                        'id' => $award->user_id,
                        'name' => $award->user?->name ?? $award->user_name,
                        'profile_photo_url' => $award->user?->profile_photo_url,
                        'is_active' => (bool) $award->user?->is_active,
                        'position' => $award->position,
                        'medal' => $award->medalKey(),
                        'points' => $award->points,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return $result;
    }

    /**
     * Medallas acumuladas de un usuario para la pestaña de desempeño.
     *
     * @return array{gold:int,silver:int,bronze:int,total:int,items:array<int, array<string, mixed>>}|null
     */
    public function medalsForUser(User $user): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $awards = PerformanceAward::query()
            ->where('user_id', $user->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderBy('position')
            ->get();

        $counts = ['gold' => 0, 'silver' => 0, 'bronze' => 0];

        $items = $awards->map(function (PerformanceAward $award) use (&$counts) {
            $medal = $award->medalKey();
            $counts[$medal]++;

            return [
                'medal' => $medal,
                'position' => $award->position,
                'category' => $award->category,
                'category_label' => self::CATEGORIES[$award->category] ?? $award->category,
                'period' => $award->periodKey(),
                'label' => ucfirst(Carbon::create($award->year, $award->month, 1)->isoFormat('MMMM [de] YYYY')),
                'points' => $award->points,
            ];
        })->values()->all();

        return [
            'gold' => $counts['gold'],
            'silver' => $counts['silver'],
            'bronze' => $counts['bronze'],
            'total' => $awards->count(),
            'items' => $items,
        ];
    }
}
