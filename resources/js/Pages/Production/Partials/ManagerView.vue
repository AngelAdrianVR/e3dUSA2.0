<template>
    <div>
        <!-- Vista Kanban -->
        <div v-show="activeView === 'kanban'" class="kanban-board-container">
            <div class="flex gap-4 overflow-x-auto p-4">
                <!-- Columnas del Kanban -->
                <div v-for="column in columns" :key="column.id" class="w-[21.5rem] flex-shrink-0 flex flex-col h-[calc(100vh-14rem)] rounded-2xl bg-gray-100/70 dark:bg-slate-800/40 border border-gray-200/70 dark:border-slate-700/60">
                    <!-- Encabezado de la columna -->
                    <h3 class="px-4 pt-4 pb-3 flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-gray-500 dark:text-gray-400 border-b border-gray-200/80 dark:border-slate-700/70 flex-shrink-0">
                        <span class="w-1.5 h-1.5 rounded-full" :class="column.color"></span>
                        {{ column.title }}
                        <span class="ml-auto rounded-full bg-white dark:bg-slate-900 px-2 py-0.5 text-[10px] font-bold text-gray-500 dark:text-gray-400 border border-gray-200/80 dark:border-slate-700/70">{{ kanbanState[column.id]?.length || 0 }}</span>
                    </h3>

                    <!-- Área de tarjetas (draggable) -->
                    <draggable v-model="kanbanState[column.id]"
                               :item-key="item => item.id"
                               group="sales"
                               class="px-3 py-3 space-y-3 overflow-y-auto flex-grow"
                               :disabled="true">
                        <template #item="{element: sale}">
                            <div class="relative overflow-hidden rounded-xl border border-gray-200/80 dark:border-slate-700/70 bg-white dark:bg-slate-900 shadow-[0_1px_2px_rgba(15,23,42,0.04)] transition-all duration-300 hover:border-gray-300 hover:shadow-[0_10px_28px_-16px_rgba(15,23,42,0.35)] dark:hover:border-slate-600">
                                <!-- Franja de prioridad -->
                                <div v-if="sale.is_high_priority" class="absolute inset-y-0 left-0 w-1 bg-red-500"></div>

                                <!-- Resumen siempre visible (folio, cliente, progreso) -->
                                <div class="cursor-pointer select-none px-4 pt-3.5 pb-3" :class="sale.is_high_priority ? 'pl-5' : ''" @click="toggleCard(sale)">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.18em] text-gray-400 dark:text-gray-500">
                                                <svg v-if="sale.type === 'venta'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-3.5 text-purple-500">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                                                </svg>
                                                <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-3.5 text-red-500">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                                </svg>
                                                {{ sale.type === 'venta' ? 'Orden de venta' : 'Orden de muestra' }}
                                            </div>

                                            <Link :href="route('sales.show', sale.id)" @click.stop
                                                class="mt-1 inline-flex items-center gap-1.5 text-base font-semibold text-gray-900 dark:text-gray-100 transition-colors hover:text-primary">
                                                {{ sale.type === 'venta' ? 'OV' : 'OS' }}-{{ sale.id.toString().padStart(4, '0') }}
                                            </Link>

                                            <p class="mt-0.5 truncate text-sm text-gray-600 dark:text-gray-300" :title="sale.branch?.name || 'N/A'">
                                                {{ sale.branch?.name || 'N/A' }}
                                            </p>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <el-tooltip v-if="sale.is_high_priority" content="Prioridad alta" placement="top">
                                                <i class="fa-solid fa-fire text-xs text-red-500"></i>
                                            </el-tooltip>
                                            <div class="flex h-6 w-6 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-slate-800 dark:hover:text-gray-200">
                                                <i class="fa-solid text-[11px]" :class="isCardExpanded(sale) ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Progreso general -->
                                    <div class="mt-3">
                                        <div class="flex items-center justify-between text-[10px] font-semibold uppercase tracking-[0.12em] text-gray-400 dark:text-gray-500">
                                            <span>Progreso</span>
                                            <span class="text-gray-600 dark:text-gray-300">
                                                {{ sale.production_summary.completed_tasks }}/{{ sale.production_summary.total_tasks }} · {{ Math.round(sale.production_summary.percentage) }}%
                                            </span>
                                        </div>
                                        <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-slate-800">
                                            <div class="h-full rounded-full transition-all duration-500" :style="getProgressBarStyle(sale.production_summary.percentage)"></div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Pie de la tarjeta: creador y acciones -->
                                <div class="flex items-center justify-between gap-2 border-t border-gray-100 px-4 py-2.5 dark:border-slate-800" @click.stop>
                                    <div class="flex min-w-0 items-center gap-2">
                                        <img :src="sale.user.profile_photo_url" class="size-6 shrink-0 rounded-full object-cover ring-1 ring-gray-200 dark:ring-slate-700">
                                        <div class="min-w-0">
                                            <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">Creada por</p>
                                            <p class="truncate text-xs font-medium text-gray-700 dark:text-gray-300">{{ sale.user.name }}</p>
                                        </div>
                                    </div>

                                    <div class="flex shrink-0 items-center gap-0.5">
                                        <el-tooltip content="Acciones rápidas por tarea" placement="top">
                                            <button type="button" @click="openTaskDialog(sale)" title="Acciones por tarea"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-sky-50 hover:text-sky-600 dark:hover:bg-sky-900/40 dark:hover:text-sky-300">
                                                <i class="fa-solid fa-list-check text-[11px]"></i>
                                            </button>
                                        </el-tooltip>
                                        <el-tooltip content="Imprimir orden" placement="top">
                                            <button type="button" @click="printOrder(sale)"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-900/40 dark:hover:text-indigo-300">
                                                <i class="fa-solid fa-print text-[11px]"></i>
                                            </button>
                                        </el-tooltip>
                                        <el-tooltip content="Ver detalles" placement="top">
                                            <Link :href="route('productions.show', sale.id)"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-emerald-50 hover:text-emerald-600 dark:hover:bg-emerald-900/40 dark:hover:text-emerald-300">
                                                <i class="fa-solid fa-eye text-[11px]"></i>
                                            </Link>
                                        </el-tooltip>
                                        <el-tooltip v-if="$page.props.auth.user.permissions.includes('Editar ordenes de produccion')" content="Editar" placement="top">
                                            <Link :href="route('productions.edit', sale.id)"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-amber-50 hover:text-amber-600 dark:hover:bg-amber-900/40 dark:hover:text-amber-300">
                                                <i class="fa-solid fa-pen text-[11px]"></i>
                                            </Link>
                                        </el-tooltip>
                                        <el-tooltip v-if="$page.props.auth.user.permissions.includes('Eliminar ordenes de produccion')" content="Eliminar" placement="top">
                                            <button type="button" @click.prevent="confirmDelete(sale)" :disabled="sale.production_summary.status === 'Terminada'"
                                                class="flex h-7 w-7 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-red-50 hover:text-red-600 disabled:opacity-30 disabled:hover:bg-transparent disabled:hover:text-gray-400 dark:hover:bg-red-900/40 dark:hover:text-red-300">
                                                <i class="fa-solid fa-trash-can text-[11px]"></i>
                                            </button>
                                        </el-tooltip>
                                    </div>
                                </div>

                                <!-- Detalle completo (desplegable) -->
                                <div v-show="isCardExpanded(sale)" class="space-y-3 border-t border-gray-100 bg-gray-50/70 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/40">
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">Fecha tentativa de entrega</p>
                                            <p class="mt-0.5 flex items-center gap-1.5 text-xs font-medium"
                                                :class="isDateInPast(sale.promise_date) ? 'text-red-500' : 'text-gray-700 dark:text-gray-300'">
                                                <i class="fa-regular fa-calendar text-[10px]"></i>
                                                {{ sale.promise_date ? formatDate(sale.promise_date) : 'Sin fecha' }}
                                                <i v-if="sale.promise_date && isDateInPast(sale.promise_date)" class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                                            </p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">Creada el</p>
                                            <p class="mt-0.5 text-xs font-medium text-gray-700 dark:text-gray-300">{{ formatDate(sale.created_at) }}</p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">En producción</p>
                                            <p class="mt-0.5 text-xs font-medium text-gray-700 dark:text-gray-300">{{ sale.production_summary.total_productions }}</p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">Terminados</p>
                                            <p class="mt-0.5 text-xs font-medium text-gray-700 dark:text-gray-300">
                                                {{ sale.production_summary.completed_productions }} / {{ sale.production_summary.total_productions }}
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Adeudo pendiente de rebajar -->
                                    <el-tooltip v-if="saleShortages(sale).length" placement="top" effect="dark" :hide-after="0">
                                        <template #content>
                                            <div class="text-xs space-y-1 min-w-[190px]">
                                                <p class="font-semibold border-b border-slate-600 pb-1 mb-1">Adeudo pendiente de rebajar</p>
                                                <div v-for="shortage in saleShortages(sale)" :key="shortage.id" class="flex justify-between gap-3">
                                                    <span>{{ shortage.product?.name }}</span>
                                                    <span class="font-bold text-amber-400">{{ formatShortageQuantity(shortage.quantity_pending) }} {{ shortage.product?.measure_unit }}</span>
                                                </div>
                                            </div>
                                        </template>
                                        <div class="flex cursor-help items-center justify-between rounded-lg bg-amber-100 px-2.5 py-1.5 dark:bg-amber-900/40">
                                            <span class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-amber-700 dark:text-amber-300">
                                                <i class="fa-solid fa-triangle-exclamation"></i> Adeudo
                                            </span>
                                            <span class="text-xs font-bold text-amber-700 dark:text-amber-300">
                                                {{ formatShortageQuantity(saleShortageTotal(sale)) }} pz
                                            </span>
                                        </div>
                                    </el-tooltip>

                                    <!-- Productos y tareas -->
                                    <div @click.stop="" class="-mx-4">
                                        <el-collapse class="products-collapse">
                                            <el-collapse-item name="1">
                                                <template #title>
                                                    <span class="px-4 text-[10px] font-semibold uppercase tracking-[0.14em] text-secondary w-full">
                                                        Productos a producir
                                                    </span>
                                                </template>
                                                <div class="space-y-1 px-2 pb-2">
                                                    <div v-for="item in sale.sale_products" :key="item.id">
                                                        <el-tooltip placement="right-start" :hide-after="0" popper-class="tasks-tooltip">
                                                            <template #content>
                                                                <h5 class="font-semibold text-xs text-gray-300 dark:text-gray-600 mb-2 border-b border-slate-600 pb-1">TAREAS ASIGNADAS</h5>
                                                                <div v-if="getProductionForProduct(sale, item.id) && getProductionForProduct(sale, item.id).tasks.length > 0" class="space-y-2">
                                                                    <div v-for="task in getProductionForProduct(sale, item.id).tasks" :key="task.id" class="text-xs">
                                                                        <div class="flex items-center justify-between">
                                                                            <div class="flex items-center space-x-2">
                                                                                <img :src="task.operator.profile_photo_url" class="size-7 object-cover rounded-full">
                                                                                <div>
                                                                                    <p class="font-semibold text-gray-200 dark:text-gray-500">{{ task.operator.name }}</p>
                                                                                    <p class="text-gray-400">{{ task.name }}</p>
                                                                                </div>
                                                                            </div>
                                                                            <el-tag size="small" :type="statusTagType(task.status)">{{ task.status }}</el-tag>
                                                                        </div>
                                                                        <div class="text-xs text-gray-400 mt-1 pl-8">
                                                                            <p class="text-white dark:text-gray-600"><b class="text-amber-500">Inicio:</b> {{ task.started_at ? new Date(task.started_at).toLocaleString() : 'Sin iniciar' }}</p>
                                                                            <p class="text-white dark:text-gray-600"><b class="text-amber-500">Fin:</b> {{ task.finished_at ? new Date(task.finished_at).toLocaleString() : 'No terminado' }}</p>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div v-else class="text-center text-xs text-gray-400 italic py-2">
                                                                    No hay tareas asignadas.
                                                                </div>
                                                            </template>
                                                            <div class="flex w-full items-center space-x-3 rounded-md p-2 hover:bg-gray-100 dark:hover:bg-slate-800 cursor-default">
                                                                <img draggable="false" :src="item.product.media[0]?.original_url" class="size-8 rounded-md object-cover bg-gray-500 flex-shrink-0" v-if="item.product.media?.length > 0">
                                                                <div class="w-8 h-8 rounded-md bg-gray-700 flex items-center justify-center flex-shrink-0" v-else>
                                                                    <i class="fa-solid fa-image text-gray-500"></i>
                                                                </div>
                                                                <div class="flex-grow overflow-hidden">
                                                                    <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 flex items-center truncate">
                                                                        {{ item.product.name }}
                                                                        <i v-if="getProductionStatusForProduct(sale, item.id) === 'Sin material'"
                                                                           class="fa-solid fa-triangle-exclamation text-yellow-500 ml-2 flex-shrink-0"
                                                                           title="Falta material para este producto"></i>
                                                                    </p>
                                                                    <p class="text-xs text-gray-400">Cantidad: {{ item.quantity_to_produce }}</p>
                                                                    <p class="text-xs text-red-400">Merma: {{ getProductionForProduct(sale, item.id)?.scrap || 0 }}</p>
                                                                    <p v-if="item.shortages?.length" class="text-xs text-amber-500 flex items-center gap-1">
                                                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                                                        Adeudo:
                                                                        <span v-for="(shortage, idx) in item.shortages" :key="shortage.id">
                                                                            {{ idx > 0 ? ', ' : '' }}{{ shortage.product?.name }} ({{ formatShortageQuantity(shortage.quantity_pending) }})
                                                                        </span>
                                                                    </p>
                                                                </div>
                                                            </div>
                                                        </el-tooltip>
                                                    </div>
                                                </div>
                                            </el-collapse-item>
                                            <el-collapse-item name="2">
                                                <template #title>
                                                    <span class="px-4 text-[10px] font-semibold uppercase tracking-[0.14em] text-secondary w-full">
                                                        Tareas de producción
                                                    </span>
                                                </template>
                                                <div class="space-y-2 px-2 pb-2" @click.stop>
                                                    <div v-for="production in sale.productions" :key="production.id" class="space-y-1">
                                                        <p class="text-[10px] font-bold uppercase tracking-wide text-gray-400 dark:text-gray-500 px-2">
                                                            {{ productNameForProduction(sale, production) }}
                                                        </p>
                                                        <div v-for="task in production.tasks" :key="task.id"
                                                            class="flex items-center justify-between gap-2 p-2 rounded-md bg-white dark:bg-slate-900/40 border border-gray-200 dark:border-slate-700">
                                                            <div class="min-w-0">
                                                                <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">{{ task.name }}</p>
                                                                <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate">
                                                                    {{ task.operator?.name || 'Sin operador' }} · {{ task.status }}
                                                                </p>
                                                            </div>
                                                            <div class="flex items-center gap-1 shrink-0">
                                                                <el-tooltip v-if="task.status === 'Pendiente'" content="Iniciar" placement="top">
                                                                    <button type="button" @click.stop="startTask(task)"
                                                                        class="h-7 w-7 rounded-full bg-blue-100 text-blue-700 hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors">
                                                                        <i class="fa-solid fa-play text-[10px]"></i>
                                                                    </button>
                                                                </el-tooltip>
                                                                <el-tooltip v-if="task.status === 'En Proceso'" content="Pausar" placement="top">
                                                                    <button type="button" @click.stop="pauseTask(task)"
                                                                        class="h-7 w-7 rounded-full bg-orange-100 text-orange-700 hover:bg-orange-200 dark:bg-orange-900/50 dark:text-orange-300 transition-colors">
                                                                        <i class="fa-solid fa-pause text-[10px]"></i>
                                                                    </button>
                                                                </el-tooltip>
                                                                <el-tooltip v-if="['Pausada', 'Sin material'].includes(task.status)" content="Reanudar" placement="top">
                                                                    <button type="button" @click.stop="resumeTask(task)"
                                                                        class="h-7 w-7 rounded-full bg-blue-100 text-blue-700 hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors">
                                                                        <i class="fa-solid fa-play text-[10px]"></i>
                                                                    </button>
                                                                </el-tooltip>
                                                                <el-tooltip v-if="['En Proceso', 'Pausada'].includes(task.status)" content="Finalizar" placement="top">
                                                                    <button type="button" @click.stop="finishTask(sale, production, task)"
                                                                        class="h-7 w-7 rounded-full bg-emerald-100 text-emerald-700 hover:bg-emerald-200 dark:bg-emerald-900/50 dark:text-emerald-300 transition-colors">
                                                                        <i class="fa-solid fa-check text-[10px]"></i>
                                                                    </button>
                                                                </el-tooltip>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <p v-if="!saleTasks(sale).length" class="text-center text-[11px] text-gray-400 italic py-2">
                                                        Sin tareas asignadas.
                                                    </p>
                                                </div>
                                            </el-collapse-item>
                                        </el-collapse>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </draggable>
                </div>
            </div>
        </div>

        <!-- Vista Tabla -->
        <div v-show="activeView === 'table'" class="p-4 sm:p-6 lg:p-8">
            <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg">
                <el-table :data="sales" style="width: 100%" class="dark:!bg-slate-900 dark:!text-gray-300">
                    <el-table-column prop="id" label="Folio" width="150" #default="scope">
                        <div class="flex items-center space-x-2">
                            <svg v-if="scope.row.type === 'venta'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-4 text-purple-500">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                            </svg>
                            <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-4 text-red-500">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                            </svg>
                            <p v-if="scope.row.type === 'venta'">OV-{{ scope.row.id.toString().padStart(4, '0') }}</p>
                            <p v-else>OS-{{ scope.row.id.toString().padStart(4, '0') }}</p>
                        </div>
                    </el-table-column>
                    <el-table-column label="Prioridad" width="100" align="center">
                        <template #default="scope">
                            <div class="flex justify-center">
                                 <span v-if="scope.row.is_high_priority" class="h-8 w-8 bg-red-100 dark:bg-red-900/50 rounded-full flex items-center justify-center">
                                    <i class="fa-solid fa-fire text-red-500 text-lg" title="Alta Prioridad"></i>
                                 </span>
                                 <span v-else class="text-gray-400 dark:text-gray-600">-</span>
                            </div>
                        </template>
                    </el-table-column>
                    <el-table-column label="Cliente" #default="scope" width="180">
                        {{ scope.row.branch?.name ?? 'N/A' }}
                    </el-table-column>
                    <el-table-column label="OV Creada por" width="200">
                        <template #default="scope">
                            <div class="flex items-center space-x-3">
                                <img :src="scope.row.user.profile_photo_url" class="size-9 rounded-full object-cover">
                                <span class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ scope.row.user.name }}</span>
                            </div>
                        </template>
                    </el-table-column>
                    <el-table-column prop="production_summary.status" label="Estatus General" width="150" align="center">
                         <template #default="scope">
                            <el-tag :type="statusTagType(scope.row.production_summary.status)" class="!text-xs !font-bold">{{ scope.row.production_summary.status }}</el-tag>
                        </template>
                    </el-table-column>
                    <el-table-column label="Productos Terminados" width="120" align="center">
                         <template #default="scope">
                            <span class="font-semibold text-gray-700 dark:text-gray-200 text-sm">
                                {{ scope.row.production_summary.completed_productions }} / {{ scope.row.production_summary.total_productions }}
                            </span>
                        </template>
                    </el-table-column>
                    <el-table-column label="Adeudo" width="110" align="center">
                        <template #default="scope">
                            <el-tooltip v-if="saleShortages(scope.row).length" placement="top" effect="dark">
                                <template #content>
                                    <div class="text-xs space-y-1 min-w-[190px]">
                                        <p class="font-semibold border-b border-slate-600 pb-1 mb-1">Adeudo pendiente de rebajar</p>
                                        <div v-for="shortage in saleShortages(scope.row)" :key="shortage.id" class="flex justify-between gap-3">
                                            <span>{{ shortage.product?.name }}</span>
                                            <span class="font-bold text-amber-400">{{ formatShortageQuantity(shortage.quantity_pending) }} {{ shortage.product?.measure_unit }}</span>
                                        </div>
                                    </div>
                                </template>
                                <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 px-2 py-0.5 text-xs font-bold cursor-help">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    {{ formatShortageQuantity(saleShortageTotal(scope.row)) }}
                                </span>
                            </el-tooltip>
                            <span v-else class="text-gray-400 dark:text-gray-600">--</span>
                        </template>
                    </el-table-column>
                    <el-table-column label="Progreso Tareas" width="220">
                         <template #default="scope">
                            <div>
                                <div class="flex justify-between items-center text-xs text-gray-500 dark:text-gray-400 mb-1">
                                    <span>Tareas completadas</span>
                                    <span class="font-semibold">{{ scope.row.production_summary.completed_tasks }}/{{ scope.row.production_summary.total_tasks }}</span>
                                </div>
                                <div class="w-full bg-gray-200 dark:bg-slate-700 rounded-full h-2.5 mt-1">
                                    <div class="h-2.5 rounded-full transition-all duration-500" :style="getProgressBarStyle(scope.row.production_summary.percentage)"></div>
                                </div>
                            </div>
                        </template>
                    </el-table-column>
                    <el-table-column label="Acciones" width="200" align="right" fixed="right">
                        <template #default="scope">
                            <div class="flex justify-end items-center space-x-1 pr-2">
                                <el-tooltip content="Acciones rápidas por tarea" placement="top">
                                    <button type="button" @click="openTaskDialog(scope.row)"
                                        class="inline-flex items-center justify-center px-2.5 py-1.5 bg-sky-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-sky-700 transition">
                                        <i class="fa-solid fa-list-check"></i>
                                    </button>
                                </el-tooltip>
                                <el-tooltip content="Imprimir orden" placement="top">
                                    <button type="button" @click="printOrder(scope.row)"
                                        class="inline-flex items-center justify-center px-2.5 py-1.5 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 transition">
                                        <i class="fa-solid fa-print"></i>
                                    </button>
                                </el-tooltip>
                                <Link :href="route('productions.show', scope.row.id)" title="Ver detalles">
                                    <PrimaryButton class="!px-2.5 !py-1.5"><i class="fa-solid fa-eye"></i></PrimaryButton>
                                </Link>
                                <Link :href="route('productions.edit', scope.row.id)" title="Editar órdenes">
                                    <button type="button" class="inline-flex items-center justify-center px-2.5 py-1.5 bg-amber-500 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-amber-600 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition ease-in-out duration-150">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                </Link>
                                <DangerButton title="Eliminar órdenes" class="!px-2.5 !py-1.5" :disabled="scope.row.production_summary.status === 'Terminada'" @click="confirmDelete(scope.row)">
                                    <i class="fa-solid fa-trash-can"></i>
                                </DangerButton>
                            </div>
                        </template>
                    </el-table-column>
                </el-table>
            </div>
        </div>

        <!-- Dialogo de acciones por tarea para la vista de tabla -->
        <el-dialog v-model="taskDialogVisible" title="Acciones rápidas por tarea" width="720px" class="dark:bg-slate-800">
            <div v-if="taskDialogSale" class="space-y-3 max-h-[65vh] overflow-y-auto pr-1">
                <div v-for="production in taskDialogSale.productions" :key="production.id" class="space-y-1">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                        {{ productNameForProduction(taskDialogSale, production) }}
                    </p>
                    <div v-for="task in production.tasks" :key="task.id"
                        class="flex items-center justify-between gap-2 p-2 rounded-md bg-gray-50 dark:bg-slate-900/40 border border-gray-200 dark:border-slate-700">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-gray-800 dark:text-gray-200 truncate">{{ task.name }}</p>
                            <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate">
                                {{ task.operator?.name || 'Sin operador' }} · {{ task.status }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <el-tooltip v-if="task.status === 'Pendiente'" content="Iniciar" placement="top">
                                <button type="button" @click="startTask(task)"
                                    class="h-8 w-8 rounded-full bg-blue-100 text-blue-700 hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors">
                                    <i class="fa-solid fa-play text-xs"></i>
                                </button>
                            </el-tooltip>
                            <el-tooltip v-if="task.status === 'En Proceso'" content="Pausar" placement="top">
                                <button type="button" @click="pauseTask(task)"
                                    class="h-8 w-8 rounded-full bg-orange-100 text-orange-700 hover:bg-orange-200 dark:bg-orange-900/50 dark:text-orange-300 transition-colors">
                                    <i class="fa-solid fa-pause text-xs"></i>
                                </button>
                            </el-tooltip>
                            <el-tooltip v-if="['Pausada', 'Sin material'].includes(task.status)" content="Reanudar" placement="top">
                                <button type="button" @click="resumeTask(task)"
                                    class="h-8 w-8 rounded-full bg-blue-100 text-blue-700 hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors">
                                    <i class="fa-solid fa-play text-xs"></i>
                                </button>
                            </el-tooltip>
                            <el-tooltip v-if="['En Proceso', 'Pausada'].includes(task.status)" content="Finalizar" placement="top">
                                <button type="button" @click="finishTask(taskDialogSale, production, task)"
                                    class="h-8 w-8 rounded-full bg-emerald-100 text-emerald-700 hover:bg-emerald-200 dark:bg-emerald-900/50 dark:text-emerald-300 transition-colors">
                                    <i class="fa-solid fa-check text-xs"></i>
                                </button>
                            </el-tooltip>
                        </div>
                    </div>
                </div>
                <p v-if="!saleTasks(taskDialogSale).length" class="text-center text-xs text-gray-400 italic py-4">
                    Sin tareas asignadas.
                </p>
            </div>
        </el-dialog>

        <!-- Modal para finalizar tarea y reportar merma -->
        <el-dialog v-model="finishTaskModalVisible" title="Finalizar Producción" width="600px" class="dark:bg-slate-800">
            <div class="space-y-5">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-gray-200 mb-1">Reportar Merma (Unidades con defecto)</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
                        Indica la cantidad dañada de cada producto/componente. Se descontará de su respectivo inventario. Las piezas terminadas ya no modifican el stock.
                    </p>

                    <div class="space-y-2 max-h-[35vh] overflow-y-auto pr-2">
                        <div v-for="(item, index) in finishTaskForm.scrap_items" :key="index" class="flex items-center gap-3 p-3 bg-gray-50 dark:bg-slate-900/50 border border-gray-200 dark:border-slate-700 rounded-lg">
                            <el-image
                                :src="item.media?.[0]?.original_url || 'https://placehold.co/100x100/EBF4FF/7F9CF5?text=Sin+Imagen'"
                                :preview-src-list="[item.media?.[0]?.original_url || 'https://placehold.co/800x800/EBF4FF/7F9CF5?text=Sin+Imagen']"
                                fit="cover"
                                :preview-teleported="true"
                                class="w-14 h-14 rounded-md border dark:border-gray-600 shadow-sm shrink-0 cursor-pointer hover:ring-2 ring-primary transition"
                            />

                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200 truncate" :title="item.name">{{ item.name }}</p>
                                <div class="flex items-center justify-between gap-2 mt-2">
                                    <span class="text-xs text-gray-500 dark:text-gray-400">Cant. dañada:</span>
                                    <el-input-number v-model="item.quantity" :min="0" size="small" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-1">Razón de la merma (Opcional)</label>
                    <el-input type="textarea" v-model="finishTaskForm.scrap_reason" placeholder="Ej. Material dañado, error de corte, etc." :rows="2" />
                </div>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2">
                    <el-button @click="finishTaskModalVisible = false">Cancelar</el-button>
                    <el-button type="primary" :loading="isSubmittingTask" @click="submitFinishTask">Confirmar y Finalizar</el-button>
                </div>
            </template>
        </el-dialog>
    </div>
</template>

<script>
import draggable from 'vuedraggable';
import { Link, router } from '@inertiajs/vue3';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { ElMessageBox, ElMessage } from 'element-plus';

export default {
    name: 'ManagerView',
    components: { draggable, Link, PrimaryButton, DangerButton },
    props: {
        sales: { type: Array, default: () => [] },
        activeView: { type: String, default: 'kanban' },
    },
    data() {
        return {
            columns: [
                { id: 'Pendiente', title: 'Pendiente', color: 'bg-yellow-400' },
                { id: 'En Proceso', title: 'En Proceso', color: 'bg-blue-400' },
                { id: 'Sin material', title: 'Sin material', color: 'bg-red-500' },
                { id: 'Pausada', title: 'Pausada', color: 'bg-orange-400' },
                { id: 'Terminada', title: 'Terminada', color: 'bg-green-400' },
            ],
            // Tarjetas del kanban desplegadas (colapsadas por defecto)
            expandedCards: {},
            // Dialogo de tareas para la vista de tabla
            taskDialogVisible: false,
            taskDialogSaleId: null,
            // Modal para finalizar tarea (merma) desde el index
            finishTaskModalVisible: false,
            currentTaskToFinish: null,
            isSubmittingTask: false,
            finishTaskForm: {
                scrap_items: [],
                scrap_reason: '',
            },
        };
    },
    computed: {
        taskDialogSale() {
            return this.sales.find((sale) => Number(sale.id) === Number(this.taskDialogSaleId)) || null;
        },
        kanbanState() {
            const grouped = {};
            this.columns.forEach(col => { grouped[col.id] = []; });
            this.sales.forEach(sale => {
                const status = sale.production_summary?.status;
                if (grouped[status]) {
                    grouped[status].push(sale);
                }
            });
            return grouped;
        }
    },
    methods: {
        isCardExpanded(sale) {
            return !!this.expandedCards[sale.id];
        },
        toggleCard(sale) {
            this.expandedCards = {
                ...this.expandedCards,
                [sale.id]: !this.expandedCards[sale.id],
            };
        },
        // Adeudos (piezas pendientes de rebajar) de una orden de producción.
        saleShortages(sale) {
            const items = [];

            (sale.sale_products || []).forEach(saleProduct => {
                (saleProduct.shortages || []).forEach(shortage => {
                    items.push({ ...shortage, order_product_name: saleProduct.product?.name });
                });
            });

            return items;
        },
        saleShortageTotal(sale) {
            return this.saleShortages(sale).reduce(
                (total, shortage) => total + Number(shortage.quantity_pending || 0),
                0
            );
        },
        formatShortageQuantity(value) {
            return Number(value || 0).toLocaleString('es-MX');
        },
        getProgressBarStyle(percentage) {
             const red = [239, 68, 68], yellow = [245, 158, 11], green = [34, 197, 94];
             let color;
             if (percentage < 50) {
                 const ratio = percentage / 50;
                 color = [ Math.round(red[0] + (yellow[0] - red[0]) * ratio), Math.round(red[1] + (yellow[1] - red[1]) * ratio), Math.round(red[2] + (yellow[2] - red[2]) * ratio) ];
             } else {
                 const ratio = (percentage - 50) / 50;
                 color = [ Math.round(yellow[0] + (green[0] - yellow[0]) * ratio), Math.round(yellow[1] + (green[1] - yellow[1]) * ratio), Math.round(yellow[2] + (green[2] - yellow[2]) * ratio) ];
             }
             return { width: percentage + '%', background: `linear-gradient(90deg, rgb(${red.join(',')}) 0%, rgb(${color.join(',')}) 100%)` };
        },
        statusTagType(status) {
            const map = {
                'Pendiente': 'warning', 'En Proceso': '', 'Pausada': 'info', 'Terminada': 'success', 'Sin material': 'danger',
            };
            return map[status] || 'info';
        },
        getProductionStatusForProduct(sale, saleProductId) {
            const production = sale.productions.find(p => p.sale_product_id === saleProductId);
            return production ? production.status : null;
        },
        getProductionForProduct(sale, saleProductId) {
            return sale.productions.find(p => p.sale_product_id === saleProductId);
        },
        formatDate(dateString) {
            if (!dateString) return 'N/A';
            const options = { year: 'numeric', month: 'short', day: 'numeric' };
            return new Date(dateString).toLocaleDateString('es-MX', options);
        },
        isDateInPast(dateString) {
            if (!dateString) return false;
            const promiseDate = new Date(dateString);
            promiseDate.setHours(0, 0, 0, 0);
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            return promiseDate < today;
        },
        saleTasks(sale) {
            return (sale.productions || []).flatMap((production) => production.tasks || []);
        },
        productForProduction(sale, production) {
            const saleProduct = (sale.sale_products || [])
                .find((item) => Number(item.id) === Number(production.sale_product_id));

            return saleProduct?.product || null;
        },
        productNameForProduction(sale, production) {
            return this.productForProduction(sale, production)?.name || 'Producto';
        },
        openTaskDialog(sale) {
            this.taskDialogSaleId = sale.id;
            this.taskDialogVisible = true;
        },
        updateTaskStatus(task, newStatus, additionalData = {}) {
            this.isSubmittingTask = true;

            router.put(route('production-tasks.updateStatus', task.id), {
                status: newStatus,
                ...additionalData,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    ElMessage.success(`Tarea actualizada a "${newStatus}"`);
                    this.finishTaskModalVisible = false;
                },
                onError: (errors) => {
                    ElMessage.error(Object.values(errors)[0] || 'No se pudo actualizar la tarea.');
                },
                onFinish: () => {
                    this.isSubmittingTask = false;
                },
            });
        },
        startTask(task) {
            this.updateTaskStatus(task, 'En Proceso');
        },
        resumeTask(task) {
            this.updateTaskStatus(task, 'En Proceso');
        },
        pauseTask(task) {
            ElMessageBox.prompt(
                'Por favor, ingresa la razón de la pausa. Si ya llevas piezas hechas, puedes anotar también la cantidad (ej. "Ajuste de máquina, 50 piezas hechas"). Esa cantidad es solo informativa y NO modifica el inventario.',
                'Pausar Tarea', {
                    confirmButtonText: 'Confirmar Pausa',
                    cancelButtonText: 'Cancelar',
                    inputType: 'textarea',
                    inputPlaceholder: 'Ej: Cambio de herramienta, ajuste de máquina (50 piezas hechas)...',
                    inputValidator: (value) => {
                        if (!value || value.trim() === '') return 'La razón de la pausa es obligatoria.';
                        if (value.length > 250) return 'La razón no puede exceder 250 caracteres.';
                        return true;
                    },
                }
            ).then(({ value: pauseReason }) => {
                this.updateTaskStatus(task, 'Pausada', { pause_reason: pauseReason });
            }).catch(() => ElMessage.info('Acción cancelada'));
        },
        async finishTask(sale, production, task) {
            const pendingTasks = (production.tasks || []).filter(
                (item) => item.status !== 'Terminada' && item.id !== task.id
            );

            // La última tarea se bloquea si el producto aún tiene adeudo pendiente.
            const saleProduct = (sale.sale_products || []).find(
                (item) => Number(item.id) === Number(production.sale_product_id)
            );
            const pendingShortages = (saleProduct?.shortages || []).filter(
                (shortage) => Number(shortage.quantity_pending) > 0
            );

            if (pendingTasks.length === 0 && pendingShortages.length) {
                ElMessageBox.alert(
                    'Esta es la última tarea del producto y tiene un adeudo pendiente. Rebaja el adeudo desde el catálogo (al registrar la entrada del producto) o sustitúyelo por otro producto componente. Mientras tanto puedes pausar la tarea o reportar falta de material.',
                    'No se puede finalizar',
                    { confirmButtonText: 'Entendido', type: 'warning' }
                );
                return;
            }

            if ((task.status === 'En Proceso' || task.status === 'Pausada') && task.started_at) {
                const startTime = new Date(task.started_at);
                const elapsedMinutes = (Date.now() - startTime.getTime()) / (1000 * 60);
                const requiredMinutes = task.estimated_time_minutes / 2;

                if (elapsedMinutes < requiredMinutes) {
                    const remainingMinutes = Math.ceil(requiredMinutes - elapsedMinutes);
                    ElMessage.warning(`Aún no puedes finalizar. Debes esperar al menos ${remainingMinutes} minuto(s) más.`);
                    return;
                }
            }

            // Solo la última tarea abre el modal de merma, igual que en los detalles.
            if (pendingTasks.length > 0) {
                this.updateTaskStatus(task, 'Terminada');
                return;
            }

            this.currentTaskToFinish = task;
            this.finishTaskForm = {
                scrap_items: [],
                scrap_reason: '',
            };

            const product = this.productForProduction(sale, production);
            let components = [];

            if (product?.components?.length) {
                components = product.components;
            } else if (product?.parent?.components?.length) {
                components = product.parent.components;
            }

            if (components.length) {
                this.finishTaskForm.scrap_items = components.map((component) => ({
                    product_id: component.id,
                    name: component.name,
                    media: component.media,
                    quantity: 0,
                }));
            } else if (product) {
                this.finishTaskForm.scrap_items = [{
                    product_id: product.id,
                    name: product.name,
                    media: product.media,
                    quantity: 0,
                }];
            }

            this.finishTaskModalVisible = true;
        },
        submitFinishTask() {
            const scrapItemsToReport = this.finishTaskForm.scrap_items
                .filter((item) => item.quantity > 0)
                .map((item) => ({
                    product_id: item.product_id,
                    quantity: item.quantity,
                }));

            const totalScrap = scrapItemsToReport.reduce((total, item) => total + item.quantity, 0);

            this.updateTaskStatus(this.currentTaskToFinish, 'Terminada', {
                scrap: totalScrap,
                scrap_reason: this.finishTaskForm.scrap_reason,
                scrap_items: scrapItemsToReport,
            });
        },
        printOrder(sale) {
            window.open(route('productions.print', sale.id), '_blank');
        },
        confirmDelete(sale) {
            const saleIdentifier = sale.type === 'venta' ? `OV-${sale.id.toString().padStart(4, '0')}` : `OS-${sale.id.toString().padStart(4, '0')}`;
            ElMessageBox.confirm(
                `¿Estás seguro de que deseas eliminar la orden ${saleIdentifier}? Esta acción no se puede deshacer.`,
                'Confirmar Eliminación',
                {
                    confirmButtonText: 'Sí, Eliminar',
                    cancelButtonText: 'Cancelar',
                    type: 'warning',
                }
            ).then(() => {
                this.deleteSaleProductions(sale.id);
            }).catch(() => {
                ElMessage({
                    title: 'Cancelado',
                    message: 'La eliminación de la orden ha sido cancelada.',
                    type: 'info',
                    duration: 2000,
                });
            });
        },
        deleteSaleProductions(saleId) {
            router.delete(route('productions.destroy', saleId), {
                preserveScroll: true,
                onSuccess: () => {
                    ElMessage({
                        title: 'Éxito',
                        message: 'La orden de producción se ha eliminado correctamente.',
                        type: 'success',
                    });
                },
                onError: (errors) => {
                    ElMessage({
                        title: 'Error',
                        message: 'Hubo un error al eliminar la orden. Por favor, inténtalo de nuevo.',
                        type: 'error',
                    });
                    console.error('Error deleting sale:', errors);
                },
            });
        }
    },
};
</script>

