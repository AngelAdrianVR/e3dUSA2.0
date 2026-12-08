<?php

namespace App\Console\Commands;

use App\Services\EmployeePerformanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncPerformanceAwards extends Command
{
    protected $signature = 'performance:sync-awards {--month= : Mes a recalcular en formato YYYY-MM}';

    protected $description = 'Recalcula las medallas de desempeño del mes indicado (o del mes actual y el anterior)';

    public function handle(EmployeePerformanceService $performance): int
    {
        if (! $performance->enabled()) {
            $this->warn('El módulo de desempeño está desactivado en Configuraciones.');

            return self::SUCCESS;
        }

        $months = [];

        if ($this->option('month')) {
            $value = (string) $this->option('month');

            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
                $this->error('El mes debe tener el formato YYYY-MM.');

                return self::FAILURE;
            }

            $months[] = Carbon::createFromFormat('Y-m-d', $value . '-01')->startOfMonth();
        } else {
            $months[] = now()->startOfMonth()->subMonth();
            $months[] = now()->startOfMonth();
        }

        foreach ($months as $month) {
            $performance->syncMonth($month);
            $this->info('Medallas sincronizadas para ' . $month->isoFormat('MMMM [de] YYYY') . '.');
        }

        return self::SUCCESS;
    }
}
