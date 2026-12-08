<template>
    <div class="relative h-full p-6 transition-colors duration-300 bg-white rounded-2xl shadow-lg dark:bg-gray-800 border-2 border-amber-400 dark:border-amber-500/70">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h3 class="text-xl font-bold text-gray-800 dark:text-white">
                    <i class="fa-solid fa-file-circle-exclamation text-amber-500 mr-2"></i>
                    Pendientes de facturación
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                    Tienes {{ items.length }} documento(s) por revisar. Aprueba la pre-factura o confirma la entrega de la factura timbrada.
                </p>
            </div>
            <button
                type="button"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
                @click="$emit('show-production')">
                <i class="fa-solid fa-chart-column mr-1"></i> Ver órdenes de producción
            </button>
        </div>

        <div class="space-y-2 max-h-[350px] overflow-auto pr-1">
            <div
                v-for="item in items"
                :key="item.id"
                class="rounded-lg border p-3 transition-colors"
                :class="item.kind === 'pre_invoice'
                    ? 'border-amber-300 dark:border-amber-500/60 bg-amber-50 dark:bg-amber-900/20'
                    : 'border-emerald-300 dark:border-emerald-500/60 bg-emerald-50 dark:bg-emerald-900/20'">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-sm text-gray-800 dark:text-gray-100">{{ item.folio }}</span>
                            <el-tag size="small" :type="item.kind === 'pre_invoice' ? 'warning' : 'success'" effect="plain">
                                {{ item.kind_label }}
                            </el-tag>
                        </div>
                        <p class="text-xs text-gray-700 dark:text-gray-300 mt-1 truncate">
                            <span class="font-mono font-semibold">{{ item.document_folio }}</span>
                            <span v-if="item.client"> · {{ item.client }}</span>
                        </p>
                        <p v-if="item.branch" class="text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ item.branch }}</p>
                    </div>

                    <div class="shrink-0 flex flex-col items-end gap-1">
                        <button
                            type="button"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg text-white transition-colors"
                            :class="item.kind === 'pre_invoice'
                                ? 'bg-amber-600 hover:bg-amber-700'
                                : 'bg-emerald-600 hover:bg-emerald-700'"
                            @click="goToSale(item)">
                            <i :class="item.kind === 'pre_invoice' ? 'fa-solid fa-file-invoice' : 'fa-solid fa-file-invoice-dollar'" class="mr-1"></i>
                            {{ item.kind === 'pre_invoice' ? 'Revisar pre-factura' : 'Revisar factura e informar entrega' }}
                        </button>
                        <span class="text-[10px] text-gray-400">{{ formatDate(item.updated_at) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { router } from '@inertiajs/vue3';

export default {
    name: 'PendingInvoiceReviews',
    emits: ['show-production'],
    props: {
        items: {
            type: Array,
            default: () => [],
        },
    },
    methods: {
        goToSale(item) {
            // Siempre abre el detalle de la venta en la pestaña de información
            // fiscal, donde el vendedor revisa y confirma el documento.
            router.visit(route('sales.show', { sale: item.sale_id, tab: 'fiscal' }));
        },
        formatDate(value) {
            if (!value) return '';
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return '';

            return date.toLocaleDateString('es-MX', {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
            });
        },
    },
};
</script>
