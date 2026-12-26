<template>
    <AppLayout title="Envíos">
        <div :class="activeTab === 'embarques' ? 'xl:flex xl:flex-col xl:h-full xl:min-h-0' : ''">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight"
            :class="activeTab === 'embarques' ? 'xl:shrink-0' : ''">
            Módulo de Envíos
        </h2>

        <div :class="activeTab === 'embarques' ? 'xl:flex-1 xl:min-h-0 xl:py-2' : 'py-7'">
            <div class="mx-auto sm:px-6 lg:px-8 transition-all duration-300"
                :class="activeTab === 'embarques' ? 'max-w-none xl:h-full' : 'max-w-[85rem]'">
                <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg"
                    :class="activeTab === 'embarques' ? 'p-4 xl:h-full xl:flex xl:flex-col xl:min-h-0' : 'p-6'">
                    <!-- Pestañas del módulo -->
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 dark:border-slate-700 pb-3"
                        :class="activeTab === 'embarques' ? 'mb-3 shrink-0' : 'mb-5'">
                        <div class="inline-flex rounded-xl bg-gray-100 dark:bg-slate-800 p-1">
                            <button v-if="canSeeShipmentsTab" type="button" @click="goTab('envios')"
                                :class="activeTab === 'envios' ? 'bg-white dark:bg-slate-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                                class="px-4 py-2 text-sm font-semibold rounded-lg transition-colors">
                                <i class="fa-solid fa-truck-fast mr-1.5"></i> Envíos
                            </button>
                            <button type="button" @click="goTab('embarques')"
                                :class="activeTab === 'embarques' ? 'bg-white dark:bg-slate-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                                class="px-4 py-2 text-sm font-semibold rounded-lg transition-colors">
                                <i class="fa-solid fa-warehouse mr-1.5"></i> Embarques
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ activeTab === 'embarques' ? 'Control de antigüedad y salida física de paquetes en el área de embarques.' : 'Órdenes de venta con sus parcialidades y envíos programados.' }}
                        </p>
                    </div>

                    <div v-if="activeTab === 'envios'">
                    
                    <!-- Barra superior: Filtros y Búsqueda -->
                    <div class="flex flex-col md:flex-row justify-between items-center mb-4 gap-4">
                        
                        <!-- Filtros de Select con etiquetas claras y ancho forzado -->
                        <div class="flex space-x-6 items-center w-full md:w-auto">
                            
                            <!-- Filtro Estatus -->
                            <div class="flex items-center space-x-2">
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Estatus:</span>
                                <el-select v-model="statusFilter" @change="applyFilters" placeholder="Estatus" style="width: 140px;">
                                    <el-option label="Todos" value="Todos" />
                                    <el-option label="Pendiente" value="Pendiente" />
                                    <el-option label="Enviado" value="Enviado" />
                                </el-select>
                            </div>

                            <!-- Filtro Parcialidades -->
                            <div class="flex items-center space-x-2">
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Parcialidades:</span>
                                <el-select v-model="partialsFilter" @change="applyFilters" placeholder="Parcialidades" style="width: 180px;">
                                    <el-option label="Todas" value="Todas" />
                                    <el-option label="Una parcialidad" value="Una parcialidad" />
                                    <el-option label="Varias parcialidades" value="Varias parcialidades" />
                                </el-select>
                            </div>

                        </div>

                        <!-- Input de búsqueda -->
                        <div class="w-full md:w-auto">
                            <SearchInput v-model="search" @keyup.enter="handleSearch" :searchProps="SearchProps" placeholder="Buscar envío..." />
                        </div>
                    </div>

                    <!-- Overlay de carga -->
                    <div class="relative">
                        <div v-if="loading"
                            class="absolute inset-0 bg-white/75 dark:bg-slate-900/75 flex items-center justify-center z-20 rounded-lg">
                            <LoadingIsoLogo />
                        </div>
                        
                        <!-- Tabla de Envíos agrupada por Venta -->
                        <el-table 
                            max-height="550" 
                            :data="tableData"
                            style="width: 100%" 
                            stripe
                            @row-click="handleRowClick"
                            class="dark:!bg-slate-900 cursor-pointer dark:!text-gray-300">

                            <el-table-column prop="id" label="Folio Venta" width="140">
                                <template #default="scope">
                                    <div class="flex items-center space-x-2">
                                        <!-- Icono de Tipo (Venta / Muestra-Regalo / Stock) -->
                                        <el-tooltip :content="getTypeLabel(scope.row.type)" placement="top">
                                            <i :class="getTypeIcon(scope.row.type)"></i>
                                        </el-tooltip>
                                        <!-- Folio Text -->
                                        <span class="font-bold">{{ getTypeFolio(scope.row) }}</span>
                                    </div>
                                </template>
                            </el-table-column>

                            <el-table-column label="Cliente" width="130">
                                <template #default="scope">
                                    {{ scope.row.branch?.name ?? 'N/A' }}
                                </template>
                            </el-table-column>

                            <!-- INICIO: COLUMNA DE PRODUCTOS AGREGADA -->
                            <el-table-column label="Productos" width="130">
                                <template #default="scope">
                                    <el-tooltip v-if="scope.row.sale_products?.length" placement="top">
                                        <template #content>
                                            <ul class="list-disc list-inside text-xs">
                                                <li v-for="item in scope.row.sale_products" :key="item.id">
                                                    ({{ item.quantity }}) {{ item.product.name }}
                                                </li>
                                            </ul>
                                        </template>
                                        <span class="cursor-pointer bg-blue-100 text-blue-800 text-xs font-medium mr-2 px-2.5 py-0.5 rounded dark:bg-blue-900 dark:text-blue-300">
                                            {{ scope.row.sale_products.length }} producto(s)
                                        </span>
                                    </el-tooltip>
                                    <span v-else class="text-xs text-gray-400">N/A</span>
                                </template>
                            </el-table-column>
                            <!-- FIN: COLUMNA DE PRODUCTOS AGREGADA -->

                            <!-- COLUMNA DE ENVÍOS -->
                            <el-table-column label="Envíos programados">
                                <template #default="scope">
                                    <!-- Iterar sobre los envíos de cada venta -->
                                    <div v-if="scope.row.shipments.length" class="space-y-3">
                                        <div v-for="shipment in scope.row.shipments" :key="shipment.id" class="border dark:border-slate-700 rounded-lg p-3 grid grid-cols-4 gap-x-4 gap-y-2 items-center">
                                            <!-- Estatus -->
                                            <div>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">Estatus</p>
                                                <el-tag :type="getStatusTagType(shipment.status)" size="small">{{ shipment.status }}</el-tag>
                                            </div>
                                            <!-- Compañía -->
                                            <div>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">Paquetería</p>
                                                <p class="font-semibold">{{ shipment.shipping_company ?? 'N/A' }}</p>
                                            </div>
                                            <!-- Guía -->
                                            <div>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">Guía de rastreo</p>
                                                <p>{{ shipment.tracking_guide ?? 'N/A' }}</p>
                                            </div>
                                            <!-- Fecha Promesa -->
                                            <div>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">Fecha tentativa de entrega</p>
                                                <div class="flex items-center">
                                                    <span>{{ formatDate(shipment.promise_date) ?? 'N/A' }}</span>
                                                    <!-- Indicador de Alerta -->
                                                    <el-tooltip v-if="isOverdue(shipment.promise_date, shipment.status)" content="La fecha promesa ha pasado" placement="top">
                                                        <i class="fa-solid fa-triangle-exclamation text-red-500 ml-2 animate-pulse"></i>
                                                    </el-tooltip>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div v-else class="text-center text-gray-400">
                                        <p>No hay envíos registrados para esta venta.</p>
                                    </div>
                                </template>
                            </el-table-column>

                            <!-- Menú de acciones por fila -->
                            <el-table-column align="right" width="100" fixed="right">
                                <template #default="scope">
                                    <el-dropdown trigger="click">
                                        <button @click.stop
                                            class="el-dropdown-link mr-3 justify-center items-center size-8 rounded-full text-secondary hover:bg-[#F2F2F2] dark:hover:bg-slate-500 transition-all duration-200 ease-in-out">
                                            <i class="fa-solid fa-ellipsis-vertical"></i>
                                        </button>
                                        <template #dropdown>
                                            <el-dropdown-menu>
                                                <el-dropdown-item @click="$inertia.visit(route('shipments.show', scope.row.id))">
                                                     <i class="fa-solid fa-truck-fast mr-2"></i>Gestionar Envío
                                                </el-dropdown-item>
                                                <el-dropdown-item @click="$inertia.visit(route('sales.show', scope.row.id))">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-4 mr-2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                                    </svg>
                                                    Ver venta
                                                </el-dropdown-item>
                                            </el-dropdown-menu>
                                        </template>
                                    </el-dropdown>
                                </template>
                            </el-table-column>
                        </el-table>
                    </div>

                    <!-- Paginación -->
                    <div v-if="sales && sales.total > sales.per_page" class="flex justify-center mt-6">
                        <el-pagination v-model:current-page="sales.current_page"
                            :page-size="sales.per_page" :total="sales.total"
                            layout="prev, pager, next" background @current-change="handlePageChange" />
                    </div>
                    </div>

                    <EmbarquesTab v-else-if="embarques" :embarques="embarques" class="xl:flex-1 xl:min-h-0" />
                </div>
            </div>
        </div>
        </div>
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import SearchInput from '@/Components/MyComponents/SearchInput.vue';
import LoadingIsoLogo from '@/Components/MyComponents/LoadingIsoLogo.vue';
import EmbarquesTab from "@/Pages/Shipment/Components/EmbarquesTab.vue";
import { format } from 'date-fns';
import { es } from 'date-fns/locale';
import { router } from "@inertiajs/vue3";

