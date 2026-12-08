<template>
    <AppLayout title="Dashboard">
        <div class="max-w-[90rem] mx-auto">
            <h1 class="mb-4 text-lg font-bold dark:text-white">Panel de inicio</h1>
            <div class="font-sans text-gray-800 transition-colors duration-300 dark:text-gray-200">
                <!-- Dashboard Grid -->
                <div class="grid grid-cols-1 gap-5 lg:grid-cols-3 xl:grid-cols-4">
                    <!-- Pendientes de facturación (sustituye a la gráfica de producción mientras existan) -->
                    <div class="lg:col-span-2 xl:col-span-3">
                        <PendingInvoiceReviews
                            v-if="hasPendingInvoiceReviews && !showProductionChart"
                            :items="pendingInvoiceReviews"
                            @show-production="showProductionChart = true"
                        />

                        <div v-else>
                            <div v-if="hasPendingInvoiceReviews" class="flex justify-end mb-2">
                                <button
                                    type="button"
                                    class="px-4 py-2 text-sm font-medium rounded-lg bg-amber-500 text-white hover:bg-amber-600 transition-colors"
                                    @click="showProductionChart = false">
                                    <i class="fa-solid fa-file-circle-exclamation mr-1"></i>
                                    Ver pendientes de facturación ({{ pendingInvoiceReviews.length }})
                                </button>
                            </div>
                            <ProductionOrdersChart :theme="theme" />
                        </div>
                    </div>

                    <!-- Columna Derecha -->
                    <div class="lg:col-span-1 xl:col-span-1 gap-5">
                       <CalendarWidget :events="calendarEvents" />
                    </div>

                    <!-- Órdenes de venta con seguimiento pendiente (Vendedor / Asistente de director) -->
                    <PendingFollowUpSales
                        v-if="showPendingFollowUp"
                        class="lg:col-span-3 xl:col-span-4"
                        :sales="pendingFollowUpSales"
                        :sort="pendingFollowUpSort"
                        @sort-change="changePendingFollowUpSort"
                    />

                    <!-- Panel de órdenes por surtir (producción) y tareas de proyectos -->
                    <div class="grid grid-cols-3 gap-5 lg:col-span-3 xl:col-span-4">
                        <OvertimeRequestPanel class="col-span-1" v-if="$page.props.auth.user.role === 'Auxiliar de producción'" :pending-requests="pendingOvertimeRequests" />
                        <AvailableSalesPanel v-if="!hideAvailableSales" class="col-span-3" :orders="availableSales" />
                        <MyPmsTasks :tasks="myProjectTasks" @view="openTaskModal" class="col-span-3" />
                    </div>

                    <!-- Warehouse Status -->
                    <div class="lg:col-span-1">
                        <WarehouseStatusChart :theme="theme" :warehouse-stats="warehouseStats" />
                    </div>

                    <!-- Required Actions -->
                    <div v-if="showRequiredActions" class="lg:col-span-3">
                        <RequiredActions :actions="requiredActions" />
                    </div>

                    <!-- Employee Performance -->
                    <div v-if="performanceEnabled" class="lg:col-span-2">
                        <EmployeePerformance 
                            :production-performance="productionPerformance"
                            :sales-performance="salesPerformance"
                            :design-performance="designPerformance"
                            :halos="performanceHalos"
                            :performance-enabled="performanceEnabled"
                        />
                    </div>
                    
                    <!-- News Panel -->
                    <div class="lg:col-span-2">
                        <NewsPanel :news="news" />
                    </div>
                    
                    <!-- Personal Panels Column -->
                    <div class="flex flex-col lg:col-span-2 gap-5">
                       <MySalesOrders v-if="!hideMySalesOrders && this.$page.props.auth.user.permissions.includes('Crear ordenes de venta')" :orders="mySalesOrders" />
                       <UpcomingBirthdays :contacts="upcomingBirthdays" />
                    </div>

                    <div class="lg:col-span-2">
                        <MyPendingInvoices v-if="this.$page.props.auth.user.permissions.includes('Crear facturas') && myPendingInvoices.length" :invoices="myPendingInvoices" />
                    </div>

                    <!-- My Pending Tasks -->
                    <div class="lg:col-span-2">
                        <MyPendingTasks v-if="$page.props.auth.user.role === 'Auxiliar de producción'" :tasks="myPendingTasks" :user-name="authUserName" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Tareas de Proyectos -->
        <TaskModal 
            :show="showTaskModal" 
            :task="selectedTask" 
            :project="selectedProject"
            :can-edit="taskCanEdit"
            :is-member="taskIsMember"
            @close="closeTaskModal" 
        />
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import ProductionOrdersChart from './Components/ProductionOrdersChart.vue';
import CalendarWidget from './Components/CalendarWidget.vue';
import WarehouseStatusChart from './Components/WarehouseStatusChart.vue';
import RequiredActions from './Components/RequiredActions.vue';
import EmployeePerformance from './Components/EmployeePerformance.vue';
import UpcomingBirthdays from './Components/UpcomingBirthdays.vue';
import MyPendingInvoices from './Components/MyPendingInvoices.vue';
import MySalesOrders from './Components/MySalesOrders.vue';
import MyPendingTasks from './Components/MyPendingTasks.vue';
import MyPmsTasks from './Components/MyPmsTasks.vue';
import TaskModal from '../Projects/Partials/TaskModal.vue';
import NewsPanel from './Components/NewsPanel.vue';
import OvertimeRequestPanel from './Components/OvertimeRequestPanel.vue';
import AvailableSalesPanel from './Components/AvailableSalesPanel.vue';
import PendingFollowUpSales from './Components/PendingFollowUpSales.vue';
import PendingInvoiceReviews from './Components/PendingInvoiceReviews.vue';

