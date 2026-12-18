<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class SampleTrackingUnlockPermissionSeeder extends Seeder
{
    /**
     * Permiso para quitar el candado de edición de un seguimiento de muestra
     * eliminando su Orden de Venta vinculada.
     * Se ejecuta con: php artisan db:seed --class=SampleTrackingUnlockPermissionSeeder
     */
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(
            ['name' => 'Liberar edición de seguimientos de muestra', 'guard_name' => 'web'],
            ['module' => 'Seguimiento de muestras']
        );

        $superAdminRole = Role::where('name', 'Super Administrador')->first();
        if ($superAdminRole && ! $superAdminRole->hasPermissionTo($permission)) {
            $superAdminRole->givePermissionTo($permission);
        }
    }
}