export default {
    components: {
        AppLayout,
        SearchInput,
        LoadingIsoLogo,
        SecondaryButton,
        EmbarquesTab,
    },
    props: {
        sales: {
            type: Object,
            default: null,
        },
        embarques: {
            type: Object,
            default: null,
        },
        tab: {
            type: String,
            default: 'envios',
        },
        filters: { // Recibir los filtros para mantener el estado
            type: Object,
            default: () => ({ status: 'Todos', partials: 'Todas' })
        }
    },
    data() {
        return {
            activeTab: this.tab || 'envios',
            loading: false,
            search: '',
            SearchProps: ['ID', 'Cliente', 'Estatus'],
            tableData: this.sales?.data || [],
            // Inicializar modelos locales con las propiedades
            statusFilter: this.filters.status || 'Todos',
            partialsFilter: this.filters.partials || 'Todas',
        };
    },
    watch: {
        tab(newTab) {
            this.activeTab = newTab || 'envios';
        },
        // Observador importante: Si los datos de la vista cambian (ej. al cambiar de página en paginación o filtrar)
        // se asegura de actualizar 'tableData' en la interfaz
        sales: {
            deep: true,
            handler(newSales) {
                this.tableData = newSales?.data || [];
            }
        }
    },
    computed: {
        canSeeShipmentsTab() {
            return this.$page.props.auth?.user?.permissions?.includes('Ver envios') ?? false;
        },
    },
    methods: {
        goTab(tab) {
            this.activeTab = tab;
            if (tab === 'embarques') {
                this.$inertia.get(route('shipments.embarques'), {}, { preserveScroll: true, preserveState: true, replace: true });
                return;
            }
            this.$inertia.get(route('shipments.index'), {
                status: this.statusFilter,
                partials: this.partialsFilter,
            }, { preserveScroll: true, preserveState: true, replace: true });
        },
        applyFilters() {
            // Método que se llama cuando cambia un select
            this.$inertia.get(route('shipments.index'), {
                status: this.statusFilter,
                partials: this.partialsFilter,
            }, {
                preserveState: true,
                replace: true,
            });
        },
        async handleSearch() {
            this.loading = true;
            try {
                if (!this.search) {
                    // Si el input de búsqueda está vacío, simplemente recargamos aplicando filtros
                    this.applyFilters();
                    return;
                }
                
                // Enviar la búsqueda y los filtros actuales al backend
                const response = await axios.post(route('shipments.get-matches'), { 
                    query: this.search,
                    status: this.statusFilter,
                    partials: this.partialsFilter
                });
                
                this.tableData = response.data.items;
            } catch (error) {
                console.error(error);
                ElMessage.error('No se pudo realizar la búsqueda');
            } finally {
                this.loading = false;
            }
        },
        handleRowClick(row) {
            router.get(route('shipments.show', row.id));
        },
        handlePageChange(page) {
            router.get(route('shipments.index'), { 
                page: page,
                status: this.statusFilter,
                partials: this.partialsFilter
            }, {
                preserveState: true,
                replace: true,
            });
        },
        formatDate(dateString) {
            if (!dateString) return '';
            // Se agrega un reemplazo para asegurar compatibilidad con distintos formatos de fecha
            const cleanDateString = dateString.split(' ')[0].replace(/-/g, '/');
            const date = new Date(cleanDateString);
            return format(date, "d 'de' MMMM, yyyy", { locale: es });
        },
        // --- Helpers de tipo de orden (venta / muestra-regalo / stock) ---
        getTypeLabel(type) {
            if (type === 'stock') return 'Orden de Stock';
            if (type === 'muestra') return 'Orden de Muestra/Regalo';
            return 'Orden de Venta';
        },
        getTypeIcon(type) {
            if (type === 'stock') return 'fa-solid fa-box text-rose-500';
            if (type === 'muestra') return 'fa-solid fa-gift text-emerald-500';
            return 'fa-solid fa-cart-shopping text-purple-500';
        },
        getTypeFolio(row) {
            const prefix = row.type === 'stock' ? 'OS-' : (row.type === 'muestra' ? 'OM-' : 'OV-');
            return prefix + row.id.toString().padStart(4, '0');
        },
        getStatusTagType(status) {
            const statusMap = {
                'Pendiente': 'warning',
                'Enviado': 'success',
            };
            return statusMap[status] || 'info';
        },
        isOverdue(promiseDate, status) {
            // No hay alerta si no hay fecha o si el envío ya se completó
            if (!promiseDate || status === 'Enviado') {
                return false;
            }

            // Crear fecha de hoy a medianoche para una comparación justa
            const today = new Date();
            today.setHours(0, 0, 0, 0); 
            
            // Crear fecha promesa a partir del string
            // Se agrega un reemplazo para asegurar compatibilidad con distintos formatos de fecha
            const cleanDateString = promiseDate.split(' ')[0].replace(/-/g, '/');
            const promise = new Date(cleanDateString);

            // Retorna true si la fecha promesa es anterior a hoy
            return promise < today;
        }
    }
};
</script>

<style>
/* Estilos para la paginación en modo oscuro */
.dark .el-pagination button,
.dark .el-pager li {
    background-color: #1f2937 !important;
    color: #d1d5db !important;
}
.dark .el-pager li.is-active {
    color: #ffffff !important;
    background-color: #3b82f6 !important;
}
</style>