<template>
  <div class="dark:bg-gray-800 bg-white dark:text-gray-200 p-6 rounded-2xl shadow-lg h-full transition-colors duration-300 flex flex-col">
    <div class="flex flex-wrap justify-between items-center gap-3 mb-4">
      <h3 class="text-xl font-bold dark:text-white">Desempeño de Colaboradores</h3>
      <div class="flex items-center gap-2">
        <Link
          v-if="performanceEnabled"
          :href="route('performance.hall-of-fame')"
          class="inline-flex items-center gap-2 rounded-lg bg-gradient-to-r from-indigo-500 via-fuchsia-500 to-amber-400 px-3 py-1.5 text-xs font-bold text-white shadow-md transition hover:brightness-110"
        >
          <i class="fa-solid fa-trophy"></i>
          Sala de mejores empleados
        </Link>
        <span v-else class="text-yellow-400 text-2xl animate-pulse">⭐</span>
      </div>
    </div>

    <div class="flex space-x-4 border-b border-gray-700 mb-4">
      <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key" 
              :class="['py-2 px-1 font-semibold transition-colors', activeTab === tab.key ? 'text-blue-400 border-b-2 border-blue-400' : 'text-gray-400 hover:text-secondary']">
        {{ tab.name }}
      </button>
    </div>

    <ul class="space-y-3.5 pr-2 overflow-y-auto flex-grow">
      <li v-for="(employee, index) in activeList" :key="employee.id" 
          @click="showDetails(employee)"
          class="grid grid-cols-12 items-center gap-3 text-sm cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-700/50 p-1 rounded-md">
        <span class="col-span-1 text-center font-bold text-gray-400">{{ index + 1 }}</span>
        <div class="col-span-5 flex items-center min-w-0">
          <UserAvatar
            :user="employee"
            :halo="haloFor(employee)"
            :category="activeTab"
            :size="32"
            class="mr-2"
          />
          <span class="truncate" :class="{ 'font-bold text-lg': index === 0 }">{{ employee.name }}</span>
          <span v-if="getRankIcon(index)" class="ml-1 text-base">{{ getRankIcon(index) }}</span>
        </div>
        <span class="col-span-2 text-right font-semibold dark:text-white">
            {{ Math.round(employee.points).toLocaleString('es-MX') }}
        </span>
        <div class="col-span-4 bg-gray-700 rounded-full h-2.5">
          <div :class="getBarClass(index, employee.points)" class="h-2.5 rounded-full transition-all duration-500" :style="{ width: getBarWidth(employee.points) }"></div>
        </div>
      </li>
    </ul>
    
    <div v-if="!activeList.length" class="text-center py-8 flex-grow flex items-center justify-center">
      <p class="text-gray-500">No hay datos de desempeño para mostrar en esta categoría.</p>
    </div>
  </div>

  <PerformanceDetailModal v-if="selectedEmployee" :user="selectedEmployee" @close="selectedEmployee = null" />
</template>

<script>
import { Link } from '@inertiajs/vue3';
import PerformanceDetailModal from './PerformanceDetailModal.vue';
import UserAvatar from '@/Components/MyComponents/UserAvatar.vue';

export default {
    name: 'EmployeePerformance',
    components: {
        Link,
        UserAvatar,
        PerformanceDetailModal
    },
    props: {
        productionPerformance: { type: Array, default: () => [] },
        salesPerformance: { type: Array, default: () => [] },
        designPerformance: { type: Array, default: () => [] },
        // Halos del mes en curso: { [userId]: { medal, category, position } }
        halos: { type: Object, default: () => ({}) },
        performanceEnabled: { type: Boolean, default: true },
    },
    data() {
        return {
            activeTab: 'production',
            selectedEmployee: null,
            tabs: [
                { key: 'production', name: 'Producción' },
                { key: 'sales', name: 'Ventas' },
                { key: 'design', name: 'Diseño' },
            ]
        }
    },
    computed: {
        activeList() {
            switch (this.activeTab) {
                case 'sales': return this.salesPerformance;
                case 'design': return this.designPerformance;
                default: return this.productionPerformance;
            }
        },
        maxPoints() {
            if (!this.activeList.length) return 1;
            const max = Math.max(...this.activeList.map(e => e.points));
            return max > 0 ? max : 1; 
        }
    },
    methods: {
        haloFor(employee) {
            if (!this.performanceEnabled) return null;

            return this.halos?.[employee.id] ?? null;
        },
        showDetails(employee) {
            // Updated to open modal for any category that has details
            if (employee.details && employee.details.length > 0) {
                this.selectedEmployee = employee;
            }
        },
        getRankIcon(index) {
            return ['🥇', '🥈', '🥉'][index] || null;
        },
        getBarWidth(points) {
            if (points <= 0) return '2%';
            const width = (points / this.maxPoints) * 100;
            return `${Math.max(2, Math.min(width, 100))}%`; // ensure a min width for visibility
        },
        getBarClass(index, points) {
            if (points <= 0) return 'bg-red-600';
            if (index < 2) return 'bg-green-500';
            if (index < 5) return 'bg-yellow-500';
            return 'bg-orange-500';
        }
    }
}
</script>