export default {
    components: {
        NewsPanel,
        AppLayout,
        MySalesOrders,
        CalendarWidget,
        MyPendingTasks,
        MyPmsTasks,
        TaskModal,
        RequiredActions,
        UpcomingBirthdays,
        MyPendingInvoices,
        EmployeePerformance,
        AvailableSalesPanel,
        OvertimeRequestPanel,
        PendingFollowUpSales,
        PendingInvoiceReviews,
        WarehouseStatusChart,
        ProductionOrdersChart,
    },
    props: {
        calendarEvents: Array,
        warehouseStats: Object,
        requiredActions: Object,
        upcomingBirthdays: Array,
        mySalesOrders: Array,
        myPendingTasks: Array,
        myProjectTasks: Array,
        authUserName: String,
        news: Array,
        myPendingInvoices: Array,
        overtimeOpportunity: Object,
        productionPerformance: Object,
        salesPerformance: Object,
        designPerformance: Object,
        performanceHalos: {
            type: Object,
            default: () => ({}),
        },
        performanceEnabled: {
            type: Boolean,
            default: true,
        },
        availableSales: Array,
        pendingOvertimeRequests: Array,
        pendingFollowUpSales: Array,
        pendingInvoiceReviews: {
            type: Array,
            default: () => [],
        },
        pendingFollowUpSort: {
            type: String,
            default: 'oldest',
        },
    },
    data() {
        return {
           isDark: true,
           showProductionChart: false,
           showTaskModal: false,
           selectedTask: null,
           selectedProject: null,
           taskCanEdit: false,
           taskIsMember: false,
        }
    },
    computed: {
        theme() {
            return this.isDark ? 'dark' : 'light';
        },
        hasPendingInvoiceReviews() {
            return this.pendingInvoiceReviews.length > 0;
        },
        userRole() {
            return this.$page.props.auth?.user?.role;
        },
        // La sección de seguimiento de órdenes solo aplica a estos roles.
        showPendingFollowUp() {
            return ['Vendedor', 'Asistente de director'].includes(this.userRole);
        },
        // Roles que no trabajan el panel de órdenes por surtir (producción).
        hideAvailableSales() {
            return ['Vendedor', 'Diseñador', 'Asistente de director'].includes(this.userRole);
        },
        // Vendedor y Asistente de director ya ven sus pendientes en la sección de seguimiento.
        hideMySalesOrders() {
            return ['Vendedor', 'Asistente de director'].includes(this.userRole);
        },
        /**
         * Accesos rápidos: dirección/almacén y los responsables del módulo
         * de requisiciones (compras, gerencia de compras, pagos y logística).
         */
        showRequiredActions() {
            const user = this.$page.props.auth.user;
            const permissions = user.permissions ?? [];
            const requisitionPermissions = [
                'Ver requisiciones de compra',
                'Crear requisiciones de compra',
                'Editar requisiciones de compra',
                'Autorizar requisiciones de compra',
                'Registrar pagos de requisiciones de compra',
                'Gestionar arribos de requisiciones',
                'Gestión de almacén',
                'Gestión de compras',
                'Gerencia de compras',
                'Hacer pagos',
            ];

            if (user.role === 'Super Administrador' || user.role === 'Samuel') {
                return true;
            }

            // Los autorizadores de contactos de clientes ven su acceso rápido aunque
            // no pertenezcan al módulo de requisiciones.
            if (permissions.includes('Autorizar contactos de clientes')) {
                return true;
            }

            return permissions.some(permission => requisitionPermissions.includes(permission));
        }
    },
    methods: {
        toggleTheme() {
            this.isDark = !this.isDark;
        },
        // Recarga únicamente la sección de seguimiento respetando el orden elegido.
        changePendingFollowUpSort(sort) {
            this.$inertia.get(route('dashboard'), { follow_up_sort: sort }, {
                preserveState: true,
                preserveScroll: true,
                only: ['pendingFollowUpSales', 'pendingFollowUpSort'],
            });
        },
        openTaskModal(task) {
            this.selectedTask = task;
            this.selectedProject = task.project || null;
            this.taskCanEdit = !!task.can_edit;
            this.taskIsMember = !!task.is_member;
            this.showTaskModal = true;
        },
        closeTaskModal() {
            this.showTaskModal = false;
            this.selectedTask = null;
            this.selectedProject = null;
            this.taskCanEdit = false;
            this.taskIsMember = false;
        }
    },
    mounted() {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            this.isDark = true;
        } else {
            this.isDark = false;
        }
    }
}
</script>