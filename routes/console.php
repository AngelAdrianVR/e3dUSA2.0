<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Actualiza los precios especiales y de base que tengan un año o mas sin actualizar
Schedule::command('prices:update-annual')->dailyAt('01:00');

// revisa tareas y eventos del calendario y avisa los que esten a un dia de suceder y los que ya estan en el dia asignado
Schedule::command('app:send-calendar-reminders')->dailyAt('06:00');

// revisa cotizaciones que no han tenido respuesta 3 dias o mas despues de haberse creado
Schedule::command('quotations:check-pending')->dailyAt('06:00');

// Cierra la nómina semanal actual y abre la siguiente cada jueves a las 11:00 PM
Schedule::command('app:manage-weekly-payroll')->thursdays()->at('23:00');

// Otorga las vacaciones proporcionales a cada empleado activo.
Schedule::command('app:grant-weekly-vacations')->weeklyOn(5, '01:00'); // Cada viernes a la 1:00 AM

// Ejecuta el backup de la base de datos todos los días a la 1:00 AM.
Schedule::command('app:backup-database')->daily()->at('01:00');

// Ejecuta el backup de los medios los días 1 y 15 de cada mes a las 2:00 AM.
// Schedule::command('app:backup-media')->twiceMonthly(1, 15, '02:00');

// Revisa las facturas vencidas y manda una notificacion al creador. se ejecuta diario a la 1:00 AM.
Schedule::command('invoices:check-overdue')->daily()->at('01:00');

// Ejecuta el comando para notificar clientes inactivos todos los días a las 6:00 AM
Schedule::command('clients:notify-inactive')->dailyAt('06:00');

// Elimina notificaciones de más de 30 días de creadas
Schedule::command('notifications:clear-old')->daily()->at('01:00');

// Notifica reposición de stock a usuarios clave (Super Admin, Almacén, Compras, etc.)
// Se ejecuta una vez por semana (viernes a las 1:00 AM).
Schedule::command('app:stock-reposition')->weeklyOn(5, '01:00');
// Notifica diariamente a los responsables de tareas de proyectos que están a 3 días o menos de vencer (o vencidas).
Schedule::command('app:notify-due-project-tasks')->dailyAt('07:00');

// Mantiene actualizadas las medallas de desempeño del mes en curso y cierra el mes anterior.
Schedule::command('performance:sync-awards')->dailyAt('23:50');