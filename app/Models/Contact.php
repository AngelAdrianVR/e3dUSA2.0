<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Contact extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'prefix', // ing. Lic. Admin.
        'charge',
        'area', // Comercial, Finanzas o Pagos
        'birthdate',
        'is_primary',
        'contactable_id',
    ];

    /**
     * Obtiene el modelo padre al que pertenece el contacto (Branch, Customer, etc.).
     */
    public function contactable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Obtiene los detalles (teléfonos, emails) del contacto.
     */
    public function details()
    {
        return $this->hasMany(ContactDetail::class);
    }

    /**
     * Reasigna las referencias externas del contacto (órdenes de diseño,
     * autorizaciones, ventas y seguimientos de muestra) antes de eliminarlo,
     * para que esos documentos sigan funcionando y no fallen las llaves foráneas.
     *
     * @param  int|null  $replacementContactId  Contacto que heredará las referencias.
     * @return bool False cuando el contacto no puede eliminarse sin perder histórico
     *              (tiene autorizaciones y no hay un contacto de reemplazo).
     */
    public function detachReferences(?int $replacementContactId = null): bool
    {
        // Las autorizaciones de diseño no admiten nulos: sin reemplazo se conserva
        // el contacto para no perder el histórico de autorizaciones.
        if ($replacementContactId === null && DesignAuthorization::where('contact_id', $this->id)->exists()) {
            return false;
        }

        DesignOrder::where('contact_id', $this->id)->update(['contact_id' => $replacementContactId]);
        Sale::where('contact_id', $this->id)->update(['contact_id' => $replacementContactId]);
        SampleTracking::where('contact_id', $this->id)->update(['contact_id' => $replacementContactId]);

        if ($replacementContactId !== null) {
            DesignAuthorization::where('contact_id', $this->id)->update(['contact_id' => $replacementContactId]);
        }

        // Las compras guardan el contacto del proveedor: no se reasignan a un
        // contacto de cliente, solo se desvinculan.
        Purchase::where('contact_id', $this->id)->update(['contact_id' => null]);

        return true;
    }
}
