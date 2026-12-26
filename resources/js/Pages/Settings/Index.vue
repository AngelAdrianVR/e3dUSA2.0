<template>
    <AppLayout title="Configuraciones">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 py-8 space-y-6">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-2xl text-gray-800 dark:text-gray-200 leading-tight">
                        <i class="fa-solid fa-gear mr-2"></i>Configuraciones
                    </h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        Opciones globales del sistema. Los cambios aplican para todos los usuarios.
                    </p>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-slate-700 pb-2">
                    Órdenes de venta
                </h3>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div class="flex-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">Exigir evidencia fotográfica de solicitud de OC</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Al crear o editar una orden de venta con estatus "EN ESPERA DE OC", será obligatorio adjuntar
                            una fotografía o captura que respalde la solicitud de la orden de compra al cliente.
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                            Al desactivarla, la evidencia fotográfica será opcional.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 sm:pt-1">
                        <el-switch
                            :model-value="settings?.require_oce_request_evidence !== false"
                            :disabled="processing"
                            active-text="Activo"
                            inactive-text="Inactivo"
                            inline-prompt
                            @change="updateSetting('require_oce_request_evidence', $event)"
                        />
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-slate-700 pb-2">
                    Clientes y contactos
                </h3>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div class="flex-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">Permitir contactos repetidos entre áreas</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Al crear o editar un cliente, el sistema impide registrar el mismo teléfono o correo en más
                            de un contacto (por ejemplo, Comercial y Pagos). Activa esta opción para quitar ese candado y
                            permitir que una misma persona atienda varias áreas.
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                            Si está desactivada, los usuarios verán un mensaje indicándoles que contacten con Dirección
                            para que se les habilite la creación del cliente.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 sm:pt-1">
                        <el-switch
                            :model-value="!!settings?.allow_duplicate_contacts"
                            :disabled="processing"
                            active-text="Activo"
                            inactive-text="Inactivo"
                            inline-prompt
                            @change="updateSetting('allow_duplicate_contacts', $event)"
                        />
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-slate-700 pb-2">
                    Asistente IA
                </h3>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div class="flex-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">Asistente IA en el sidenav</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Al activarlo, hacer clic en el logo del menú lateral abre un chat de demostración de
                            Emblems AI. Desactívalo si prefieres que el logo no abra el asistente.
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                            El chat es una simulación: todavía no está conectado a un modelo de IA real.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 sm:pt-1">
                        <el-switch
                            :model-value="!!settings?.ai_assistant_enabled"
                            :disabled="processing"
                            active-text="Activo"
                            inactive-text="Inactivo"
                            inline-prompt
                            @change="updateSetting('ai_assistant_enabled', $event)"
                        />
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-slate-700 pb-2">
                    Desempeño y reconocimientos
                </h3>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div class="flex-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">Módulo de desempeño</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Activa los halos de los avatares, la Sala de mejores empleados y las medallas
                            en el perfil de cada usuario. Al desactivarlo, todo el módulo de desempeño
                            deja de mostrarse en la aplicación.
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                            Los Super Administradores conservan su distintivo VIP mientras el módulo esté activo.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 sm:pt-1">
                        <el-switch
                            :model-value="!!settings?.performance_features_enabled"
                            :disabled="processing"
                            active-text="Activo"
                            inactive-text="Inactivo"
                            inline-prompt
                            @change="updateSetting('performance_features_enabled', $event)"
                        />
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 shadow-sm rounded-lg border border-gray-200 dark:border-slate-700 p-5 space-y-4">
                <h3 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-slate-700 pb-2">
                    Facturación
                </h3>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 p-4 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                    <div class="flex-1">
                        <p class="font-semibold text-gray-800 dark:text-gray-100">Múltiples archivos PDF/XML por folio</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Permite subir varios archivos PDF y XML a una misma pre-factura o factura timbrada.
                            Si se desactiva, cada folio admite un PDF y un XML como máximo.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 sm:pt-1">
                        <el-switch
                            :model-value="!!settings?.allow_multiple_invoice_files"
                            :disabled="processing"
                            active-text="Activo"
                            inactive-text="Inactivo"
                            inline-prompt
                            @change="updateSetting('allow_multiple_invoice_files', $event)"
                        />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import { router } from "@inertiajs/vue3";
import { ElMessage } from "element-plus";

export default {
    name: "SettingsIndex",
    components: { AppLayout },
    props: {
        settings: {
            type: Object,
            default: () => ({}),
        },
    },
    data() {
        return {
            processing: false,
        };
    },
    methods: {
        updateSetting(key, value) {
            this.processing = true;

            router.put(
                route("settings.update", key),
                { value: value ? 1 : 0 },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => ElMessage.success("Configuración actualizada."),
                    onError: () => ElMessage.error("No se pudo actualizar la configuración."),
                    onFinish: () => {
                        this.processing = false;
                    },
                }
            );
        },
    },
};
</script>