<style scoped>
/* Estilos para la barra de scroll horizontal del Kanban */
.overflow-x-auto::-webkit-scrollbar { height: 8px; }
.overflow-x-auto::-webkit-scrollbar-track { background-color: transparent; }
.dark .overflow-x-auto::-webkit-scrollbar-track { background-color: transparent; }
.overflow-x-auto::-webkit-scrollbar-thumb { background-color: #a8a29e; border-radius: 10px; border: 2px solid transparent; background-clip: content-box; }
.dark .overflow-x-auto::-webkit-scrollbar-thumb { background-color: #52525b; }
.overflow-x-auto::-webkit-scrollbar-thumb:hover { background-color: #78716c; }
.dark .overflow-x-auto::-webkit-scrollbar-thumb:hover { background-color: #71717a; }

/* Estilos personalizados para el collapse de productos */
.products-collapse {
    border-top: none;
    border-bottom: none;
}

:deep(.products-collapse .el-collapse-item__header) {
    background-color: transparent !important;
    border-bottom: 1px solid #e5e7eb !important;
    height: auto;
    line-height: normal;
    padding-top: 4px;
    padding-bottom: 4px;
}
.dark :deep(.products-collapse .el-collapse-item__header) {
    border-bottom: 1px solid #334155 !important;
}

:deep(.products-collapse .el-collapse-item__header.is-active) {
    border-bottom: 1px solid #e5e7eb !important;
}
.dark :deep(.products-collapse .el-collapse-item__header.is-active) {
    border-bottom: 1px solid #334155 !important;
}

:deep(.products-collapse .el-collapse-item__wrap) {
    background-color: transparent !important;
    border-bottom: none !important;
}

:deep(.tasks-tooltip) {
    max-width: 300px;
}
</style>
