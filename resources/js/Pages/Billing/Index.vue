<template>
    <AppLayout title="Dashboard de Cobranza">
        <div class="flex justify-between items-center mb-6 max-w-[100em] mx-auto sm:px-6 lg:px-8 pt-7">
            <h2 class="font-semibold text-2xl text-gray-800 dark:text-gray-200 leading-tight">
                Panel de Control de Facturación <br>
                <small class="font-thin italic">Todas las notificaciones de facturación serán recibidas por el personal con rol "Cobranza"</small>
            </h2>

            <!-- Botón de Reportes (Abre Modal) -->
            <div class="flex items-center space-x-3">
                <el-button type="primary" size="small" @click="reportModalVisible = true">
                    <i class="fa-solid fa-file-excel mr-2"></i> Generar Reporte
                </el-button>
            </div>
        </div>

        <div class="pb-7">
            <div class="max-w-[101rem] mx-auto sm:px-6 lg:px-8 space-y-6">
                
                <!-- Sección de KPIs (Clicables) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- KPI 1: Pendientes Pre-factura -->
                    <div @click="filterByKpi('pending_pre_invoice')" 
                         class="bg-white dark:bg-slate-900 rounded-lg shadow-sm p-6 border-l-4 border-amber-500 cursor-pointer hover:shadow-md transition-all relative overflow-hidden group">
                        
                        <!-- Alerta Visual -->
                        <span v-if="kpis.total_pending_pre_invoice > 0" class="absolute top-4 right-4 flex h-3 w-3">
                          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                          <span class="relative inline-flex rounded-full h-3 w-3 bg-amber-500"></span>
                        </span>

                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-amber-100 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 mr-4 group-hover:scale-110 transition-transform">
                                <i class="fa-solid fa-file-invoice text-2xl"></i>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">Requieren Pre-factura</p>
                                <p class="text-3xl font-bold text-gray-800 dark:text-gray-200">{{ kpis.total_pending_pre_invoice }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- KPI 2: Pendientes Timbrado -->
                    <div @click="filterByKpi('pending_stamping')" 
                         class="bg-white dark:bg-slate-900 rounded-lg shadow-sm p-6 border-l-4 border-rose-500 cursor-pointer hover:shadow-md transition-all relative overflow-hidden group">
                        
                         <!-- Alerta Visual -->
                        <span v-if="kpis.total_pending_stamping > 0" class="absolute top-4 right-4 flex h-3 w-3">
                          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                          <span class="relative inline-flex rounded-full h-3 w-3 bg-rose-500"></span>
                        </span>

                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-rose-100 dark:bg-rose-900/30 text-rose-600 dark:text-rose-400 mr-4 group-hover:scale-110 transition-transform">
                                <i class="fa-solid fa-stamp text-2xl"></i>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">Requieren Timbrado</p>
                                <p class="text-3xl font-bold text-gray-800 dark:text-gray-200">{{ kpis.total_pending_stamping }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- KPI 3: Timbradas -->
                    <div @click="filterByKpi('stamped_month')" 
                         class="bg-white dark:bg-slate-900 rounded-lg shadow-sm p-6 border-l-4 border-emerald-500 cursor-pointer hover:shadow-md transition-all group">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 mr-4 group-hover:scale-110 transition-transform">
                                <i class="fa-solid fa-check-double text-2xl"></i>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">Timbradas (Mes Seleccionado)</p>
                                <p class="text-3xl font-bold text-gray-800 dark:text-gray-200">{{ kpis.total_stamped_month }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECCIÓN: SOLICITUDES DE FACTURACIÓN (solo si hay pendientes) -->
                <div v-if="billingRequests?.length" class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6 border border-gray-100 dark:border-gray-800 uppercase">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                        <h3 class="text-xl font-bold text-gray-700 dark:text-gray-300">
                            <i class="fa-solid fa-triangle-exclamation text-amber-500 mr-2"></i>
                           Ordenes de venta con solicitudes de facturación
                           
                        </h3>
                        <el-tag size="small" type="warning" effect="plain">{{ billingRequests?.length }} pendiente(s)</el-tag>
                    </div>

                    <div v-if="billingRequests?.length" class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full whitespace-nowrap text-xs uppercase">
                            <thead class="bg-gray-50 dark:bg-slate-800">
                                <tr class="text-left font-bold text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                    <th class="py-3 px-2">OV</th>
                                    <th class="py-3 px-2">Pre-factura</th>
                                    <th class="py-3 px-2">Razón Social</th>
                                    <th class="py-3 px-2">Estatus OV</th>
                                    <th class="py-3 px-2 text-center">Solicitud</th>
                                    <th class="py-3 px-2">Motivo</th>
                                    <th class="py-3 px-2">Solicitado</th>
                                    <th class="py-3 px-2">Vendedor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="request in billingRequests" :key="request.id"
                                    @click="openDetailsModal(request.sale)"
                                    :class="request.request_type === 'cancellation'
                                        ? 'bg-red-50/80 hover:bg-red-100 dark:bg-red-900/20 dark:hover:bg-red-900/30 cursor-pointer transition-colors'
                                        : 'hover:bg-amber-50/60 cursor-pointer dark:hover:bg-slate-800/50 transition-colors'">
                                    <td class="px-2 py-3 font-semibold text-indigo-600 dark:text-indigo-400">
                                        {{ request.sale?.type === 'muestra' ? 'OM-' : 'OV-' }}{{ request.sale?.id }}
                                        <i v-if="request.request_type === 'cancellation'" class="fa-solid fa-file-circle-xmark text-red-500 ml-1"></i>
                                    </td>
                                    <td class="px-2 py-3 font-mono text-gray-700 dark:text-gray-300">
                                        {{ request.folio }}
                                    </td>
                                    <td class="px-2 py-3 text-gray-700 dark:text-gray-300 font-medium">
                                        {{ request.sale?.branch?.parent?.name || request.sale?.branch?.name || 'N/A' }}
                                    </td>
                                    <td class="px-2 py-3">
                                        <el-tag size="small" :type="getGeneralStatusType(request.sale?.status)" effect="plain">{{ request.sale?.status }}</el-tag>
                                    </td>
                                    <td class="px-2 py-3 text-center">
                                        <el-tag size="small" :type="request.request_type === 'cancellation' ? 'danger' : getPreInvoiceStatusType(request.status)">
                                            {{ request.status }}
                                        </el-tag>
                                    </td>
                                    <td class="px-2 py-3 max-w-[260px] truncate text-gray-600 dark:text-gray-400" :title="request.review_reason">
                                        {{ request.review_reason || '-' }}
                                    </td>
                                    <td class="px-2 py-3 text-gray-600 dark:text-gray-400">
                                        {{ formatDateTime(request.stamping_requested_at || request.reviewed_at || request.updated_at) }}
                                    </td>
                                    <td class="px-2 py-3 text-gray-600 dark:text-gray-400">
                                        {{ request.sale?.user?.name || 'N/A' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Contenedor Principal (Tabla) -->
                <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6 border border-gray-100 dark:border-gray-800">
                    
                    <!-- Filtros -->
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 space-y-4 md:space-y-0 gap-4">
                        
                        <!-- Búsqueda General -->
                        <div class="w-full md:w-1/3">
                            <el-input
                                v-model="filters.search"
                                placeholder="Buscar por folio (OV-5753), Razón social o Sucursal..."
                                clearable
                                @input="debouncedSearch"
                                :prefix-icon="'Search'"
                            >
                                <template #prefix>
                                    <i class="fa-solid fa-magnifying-glass text-gray-400"></i>
                                </template>
                            </el-input>
                        </div>

                        <!-- Agrupación de Filtros Derechos -->
                        <div class="w-full md:w-auto flex flex-col md:flex-row items-center space-y-3 md:space-y-0 space-x-0 md:space-x-3">
                            
                            <!-- Filtro de Mes y Año -->
                            <el-date-picker
                                v-model="filters.month_year"
                                type="month"
                                placeholder="Mes a consultar"
                                format="MMM YYYY"
                                value-format="YYYY-MM"
                                :clearable="false"
                                @change="syncUrl"
                                class="!w-full md:!w-40"
                            />

                            <!-- Filtro Estado Facturación -->
                            <el-select
                                v-model="filters.billing_status"
                                placeholder="Estatus de Facturación"
                                clearable
                                class="!w-full md:!w-56"
                                @change="syncUrl"
                            >
                                <el-option label="Pendiente Pre-factura" value="Pendiente Pre-factura" />
                                <el-option label="Pre-facturada" value="Pre-facturada" />
                                <el-option label="Pendiente Timbrado" value="Pendiente Timbrado" />
                                <el-option label="Timbrada" value="Timbrada" />
                            </el-select>

                            <el-tooltip v-if="hasActiveFilters" content="Limpiar sub-filtros (Mantiene el mes)" placement="top">
                                <button 
                                    @click="clearFilters"
                                    class="size-9 flex-shrink-0 flex items-center justify-center rounded-lg bg-red-100 text-red-600 hover:bg-red-200 transition-colors"
                                >
                                    <i class="fa-solid fa-filter-circle-xmark text-sm"></i>
                                </button>
                            </el-tooltip>
                        </div>
                    </div>

                    <!-- Tabla de OVs -->
                    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table class="w-full whitespace-nowrap text-xs uppercase">
                            <thead class="bg-gray-50 dark:bg-slate-800">
                                <tr class="text-left font-bold text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                    <th class="py-3 px-2">OV</th>
                                    <th class="py-3 px-2">Razón Social</th>
                                    <th class="py-3 px-2">Sucursal</th>
                                    <th class="py-3 px-2">Monto</th>
                                    <th class="py-3 px-2">Estado OV</th>
                                    <th class="py-3 px-2 text-center">Estado Fact.</th>
                                    <th class="py-3 px-2 text-center">Pre-factura</th>
                                    <th class="py-3 px-2 text-center">Timbrado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="sale in salesForBilling.data" :key="sale.id" 
                                    @click="openDetailsModal(sale)"
                                    class="hover:bg-indigo-50/50 cursor-pointer dark:hover:bg-slate-800/50 transition-colors">
                                    
                                    <td class="px-2 py-3">
                                        <span @click.stop="$inertia.visit(route('sales.show', sale.id))" class="font-semibold text-indigo-600 hover:underline hover:text-blue-600 dark:text-indigo-400">{{ sale.type === 'muestra' ? 'OM-' : 'OV-' }}{{ sale.id }}</span>
                                        <!-- Indicador: órdenes de muestra/regalo (el resto se deja igual) -->
                                        <el-tooltip v-if="sale.type === 'muestra'" content="Orden de Muestra/Regalo" placement="top">
                                            <i class="fa-solid fa-gift text-emerald-500 ml-2"></i>
                                        </el-tooltip>
                                    </td>
                                    <td class="px-2 py-3 text-gray-700 dark:text-gray-300 font-medium">
                                        {{ sale.branch?.parent?.name || sale.branch?.name || 'N/A' }}
                                    </td>
                                    <td class="px-2 py-3 text-gray-600 dark:text-gray-400">
                                        {{ sale.branch?.name || 'N/A' }}
                                    </td>
                                    <td class="px-2 py-3 font-medium text-gray-900 dark:text-gray-100">
                                        ${{ formatCurrency(sale.total_amount) }}
                                    </td>
                                    <td class="px-2 py-3">
                                        <el-tag size="small" :type="getGeneralStatusType(sale.status)" effect="plain">{{ sale.status }}</el-tag>
                                    </td>
                                    <td class="px-2 py-3 text-center">
                                        <el-tag size="small" :type="getBillingStatusType(sale.billing_status)">{{ sale.billing_status }}</el-tag>
                                    </td>
                                    <td class="px-2 py-3 text-center max-w-[150px] truncate" :title="sale.pre_invoice_folio">
                                        <span v-if="sale.pre_invoice_folio" class="bg-gray-100 dark:bg-gray-700 px-2 py-1 rounded text-gray-600 dark:text-gray-300 font-mono">{{ sale.pre_invoice_folio }}</span>
                                        <span v-else class="text-gray-400 italic">-</span>
                                    </td>
                                    <td class="px-2 py-3 text-center max-w-[150px] truncate" :title="sale.stamped_invoice_folio">
                                        <span v-if="sale.stamped_invoice_folio" class="bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400 px-2 py-1 rounded font-mono">{{ sale.stamped_invoice_folio }}</span>
                                        <span v-else class="text-gray-400 italic">-</span>
                                    </td>
                                </tr>
                                <tr v-if="salesForBilling?.data?.length === 0">
                                    <td colspan="8" class="text-center py-10">
                                        <div class="flex flex-col items-center text-gray-400">
                                            <i class="fa-solid fa-inbox text-4xl mb-3"></i>
                                            <p class="text-sm">No hay órdenes de venta que coincidan con los filtros y periodo seleccionado.</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginación Simple -->
                    <div class="mt-6 flex justify-end" v-if="salesForBilling?.links && salesForBilling?.data?.length > 0">
                        <div class="flex gap-1 shadow-sm rounded-md">
                            <template v-for="(link, key) in salesForBilling.links" :key="key">
                                <div v-if="link.url === null" class="px-3 py-1.5 text-xs text-gray-400 border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-slate-800" v-html="link.label" />
                                <Link v-else class="px-3 py-1.5 text-xs border border-gray-200 dark:border-gray-700 bg-white dark:bg-slate-900 hover:bg-gray-50 dark:hover:bg-slate-800 transition-colors" :class="{ 'bg-indigo-50 border-indigo-500 text-indigo-600 z-10': link.active }" :href="link.url" v-html="link.label" />
                            </template>
                        </div>
                    </div>

                </div>

                <!-- SECCIÓN: LECTOR DE FACTURAS XML -->
                <XmlInvoiceReader />
            </div>
        </div>

        <!-- Importamos el nuevo componente del modal -->
        <SaleDetailsModal 
            v-model:show="detailsModalVisible" 
            :sale="selectedSale" 
            @saved="handleModalSaved"
            @sale-updated="selectedSale = $event"
        />

        <!-- Modal para Generar Reporte -->
        <el-dialog v-model="reportModalVisible" title="Generar Reporte de Facturación" width="500px">
            <div class="space-y-5 py-2">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">
                        Rango de Fechas <span class="text-gray-400 font-normal">(Opcional)</span>
                    </label>
                    <el-date-picker
                        v-model="reportForm.dates"
                        type="daterange"
                        range-separator="Hasta"
                        start-placeholder="Fecha Inicio"
                        end-placeholder="Fecha Fin"
                        format="YYYY-MM-DD"
                        value-format="YYYY-MM-DD"
                        class="!w-full"
                    />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">
                        Estatus de las Facturas
                    </label>
                    <el-select v-model="reportForm.type" class="!w-full" placeholder="Seleccione el estatus">
                        <el-option label="Todas las OVs" value="todas" />
                        <el-option label="OVs sin pre-factura" value="sin_prefactura" />
                        <el-option label="OVs pre-facturadas" value="prefacturadas" />
                        <el-option label="OVs timbradas" value="timbradas" />
                    </el-select>
                </div>
            </div>
            <template #footer>
                <div class="flex justify-end space-x-2">
                    <el-button @click="reportModalVisible = false">Cancelar</el-button>
                    <el-button type="primary" @click="generateReport" :disabled="!reportForm.type">
                        <i class="fa-solid fa-download mr-2"></i> Generar y Descargar
                    </el-button>
                </div>
            </template>
        </el-dialog>

    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import SaleDetailsModal from "./Components/SaleDetailsModal.vue";
import XmlInvoiceReader from "./Components/XmlInvoiceReader.vue";
import { Link, router } from "@inertiajs/vue3";
import { debounce } from 'lodash';
import { enableUppercaseCopy } from "@/Composables/uppercaseCopy.js";

export default {
    name: 'BillingDashboard',
    components: { AppLayout, SaleDetailsModal, Link, XmlInvoiceReader },
    props: {
        kpis: Object,
        salesForBilling: Object,
        billingRequests: {
            type: Array,
            default: () => [],
        },        filtersProp: Object,
    },
    data() {
        return {
            filters: {
                billing_status: this.filtersProp?.billing_status || null,
                search: this.filtersProp?.search || '',
                kpi_filter: this.filtersProp?.kpi_filter || null,
                // Leemos el mes/año inyectado por el backend
                month_year: this.filtersProp?.month_year || '',
            },
            detailsModalVisible: false,
            selectedSale: null,
            
            // Variables del Modal de Reporte
            reportModalVisible: false,
            reportForm: {
                dates: null,
                type: 'todas'
            }
        };
    },
    computed: {
        hasActiveFilters() {
            // El filtro de mes_año se considera el "contexto base" así que el botón
            // de limpiar filtros sólo aparece si hay algún filtro adicional aplicado.
            return this.filters.billing_status || this.filters.search || this.filters.kpi_filter;
        }
    },
    created() {
        this.debouncedSearch = debounce(this.syncUrl, 500);
    },
    mounted() {
        this.disableUppercaseCopy = enableUppercaseCopy();
    },
    beforeUnmount() {
        this.disableUppercaseCopy?.();
    },
    methods: {
        formatCurrency(value) {
            return parseFloat(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        syncUrl() {
            router.get(route('billing.dashboard'), this.filters, {
                preserveState: true,
                replace: true,
                preserveScroll: true,
            });
        },
        clearFilters() {
            // Limpiamos todo EXCEPTO el mes_año para no sacarlo del contexto que estaba viendo
            this.filters.billing_status = null;
            this.filters.search = '';
            this.filters.kpi_filter = null;
            this.syncUrl();
        },
        filterByKpi(kpiType) {
            this.filters.kpi_filter = kpiType;
            this.filters.billing_status = null; 
            this.filters.search = '';
            this.syncUrl();
        },
        async openDetailsModal(sale) {
            this.selectedSale = sale;
            this.detailsModalVisible = true;

            // Se consultan los datos actualizados para que las órdenes antiguas
            // generen sus documentos de folio y muestren sus columnas de archivos.
            try {
                const { data } = await window.axios.get(route('billing.sale-details', sale.id));
                this.selectedSale = data;
            } catch (error) {
                // Se conserva la orden cargada en la tabla si la consulta falla.
            }
        },
        handleModalSaved() {
            router.reload({ only: ['salesForBilling', 'kpis', 'billingRequests'] });
        },
        generateReport() {
            let url = route('billing.report', { type: this.reportForm.type });
            
            if (this.reportForm.dates && this.reportForm.dates.length === 2) {
                url += `&start_date=${this.reportForm.dates[0]}&end_date=${this.reportForm.dates[1]}`;
            }
            
            this.reportModalVisible = false;
            window.open(url, '_blank');
        },
        getGeneralStatusType(status) {
            const types = {
                'Pendiente': 'warning', 'Autorizada': 'primary', 'En Proceso': 'primary',
                'En Producción': 'warning', 'Terminada': 'success', 'Preparando Envío': 'warning',
                'Enviada': 'success', 'Cancelada': 'danger',
            };
            return types[status] || 'info';
        },
        getBillingStatusType(status) {
            const types = {
                'Pendiente Pre-factura': 'warning', 'Pre-facturada': 'primary',
                'Pendiente Timbrado': 'danger', 'Timbrada': 'success',
            };
            return types[status] || 'info';
        },
        getPreInvoiceStatusType(status) {
            const types = {
                'Aceptada': 'success',
                'Rechazada': 'danger',
                'Cambios solicitados': 'warning',
                'Timbrado solicitado': 'primary',
            };
            return types[status] || 'info';
        },
        formatDateTime(value) {
            if (!value) return 'N/A';
            return new Date(value).toLocaleString('es-MX', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        }
    }
};
</script>