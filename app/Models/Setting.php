<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    /**
     * Permite repetir el mismo teléfono/correo en contactos de distintas áreas
     * al crear o editar un cliente.
     */
    public const ALLOW_DUPLICATE_CONTACTS = 'allow_duplicate_contacts';

    /**
     * Permite subir varios archivos PDF/XML a una pre-factura o factura.
     * Si está desactivado, cada folio admite un PDF y un XML como máximo.
     */
    public const ALLOW_MULTIPLE_INVOICE_FILES = 'allow_multiple_invoice_files';

    /**
     * Muestra el asistente IA simulado al hacer clic en el logo del sidenav.
     */
    public const AI_ASSISTANT_ENABLED = 'ai_assistant_enabled';

    /**
     * Activa el módulo de desempeño: halos en los avatares, Sala de mejores
     * empleados y medallas en el perfil de cada usuario.
     */
    public const PERFORMANCE_FEATURES_ENABLED = 'performance_features_enabled';

    /**
     * Exige evidencia fotografica de la solicitud de OC al crear/editar una
     * orden de venta que quede en espera de orden de compra.
     */
    public const REQUIRE_OCE_REQUEST_EVIDENCE = 'require_oce_request_evidence';

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = static::get($key);

        return $value === null ? $default : (bool) $value;
    }

    public static function set(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
