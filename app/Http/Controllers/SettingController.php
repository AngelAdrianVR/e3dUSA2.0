<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingController extends Controller
{
    /**
     * Configuraciones administrables desde la pantalla de Configuraciones.
     * El valor indicado se usa cuando todavía no existe el registro.
     */
    private const EDITABLE_SETTINGS = [
        Setting::ALLOW_DUPLICATE_CONTACTS => false,
        Setting::ALLOW_MULTIPLE_INVOICE_FILES => true,
        Setting::AI_ASSISTANT_ENABLED => true,
        Setting::PERFORMANCE_FEATURES_ENABLED => true,
        Setting::REQUIRE_OCE_REQUEST_EVIDENCE => true,
    ];

    /**
     * Pantalla de configuraciones generales del sistema.
     */
    public function index(Request $request)
    {
        abort_unless(
            $request->user()?->hasPermissionTo('Ver configuraciones'),
            403,
            'No tienes permiso para ver las configuraciones.'
        );

        return Inertia::render('Settings/Index', [
            'settings' => collect(self::EDITABLE_SETTINGS)
                ->map(fn (bool $default, string $key) => Setting::getBool($key, $default))
                ->all(),
        ]);
    }

    public function update(Request $request, string $key)
    {
        abort_unless(
            $request->user()?->hasPermissionTo('Ver configuraciones'),
            403,
            'No tienes permiso para modificar las configuraciones.'
        );

        abort_unless(array_key_exists($key, self::EDITABLE_SETTINGS), 404);

        $validated = $request->validate([
            'value' => ['required', 'boolean'],
        ]);

        Setting::set($key, $validated['value'] ? '1' : '0');

        return back()->with('success', 'Configuración actualizada correctamente.');
    }
}
