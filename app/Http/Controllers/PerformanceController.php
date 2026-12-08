<?php

namespace App\Http\Controllers;

use App\Services\EmployeePerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PerformanceController extends Controller
{
    public function __construct(private EmployeePerformanceService $performance)
    {
    }

    /**
     * Sala de mejores empleados: tres primeros lugares por categoría y mes.
     * Cualquier usuario autenticado puede consultar el historial.
     */
    public function hallOfFame(Request $request)
    {
        abort_unless(
            $this->performance->enabled(),
            404,
            'El módulo de desempeño está desactivado.'
        );

        $this->performance->syncCurrentMonthIfStale();

        $month = $this->resolveMonth($request->input('month'));

        return Inertia::render('Performance/HallOfFame', [
            'months' => $this->performance->availableMonths(),
            'selectedMonth' => $month->format('Y-m'),
            'periodLabel' => ucfirst($month->isoFormat('MMMM [de] YYYY')),
            'currentMonth' => now()->format('Y-m'),
            'categories' => $this->performance->hallOfFame($month),
        ]);
    }

    private function resolveMonth(?string $value): Carbon
    {
        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value . '-01')->startOfMonth();
        }

        return now()->startOfMonth();
    }
}
