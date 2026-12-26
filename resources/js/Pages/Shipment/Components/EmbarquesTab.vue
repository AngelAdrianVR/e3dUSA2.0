<template>
    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_31.25%] gap-4 xl:h-full xl:min-h-0">
        <!-- ===== COLUMNA IZQUIERDA: REGISTROS ===== -->
        <div class="flex flex-col min-h-0 xl:h-full overflow-hidden rounded-xl border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
            <!-- Encabezado de registros -->
            <div class="shrink-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-bold text-gray-800 dark:text-white flex items-center">
                        <i class="fa-solid fa-boxes-stacked mr-2 text-primary"></i>
                        Registros de embarques
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Selecciona un registro para consultar su detalle, fechas y evidencias.
                    </p>
                </div>
                <div class="inline-flex rounded-xl bg-gray-100 dark:bg-slate-800 p-1 shrink-0">
                    <button type="button" @click="activeSubTab = 'pendientes'"
                        :class="activeSubTab === 'pendientes' ? 'bg-white dark:bg-slate-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                        class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap">
                        <i class="fa-solid fa-box-open mr-1"></i> Pendientes ({{ embarques.pending?.total ?? 0 }})
                    </button>
                    <button type="button" @click="activeSubTab = 'historial'"
                        :class="activeSubTab === 'historial' ? 'bg-white dark:bg-slate-900 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                        class="px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap">
                        <i class="fa-solid fa-clock-rotate-left mr-1"></i> Historial ({{ embarques.history?.total ?? 0 }})
                    </button>
                </div>
            </div>
            <p class="shrink-0 text-[11px] text-gray-500 dark:text-gray-400 mt-2">
                Un paquete solo se considera enviado cuando facturación confirma la salida física mediante <strong>ENVIAR</strong>.
            </p>

        <!-- ===== PENDIENTES ===== -->
        <div v-if="activeSubTab === 'pendientes'" class="flex flex-col min-h-0 xl:flex-1 gap-3 mt-3">
            <div class="shrink-0 flex flex-col lg:flex-row flex-wrap gap-3 lg:items-center bg-gray-50 dark:bg-slate-800/60 rounded-xl p-3 border border-gray-200 dark:border-slate-700">
                <el-input v-model="pendingFilters.search" @keyup.enter="applyPendingFilters" placeholder="Buscar folio, cliente, vendedor, producto..." clearable class="!w-full lg:!w-72" />
                <el-select v-model="sellerFilter" @change="applySellerFilter" placeholder="Vendedor" class="!w-full lg:!w-48">
                    <el-option label="Todos los vendedores" value="all" />
                    <el-option v-for="seller in embarques.sellers || []" :key="seller.id" :label="seller.name" :value="seller.id" />
                </el-select>
                <el-select v-model="pendingFilters.semaforo" @change="applyPendingFilters" placeholder="Estado" class="!w-full lg:!w-36">
                    <el-option label="Todos" value="todos" />
                    <el-option label="Verde" value="verde" />
                    <el-option label="Amarillo" value="amarillo" />
                    <el-option label="Rojo" value="rojo" />
                    <el-option label="Morado" value="morado" />
                </el-select>
                <el-select v-model="pendingFilters.committed" @change="applyPendingFilters" placeholder="Fecha" class="!w-full lg:!w-40">
                    <el-option label="Todas" value="todos" />
                    <el-option label="Vencida" value="vencida" />
                    <el-option label="Vence hoy" value="vence_hoy" />
                    <el-option label="Próxima" value="proxima" />
                    <el-option label="Vigente" value="vigente" />
                    <el-option label="Sin fecha" value="sin_fecha" />
                </el-select>
                <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                    <input type="checkbox" v-model="pendingFilters.oc_wait" @change="applyPendingFilters" class="rounded border-gray-300 text-purple-600 focus:ring-purple-500" />
                    Solo espera de OC
                </label>
                <button type="button" @click="clearPendingFilters" class="text-xs font-semibold text-gray-500 hover:text-gray-800 dark:hover:text-white underline underline-offset-2">
                    Limpiar filtros
                </button>
            </div>

            <div class="h-[60vh] xl:h-auto xl:flex-1 xl:min-h-0 rounded-xl border border-gray-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900">
                <el-table :data="embarques.pending?.data || []" height="100%" style="width: 100%" stripe :row-class-name="pendingRowClass" @row-click="openDetails" class="embarques-table dark:!bg-slate-900 dark:!text-gray-300">
                    <el-table-column label="Folio / Cliente" min-width="180">
                        <template #default="scope">
                            <div class="text-left">
                                <p class="font-bold text-primary dark:text-sky-400">{{ scope.row.folio }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-[220px]">{{ scope.row.branch_name }}</p>
                            </div>
                        </template>
                    </el-table-column>

                    <el-table-column label="Vendedor" min-width="130">
                        <template #default="scope">
                            <p class="text-sm">{{ scope.row.seller_name }}</p>
                        </template>
                    </el-table-column>

                    <el-table-column label="Productos" min-width="185">
                        <template #default="scope">
                            <el-tooltip placement="top" effect="dark" popper-class="product-tooltip-popper">
                                <template #content>
                                    <ul class="space-y-2 text-xs max-w-xs">
                                        <li v-for="product in scope.row.products" :key="product.sale_product_id" class="flex items-center gap-2">
                                            <img v-if="product.image_url" :src="product.image_url" :alt="product.name" @error="handleImageError"
                                                class="size-9 rounded-md object-cover border border-gray-200 dark:border-slate-600 bg-white shrink-0" />
                                            <span v-else class="size-9 rounded-md flex items-center justify-center bg-gray-100 dark:bg-slate-700 text-gray-400 shrink-0">
                                                <i class="fa-solid fa-image"></i>
                                            </span>
                                            <span class="whitespace-normal product-tooltip-name">
                                                <strong class="product-tooltip-qty">{{ product.quantity }}</strong> × {{ product.name }}
                                                <span v-if="product.code" class="block text-[10px] product-tooltip-code">{{ product.code }}</span>
                                            </span>
                                        </li>
                                    </ul>
                                </template>
                                <div class="flex items-center gap-2 cursor-pointer">
                                    <span class="bg-blue-100 text-blue-800 text-xs font-semibold px-2 py-0.5 rounded dark:bg-blue-900 dark:text-blue-300 whitespace-nowrap">
                                        {{ scope.row.products.length }} producto(s)
                                    </span>
                                </div>
                            </el-tooltip>
                        </template>
                    </el-table-column>

                    <el-table-column label="Ingreso a embarques" min-width="155">
                        <template #default="scope">
                            <p class="text-xs text-gray-600 dark:text-gray-300">{{ formatDateTime(scope.row.entered_shipping_at) }}</p>
                            <p class="text-[11px] text-gray-400">{{ scope.row.age_calendar_days }} días naturales</p>
                        </template>
                    </el-table-column>

                    <el-table-column label="Antigüedad" width="135" align="center">
                        <template #default="scope">
                            <span :class="semaforoBadgeClass(scope.row.semaforo)" class="px-2.5 py-1 rounded-full text-xs font-bold whitespace-nowrap">
                                {{ scope.row.age_business_days }} día(s) hábil(es)
                            </span>
                        </template>
                    </el-table-column>

                    <el-table-column label="Fecha tentativa" min-width="155">
                        <template #default="scope">
                            <template v-if="scope.row.promise_date">
                                <p class="font-semibold text-sm text-gray-800 dark:text-gray-100">{{ formatDate(scope.row.promise_date) }}</p>
                                <span :class="committedBadgeClass(scope.row.committed_status)" class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-bold">
                                    {{ committedStatusLabel(scope.row.committed_status) }}
                                </span>
                            </template>
                            <template v-else>
                                <p class="font-semibold text-sm text-gray-500 dark:text-gray-400">Sin fecha</p>
                                <button v-if="canManage" type="button" @click.stop="openDateModal(scope.row)"
                                    class="mt-1 inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 hover:bg-amber-500/25 transition">
                                    <i class="fa-solid fa-calendar-plus"></i> Agregar fecha
                                </button>
                            </template>
                        </template>
                    </el-table-column>

                    <el-table-column label="Control comercial" min-width="170">
                        <template #default="scope">
                            <p v-if="scope.row.commercial_delay_days > 0" class="text-xs font-bold text-red-600 dark:text-red-400">
                                Retraso atribuible: {{ scope.row.commercial_delay_days }} día(s)
                            </p>
                            <p v-else class="text-xs font-semibold text-green-600 dark:text-green-400">
                                Sin retraso atribuible
                            </p>
                            <p v-if="scope.row.oc_wait_started_at" class="text-[11px] text-purple-600 dark:text-purple-300 mt-0.5">
                                <span v-if="scope.row.is_waiting_oc" class="font-bold">En espera de OC</span>
                                <span v-else>Espera OC documentada</span>
                                · {{ scope.row.oc_wait_days }} día(s)
                            </p>
                            <p v-if="scope.row.is_due_date_exception" class="text-[11px] text-amber-600 dark:text-amber-400 font-semibold mt-0.5">
                                Fecha vencida durante espera de OC
                            </p>
                        </template>
                    </el-table-column>

                    <el-table-column label="Paquetería / Guía" min-width="175">
                        <template #default="scope">
                            <div class="flex items-start justify-between gap-2">
                                <p v-if="scope.row.tracking_guide" class="text-xs font-semibold text-gray-700 dark:text-gray-200 break-all">
                                    {{ scope.row.shipping_company || 'Sin paquetería' }}
                                    <span class="text-gray-400 font-normal mx-0.5">·</span>
                                    <span class="font-normal text-gray-500 dark:text-gray-400">{{ scope.row.tracking_guide }}</span>
                                </p>
                                <button v-if="canManage" type="button" title="Agregar o editar paquetería y guía" @click.stop="openGuideModal(scope.row)"
                                    class="shrink-0 inline-flex items-center gap-1 px-2 py-1 rounded-md text-[10px] font-bold bg-primary/10 text-primary dark:text-sky-300 hover:bg-primary/20 transition whitespace-nowrap">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    {{ scope.row.tracking_guide ? 'Editar' : 'Agregar guía' }}
                                </button>
                            </div>
                        </template>
                    </el-table-column>

                    <el-table-column label="Acciones" width="78" fixed="right" align="center">
                        <template #default="scope">
                            <div class="inline-flex" @click.stop>
                                <el-dropdown trigger="click" @command="command => handlePendingAction(command, scope.row)">
                                    <button type="button" title="Acciones" @click.stop
                                        class="size-8 inline-flex items-center justify-center rounded-lg bg-gray-100 dark:bg-slate-800 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-slate-700 border border-gray-200 dark:border-slate-600 transition">
                                        <i class="fa-solid fa-ellipsis"></i>
                                    </button>
                                    <template #dropdown>
                                        <el-dropdown-menu>
                                            <el-dropdown-item v-if="canSend" command="send">
                                                <i class="fa-solid fa-truck-fast mr-2 text-green-600"></i> Confirmar salida (ENVIAR)
                                            </el-dropdown-item>
                                            <el-dropdown-item v-if="canManage" command="date" :divided="canSend">
                                                <i class="fa-solid fa-calendar-day mr-2 text-amber-600"></i> Editar fecha tentativa
                                            </el-dropdown-item>
                                            <el-dropdown-item command="shipments" divided>
                                                <i class="fa-solid fa-layer-group mr-2 text-blue-600"></i> Detalles de envío
                                            </el-dropdown-item>
                                            <el-dropdown-item command="sale">
                                                <i class="fa-solid fa-file-invoice mr-2 text-gray-500"></i> Ver orden de venta
                                            </el-dropdown-item>
                                        </el-dropdown-menu>
                                    </template>
                                </el-dropdown>
                            </div>
                        </template>
                    </el-table-column>
                </el-table>
            </div>

            <div v-if="(embarques.pending?.total || 0) > (embarques.pending?.per_page || 15)" class="shrink-0 flex justify-center">
                <el-pagination background layout="prev, pager, next"
                    :current-page="embarques.pending?.current_page || 1"
                    :page-size="embarques.pending?.per_page || 15"
                    :total="embarques.pending?.total || 0"
                    @current-change="changePendingPage" />
            </div>
        </div>

        <!-- ===== HISTORIAL ===== -->
        <div v-else class="flex flex-col min-h-0 xl:flex-1 gap-3 mt-3">
            <div class="shrink-0 flex flex-col lg:flex-row flex-wrap gap-3 lg:items-center bg-gray-50 dark:bg-slate-800/60 rounded-xl p-3 border border-gray-200 dark:border-slate-700">
                <el-input v-model="historyFilters.search" @keyup.enter="applyHistoryFilters" placeholder="Buscar folio, cliente, vendedor o guía..." clearable class="!w-full lg:!w-72" />
                <el-select v-model="sellerFilter" @change="applySellerFilter" placeholder="Vendedor" class="!w-full lg:!w-48">
                    <el-option label="Todos los vendedores" value="all" />
                    <el-option v-for="seller in embarques.sellers || []" :key="seller.id" :label="seller.name" :value="seller.id" />
                </el-select>
                <el-select v-model="historyFilters.compliance" @change="applyHistoryFilters" placeholder="Cumplimiento" class="!w-full lg:!w-40">
                    <el-option label="Todos" value="todos" />
                    <el-option label="Cumplida" value="cumplida" />
                    <el-option label="Vencida" value="vencida" />
                    <el-option label="Sin fecha" value="sin_fecha" />
                </el-select>
                <el-date-picker v-model="historyFilters.from" @change="applyHistoryFilters" type="date" placeholder="Desde" format="YYYY-MM-DD" value-format="YYYY-MM-DD" class="!w-full lg:!w-36" />
                <el-date-picker v-model="historyFilters.to" @change="applyHistoryFilters" type="date" placeholder="Hasta" format="YYYY-MM-DD" value-format="YYYY-MM-DD" class="!w-full lg:!w-36" />
                <button type="button" @click="clearHistoryFilters" class="text-xs font-semibold text-gray-500 hover:text-gray-800 dark:hover:text-white underline underline-offset-2">
                    Limpiar filtros
                </button>
            </div>

            <div class="h-[60vh] xl:h-auto xl:flex-1 xl:min-h-0 rounded-xl border border-gray-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900">
                <el-table :data="embarques.history?.data || []" height="100%" style="width: 100%" stripe row-class-name="cursor-pointer" @row-click="openDetails" class="dark:!bg-slate-900 dark:!text-gray-300">
                    <el-table-column label="Folio / Cliente" min-width="170">
                        <template #default="scope">
                            <div class="text-left">
                                <p class="font-bold text-primary dark:text-sky-400">{{ scope.row.folio }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate max-w-[210px]">{{ scope.row.branch_name }}</p>
                            </div>
                        </template>
                    </el-table-column>
                    <el-table-column label="Vendedor" min-width="120">
                        <template #default="scope"><span class="text-sm">{{ scope.row.seller_name }}</span></template>
                    </el-table-column>
                    <el-table-column label="Fecha tentativa" width="125">
                        <template #default="scope">{{ formatDate(scope.row.promise_date) }}</template>
                    </el-table-column>
                    <el-table-column label="Ingreso" width="150">
                        <template #default="scope">{{ formatDateTime(scope.row.entered_shipping_at) }}</template>
                    </el-table-column>
                    <el-table-column label="Salida (ENVIAR)" width="150">
                        <template #default="scope">{{ formatDateTime(scope.row.sent_at) }}</template>
                    </el-table-column>
                    <el-table-column label="Confirmó" min-width="120">
                        <template #default="scope">{{ scope.row.sent_registered_by || scope.row.sent_by || 'N/A' }}</template>
                    </el-table-column>
                    <el-table-column label="Paquetería / Guía" min-width="150">
                        <template #default="scope">
                            <p class="text-xs font-semibold">{{ scope.row.shipping_company || 'N/A' }}</p>
                            <p class="text-[11px] text-gray-500 break-all">{{ scope.row.tracking_guide || 'Sin guía' }}</p>
                        </template>
                    </el-table-column>
                    <el-table-column label="Antigüedad" width="105" align="center">
                        <template #default="scope"><span class="font-bold text-xs">{{ scope.row.age_business_days }} d.h.</span></template>
                    </el-table-column>
                    <el-table-column label="Evaluable" width="95" align="center">
                        <template #default="scope"><span class="text-xs">{{ scope.row.evaluable_commercial_days }} d.h.</span></template>
                    </el-table-column>
                    <el-table-column label="Espera OC" width="95" align="center">
                        <template #default="scope"><span class="text-xs text-purple-600 dark:text-purple-300">{{ scope.row.oc_wait_days }} d.h.</span></template>
                    </el-table-column>
                    <el-table-column label="Cumplimiento" width="110" align="center">
                        <template #default="scope">
                            <span :class="complianceBadgeClass(scope.row.compliance)" class="px-2 py-0.5 rounded-full text-[10px] font-bold">
                                {{ complianceLabel(scope.row.compliance) }}
                            </span>
                        </template>
                    </el-table-column>
                </el-table>
            </div>

            <div v-if="(embarques.history?.total || 0) > (embarques.history?.per_page || 15)" class="shrink-0 flex justify-center">
                <el-pagination background layout="prev, pager, next"
                    :current-page="embarques.history?.current_page || 1"
                    :page-size="embarques.history?.per_page || 15"
                    :total="embarques.history?.total || 0"
                    @current-change="changeHistoryPage" />
            </div>
        </div>
        </div>

        <!-- ===== COLUMNA DERECHA: ESTADÍSTICAS ===== -->
        <div class="flex flex-col min-h-0 xl:h-full overflow-hidden rounded-xl border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
            <div class="shrink-0 pb-3 border-b border-gray-200 dark:border-slate-700">
                <h3 class="text-lg font-bold text-gray-800 dark:text-white flex items-center">
                    <i class="fa-solid fa-chart-line mr-2 text-primary"></i>
                    Estadísticas de embarques
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Resumen operativo y comercial de los paquetes físicamente en el área de embarques.
                </p>
                <p class="text-[11px] text-gray-400 dark:text-gray-500 mt-1">
                    Las estadísticas se actualizan con el filtro de vendedor de la tabla.
                </p>
            </div>
            <div class="xl:flex-1 xl:min-h-0 xl:overflow-y-auto xl:pr-1 pt-4 space-y-4">

        <!-- Indicadores -->
        <div class="grid grid-cols-1 gap-3">
            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Paquetes pendientes</p>
                <p class="mt-1 text-3xl font-extrabold text-gray-900 dark:text-white">{{ indicators.total_pending ?? 0 }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                    Antigüedad promedio: <strong class="text-gray-700 dark:text-gray-200">{{ indicators.avg_pending_age_days ?? 0 }}</strong> días hábiles · Físico en embarques
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Semáforo operativo</p>
                <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-bold">
                    <button type="button" @click="setSemaforo('verde')" class="px-2.5 py-1 rounded-md bg-green-500/15 text-green-600 dark:text-green-400 hover:ring-2 hover:ring-green-400 transition">
                        Verde {{ indicators.by_semaforo?.verde ?? 0 }}
                    </button>
                    <button type="button" @click="setSemaforo('amarillo')" class="px-2.5 py-1 rounded-md bg-yellow-500/15 text-yellow-600 dark:text-yellow-300 hover:ring-2 hover:ring-yellow-400 transition">
                        Amarillo {{ indicators.by_semaforo?.amarillo ?? 0 }}
                    </button>
                    <button type="button" @click="setSemaforo('rojo')" class="px-2.5 py-1 rounded-md bg-red-500/15 text-red-600 dark:text-red-400 hover:ring-2 hover:ring-red-400 transition">
                        Rojo {{ indicators.by_semaforo?.rojo ?? 0 }}
                    </button>
                    <button type="button" @click="setSemaforo('morado')" class="px-2.5 py-1 rounded-md bg-purple-500/15 text-purple-600 dark:text-purple-300 hover:ring-2 hover:ring-purple-400 transition">
                        Morado {{ indicators.by_semaforo?.morado ?? 0 }}
                    </button>
                </div>
                <div class="mt-3 h-2.5 rounded-full bg-gray-200 dark:bg-slate-700 overflow-hidden flex">
                    <div class="h-full bg-green-500 transition-all duration-500" :style="{ width: semaforoPercent('verde') + '%' }"></div>
                    <div class="h-full bg-yellow-400 transition-all duration-500" :style="{ width: semaforoPercent('amarillo') + '%' }"></div>
                    <div class="h-full bg-red-500 transition-all duration-500" :style="{ width: semaforoPercent('rojo') + '%' }"></div>
                    <div class="h-full bg-purple-500 transition-all duration-500" :style="{ width: semaforoPercent('morado') + '%' }"></div>
                </div>
                <div class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[10px] leading-tight text-gray-500 dark:text-gray-400">
                    <p><span class="inline-block size-2 rounded-full bg-green-500 mr-1"></span><strong class="text-green-600 dark:text-green-400">Verde:</strong> 0 a 1 día hábil</p>
                    <p><span class="inline-block size-2 rounded-full bg-yellow-400 mr-1"></span><strong class="text-yellow-600 dark:text-yellow-300">Amarillo:</strong> 2 días hábiles</p>
                    <p><span class="inline-block size-2 rounded-full bg-red-500 mr-1"></span><strong class="text-red-600 dark:text-red-400">Rojo:</strong> 3 o más días hábiles</p>
                    <p><span class="inline-block size-2 rounded-full bg-purple-500 mr-1"></span><strong class="text-purple-600 dark:text-purple-300">Morado:</strong> espera de OC</p>
                </div>
                <p class="text-[10px] leading-tight text-gray-400 dark:text-gray-500 mt-1">
                    La antigüedad se mide en días hábiles desde que el paquete ingresa a embarques. En morado la antigüedad física sigue contando.
                </p>
            </div>

            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Cumplimiento fecha comprometida</p>
                    <p class="mt-1 text-2xl font-extrabold text-blue-500 dark:text-sky-400">{{ indicators.compliance_pct ?? 0 }}%</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        {{ indicators.compliant_count ?? 0 }} de {{ indicators.evaluated_count ?? 0 }} salidas evaluadas
                    </p>
                </div>
                <div class="size-16 rounded-full flex items-center justify-center shrink-0" :style="complianceRingStyle">
                    <div class="size-12 rounded-full bg-gray-50 dark:bg-slate-800 flex items-center justify-center text-[11px] font-bold text-gray-700 dark:text-gray-200">
                        {{ indicators.compliance_pct ?? 0 }}%
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Tiempos y salidas</p>
                <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                    <div>
                        <p class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ indicators.avg_physical_days ?? 0 }}d</p>
                        <p class="text-[10px] uppercase tracking-wide text-gray-500">Físico</p>
                    </div>
                    <div class="border-x border-gray-200 dark:border-slate-700">
                        <p class="text-2xl font-extrabold text-red-600 dark:text-red-400">{{ indicators.avg_commercial_delay_days ?? 0 }}d</p>
                        <p class="text-[10px] uppercase tracking-wide text-gray-500">Retraso</p>
                    </div>
                    <div>
                        <p class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ indicators.exits_month ?? 0 }}</p>
                        <p class="text-[10px] uppercase tracking-wide text-gray-500">Salidas/mes</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ranking de retrasos por vendedor -->
        <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
            <h4 class="font-bold text-sm text-gray-800 dark:text-gray-100">
                <i class="fa-solid fa-ranking-star mr-1.5 text-primary"></i> Vendedores por retraso acumulado
            </h4>
            <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                Ordenados de mayor a menor oportunidad de mejora: primero aparecen los vendedores con más apoyo posible en seguimiento y atención, y al final quienes muestran el mejor desempeño.
            </p>
            <div class="mt-3 space-y-2.5">
                <div v-for="(seller, index) in delayRanking" :key="seller.seller_id || seller.seller_name">
                    <div class="flex items-center gap-2 text-xs">
                        <span class="size-5 rounded-full bg-white dark:bg-slate-900 border border-gray-200 dark:border-slate-600 flex items-center justify-center text-[10px] font-bold text-gray-600 dark:text-gray-300 shrink-0">
                            {{ index + 1 }}
                        </span>
                        <span class="font-semibold text-gray-700 dark:text-gray-200 truncate" :title="seller.seller_name">{{ seller.seller_name }}</span>
                        <span class="ml-auto whitespace-nowrap text-gray-500 dark:text-gray-400">
                            <strong :class="seller.delay_days_total > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-green-600 dark:text-green-400'">
                                {{ seller.delay_days_total }} día(s) de retraso
                            </strong>
                            · {{ seller.delayed_count }} envío(s)
                        </span>
                    </div>
                    <div class="mt-1.5 h-1.5 rounded-full bg-gray-200 dark:bg-slate-700 overflow-hidden">
                        <div class="h-full rounded-full transition-all duration-500"
                            :class="delayRankingBarClass(seller)"
                            :style="{ width: delayRankingBarPercent(seller) + '%' }"></div>
                    </div>
                    <p class="mt-1 text-[10px] text-gray-400 dark:text-gray-500">
                        {{ seller.pending }} pendiente(s) · {{ seller.sent }} salida(s) histórica(s)
                        <span v-if="seller.compliance_pct !== null"> · {{ seller.compliance_pct }}% cumplimiento</span>
                    </p>
                </div>
                <p v-if="!delayRanking.length" class="text-xs text-gray-400">Sin información de retrasos por vendedor.</p>
            </div>
        </div>

        <!-- Pendientes por vendedor -->
        <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Pendientes por vendedor</p>
            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3">
                <div v-for="seller in (indicators.pending_by_seller || []).slice(0, 10)" :key="seller.seller_id || seller.seller_name">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-semibold text-gray-700 dark:text-gray-200 truncate" :title="seller.seller_name">{{ seller.seller_name }}</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">{{ seller.count }}</span>
                    </div>
                    <div class="mt-1.5 h-1.5 rounded-full bg-gray-200 dark:bg-slate-700 overflow-hidden">
                        <div class="h-full rounded-full bg-primary dark:bg-sky-400" :style="{ width: sellerBarPercent(seller.count) + '%' }"></div>
                    </div>
                </div>
                <p v-if="!(indicators.pending_by_seller || []).length" class="text-xs text-gray-400">Sin pendientes</p>
            </div>
        </div>

        <!-- Gráficas detalladas -->
        <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4 space-y-4">
            <div>
                <h4 class="font-bold text-sm text-gray-800 dark:text-gray-100">
                    <i class="fa-solid fa-chart-pie mr-1.5 text-primary"></i> Gráficas detalladas
                </h4>
                <p class="text-[11px] text-gray-500 dark:text-gray-400">Distribución, tendencias y cumplimiento comercial.</p>
            </div>

            <div class="grid grid-cols-1 gap-4">
                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Semáforo operativo</h5>
                    <apexchart type="donut" height="260" :options="semaforoChartOptions" :series="semaforoChartSeries" />
                </div>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Pendientes por vendedor</h5>
                    <apexchart type="bar" height="260" :options="sellerPendingChartOptions" :series="sellerPendingChartSeries" />
                </div>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Fecha comprometida</h5>
                    <apexchart type="bar" height="260" :options="committedChartOptions" :series="committedChartSeries" />
                </div>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Salidas de los últimos 14 días</h5>
                    <apexchart type="area" height="260" :options="exitsTrendChartOptions" :series="exitsTrendChartSeries" />
                </div>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Histórico por vendedor (salidas vs cumplidas)</h5>
                    <apexchart type="bar" height="260" :options="historySellerChartOptions" :series="historySellerChartSeries" />
                </div>

                <div class="rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4">
                    <h5 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-300 mb-2">Histórico por cliente</h5>
                    <apexchart type="bar" height="260" :options="historyClientChartOptions" :series="historyClientChartSeries" />
                </div>
            </div>
        </div>

        <!-- Histórico por vendedor y por cliente -->
        <div class="grid grid-cols-1 gap-3">
            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
                <h4 class="font-bold text-sm text-gray-800 dark:text-gray-100 mb-2">Histórico por vendedor</h4>
                <div class="space-y-1.5 max-h-52 overflow-y-auto pr-1">
                    <div v-for="seller in indicators.history_by_seller || []" :key="seller.seller_id || seller.seller_name" class="flex items-center justify-between text-xs gap-2">
                        <span class="truncate text-gray-700 dark:text-gray-300">{{ seller.seller_name }}</span>
                        <span class="whitespace-nowrap text-gray-500 dark:text-gray-400">
                            {{ seller.sent }} salidas · {{ seller.compliance_pct }}% cumplimiento
                            <span v-if="seller.waiting_oc" class="text-purple-600 dark:text-purple-300"> · {{ seller.waiting_oc }} espera OC</span>
                        </span>
                    </div>
                    <p v-if="!(indicators.history_by_seller || []).length" class="text-xs text-gray-400">Sin salidas registradas.</p>
                </div>
            </div>
            <div class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/60 dark:bg-slate-800/40 p-4">
                <h4 class="font-bold text-sm text-gray-800 dark:text-gray-100 mb-2">Histórico por cliente</h4>
                <div class="space-y-1.5 max-h-52 overflow-y-auto pr-1">
                    <div v-for="client in indicators.history_by_client || []" :key="client.branch_id || client.branch_name" class="flex items-center justify-between text-xs gap-2">
                        <span class="truncate text-gray-700 dark:text-gray-300">{{ client.branch_name }}</span>
                        <span class="whitespace-nowrap text-gray-500 dark:text-gray-400">{{ client.sent }} salidas · {{ client.compliance_pct }}%</span>
                    </div>
                    <p v-if="!(indicators.history_by_client || []).length" class="text-xs text-gray-400">Sin salidas registradas.</p>
                </div>
            </div>
        </div>

            </div>
        </div>

        <!-- ===== MODAL DETALLE ===== -->
        <el-dialog v-model="detailsVisible" :title="`Detalle de paquete ${selectedEntry?.folio || ''}`" width="820px">
            <div v-if="selectedEntry" class="space-y-5 max-h-[70vh] overflow-y-auto pr-2">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Cliente</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ selectedEntry.branch_name }}</p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Vendedor</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ selectedEntry.seller_name }}</p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Estado</p>
                        <p class="font-semibold" :class="selectedEntry.is_waiting_oc ? 'text-purple-600 dark:text-purple-300' : (selectedEntry.sent_at ? 'text-green-600 dark:text-green-400' : 'text-gray-800 dark:text-gray-100')">
                            {{ selectedEntry.sent_at ? 'Enviado' : (selectedEntry.is_waiting_oc ? 'En espera de OC' : 'En embarques') }}
                        </p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Ingreso a embarques</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ formatDateTime(selectedEntry.entered_shipping_at) }}</p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Fecha tentativa</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ formatDate(selectedEntry.promise_date) }}</p>
                        <p v-if="selectedEntry.original_promise_date && selectedEntry.original_promise_date !== selectedEntry.promise_date" class="text-[10px] text-amber-600 dark:text-amber-400">
                            Original: {{ formatDate(selectedEntry.original_promise_date) }}
                        </p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Antigüedad</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ selectedEntry.age_business_days }} día(s) hábil(es)</p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Estatus OCE de la OV</p>
                        <p class="font-semibold text-gray-800 dark:text-gray-100">{{ selectedEntry.sale_oce_status || 'Sin estatus' }}</p>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">Productos</p>
                    <div class="space-y-1.5">
                        <div v-for="product in selectedEntry.products" :key="product.sale_product_id" class="flex items-center justify-between gap-3 text-sm bg-gray-50 dark:bg-slate-800 rounded px-3 py-2">
                            <div class="flex items-center gap-3 min-w-0">
                                <img v-if="product.image_url" :src="product.image_url" :alt="product.name" @error="handleImageError"
                                    class="size-10 rounded-lg object-cover border border-gray-200 dark:border-slate-600 bg-white shrink-0" />
                                <span v-else class="size-10 rounded-lg flex items-center justify-center bg-gray-100 dark:bg-slate-700 text-gray-400 shrink-0">
                                    <i class="fa-solid fa-image"></i>
                                </span>
                                <span class="text-gray-700 dark:text-gray-200 truncate" :title="product.name">
                                    {{ product.name }} <span class="text-xs text-gray-400">{{ product.code }}</span>
                                </span>
                            </div>
                            <span class="font-bold text-gray-800 dark:text-gray-100 whitespace-nowrap">{{ product.quantity }}</span>
                        </div>
                    </div>
                </div>

                <div v-if="selectedEntry.oc_wait_started_at" class="rounded-lg border border-purple-200 dark:border-purple-800 bg-purple-50 dark:bg-purple-900/20 p-4 text-sm">
                    <p class="font-bold text-purple-700 dark:text-purple-300">Excepción: en espera de OC</p>
                    <p class="text-xs text-purple-700/80 dark:text-purple-300/80 mt-1">
                        Inicio: {{ formatDateTime(selectedEntry.oc_wait_started_at) }} por {{ selectedEntry.oc_wait_started_by || 'N/A' }}
                        <span v-if="selectedEntry.oc_wait_ended_at"> · Fin: {{ formatDateTime(selectedEntry.oc_wait_ended_at) }} por {{ selectedEntry.oc_wait_ended_by || 'N/A' }}</span>
                        <span v-else> · Activa</span>
                    </p>
                    <p class="mt-2 text-sm text-purple-800 dark:text-purple-200"><strong>Motivo:</strong> {{ selectedEntry.oc_wait_reason }}</p>
                    <p class="text-xs text-purple-700/80 dark:text-purple-300/80 mt-1">Periodo documentado: {{ selectedEntry.oc_wait_days }} día(s) hábil(es) excluidos del retraso atribuible al vendedor.</p>
                </div>

                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">Evidencias de OC</p>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <a v-for="file in [...(selectedEntry.sale_oc_request_evidence || []), ...(selectedEntry.oc_wait_evidence || [])]" :key="file.id"
                            :href="file.original_url" target="_blank" class="border dark:border-slate-700 rounded-lg p-2 hover:border-blue-400 transition">
                            <img v-if="file.mime_type?.includes('image')" :src="file.original_url" class="w-full h-20 object-cover rounded mb-1" />
                            <i v-else class="fa-regular fa-file-pdf text-2xl text-red-500"></i>
                            <p class="text-[10px] text-gray-600 dark:text-gray-400 truncate">{{ file.file_name }}</p>
                            <p class="text-[9px] text-gray-400">{{ file.collection_name === 'oce_request_evidence' ? 'Solicitud de OC' : 'Evidencia de espera OC' }}</p>
                        </a>
                        <p v-if="!(selectedEntry.sale_oc_request_evidence || []).length && !(selectedEntry.oc_wait_evidence || []).length" class="text-xs text-gray-400 italic">Sin evidencias de OC adjuntas.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">Historial de fecha tentativa</p>
                        <div v-if="(selectedEntry.promise_date_history || []).length" class="space-y-1">
                            <p v-for="(history, index) in selectedEntry.promise_date_history" :key="index" class="text-xs text-gray-600 dark:text-gray-300">
                                {{ formatDate(history.previous_date) }} → <strong>{{ formatDate(history.new_date) }}</strong>
                                · {{ history.changed_by_name || 'N/A' }}
                                <span class="text-gray-400">· {{ formatDateTime(history.changed_at) }}</span>
                            </p>
                        </div>
                        <p v-else class="text-xs text-gray-400 italic">Sin cambios de fecha.</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">Eventos del paquete</p>
                        <div v-if="(selectedEntry.shipping_events || []).length" class="space-y-1 max-h-40 overflow-y-auto pr-1">
                            <p v-for="(event, index) in selectedEntry.shipping_events" :key="index" class="text-xs text-gray-600 dark:text-gray-300">
                                <strong class="capitalize">{{ (event.type || '').replaceAll('_', ' ') }}</strong> · {{ formatDateTime(event.event_at) }}
                                <span class="text-gray-400">· {{ event.user_name || 'Sistema' }}</span>
                                <br><span class="text-gray-500">{{ event.description }}</span>
                            </p>
                        </div>
                        <p v-else class="text-xs text-gray-400 italic">Sin eventos registrados.</p>
                    </div>
                </div>
            </div>
            <template #footer>
                <el-button @click="detailsVisible = false">Cerrar</el-button>
            </template>
        </el-dialog>

        <!-- ===== MODAL ENVIAR ===== -->
        <el-dialog v-model="sendVisible" title="Confirmar salida física (ENVIAR)" width="560px">
            <div v-if="selectedEntry" class="space-y-4">
                <div class="rounded-lg bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 p-3 text-sm text-green-800 dark:text-green-300">
                    <p class="font-bold">{{ selectedEntry.folio }} · {{ selectedEntry.branch_name }}</p>
                    <p class="text-xs mt-1">Confirma solo después de verificar la salida física de la mercancía y las guías firmadas. Se registrará fecha, hora y usuario.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Fecha y hora de salida *</label>
                        <el-date-picker v-model="sendForm.sent_at" type="datetime" format="YYYY/MM/DD HH:mm" value-format="YYYY-MM-DD HH:mm:ss" class="!w-full" />
                        <p v-if="sendForm.errors.sent_at" class="text-red-500 text-xs mt-1">{{ sendForm.errors.sent_at }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Confirmado por *</label>
                        <el-input v-model="sendForm.sent_by" placeholder="Nombre de quien confirma" />
                        <p v-if="sendForm.errors.sent_by" class="text-red-500 text-xs mt-1">{{ sendForm.errors.sent_by }}</p>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notas (opcional)</label>
                    <el-input v-model="sendForm.notes" type="textarea" :rows="2" placeholder="Observaciones de la salida..." />
                    <p v-if="sendForm.errors.notes" class="text-red-500 text-xs mt-1">{{ sendForm.errors.notes }}</p>
                </div>
                <p v-if="selectedEntry.is_waiting_oc" class="text-xs text-purple-700 dark:text-purple-300">
                    El paquete está en espera de OC; al confirmar la salida se cerrará el periodo de espera.
                </p>
            </div>
            <template #footer>
                <el-button @click="sendVisible = false">Cancelar</el-button>
                <el-button type="success" :loading="sendForm.processing" @click="submitSend">Confirmar ENVIAR</el-button>
            </template>
        </el-dialog>

        <!-- ===== MODAL FECHA TENTATIVA ===== -->
        <el-dialog v-model="dateVisible" :title="selectedEntry?.promise_date ? 'Editar fecha tentativa de entrega' : 'Agregar fecha tentativa de entrega'" width="520px">
            <div v-if="selectedEntry" class="space-y-4">
                <div v-if="selectedEntry.promise_date" class="grid grid-cols-2 gap-3 text-sm">
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Fecha original</p>
                        <p class="font-semibold">{{ formatDate(selectedEntry.original_promise_date) }}</p>
                    </div>
                    <div class="bg-gray-50 dark:bg-slate-800 rounded-lg p-3">
                        <p class="text-[11px] uppercase text-gray-500">Fecha actual</p>
                        <p class="font-semibold">{{ formatDate(selectedEntry.promise_date) }}</p>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nueva fecha tentativa *</label>
                    <el-date-picker v-model="dateForm.promise_date" type="date" format="YYYY-MM-DD" value-format="YYYY-MM-DD" class="!w-full" />
                    <p v-if="dateForm.errors.promise_date" class="text-red-500 text-xs mt-1">{{ dateForm.errors.promise_date }}</p>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    <template v-if="selectedEntry.promise_date">
                        El cambio conservará la fecha anterior, la nueva fecha, la fecha/hora del cambio y el usuario responsable en el histórico.
                    </template>
                    <template v-else>
                        Al guardar se registrará la fecha tentativa y el usuario responsable en el histórico.
                    </template>
                </p>
            </div>
            <template #footer>
                <el-button @click="dateVisible = false">Cancelar</el-button>
                <el-button type="primary" :loading="dateForm.processing" @click="submitDate">Guardar fecha</el-button>
            </template>
        </el-dialog>

        <!-- ===== MODAL PAQUETERÍA / GUÍA ===== -->
        <el-dialog v-model="guideVisible" title="Paquetería y guía" width="520px">
            <div v-if="selectedEntry" class="space-y-4">
                <div class="rounded-lg bg-gray-50 dark:bg-slate-800 p-3 text-sm">
                    <p class="font-bold text-gray-800 dark:text-gray-100">{{ selectedEntry.folio }} · {{ selectedEntry.branch_name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Captura la paquetería y el número de guía del paquete.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Paquetería *</label>
                    <el-input v-model="guideForm.shipping_company" placeholder="Ej. DHL, FedEx, PaqueteExpress..." />
                    <p v-if="guideForm.errors.shipping_company" class="text-red-500 text-xs mt-1">{{ guideForm.errors.shipping_company }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Guía *</label>
                    <el-input v-model="guideForm.tracking_guide" placeholder="Número de rastreo..." />
                    <p v-if="guideForm.errors.tracking_guide" class="text-red-500 text-xs mt-1">{{ guideForm.errors.tracking_guide }}</p>
                </div>
            </div>
            <template #footer>
                <el-button @click="guideVisible = false">Cancelar</el-button>
                <el-button type="primary" :loading="guideForm.processing" @click="submitGuide">Guardar guía</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script>
import { router, useForm } from '@inertiajs/vue3';
import { ElMessage } from 'element-plus';
import VueApexCharts from 'vue3-apexcharts';

export default {
    name: 'EmbarquesTab',
    components: { apexchart: VueApexCharts },
    props: {
        embarques: {
            type: Object,
            required: true,
        },
    },
    data() {
        const filters = this.embarques.filters || {};
        const historyFilters = this.embarques.history_filters || {};
        return {
            activeSubTab: 'pendientes',
            sellerFilter: filters.seller_id || 'all',
            pendingFilters: {
                search: filters.search || '',
                semaforo: filters.semaforo || 'todos',
                committed: filters.committed || 'todos',
                oc_wait: !!filters.oc_wait,
            },
            historyFilters: {
                search: historyFilters.search || '',
                compliance: historyFilters.compliance || 'todos',
                from: historyFilters.from || null,
                to: historyFilters.to || null,
            },
            detailsVisible: false,
            selectedEntry: null,
            sendVisible: false,
            sendForm: useForm({
                sent_at: '',
                sent_by: '',
                notes: '',
            }),
            dateVisible: false,
            dateForm: useForm({
                promise_date: '',
            }),
            guideVisible: false,
            guideForm: useForm({
                shipping_company: '',
                tracking_guide: '',
            }),
        };
    },
    computed: {
        indicators() {
            return this.embarques.indicators || {};
        },
        delayRanking() {
            return this.embarques.delay_ranking_by_seller || [];
        },
        canSend() {
            return !!this.embarques.permissions?.send;
        },
        canManage() {
            return !!this.embarques.permissions?.manage;
        },
        complianceRingStyle() {
            const percentage = Math.max(0, Math.min(100, Number(this.indicators.compliance_pct || 0)));
            const deg = Math.round(percentage * 3.6);
            const track = this.chartThemeMode() === 'dark' ? '#334155' : '#e5e7eb';
            return { background: `conic-gradient(#3b82f6 ${deg}deg, ${track} ${deg}deg)` };
        },
        semaforoChartSeries() {
            const s = this.indicators.by_semaforo || {};
            return [s.verde || 0, s.amarillo || 0, s.rojo || 0, s.morado || 0];
        },
        semaforoChartOptions() {
            return {
                chart: { type: 'donut', background: 'transparent' },
                labels: ['Verde', 'Amarillo', 'Rojo', 'Morado'],
                colors: ['#22c55e', '#eab308', '#ef4444', '#a855f7'],
                legend: { position: 'bottom', labels: this.chartLegendLabels() },
                stroke: { colors: ['transparent'] },
                dataLabels: { enabled: true, formatter: (val) => `${Math.round(val)}%` },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '68%',
                            labels: {
                                show: true,
                                total: {
                                    show: true,
                                    label: 'Pendientes',
                                    color: this.chartThemeMode() === 'dark' ? '#e2e8f0' : '#334155',
                                    formatter: () => String(this.indicators.total_pending || 0),
                                },
                            },
                        },
                    },
                },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
        sellerPendingChartSeries() {
            const list = (this.indicators.pending_by_seller || []).slice(0, 10);
            return [{ name: 'Pendientes', data: list.map((seller) => Number(seller.count || 0)) }];
        },
        sellerPendingChartOptions() {
            const list = (this.indicators.pending_by_seller || []).slice(0, 10);
            return {
                chart: { type: 'bar', background: 'transparent', toolbar: { show: false } },
                plotOptions: { bar: { horizontal: true, borderRadius: 5, distributed: true, barHeight: '65%' } },
                colors: ['#3b82f6', '#6366f1', '#8b5cf6', '#ec4899', '#f59e0b', '#10b981', '#14b8a6', '#0ea5e9', '#f97316', '#64748b'],
                dataLabels: { enabled: true, offsetX: 12 },
                legend: { show: false },
                xaxis: {
                    categories: list.map((seller) => seller.seller_name),
                    labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#94a3b8' : '#64748b' } },
                },
                yaxis: { labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' } } },
                grid: { borderColor: this.chartThemeMode() === 'dark' ? '#334155' : '#e2e8f0' },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
        committedChartSeries() {
            const s = this.indicators.by_committed_status || {};
            return [{ name: 'Paquetes', data: [s.vencida || 0, s.vence_hoy || 0, s.proxima || 0, s.vigente || 0, s.sin_fecha || 0] }];
        },
        committedChartOptions() {
            return {
                chart: { type: 'bar', background: 'transparent', toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 5, columnWidth: '45%', distributed: true } },
                colors: ['#ef4444', '#f97316', '#eab308', '#22c55e', '#94a3b8'],
                dataLabels: { enabled: true },
                legend: { show: false },
                xaxis: {
                    categories: ['Vencida', 'Vence hoy', 'Próxima', 'Vigente', 'Sin fecha'],
                    labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#94a3b8' : '#64748b' } },
                },
                yaxis: { labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' } } },
                grid: { borderColor: this.chartThemeMode() === 'dark' ? '#334155' : '#e2e8f0' },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
        exitsTrendChartSeries() {
            const list = this.indicators.exits_trend || [];
            return [{ name: 'Salidas confirmadas', data: list.map((day) => Number(day.count || 0)) }];
        },
        exitsTrendChartOptions() {
            const list = this.indicators.exits_trend || [];
            return {
                chart: { type: 'area', background: 'transparent', toolbar: { show: false }, zoom: { enabled: false } },
                colors: ['#10b981'],
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 2.5 },
                fill: { type: 'gradient', gradient: { opacityFrom: 0.35, opacityTo: 0.05 } },
                markers: { size: 4 },
                xaxis: {
                    categories: list.map((day) => day.label),
                    labels: { rotate: -35, style: { colors: this.chartThemeMode() === 'dark' ? '#94a3b8' : '#64748b' } },
                },
                yaxis: {
                    min: 0,
                    forceNiceScale: true,
                    labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' } },
                },
                grid: { borderColor: this.chartThemeMode() === 'dark' ? '#334155' : '#e2e8f0' },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
        historySellerChartSeries() {
            const list = (this.indicators.history_by_seller || []).slice(0, 8);
            return [
                { name: 'Salidas', data: list.map((seller) => Number(seller.sent || 0)) },
                { name: 'Cumplidas', data: list.map((seller) => Number(seller.compliant || 0)) },
            ];
        },
        historySellerChartOptions() {
            const list = (this.indicators.history_by_seller || []).slice(0, 8);
            return {
                chart: { type: 'bar', background: 'transparent', toolbar: { show: false } },
                plotOptions: { bar: { borderRadius: 4, columnWidth: '55%' } },
                colors: ['#3b82f6', '#22c55e'],
                dataLabels: { enabled: false },
                legend: { position: 'top', labels: this.chartLegendLabels() },
                xaxis: {
                    categories: list.map((seller) => seller.seller_name),
                    labels: { rotate: -35, style: { colors: this.chartThemeMode() === 'dark' ? '#94a3b8' : '#64748b' } },
                },
                yaxis: { labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' } } },
                grid: { borderColor: this.chartThemeMode() === 'dark' ? '#334155' : '#e2e8f0' },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
        historyClientChartSeries() {
            const list = (this.indicators.history_by_client || []).slice(0, 8);
            return [
                { name: 'Salidas', data: list.map((client) => Number(client.sent || 0)) },
                { name: 'Cumplidas', data: list.map((client) => Number(client.compliant || 0)) },
            ];
        },
        historyClientChartOptions() {
            const list = (this.indicators.history_by_client || []).slice(0, 8);
            return {
                chart: { type: 'bar', background: 'transparent', toolbar: { show: false } },
                plotOptions: { bar: { horizontal: true, borderRadius: 4, barHeight: '55%' } },
                colors: ['#6366f1', '#22c55e'],
                dataLabels: { enabled: false },
                legend: { position: 'top', labels: this.chartLegendLabels() },
                xaxis: {
                    categories: list.map((client) => client.branch_name),
                    labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#94a3b8' : '#64748b' } },
                },
                yaxis: { labels: { style: { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' } } },
                grid: { borderColor: this.chartThemeMode() === 'dark' ? '#334155' : '#e2e8f0' },
                tooltip: { theme: this.chartThemeMode() },
            };
        },
    },
    methods: {
        chartThemeMode() {
            const isDark = typeof document !== 'undefined'
                && (document.documentElement.classList.contains('dark') || localStorage.getItem('darkMode') === 'true');
            return isDark ? 'dark' : 'light';
        },
        chartLegendLabels() {
            return { colors: this.chartThemeMode() === 'dark' ? '#cbd5e1' : '#475569' };
        },
        semaforoPercent(key) {
            const total = Number(this.indicators.total_pending || 0);
            const value = Number(this.indicators.by_semaforo?.[key] || 0);
            return total > 0 ? Math.round((value / total) * 100) : 0;
        },
        sellerBarPercent(count) {
            const counts = (this.indicators.pending_by_seller || []).map((seller) => Number(seller.count || 0));
            const max = Math.max(...counts, 1);
            return Math.round((Number(count || 0) / max) * 100);
        },
        pendingRowClass({ row }) {
            return `cursor-pointer embarques-row-${row.semaforo || 'verde'}`;
        },
        delayRankingBarPercent(seller) {
            const totals = this.delayRanking.map((item) => Number(item.delay_days_total || 0));
            const max = Math.max(...totals, 1);
            return Math.round((Number(seller.delay_days_total || 0) / max) * 100);
        },
        delayRankingBarClass(seller) {
            const total = Number(seller.delay_days_total || 0);
            if (total <= 0) return 'bg-green-500';
            const totals = this.delayRanking.map((item) => Number(item.delay_days_total || 0));
            const max = Math.max(...totals, 1);
            const ratio = total / max;
            if (ratio >= 0.66) return 'bg-red-500';
            if (ratio >= 0.33) return 'bg-amber-500';
            return 'bg-yellow-400';
        },
        handlePendingAction(command, entry) {
            this.selectedEntry = entry;
            switch (command) {
                case 'send':
                    this.openSendModal(entry);
                    break;
                case 'date':
                    this.openDateModal(entry);
                    break;
                case 'shipments':
                    this.$inertia.visit(route('shipments.show', entry.sale_id));
                    break;
                case 'sale':
                    this.$inertia.visit(route('sales.show', entry.sale_id));
                    break;
            }
        },
        buildParams() {
            return {
                search: this.pendingFilters.search || undefined,
                seller_id: this.sellerFilter || 'all',
                semaforo: this.pendingFilters.semaforo || 'todos',
                committed: this.pendingFilters.committed || 'todos',
                oc_wait: this.pendingFilters.oc_wait ? 1 : undefined,
                history_search: this.historyFilters.search || undefined,
                history_compliance: this.historyFilters.compliance || 'todos',
                history_from: this.historyFilters.from || undefined,
                history_to: this.historyFilters.to || undefined,
            };
        },
        visit(params) {
            router.get(route('shipments.embarques'), { ...this.buildParams(), ...params }, {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            });
        },
        applySellerFilter() {
            this.visit({});
        },
        applyPendingFilters() {
            this.visit({ page: 1 });
        },
        applyHistoryFilters() {
            this.visit({ history_page: 1 });
        },
        clearPendingFilters() {
            this.pendingFilters = { search: '', semaforo: 'todos', committed: 'todos', oc_wait: false };
            this.sellerFilter = 'all';
            this.applyPendingFilters();
        },
        clearHistoryFilters() {
            this.historyFilters = { search: '', compliance: 'todos', from: null, to: null };
            this.sellerFilter = 'all';
            this.applyHistoryFilters();
        },
        setSemaforo(value) {
            this.activeSubTab = 'pendientes';
            this.pendingFilters.semaforo = value;
            this.applyPendingFilters();
        },
        changePendingPage(page) {
            this.visit({ page });
        },
        changeHistoryPage(page) {
            this.visit({ history_page: page });
        },
        openDetails(entry) {
            this.selectedEntry = entry;
            this.detailsVisible = true;
        },
        handleImageError(event) {
            const img = event.target;
            const currentSrc = img.src;
            const prodDomain = 'https://www.intranetemblems3d.dtw.com.mx';

            if (img.dataset.fallbackAttempted || currentSrc.includes(prodDomain)) return;
            img.dataset.fallbackAttempted = 'true';

            try {
                const urlObj = new URL(currentSrc);
                img.src = prodDomain + urlObj.pathname;
            } catch (e) {
                img.src = currentSrc.replace(/^https?:\/\/[^\/]+/, prodDomain);
            }
        },
        openSendModal(entry) {
            this.selectedEntry = entry;
            this.sendForm.clearErrors();
            this.sendForm.sent_at = this.nowForInput();
            this.sendForm.sent_by = this.$page.props.auth?.user?.name || '';
            this.sendForm.notes = entry.notes || '';
            this.sendVisible = true;
        },
        submitSend() {
            this.sendForm.post(route('shipments.embarques.send', this.selectedEntry.id), {
                preserveScroll: true,
                onSuccess: () => {
                    this.sendVisible = false;
                    ElMessage.success('Salida física confirmada correctamente.');
                },
                onError: () => ElMessage.error('No se pudo confirmar la salida. Revisa los datos.'),
            });
        },
        openDateModal(entry) {
            this.selectedEntry = entry;
            this.dateForm.clearErrors();
            this.dateForm.promise_date = entry.promise_date || '';
            this.dateVisible = true;
        },
        submitDate() {
            this.dateForm.put(route('shipments.embarques.promise-date', this.selectedEntry.id), {
                preserveScroll: true,
                onSuccess: () => {
                    this.dateVisible = false;
                    ElMessage.success('Fecha tentativa actualizada.');
                },
                onError: () => ElMessage.error('No se pudo actualizar la fecha tentativa.'),
            });
        },
        openGuideModal(entry) {
            this.selectedEntry = entry;
            this.guideForm.clearErrors();
            this.guideForm.shipping_company = entry.shipping_company || '';
            this.guideForm.tracking_guide = entry.tracking_guide || '';
            this.guideVisible = true;
        },
        submitGuide() {
            this.guideForm.put(route('shipments.update-tracking', this.selectedEntry.id), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    this.guideVisible = false;
                    ElMessage.success('Paquetería y guía actualizadas.');
                },
                onError: () => ElMessage.error('No se pudo actualizar la paquetería o la guía.'),
            });
        },
        nowForInput() {
            const now = new Date();
            const pad = value => String(value).padStart(2, '0');
            return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
        },
        parseDate(value) {
            if (!value) return null;
            const date = String(value).length === 10 ? new Date(`${value}T00:00:00`) : new Date(value);
            return isNaN(date) ? null : date;
        },
        formatDate(value) {
            if (!value) return 'Sin fecha';
            const date = this.parseDate(value);
            if (!date) return value;
            return date.toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });
        },
        formatDateTime(value) {
            if (!value) return 'N/A';
            const date = this.parseDate(value);
            if (!date) return value;
            return date.toLocaleString('es-MX', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true });
        },
        semaforoBadgeClass(semaforo) {
            return {
                verde: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
                amarillo: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
                rojo: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
                morado: 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300',
            }[semaforo] || 'bg-gray-100 text-gray-700';
        },
        committedStatusLabel(status) {
            return {
                vencida: 'Vencida',
                vence_hoy: 'Vence hoy',
                proxima: 'Próxima',
                vigente: 'Vigente',
                sin_fecha: 'Sin fecha',
            }[status] || 'Sin fecha';
        },
        committedBadgeClass(status) {
            return {
                vencida: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
                vence_hoy: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300',
                proxima: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300',
                vigente: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
                sin_fecha: 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-gray-300',
            }[status] || 'bg-gray-100 text-gray-600';
        },
        complianceLabel(compliance) {
            return { cumplida: 'Cumplida', vencida: 'Vencida' }[compliance] || 'Sin fecha';
        },
        complianceBadgeClass(compliance) {
            return {
                cumplida: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
                vencida: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
            }[compliance] || 'bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-gray-300';
        },
    },
};
</script>

<style>
.embarques-table .el-table__body tr.embarques-row-verde > td.el-table__cell {
    background-color: #dcfce7 !important;
}
.embarques-table .el-table__body tr.embarques-row-amarillo > td.el-table__cell {
    background-color: #fef9c3 !important;
}
.embarques-table .el-table__body tr.embarques-row-rojo > td.el-table__cell {
    background-color: #fee2e2 !important;
}
.embarques-table .el-table__body tr.embarques-row-morado > td.el-table__cell {
    background-color: #f3e8ff !important;
}
.embarques-table .el-table__body tr.embarques-row-verde:hover > td.el-table__cell {
    background-color: #bbf7d0 !important;
}
.embarques-table .el-table__body tr.embarques-row-amarillo:hover > td.el-table__cell {
    background-color: #fef08a !important;
}
.embarques-table .el-table__body tr.embarques-row-rojo:hover > td.el-table__cell {
    background-color: #fecaca !important;
}
.embarques-table .el-table__body tr.embarques-row-morado:hover > td.el-table__cell {
    background-color: #e9d5ff !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-verde > td.el-table__cell {
    background-color: rgba(34, 197, 94, 0.16) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-amarillo > td.el-table__cell {
    background-color: rgba(234, 179, 8, 0.16) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-rojo > td.el-table__cell {
    background-color: rgba(239, 68, 68, 0.16) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-morado > td.el-table__cell {
    background-color: rgba(168, 85, 247, 0.18) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-verde:hover > td.el-table__cell {
    background-color: rgba(34, 197, 94, 0.26) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-amarillo:hover > td.el-table__cell {
    background-color: rgba(234, 179, 8, 0.26) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-rojo:hover > td.el-table__cell {
    background-color: rgba(239, 68, 68, 0.26) !important;
}
html.dark .embarques-table .el-table__body tr.embarques-row-morado:hover > td.el-table__cell {
    background-color: rgba(168, 85, 247, 0.28) !important;
}
</style>
