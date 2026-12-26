<template>
    <AppLayout :title="'Detalle de ' + user.name">
        <!-- Encabezado -->
        <div class="flex justify-between items-center">
            <div class="flex items-center space-x-2">
                <Back :href="route('users.index')" />
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    Detalle de Usuario
                </h2>
            </div>
            <div class="flex items-center space-x-2">
                <el-dropdown v-if="canManage" trigger="click">
                    <PrimaryButton>
                        Opciones <i class="fa-solid fa-chevron-down ml-2 text-xs"></i>
                    </PrimaryButton>
                    <template #dropdown>
                        <el-dropdown-menu>
                            <el-dropdown-item v-if="hasPermission('Editar personal')"
                                @click="$inertia.get(route('users.edit', user))">
                                <i class="fa-solid fa-pen-to-square mr-2"></i>Editar
                            </el-dropdown-item>
                            <el-dropdown-item v-if="hasPermission('Editar personal')"
                                @click="showChangeStatusModal = true">
                                <i class="fa-solid fa-user-slash mr-2"></i>{{ user.is_active ? 'Dar de baja' :
                                    'Reactivar' }}
                            </el-dropdown-item>
                            <el-dropdown-item v-if="user.employee_detail"
                                @click="openSettlement">
                                <i class="fa-solid fa-file-invoice-dollar mr-2"></i>Finiquito
                            </el-dropdown-item>
                            <el-dropdown-item v-if="user.employee_detail"
                                @click="openVacationFormat">
                                <i class="fa-solid fa-umbrella-beach mr-2"></i>Formato de vacaciones
                            </el-dropdown-item>
                            <el-dropdown-item v-if="hasPermission('Crear personal')"
                                @click="$inertia.get(route('users.create'))" divided>
                                <i class="fa-solid fa-plus mr-2"></i>Crear nuevo
                            </el-dropdown-item>
                        </el-dropdown-menu>
                    </template>
                </el-dropdown>
            </div>
        </div>

        <!-- Contenido principal -->
        <div class="py-7">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Tarjeta de perfil -->
                <div
                    class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6 flex items-start space-x-6">
                    <UserAvatar
                        :user="user"
                        :halo="performance_halo"
                        :size="96"
                    />
                    <div class="flex-1">
                        <div class="flex justify-between items-center">
                            <h1 class="text-2xl font-bold dark:text-gray-200">{{ user.name }}</h1>
                            <el-tag :type="user.is_active ? 'success' : 'danger'" size="large">
                                {{ user.is_active ? 'Activo' : 'Inactivo' }}
                            </el-tag>
                        </div>
                        <p class="text-gray-600 dark:text-gray-400">{{ user.email }}</p>
                        <p class="text-sm text-gray-500 mt-1">Rol: <span class="font-semibold">{{ user.roles[0]?.name ??
                            'N/A'
                        }}</span></p>
                        <!-- Fecha de Nacimiento -->
                        <p v-if="age !== null" class="text-sm text-gray-500 mt-1">
                            <i class="fa-solid fa-cake-candles mr-2"></i>
                            {{ user.employee_detail?.birthdate ? formatDate(user.employee_detail.birthdate) : 'N/A' }}
                            ({{ age }} años)
                        </p>

                        <!-- Desempeño del colaborador -->
                        <div v-if="performance_medals" class="mt-4 border-t border-gray-200 dark:border-slate-700 pt-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <i class="fa-solid fa-trophy text-amber-500 mr-1"></i> Desempeño
                                </span>
                                <span
                                    v-for="medal in medalSummary"
                                    :key="medal.key"
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold"
                                    :class="medal.bg"
                                    :title="`${medal.label}: ${performance_medals[medal.key]}`"
                                >
                                    <i class="fa-solid fa-medal"></i>
                                    {{ performance_medals[medal.key] }} {{ medal.label }}
                                </span>
                            </div>

                            <div v-if="performance_medals.items.length" class="mt-2 flex flex-wrap gap-2">
                                <el-tooltip
                                    v-for="(item, index) in performance_medals.items"
                                    :key="index"
                                    placement="top"
                                >
                                    <template #content>
                                        {{ item.label }} · {{ item.category_label }} · {{ medalPositionLabel(item.position) }}
                                    </template>
                                    <div class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5" :class="medalBadgeClass(item.medal)">
                                        <span class="text-base">{{ medalEmoji(item.medal) }}</span>
                                        <div class="text-left">
                                            <p class="text-[11px] font-bold leading-none">{{ medalPositionLabel(item.position) }}</p>
                                            <p class="text-[10px] opacity-80 mt-0.5">{{ item.label }}</p>
                                        </div>
                                    </div>
                                </el-tooltip>
                            </div>

                            <p v-else class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                                Aún no tiene medallas de desempeño.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Detalles del Empleado y Vacaciones -->
                <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Columna de Datos Laborales -->
                    <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6">
                        <h3 class="font-bold text-lg dark:text-gray-200 border-b dark:border-slate-700 pb-2 mb-4">Datos
                            Laborales</h3>
                        <div v-if="user.employee_detail" class="space-y-4 text-sm">
                            <div class="grid grid-cols-2">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Puesto:</span>
                                <span class="dark:text-gray-300">{{ user.employee_detail.job_position }}</span>
                            </div>
                            <div class="grid grid-cols-2">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Departamento:</span>
                                <span class="dark:text-gray-300">{{ user.employee_detail.department }}</span>
                            </div>
                            <!-- Fecha de Contratación -->
                            <div class="grid grid-cols-2">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Fecha de
                                    Contratación:</span>
                                <span class="dark:text-gray-300">{{ formatDate(user.employee_detail.join_date) }} ({{
                                    seniority
                                }} años)</span>
                            </div>
                            <div class="grid grid-cols-2">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Salario Semanal:</span>
                                <span class="dark:text-gray-300">{{ formatCurrency(user.employee_detail.week_salary)
                                }}</span>
                            </div>
                            <div class="grid grid-cols-2">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Horas por Semana:</span>
                                <span class="dark:text-gray-300">{{ user.employee_detail.hours_per_week }}h</span>
                            </div>
                            <div class="grid grid-cols-2 items-center">
                                <span class="font-semibold text-gray-600 dark:text-gray-400 flex items-center space-x-1">
                                    <span>Modo Rígido:</span>
                                    <el-tooltip placement="top">
                                        <template #content>
                                            <div class="max-w-xs text-xs leading-relaxed">
                                                <b>Modo Rígido:</b> el tiempo efectivo (pagado) sólo cuenta dentro del horario
                                                establecido del empleado. Si checa entrada antes de su hora o sale después, ese tiempo
                                                fuera de su horario no se paga (salvo horas extra aprobadas). Si está desactivado, se
                                                paga todo el tiempo trabajado hasta el horario + horas extra aprobadas.
                                            </div>
                                        </template>
                                        <i class="fa-solid fa-circle-question text-gray-400 cursor-help text-sm"></i>
                                    </el-tooltip>
                                </span>
                                <el-switch
                                    v-model="rigidSchedule"
                                    :disabled="!canManage"
                                    @change="toggleRigidSchedule"
                                    active-text="Activado"
                                    inactive-text="Desactivado"
                                    inline-prompt
                                />
                            </div>
                            <div class="col-span-2 mt-4">
                                <p class="font-semibold text-gray-600 dark:text-gray-400 mb-2">Horario Semanal</p>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-xs text-left">
                                        <thead class="bg-gray-100 dark:bg-slate-800 dark:text-gray-100">
                                            <tr>
                                                <th class="px-2 py-1">Día</th>
                                                <th class="px-2 py-1">Estatus</th>
                                                <th class="px-2 py-1">Entrada</th>
                                                <th class="px-2 py-1">Salida</th>
                                                <th class="px-2 py-1">Comida</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="day in user.employee_detail.work_days" :key="day.day"
                                                class="border-b dark:border-slate-700">
                                                <td class="px-2 py-1 font-semibold dark:text-gray-300">{{ day.day }}
                                                </td>
                                                <td class="px-2 py-1">
                                                    <el-tag :type="day.works ? 'success' : 'info'" size="small">{{
                                                        day.works ?
                                                            'Laboral' : 'Descanso' }}</el-tag>
                                                </td>
                                                <td class="px-2 py-1 dark:text-gray-400">{{ day.works ? day.start_time :
                                                    '--:--'
                                                }}</td>
                                                <td class="px-2 py-1 dark:text-gray-400">{{ day.works ? day.end_time :
                                                    '--:--'
                                                }}</td>
                                                <td class="px-2 py-1 dark:text-gray-400">{{ day.works ?
                                                    `${day.break_minutes}
                                                    min` : 'N/A' }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div v-else class="text-center text-gray-500 dark:text-gray-400 py-8">
                            <p>Este usuario no es un empleado.</p>
                        </div>
                    </div>

                    <!-- Columna de Historial de Vacaciones -->
                    <div v-if="user.employee_detail"
                        class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6">
                        <div class="flex justify-between items-center border-b dark:border-slate-700 pb-2 mb-4">
                            <h3 class="font-bold text-lg dark:text-gray-200">Historial de Vacaciones</h3>
                            <PrimaryButton v-if="canManage" @click="showVacationModal = true">
                                <i class="fa-solid fa-plus mr-2"></i>Registrar Movimiento
                            </PrimaryButton>
                        </div>

                        <!-- Contenido de vacaciones (solo si hay periodos) -->
                        <template v-if="work_years?.length">
                            <!-- Selector de año laboral -->
                            <div class="mb-4">
                                <InputLabel value="Año Laboral" class="mb-1" />
                                <el-select :teleported="false" v-model="selectedPeriodIndex" class="w-full">
                                    <el-option v-for="(period, index) in work_years" :key="index"
                                        :label="formatPeriodLabel(period)" :value="index" />
                                </el-select>
                            </div>

                            <!-- Tarjetas de resumen del periodo -->
                            <div v-if="selectedPeriod" class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 text-center">
                                <div class="bg-blue-100 dark:bg-blue-900/50 p-3 rounded-lg">
                                    <p class="text-xl font-bold text-blue-700 dark:text-blue-200">
                                        {{ selectedPeriod.max_days_by_law }}
                                    </p>
                                    <p class="text-xs text-blue-600 dark:text-blue-300">Días por Ley</p>
                                </div>
                                <div class="bg-teal-100 dark:bg-teal-900/50 p-3 rounded-lg">
                                    <p class="text-xl font-bold text-teal-700 dark:text-teal-200">
                                        {{ selectedPeriod.accrued_days.toFixed(2) }}
                                    </p>
                                    <p class="text-xs text-teal-600 dark:text-teal-300">Devengado</p>
                                </div>
                                <div class="bg-amber-100 dark:bg-amber-900/50 p-3 rounded-lg">
                                    <p class="text-xl font-bold text-amber-700 dark:text-amber-200">
                                        {{ selectedPeriod.taken_days.toFixed(2) }}
                                    </p>
                                    <p class="text-xs text-amber-600 dark:text-amber-300">Tomados</p>
                                </div>
                                <div class="bg-green-100 dark:bg-green-900/50 p-3 rounded-lg">
                                    <p class="text-xl font-bold"
                                        :class="selectedPeriod.available_days > 0
                                            ? 'text-green-700 dark:text-green-200'
                                            : 'text-red-700 dark:text-red-200'">
                                        {{ selectedPeriod.available_days.toFixed(2) }}
                                    </p>
                                    <p class="text-xs text-green-600 dark:text-green-300">Disponibles</p>
                                </div>
                            </div>

                            <!-- Detalle de acumulación -->
                            <div v-if="selectedPeriod" class="text-xs text-gray-500 dark:text-gray-400 mb-3 space-y-1">
                                <p v-if="selectedPeriod.negative_adjustments > 0">
                                    <span class="font-semibold">Ajustes Negativos:</span>
                                    -{{ selectedPeriod.negative_adjustments.toFixed(2) }} días
                                </p>
                                <p>
                                    <span class="font-semibold">Periodo:</span>
                                    {{ formatDate(selectedPeriod.start_date) }} — {{ formatDate(selectedPeriod.end_date) }}
                                </p>
                            </div>

                            <!-- Tabla de movimientos del periodo -->
                            <el-table :data="selectedPeriod?.logs ?? []" max-height="300" stripe size="small"
                                class="dark:!bg-slate-900">
                                <el-table-column prop="date" label="Fecha">
                                    <template #default="{ row }">{{ formatDate(row.date) }}</template>
                                </el-table-column>
                                <el-table-column prop="type" label="Tipo de Movimiento">
                                    <template #default="{ row }">{{ formatVacationType(row.type) }}</template>
                                </el-table-column>
                                <el-table-column prop="days" label="Días" align="center">
                                    <template #default="{ row }">
                                        <span :class="row.days > 0 ? 'text-green-600' : 'text-red-600'">
                                            {{ row.days > 0 ? `+${row.days}` : row.days }}
                                        </span>
                                    </template>
                                </el-table-column>
                                <el-table-column prop="description" label="Descripción" />
                                <el-table-column prop="creator.name" label="Registrado por" />
                            </el-table>
                            <div v-if="selectedPeriod && !selectedPeriod.logs.length"
                                class="text-center text-gray-500 dark:text-gray-400 py-4">
                                <p>Sin movimientos en este periodo.</p>
                            </div>
                        </template>

                        <!-- Sin periodos pero con logs: mostrar tabla simple -->
                        <template v-else-if="vacation_logs?.length">
                            <el-table :data="vacation_logs" max-height="300" stripe size="small"
                                class="dark:!bg-slate-900">
                                <el-table-column prop="date" label="Fecha">
                                    <template #default="{ row }">{{ formatDate(row.date) }}</template>
                                </el-table-column>
                                <el-table-column prop="type" label="Tipo de Movimiento">
                                    <template #default="{ row }">{{ formatVacationType(row.type) }}</template>
                                </el-table-column>
                                <el-table-column prop="days" label="Días" align="center">
                                    <template #default="{ row }">
                                        <span :class="row.days > 0 ? 'text-green-600' : 'text-red-600'">
                                            {{ row.days > 0 ? `+${row.days}` : row.days }}
                                        </span>
                                    </template>
                                </el-table-column>
                                <el-table-column prop="description" label="Descripción" />
                                <el-table-column prop="creator.name" label="Registrado por" />
                            </el-table>
                        </template>

                        <!-- Sin periodos (sin fecha de ingreso) -->
                        <div v-else class="text-center text-gray-500 dark:text-gray-400 py-4">
                            <p>No hay información de vacaciones disponible.</p>
                        </div>
                    </div>

                    <!-- Historial de Bajas -->
                    <div v-if="user.employee_detail"
                        class="mt-6 bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6">
                        <h3 class="font-bold text-lg dark:text-gray-200 border-b dark:border-slate-700 pb-2 mb-4">
                            Historial de
                            Bajas y Reactivaciones</h3>
                        <div v-if="termination_logs.length">
                            <el-table :data="termination_logs" max-height="300" stripe size="small"
                                class="dark:!bg-slate-900">
                                <el-table-column prop="termination_date" label="Fecha de Baja">
                                    <template #default="{ row }">{{ formatDate(row.termination_date) }}</template>
                                </el-table-column>
                                <el-table-column prop="reason" label="Motivo de Baja" />
                                <el-table-column prop="terminator.name" label="Dado de baja por" />
                                <el-table-column prop="reinstated_at" label="Fecha de Reactivación">
                                    <template #default="{ row }">
                                        <span v-if="row.reinstated_at">{{ formatDateTime(row.reinstated_at) }}</span>
                                        <el-tag v-else type="info" size="small">Actualmente de baja</el-tag>
                                    </template>
                                </el-table-column>
                            </el-table>
                        </div>
                        <div v-else class="text-center text-gray-500 dark:text-gray-400 py-4">
                            <p>El empleado no tiene registros de bajas.</p>
                        </div>
                    </div>

                    <!-- Historial de Aumentos Salariales -->
                    <div v-if="user.employee_detail"
                        class="mt-6 bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-6">
                        <div class="flex justify-between items-center border-b dark:border-slate-700 pb-2 mb-4">
                            <h3 class="font-bold text-lg dark:text-gray-200">Historial de Aumentos Salariales</h3>
                            <PrimaryButton v-if="canManage" @click="openSalaryModal">
                                <i class="fa-solid fa-plus mr-2"></i>Registrar Aumento
                            </PrimaryButton>
                        </div>
                        <div v-if="salary_increases.length">
                            <el-table :data="salary_increases" max-height="300" stripe size="small"
                                class="dark:!bg-slate-900">
                                <el-table-column prop="increase_date" label="Fecha">
                                    <template #default="{ row }">{{ formatDate(row.increase_date) }}</template>
                                </el-table-column>
                                <el-table-column label="Cantidad Anterior">
                                    <template #default="{ row }">{{ formatCurrency(row.previous_amount) }}</template>
                                </el-table-column>
                                <el-table-column label="Nueva Cantidad">
                                    <template #default="{ row }">
                                        <span class="text-green-600 dark:text-green-400 font-semibold">
                                            {{ formatCurrency(row.new_amount) }}
                                        </span>
                                        <span class="text-xs text-green-500 dark:text-green-400 ml-1">
                                            (+{{ formatCurrency(row.new_amount - row.previous_amount) }})
                                        </span>
                                    </template>
                                </el-table-column>
                                <el-table-column prop="notes" label="Notas">
                                    <template #default="{ row }">
                                        <span v-if="row.notes">{{ row.notes }}</span>
                                        <span v-else class="text-gray-400">—</span>
                                    </template>
                                </el-table-column>
                                <el-table-column prop="creator.name" label="Registrado por" />
                                <el-table-column v-if="canManage" label="" align="right" width="60">
                                    <template #default="{ row }">
                                        <el-button type="danger" text size="small" @click="deleteSalaryIncrease(row)">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </el-button>
                                    </template>
                                </el-table-column>
                            </el-table>
                        </div>
                        <div v-else class="text-center text-gray-500 dark:text-gray-400 py-4">
                            <p>No hay aumentos salariales registrados.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal para Movimiento de Vacaciones -->
        <DialogModal :show="showVacationModal" @close="showVacationModal = false">
            <template #title>Registrar Movimiento de Vacaciones</template>
            <template #content>
                <form @submit.prevent="submitVacationLog" class="space-y-4">
                    <div>
                        <InputLabel value="Tipo de Movimiento*" />
                        <el-select :teleported="false" v-model="vacationForm.type" class="w-full">
                            <el-option label="Saldo Inicial" value="initial_balance" />
                            <el-option label="Ajuste Manual" value="manual_adjustment" />
                            <el-option label="Días Ganados" value="earned" />
                        </el-select>
                        <InputError :message="vacationForm.errors.type" />
                    </div>
                    <div>
                        <InputLabel value="Fecha del movimiento*" />
                        <el-date-picker :teleported="false" v-model="vacationForm.date" class="!w-full" />
                        <InputError :message="vacationForm.errors.date" />
                    </div>
                    <div>
                        <TextInput v-model="vacationForm.days" label="Días*" type="number" :step="0.5"
                            placeholder="Ej: 14 o -2" :error="vacationForm.errors.days" />
                        <p class="text-xs text-gray-500 m-0">Usa un número positivo para añadir días y negativo para
                            quitar.</p>
                    </div>
                    <div>
                        <TextInput v-model="vacationForm.description" label="Descripción (Motivo)" :isTextarea="true"
                            :error="vacationForm.errors.description" />
                    </div>
                </form>
            </template>
            <template #footer>
                <div class="flex items-center space-x-1">
                    <CancelButton @click="showVacationModal = false" :disabled="vacationForm.processing">Cancelar
                    </CancelButton>
                    <PrimaryButton @click="submitVacationLog" :loading="vacationForm.processing">Guardar Movimiento
                    </PrimaryButton>
                </div>
            </template>
        </DialogModal>

        <!-- Modal para Dar de Baja -->
        <DialogModal :show="showChangeStatusModal" @close="showChangeStatusModal = false">
            <template #title>
                <span v-if="user.is_active">Dar de baja a "{{ user.name }}"</span>
                <span v-else>Reactivar a "{{ user.name }}"</span>
            </template>
            <template #content>
                <div v-if="user.is_active" class="mb-28">
                    <p class="dark:text-gray-300">
                        Se registrará la baja del empleado y se desvinculará de cualquier cliente que tenga asignado.
                    </p>
                    <form @submit.prevent="submitTermination" class="mt-4 space-y-4">
                        <div>
                            <InputLabel value="Fecha de baja*" />
                            <el-date-picker :teleported="false" v-model="statusForm.disabled_at" type="date"
                                class="!w-full" placeholder="Selecciona una fecha" format="DD MMMM, YYYY"
                                value-format="YYYY-MM-DD" />
                            <InputError :message="statusForm.errors.disabled_at" />
                        </div>
                        <div>
                            <TextInput v-model="statusForm.reason" label="Motivo de la baja (opcional)"
                                :isTextarea="true" :error="statusForm.errors.reason" />
                        </div>
                    </form>
                </div>
                <div v-else class="mb-28">
                    <p class="dark:text-gray-300">
                        ¿Estás seguro de que deseas reactivar a este usuario? Se registrará la fecha de reactivación y
                        el usuario podrá acceder de nuevo al sistema.
                    </p>
                </div>
            </template>
            <template #footer>
                <div class="flex items-center space-x-1">
                    <CancelButton @click="showChangeStatusModal = false" :disabled="statusForm.processing">Cancelar
                    </CancelButton>
                    <PrimaryButton v-if="user.is_active" @click="submitTermination" :loading="statusForm.processing">
                        Confirmar Baja
                    </PrimaryButton>
                    <PrimaryButton v-else @click="submitTermination" :loading="statusForm.processing"
                        class="!bg-green-600 hover:!bg-green-700 text-white">
                        Confirmar Reactivación
                    </PrimaryButton>
                </div>
            </template>
        </DialogModal>

        <!-- Modal para Registrar Aumento Salarial -->
        <DialogModal :show="showSalaryModal" @close="showSalaryModal = false">
            <template #title>Registrar Aumento Salarial</template>
            <template #content>
                <form @submit.prevent="submitSalaryIncrease" class="space-y-4">
                    <div>
                        <InputLabel value="Fecha del aumento*" />
                        <el-date-picker :teleported="false" v-model="salaryForm.increase_date" type="date"
                            class="!w-full" format="DD MMMM, YYYY" value-format="YYYY-MM-DD" />
                        <InputError :message="salaryForm.errors.increase_date" />
                    </div>
                    <div>
                        <InputLabel value="Cantidad anterior*" />
                        <TextInput v-model="salaryForm.previous_amount" type="number" step="0.01"
                            :error="salaryForm.errors.previous_amount" />
                    </div>
                    <div>
                        <InputLabel value="Nueva cantidad*" />
                        <TextInput v-model="salaryForm.new_amount" type="number" step="0.01"
                            :error="salaryForm.errors.new_amount" />
                    </div>
                    <div>
                        <InputLabel value="Notas (opcional)" />
                        <TextInput v-model="salaryForm.notes" :isTextarea="true" :error="salaryForm.errors.notes" />
                    </div>
                    <div>
                        <el-checkbox v-model="salaryForm.update_current_salary">
                            Actualizar el salario actual del empleado
                        </el-checkbox>
                    </div>
                </form>
            </template>
            <template #footer>
                <div class="flex items-center space-x-1">
                    <CancelButton @click="showSalaryModal = false" :disabled="salaryForm.processing">Cancelar
                    </CancelButton>
                    <PrimaryButton @click="submitSalaryIncrease" :loading="salaryForm.processing">Guardar Aumento
                    </PrimaryButton>
                </div>
            </template>
        </DialogModal>
    </AppLayout>
</template>

<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import Back from '@/Components/MyComponents/Back.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import CancelButton from '@/Components/MyComponents/CancelButton.vue';
import UserAvatar from '@/Components/MyComponents/UserAvatar.vue';
import DialogModal from '@/Components/DialogModal.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { ElMessage, ElMessageBox } from 'element-plus';

const props = defineProps({
    user: Object,
    vacation_logs: Array,
    salary_increases: { type: Array, default: () => [] },
    work_years: { type: Array, default: () => [] },
    termination_logs: Array,
    vacation_summary: Object,
    performance_medals: { type: Object, default: null },
    performance_halo: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
    age: Number,
    seniority: Number,
});

const medalSummary = computed(() => [
    { key: 'gold', label: 'Oro', bg: 'bg-gradient-to-br from-amber-300 to-yellow-500 text-amber-950' },
    { key: 'silver', label: 'Plata', bg: 'bg-gradient-to-br from-slate-200 to-slate-400 text-slate-800' },
    { key: 'bronze', label: 'Bronce', bg: 'bg-gradient-to-br from-orange-300 to-amber-700 text-orange-950' },
]);

const medalPositionLabel = (position) => ({
    1: '1er lugar · Oro',
    2: '2do lugar · Plata',
    3: '3er lugar · Bronce',
}[position] || 'Medalla');

const medalEmoji = (medal) => ({
    gold: '🥇',
    silver: '🥈',
    bronze: '🥉',
}[medal] || '🏅');

const medalBadgeClass = (medal) => ({
    gold: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-600 dark:bg-amber-900/30 dark:text-amber-200',
    silver: 'border-slate-300 bg-slate-50 text-slate-700 dark:border-slate-500 dark:bg-slate-800 dark:text-slate-200',
    bronze: 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-700 dark:bg-orange-900/30 dark:text-orange-200',
}[medal] || 'border-gray-300 bg-gray-50 text-gray-700');

const showVacationModal = ref(false);
const showChangeStatusModal = ref(false);

// Modo Rígido: el tiempo efectivo (pagado) sólo cuenta dentro del horario establecido del empleado.
const rigidSchedule = ref(!!props.user.employee_detail?.rigid_schedule);
const rigidScheduleForm = useForm({ rigid_schedule: false });

const toggleRigidSchedule = (val) => {
    rigidScheduleForm.rigid_schedule = val;
    rigidScheduleForm.put(route('users.toggle-rigid-schedule', props.user), {
        onSuccess: () => {
            ElMessage.success(val ? 'Modo rígido activado' : 'Modo rígido desactivado');
        },
        onError: () => {
            rigidSchedule.value = !val;
            ElMessage.error('No se pudo actualizar el modo rígido');
        },
        preserveScroll: true,
    });
};

// Índice del periodo seleccionado. Por defecto, el periodo actual (is_current = true)
const selectedPeriodIndex = ref(
    props.work_years?.length
        ? Math.max(0, props.work_years.findIndex(p => p.is_current))
        : 0
);

const selectedPeriod = computed(() => props.work_years?.[selectedPeriodIndex.value] ?? null);

const permissions = usePage().props.auth.user.permissions || [];
const hasPermission = (permission) => {
    return permissions.includes(permission);
};


const vacationForm = useForm({
    employee_detail_id: props.user.employee_detail?.id,
    type: 'manual_adjustment',
    days: null,
    description: '',
    date: new Date(),
});

const statusForm = useForm({
    disabled_at: new Date().toISOString().slice(0, 10), // Fecha de hoy en formato YYYY-MM-DD
    reason: '',
});

// --- Aumentos Salariales ---
const showSalaryModal = ref(false);

const salaryForm = useForm({
    employee_detail_id: props.user.employee_detail?.id,
    increase_date: new Date().toISOString().slice(0, 10),
    previous_amount: props.user.employee_detail?.week_salary ?? null,
    new_amount: null,
    notes: '',
    update_current_salary: true,
});

const salaryDeleteForm = useForm({});

const openSalaryModal = () => {
    salaryForm.employee_detail_id = props.user.employee_detail?.id;
    salaryForm.previous_amount = props.user.employee_detail?.week_salary ?? null;
    salaryForm.increase_date = new Date().toISOString().slice(0, 10);
    salaryForm.new_amount = null;
    salaryForm.notes = '';
    salaryForm.update_current_salary = true;
    salaryForm.clearErrors();
    showSalaryModal.value = true;
};

const submitSalaryIncrease = () => {
    salaryForm.post(route('salary-increases.store'), {
        onSuccess: () => {
            showSalaryModal.value = false;
            salaryForm.reset();
            ElMessage.success('Aumento salarial registrado');
        },
        onError: () => ElMessage.error('Hubo un error al registrar el aumento'),
        preserveScroll: true,
    });
};

const deleteSalaryIncrease = (row) => {
    ElMessageBox.confirm(
        `¿Eliminar el aumento registrado el ${formatDate(row.increase_date)} (${formatCurrency(row.previous_amount)} → ${formatCurrency(row.new_amount)})?`,
        'Confirmar eliminación',
        {
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
            type: 'warning',
        }
    ).then(() => {
        salaryDeleteForm.delete(route('salary-increases.destroy', row.id), {
            onSuccess: () => ElMessage.success('Registro eliminado'),
            preserveScroll: true,
        });
    }).catch(() => {});
};

const formatCurrency = (value) => new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(value);
const formatDate = (dateString) => new Date(dateString.split('T')[0] + 'T00:00:00').toLocaleDateString('es-MX', { year: 'numeric', month: 'long', day: 'numeric' });
const formatDateTime = (dateString) => new Date(dateString).toLocaleString('es-MX', { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });

const formatVacationType = (type) => {
    const types = {
        initial_balance: 'Saldo Inicial',
        manual_adjustment: 'Ajuste Manual',
        taken: 'Vacaciones Tomadas',
        earned: 'Días Ganados',
    };
    return types[type] || type;
};

const formatPeriodLabel = (period) => {
    const start = new Date(period.start_date + 'T00:00:00');
    const end = new Date(period.end_date + 'T00:00:00');
    const fmtOpts = { day: 'numeric', month: 'short', year: 'numeric' };
    const startStr = start.toLocaleDateString('es-MX', fmtOpts);
    const endStr = end.toLocaleDateString('es-MX', fmtOpts);
    let label = `Año ${period.year_number} (${startStr} — ${endStr})`;
    if (period.is_current) label += ' · Actual';
    return label;
};

const submitVacationLog = () => {
    vacationForm.post(route('vacation-logs.store'), {
        onSuccess: () => {
            showVacationModal.value = false;
            vacationForm.reset();
            ElMessage.success('Movimiento registrado');
        },
        preserveScroll: true,
    });
};

const openSettlement = () => {
    window.open(route('users.settlement', props.user), '_blank');
};

const openVacationFormat = () => {
    window.open(route('users.vacation-format', props.user), '_blank');
};

const submitTermination = () => {
    statusForm.put(route('users.change-status', props.user), {
        onSuccess: () => {
            showChangeStatusModal.value = false;
            statusForm.reset();
            const message = props.user.is_active ? 'Usuario dado de baja' : 'Usuario reactivado';
            ElMessage.success(message);
        },
        preserveScroll: true,
    });
};

</script>