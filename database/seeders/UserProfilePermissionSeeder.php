<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class UserProfilePermissionSeeder extends Seeder
{
    /**
     * Permiso para consultar el perfil de cualquier usuario (no solo el propio).
     * Se ejecuta con: php artisan db:seed --class=UserProfilePermissionSeeder
     */
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(
            ['name' => 'Ver perfiles de personal', 'guard_name' => 'web'],
            ['module' => 'Personal']
        );

        $superAdminRole = Role::where('name', 'Super Administrador')->first();
        if ($superAdminRole && ! $superAdminRole->hasPermissionTo($permission)) {
            $superAdminRole->givePermissionTo($permission);
        }
    }
}
