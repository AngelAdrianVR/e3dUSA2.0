<template>
    <!-- sideNav -->
    <div class="h-screen hidden md:block p-3 bg-white dark:bg-zinc-900">
        <div class="bg-gray-100 dark:bg-zinc-800 h-full rounded-[2rem] flex flex-col p-2 relative mx-1 ring-1 ring-gray-900/5 shadow-[0_18px_45px_-30px_rgba(15,23,42,0.35)] dark:ring-white/5">
            <div class="pt-1">
                <AiLogoButton
                    class="mx-auto mb-3"
                    :loading="loading"
                    :enabled="aiAssistantEnabled"
                    @click="openAiChat"
                />
            </div>
            <nav class="flex flex-col h-full">
                <div @click="showModal = true" v-if="$page.props.auth.user?.employee_properties"
                    class="cursor-pointer mb-4 px-2 py-2 items-center font-semibold text-xs text-primary flex flex-col text-center rounded-2xl bg-primary/5 hover:bg-primary/10 ring-1 ring-primary/10 dark:text-blue-300 dark:bg-white/5 dark:hover:bg-white/10 dark:ring-white/10 transition-colors duration-200">
                    <span class="uppercase tracking-wide text-[9px] leading-tight opacity-70">Horas / semana</span>
                    <span class="text-[11px] font-bold whitespace-nowrap">
                        {{ $page.props.auth.user?.employee_properties?.hours_per_week
                            ?? $page.props.auth.user?.employee_detail?.hours_per_week ?? 0 }} h
                    </span>
                </div>

                <div :key="$page.url" class="space-y-1.5 mx-auto">
                    <template v-for="(menu, index) in topMenus" :key="'top-' + index">
                        <SideNavLink class="nav-item-enter relative" v-if="menu.show" :href="menu.route" :active="menu.active"
                            :dropdown="menu.dropdown" :label="menu.label"
                            :style="{ animationDelay: `${index * 45}ms` }">
                            <template #trigger>
                                <div v-if="menu.active" class="absolute left-0.5 top-1/2 -translate-y-1/2 h-6 w-1 rounded-full bg-primary dark:bg-blue-300 shadow-[0_0_10px_rgba(3,85,181,0.45)]"></div>

                                <!-- Borde animado: el usuario tiene una tarea EN PROCESO -->
                                <div v-if="menu.taskInProgress" class="task-glow absolute inset-0 rounded-2xl pointer-events-none"></div>

                                <span v-html="menu.icon"></span>

                                <!-- Badge de notificación numérico para CRM -->
                                <div v-if="menu.label === 'CRM' && crmNotificationCount > 0"
                                    class="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] font-bold
                                           rounded-full min-w-[18px] h-[18px] flex items-center justify-center
                                           px-1 shadow-lg animate-pulse">
                                    {{ crmNotificationCount > 99 ? '99+' : crmNotificationCount }}
                                </div>
                                <!-- Badge de notificación genérico (punto pulsante) -->
                                <div v-else-if="menu.notifications" class="absolute top-2 right-2">
                                    <span class="relative flex h-2.5 w-2.5">
                                        <span
                                            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-75"></span>
                                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-primary"></span>
                                    </span>
                                </div>
                            </template>
                            <template #tooltip>
                                <!-- Información de la tarea en proceso dentro del mismo tooltip del ítem -->
                                <div v-if="menu.taskInProgress" class="mt-1.5 pt-1.5 border-t border-white/20">
                                    <p class="text-[10px] font-bold text-amber-300 uppercase tracking-wide">Tarea en proceso</p>
                                    <p class="max-w-[230px] truncate" :title="menu.taskInProgress.title">{{ menu.taskInProgress.title }}</p>
                                    <p v-if="menu.taskInProgress.context" class="text-[10px] opacity-70 max-w-[230px] truncate">
                                        {{ menu.taskInProgress.context }}
                                    </p>
                                    <p v-if="menu.taskInProgress.count > 1" class="text-[10px] opacity-70">
                                        y {{ menu.taskInProgress.count - 1 }} más en proceso
                                    </p>
                                </div>
                            </template>
                            <template #content>
                                <div
                                    class="px-3 py-2 text-sm font-semibold bg-gray-50 dark:bg-zinc-800 text-gray-900 dark:text-white">
                                    {{ menu.label }}</div>
                                <div class="border-t border-gray-200 dark:border-zinc-700"></div>
                                <div class="p-1.5 space-y-1 bg-white dark:bg-zinc-800">
                                    <div v-for="option in menu.options" :key="option.label">
                                        <template v-if="option.show">
                                            <DropdownNavLink v-if="option.route" :href="route(option.route)"
                                                :active="option.active" :notifications="option.notifications">
                                                {{ option.label }}
                                            </DropdownNavLink>
                                            <!-- Handle actions that are not routes, like opening a modal -->
                                            <div v-else-if="option.action" @click="option.action"
                                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-800 transition duration-150 ease-in-out cursor-pointer rounded-md">
                                                {{ option.label }}
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </SideNavLink>
                    </template>
                </div>

                <div :key="'bottom-' + $page.url" class="mt-auto space-y-2 pt-4 mx-auto">
                    <template v-for="(menu, index) in bottomMenus" :key="'bottom-' + index">
                        <SideNavLink v-if="menu.show" class="nav-item-enter relative" :href="menu.route" :active="menu.active" :dropdown="menu.dropdown"
                            :label="menu.label" :style="{ animationDelay: `${(index + 1) * 45}ms` }">
                            <template #trigger>
                                <span v-html="menu.icon"></span>
                                <i v-if="menu.notifications"
                                    class="fa-solid fa-circle fa-flip text-primary text-[10px] absolute top-1 right-1"></i>
                            </template>
                            <template #content>
                                <div class="px-3 py-2 text-sm font-semibold text-gray-900 dark:text-white">{{ menu.label
                                    }}</div>
                                <div class="border-t border-gray-200 dark:border-zinc-700"></div>
                                <div class="p-1.5 space-y-1">
                                    <div v-for="option in menu.options" :key="option.label">
                                        <template v-if="option.show">
                                            <DropdownNavLink v-if="option.route" :href="route(option.route)"
                                                :active="option.active" :notifications="option.notifications">
                                                {{ option.label }}
                                            </DropdownNavLink>
                                            <div v-else-if="option.action" @click="option.action"
                                                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-800 transition duration-150 ease-in-out cursor-pointer rounded-md">
                                                {{ option.label }}
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </SideNavLink>
                    </template>

                    <!-- Avatar de usuario -->
                    <div
                        class="text-center w-full flex justify-center mb-4 border-t border-gray-200/80 dark:border-zinc-700/60 pt-4">
                        <button v-if="$page.props.jetstream.managesProfilePhotos"
                            @click="showProfileCard = !showProfileCard"
                            class="flex items-center space-x-2 text-sm border-2 rounded-full focus:outline-none transition"
                            :class="{ 'border-primary': showProfileCard || route().current('profile.*'), 'border-transparent': !showProfileCard && !route().current('profile.*') }">
                            <div class="flex items-center p-1">
                                <UserAvatar
                                    :user="$page.props.auth.user"
                                    :halo="$page.props.auth.user.performance_halo"
                                    :size="56"
                                />
                            </div>
                        </button>
                        <ProfileCard v-if="showProfileCard" @close="showProfileCard = false"
                            class="bottom-0 left-[calc(100%+0.3rem)]" />
                    </div>
                </div>
            </nav>
        </div>
    </div>

    <!-- Payroll Modal -->
    <DialogModal :show="showModal" @close="showModal = false">
        <template #title>
            Nómina semanal
            <div class="w-1/2 mt-5 mx-10">
                <el-select v-model="payrollId" filterable :reserve-keyword="false" placeholder="Buscar nómina">
                    <el-option v-for="item in payrolls" :key="item.id" :label="'Nómina semana: ' + item.week"
                        :value="item.id" />
                </el-select>
            </div>
        </template>
        <template #content>
            <!-- <PayrollTemplate :user="$page.props.auth.user" :payrollId="payrollId" dontShowDetails /> -->
        </template>
        <template #footer>
            <CancelButton @click="showModal = false">Cerrar</CancelButton>
        </template>
    </DialogModal>

    <!-- Carpet Calculator Modal -->
    <DialogModal :show="showCarpetCalculatorModal" @close="closeCarpetCalculator">
        <template #title>
            <div class="flex items-center space-x-3">
                <span class="bg-blue-100 dark:bg-blue-900 rounded-full p-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                        stroke="currentColor" class="size-6 text-blue-600 dark:text-blue-300">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                    </svg>
                </span>
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Cotizador de Alfombras</h2>
            </div>
        </template>
        <template #content>
            <div class="space-y-6 p-4">
                <div
                    class="bg-gray-50 dark:bg-zinc-800 p-3 rounded-lg border border-gray-200 dark:border-zinc-700 flex justify-between items-center">
                    <div>
                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            El precio se calcula con base en:
                            <strong class="text-gray-900 dark:text-white">{{ formatCurrency(basePriceConfig.price)
                                }}</strong>
                            por una alfombra de
                            <strong class="text-gray-900 dark:text-white">{{ basePriceConfig.length }}cm x {{
                                basePriceConfig.width }}cm</strong>.
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                            Precio por cm²: {{ formatCurrency(carpetPricePerCm2) }}
                        </p>
                    </div>
                    <button @click="resetBaseConfig" title="Reiniciar configuración"
                        class="text-gray-400 hover:text-red-500 dark:hover:text-red-400 transition-colors duration-200 p-2 rounded-full hover:bg-red-100 dark:hover:bg-red-900/50">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                            stroke="currentColor" class="size-5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                        </svg>
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="carpet-length"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Largo (cm)</label>
                        <input type="number" id="carpet-length" v-model="carpetQuote.length" placeholder="Ej. 200"
                            class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label for="carpet-width"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Ancho (cm)</label>
                        <input type="number" id="carpet-width" v-model="carpetQuote.width" placeholder="Ej. 150"
                            class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <div>
                    <label for="carpet-discount"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Descuento (%) <span
                            class="text-gray-500">(Opcional)</span></label>
                    <input type="number" id="carpet-discount" v-model="carpetQuote.discount" placeholder="Ej. 10"
                        min="0" max="100"
                        class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div v-if="totalCarpetPrice > 0" class="mt-6 text-center bg-blue-50 dark:bg-blue-900/50 p-4 rounded-lg">
                    <p class="text-lg font-medium text-gray-600 dark:text-gray-300">Precio Total Estimado</p>
                    <p class="text-4xl font-extrabold text-blue-600 dark:text-blue-300 tracking-tight">{{
                        formatCurrency(totalCarpetPrice) }}</p>
                    <p v-if="carpetQuote.discount > 0" class="text-sm text-green-600 dark:text-green-400 mt-1">
                        Con {{ carpetQuote.discount }}% de descuento aplicado.
                    </p>
                </div>
            </div>
        </template>
        <template #footer>
            <CancelButton @click="closeCarpetCalculator">Cerrar</CancelButton>
        </template>
    </DialogModal>

    <!-- Base Price Config Modal -->
    <DialogModal :show="showBasePriceModal" @close="showBasePriceModal = false">
        <template #title>
            <div class="flex items-center space-x-3">
                <span class="bg-orange-100 dark:bg-orange-900 rounded-full p-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                        stroke="currentColor" class="size-6 text-orange-600 dark:text-orange-300">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M10.343 3.94c.09-.542.56-.94 1.11-.94h1.093c.55 0 1.02.398 1.11.94l.149.894c.07.424.384.764.78.93.398.164.855.142 1.205-.108l.737-.527a1.125 1.125 0 0 1 1.45.12l.773.774c.39.389.44 1.002.12 1.45l-.527.737c-.25.35-.272.806-.108 1.204.165.397.505.71.93.78l.893.15c.543.09.94.56.94 1.109v1.094c0 .55-.397 1.02-.94 1.11l-.893.149c-.425.07-.765.383-.93.78-.165.398-.143.854.108 1.204l.527.738c.32.447.27.96-.12 1.45l-.773.773a1.125 1.125 0 0 1-1.449.12l-.738-.527c-.35-.25-.806-.272-1.203-.107-.397.165-.71-.505-.78.93l-.15.894c-.09.542-.56.94-1.11.94h-1.094c-.55 0-1.019-.398-1.11-.94l-.149-.894c-.07-.424-.384-.764-.78-.93-.398-.164-.855-.142-1.205.108l-.737.527a1.125 1.125 0 0 1-1.45-.12l-.773-.774a1.125 1.125 0 0 1-.12-1.45l.527-.737c.25-.35.273-.806.108-1.204-.165-.397-.505-.71-.93-.78l-.894-.15c-.542-.09-.94-.56-.94-1.109v-1.094c0-.55.398-1.02.94-1.11l.894-.149c.424-.07.765-.383.93-.78.165-.398.143-.854-.108-1.204l-.527-.738a1.125 1.125 0 0 1 .12-1.45l.773-.773a1.125 1.125 0 0 1 1.45-.12l.737.527c.35.25.807.272 1.204.107.397-.165.71-.505.78-.93l.15-.894Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                </span>
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Configuración Inicial</h2>
            </div>
        </template>
        <template #content>
            <div class="p-4 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Es la primera vez que usas el cotizador. Por favor, define los valores base que se usarán para los
                    cálculos. Esta información se guardará en tu navegador.
                </p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Precio Base
                        (MXN)</label>
                    <input type="number" v-model="basePriceConfig.price" placeholder="7500"
                        class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-orange-500 focus:border-orange-500">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Largo Base
                            (cm)</label>
                        <input type="number" v-model="basePriceConfig.length" placeholder="120"
                            class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-orange-500 focus:border-orange-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Ancho Base
                            (cm)</label>
                        <input type="number" v-model="basePriceConfig.width" placeholder="60"
                            class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-orange-500 focus:border-orange-500">
                    </div>
                </div>
            </div>
        </template>
        <template #footer>
            <CancelButton @click="showBasePriceModal = false">Cancelar</CancelButton>
            <button @click="saveBasePriceConfig"
                class="ml-2 inline-flex items-center justify-center px-4 py-2 bg-orange-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-orange-500 active:bg-orange-700 focus:outline-none focus:border-orange-700 focus:ring focus:ring-orange-200 disabled:opacity-25 transition">
                Guardar y Continuar
            </button>
        </template>
    </DialogModal>
    
    <!-- Report Modal -->
    <DialogModal :show="showReportModal" @close="closeReportModal">
        <template #title>
            <div class="flex items-center space-x-3">
                <span class="bg-purple-100 dark:bg-purple-900 rounded-full p-2">
                     <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6 text-purple-600 dark:text-purple-300">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                    </svg>
                </span>
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Reportar error o enviar sugerencia</h2>
            </div>
        </template>
        <template #content>
            <div class="p-4 space-y-4">
                 <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tipo</label>
                    <select v-model="reportForm.type" class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-purple-500 focus:border-purple-500">
                        <option>Error</option>
                        <option>Sugerencia</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Título</label>
                    <input type="text" v-model="reportForm.title" placeholder="Ej. El botón de guardar no funciona"
                        class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-purple-500 focus:border-purple-500">
                    <p v-if="reportForm.errors.title" class="text-red-500 text-xs mt-1">{{ reportForm.errors.title }}</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Descripción</label>
                    <textarea v-model="reportForm.description" rows="4" placeholder="Describe el error o tu sugerencia a detalle..."
                        class="w-full px-3 py-2 bg-white dark:bg-zinc-800 border border-gray-300 dark:border-zinc-600 rounded-md shadow-sm focus:outline-none focus:ring-purple-500 focus:border-purple-500"></textarea>
                    <p v-if="reportForm.errors.description" class="text-red-500 text-xs mt-1">{{ reportForm.errors.description }}</p>
                </div>
                <!-- File Uploader Section -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Archivos adjuntos (Máximo 3)</label>
                    <div @dragover.prevent @drop.prevent="handleFileDrop" class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-gray-300 dark:border-zinc-600 border-dashed rounded-md">
                        <div class="space-y-1 text-center">
                            <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48" aria-hidden="true">
                                <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                            <div class="flex text-sm text-gray-600 dark:text-gray-400">
                                <label for="file-upload" class="relative cursor-pointer bg-white dark:bg-zinc-800 rounded-md font-medium text-purple-600 hover:text-purple-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-purple-500">
                                    <span>Sube tus archivos</span>
                                    <input id="file-upload" name="attachments" type="file" class="sr-only" multiple @change="handleFileChange">
                                </label>
                                <p class="pl-1">o arrástralos aquí</p>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">PNG, JPG, GIF hasta 2MB</p>
                        </div>
                    </div>
                    <p v-if="reportForm.errors.attachments" class="text-red-500 text-xs mt-1">{{ reportForm.errors.attachments }}</p>
                    
                    <!-- File Preview -->
                    <div v-if="filePreviews.length" class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-4">
                        <div v-for="(file, index) in filePreviews" :key="index" class="relative">
                            <img :src="file.url" class="rounded-md object-cover h-24 w-full">
                            <button @click="removeFile(index)" class="absolute top-0 right-0 -mt-2 -mr-2 bg-red-500 text-white rounded-full p-1 text-xs leading-none flex items-center justify-center size-5">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                            <p class="text-xs text-gray-500 dark:text-gray-300 truncate mt-1">{{ file.name }}</p>
                        </div>
                    </div>
                </div>
                <!-- End of File Uploader Section -->
            </div>
        </template>
        <template #footer>
             <div class="flex items-center justify-between w-full">
                <button v-if="this.$page.props.auth.user.role === 'Super Administrador'" @click="$inertia.visit(route('reports.index'))" :disabled="reportForm.processing"
                    class="mr-10 inline-flex items-center justify-center px-4 py-2 bg-cyan-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-cyan-500 active:bg-purple-700 focus:outline-none focus:border-purple-700 focus:ring focus:ring-purple-200 disabled:opacity-25 transition">
                    Ver reportes
                </button>
                <span v-else></span>
                <div>
                    <!-- Asegúrate de que CancelButton esté registrado globalmente o importado aquí -->
                    <button @click="closeReportModal" class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:bg-zinc-700 dark:text-gray-200 dark:border-zinc-600 dark:hover:bg-zinc-600">Cancelar</button>
                    <button @click="submitReport" :disabled="reportForm.processing"
                        class="ml-2 inline-flex items-center justify-center px-4 py-2 bg-purple-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-purple-500 active:bg-purple-700 focus:outline-none focus:border-purple-700 focus:ring focus:ring-purple-200 disabled:opacity-25 transition">
                        <span v-if="reportForm.processing" class="animate-spin mr-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0011.667 0l3.181-3.183m-11.667-11.667l3.181 3.183A8.25 8.25 0 0118.015 15.022l3.181-3.183" />
                            </svg>
                        </span>
                        Enviar
                    </button>
                </div>
            </div>
        </template>
    </DialogModal>

    <!-- Asistente IA (simulación) -->
    <AiAssistantChat v-if="aiAssistantEnabled" :show="showAiChat" @close="showAiChat = false" />
</template>

<script>

import SideNavLink from "@/Components/MyComponents/SideNavLink.vue";
import DropdownNavLink from "@/Components/MyComponents/DropdownNavLink.vue";
import CancelButton from "@/Components/MyComponents/CancelButton.vue";
import ProfileCard from './ProfileCard.vue';
import UserAvatar from './UserAvatar.vue';
import AiAssistantChat from "@/Components/MyComponents/AiAssistantChat.vue";
import AiLogoButton from "@/Components/MyComponents/AiLogoButton.vue";
import DialogModal from "@/Components/DialogModal.vue";
import { ElMessage } from 'element-plus';
import { useForm } from '@inertiajs/vue3';

export default {
    data() {
        const reportForm = useForm({
            title: '',
            description: '',
            type: 'Error',
            attachments: [],
        });

        return {
            showCarpetCalculatorModal: false,
            showBasePriceModal: false,
            showReportModal: false,
            reportForm,
            filePreviews: [],
            basePriceConfig: {
                price: 7500,
                width: 60,
                length: 120,
            },
            carpetQuote: {
                width: null,
                length: null,
                discount: 0,
            },
            menus: [
                {
                    label: 'Inicio',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" /></svg>',
                    route: route('dashboard'),
                    active: route().current('dashboard'),
                    notifications: false,
                    options: [],
                    dropdown: false,
                    show: true
                },
                {
                    label: 'Productos',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" /></svg>',
                    route: route('catalog-products.index'),
                    active: route().current('catalog-products.*'),
                    notifications: false,
                    options: [],
                    dropdown: false,
                    show: this.$page.props.auth.user.permissions.includes('Ver catalogo de productos')
                },
                {
                    label: 'CRM',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 0 0 6 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0 1 18 16.5h-2.25m-7.5 0h7.5m-7.5 0-1 3m8.5-3 1 3m0 0 .5 1.5m-.5-1.5h-9.5m0 0-.5 1.5m.75-9 3-3 2.148 2.148A12.061 12.061 0 0 1 16.5 7.605" /></svg>',
                    active:
                        route().current('crm.*')
                        || route().current('quotes.*')
                        || route().current('branches.*')
                        || route().current('sales.*')
                        || route().current('invoices.*')
                        || route().current('billing.*') // <-- RUTA NUEVA AÑADIDA
                        || route().current('sales-analysis.*'),
                    options: [
                        {
                            label: 'Análisis de ventas',
                            route: 'sales-analysis.index',
                            active: route().current('sales-analysis.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver analisis de ventas'),
                        },
                        {
                            label: 'Clientes',
                            route: 'branches.index',
                            active: route().current('branches.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver clientes'),
                        },
                        {
                            label: 'Cotizaciones',
                            route: 'quotes.index',
                            active: route().current('quotes.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver cotizaciones'),
                        },
                        {
                            label: 'Órdenes de venta / stock',
                            route: 'sales.index',
                            active: route().current('sales.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver ordenes de venta'),
                        },
                        // {
                        //     label: 'Facturación',
                        //     route: 'invoices.index',
                        //     active: route().current('invoices.*'),
                        //     show: this.$page.props.auth.user.permissions.includes('Ver facturas'),
                        // },
                        // --- INICIO NUEVO MÓDULO ---
                        {
                            label: 'Facturación',
                            route: 'billing.dashboard',
                            active: route().current('billing.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver facturas'),
                        },
                        // --- FIN NUEVO MÓDULO ---
                    ],
                    dropdown: true,
                    show:
                        this.$page.props.auth.user.permissions.includes('Ver clientes')
                        || this.$page.props.auth.user.permissions.includes('Ver cotizaciones')
                        || this.$page.props.auth.user.permissions.includes('Ver ordenes de venta')
                        || this.$page.props.auth.user.permissions.includes('Ver analisis de ventas')
                        || this.$page.props.auth.user.permissions.includes('Ver facturas')
                },
                {
                    label: 'Compras',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" /></svg>',
                    active:
                        route().current('suppliers.*')
                        || route().current('purchases.*')
                        || route().current('requisitions.*')
                        || route().current('stock-projection.*')
                        || route().current('stock-reposition.*'),
                    options: [
                        {
                            label: 'Proveedores',
                            route: 'suppliers.index',
                            active: route().current('suppliers.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver proveedores'),
                            notifications: false,
                        },
                        {
                            label: 'Órdenes de compra',
                            route: 'purchases.index',
                            active: route().current('purchases.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver ordenes de compra'),
                        },
                        {
                            label: 'Proyección de compras',
                            route: 'stock-projection.index',
                            active: route().current('stock-projection.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver proyección de compras'),
                        },
                        {
                            label: 'Productos con bajo stock',
                            route: 'stock-reposition.index',
                            active: route().current('stock-reposition.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver productos con bajo stock'),
                        },
                        {
                            label: 'Requisiciones',
                            route: 'requisitions.index',
                            active: route().current('requisitions.*'),
                            show: this.canAccessRequisitions(),
                        },

                    ],
                    dropdown: true,
                    show: this.$page.props.auth.user.permissions.includes('Ver proveedores')
                        || this.$page.props.auth.user.permissions.includes('Ver ordenes de compra')
                        || this.$page.props.auth.user.permissions.includes('Ver productos con bajo stock')
                        || this.$page.props.auth.user.permissions.includes('Ver proyección de compras')
                        || this.canAccessRequisitions()
                },
                {
                    label: 'Logistica',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" /></svg>',
                    active: route().current('shipments.*') || route().current('shipping-rates.*'),
                    options: [
                        {
                            label: 'Envíos',
                            route: 'shipments.index',
                            show: this.$page.props.auth.user.permissions.includes('Ver envios'),
                            active: route().current('shipments.index') || route().current('shipments.show'),
                        },
                        {
                            label: 'Embarques',
                            route: 'shipments.embarques',
                            show: true,
                            active: route().current('shipments.embarques') || route().current('shipments.embarques.*'),
                        },
                        {
                            label: 'Tarifas',
                            route: 'shipping-rates.index',
                            show: this.$page.props.auth.user.permissions?.includes('Ver tarifas'),
                            active: route().current('shipping-rates.*'),
                            notifications: false,
                        },
                    ],
                    dropdown: true,
                    show: true
                },
                {
                    label: 'Recursos Humanos',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" /></svg>',
                    active:
                        route().current('users.*')
                        || route().current('role-permissions.*')
                        || route().current('bonuses.*')
                        || route().current('holidays.*')
                        || route().current('discounts.*')
                        || route().current('overtime-requests.*')
                        || route().current('authorized-devices.*')
                        || route().current('payrolls.*'),
                    options: [
                        {
                            label: 'Nóminas',
                            route: 'payrolls.index',
                            active: route().current('payrolls.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver nominas'),
                            notifications: false,
                        },
                        {
                            label: 'Solicitudes de tiempo adicional',
                            route: 'overtime-requests.index',
                            active: route().current('overtime-requests.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver solicitudes de tiempo adicional'),
                            notifications: false,
                        },
                        {
                            label: 'Quioscos',
                            route: 'authorized-devices.index',
                            active: route().current('authorized-devices.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Gestionar quioscos'),
                            notifications: false,
                        },
                        {
                            label: 'Personal',
                            route: 'users.index',
                            active: route().current('users.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver personal'),
                            notifications: false,
                        },
                        {
                            label: 'Roles y permisos',
                            route: 'role-permissions.index',
                            active: route().current('role-permissions.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver roles y permisos'),
                            notifications: false,
                        },
                        {
                            label: 'Bonos',
                            route: 'bonuses.index',
                            active: route().current('bonuses.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver bonos'),
                            notifications: false,
                        },
                        {
                            label: 'Descuentos',
                            route: 'discounts.index',
                            active: route().current('discounts.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver descuentos')
                        },
                        {
                            label: 'Dias festivos',
                            route: 'holidays.index',
                            active: route().current('holidays.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver dias festivos'),
                            notifications: false,
                        },
                    ],
                    dropdown: true,
                    show:
                        this.$page.props.auth.user.permissions.includes('Ver roles y permisos')
                        || this.$page.props.auth.user.permissions.includes('Ver bonos')
                        || this.$page.props.auth.user.permissions.includes('Ver dias festivos')
                        || this.$page.props.auth.user.permissions.includes('Gestionar quioscos')
                        || this.$page.props.auth.user.permissions?.includes('Ver solicitudes de tiempo adicional')
                },
                {
                    label: 'Diseño',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M9.53 16.122a3 3 0 0 0-5.78 1.128 2.25 2.25 0 0 1-2.4 2.245 4.5 4.5 0 0 0 8.4-2.245c0-.399-.078-.78-.22-1.128Zm0 0a15.998 15.998 0 0 0 3.388-1.62m-5.043-.025a15.994 15.994 0 0 1 1.622-3.395m3.42 3.42a15.995 15.995 0 0 0 4.764-4.648l3.876-5.814a1.151 1.151 0 0 0-1.597-1.597L14.146 6.32a15.996 15.996 0 0 0-4.649 4.763m3.42 3.42a6.776 6.776 0 0 0-3.42-3.42" /></svg>',
                    active: route().current('design-orders.*') 
                    || route().current('design-authorizations.*'),
                    options: [
                        {
                            label: 'Órdenes de diseño',
                            route: 'design-orders.index',
                            active: route().current('design-orders.*'),
                            show: true,
                        },
                        {
                            label: 'Formatos de autorización de diseño',
                            route: 'design-authorizations.index',
                            active: route().current('design-authorizations.*'),
                            show: true,
                        },
                    ],
                    dropdown: true,
                    show: this.$page.props.auth.user.permissions.includes('Ver ordenes de diseño')
                },
                {
                    label: 'Producción',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 0 0 .75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0 1 12 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 0 1-.673-.38m0 0A2.18 2.18 0 0 1 3 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 0 1 3.413-.387m7.5 0V5.25A2.25 2.25 0 0 0 13.5 3h-3a2.25 2.25 0 0 0-2.25 2.25v.894m7.5 0a48.667 48.667 0 0 0-7.5 0M12 12.75h.008v.008H12v-.008Z" /></svg>',
                    route: route('productions.index'),
                    active: route().current('productions.*'),
                    show: this.$page.props.auth.user.permissions.includes('Ver ordenes de produccion')
                },
                {
                    label: 'Proyectos',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" /></svg>',
                    route: route('projects.index'),
                    active: route().current('projects.*'),
                    show: this.$page.props.auth.user.permissions.includes('Ver proyectos'),
                    dropdown: false,
                },
                {
                    label: 'Más',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>',
                    active:
                        route().current('machines.*') ||
                        route().current('production-costs.*') ||
                        route().current('manuals.*') ||
                        route().current('sample-trackings.*') ||
                        route().current('media-library.*') ||
                        route().current('audits.*') ||
                        route().current('stock-movements.*') ||
                        route().current('diagram.*'),
                    options: [
                        {
                            label: 'Tutoriales y manuales',
                            route: 'manuals.index',
                            active: route().current('manuals.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver tutoriales y manuales'),
                        },
                        {
                            label: 'Máquinaria',
                            route: 'machines.index',
                            active: route().current('machines.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver maquinas'),
                        },
                        {
                            label: 'Procesos de producción',
                            route: 'production-costs.index',
                            active: route().current('production-costs.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver costos de produccion'),
                            notifications: false,
                        },
                        {
                            label: 'Seguimiento de muestras',
                            route: 'sample-trackings.index',
                            active: route().current('sample-trackings.*'),
                            show: this.$page.props.auth.user.permissions.includes('Ver muestras'),
                        },
                        {
                            label: 'Historial de acciones',
                            route: 'audits.index',
                            active: route().current('audits.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver historial de acciones')
                        },
                        {
                            label: 'Movimientos de inventario',
                            route: 'stock-movements.index',
                            active: route().current('stock-movements.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver almacenes')
                        },
                        {
                            label: 'Biblioteca de medios',
                            route: 'media-library.index',
                            active: route().current('media-library.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Ver biblioteca de medios') || true
                        },
                        {
                            label: 'Diagrama del proceso',
                            icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" /></svg>',
                            route: 'diagram.index',
                            active: route().current('diagram.*'),
                            show: true,
                        },
                        {
                            label: 'Cotizador de alfombras',
                            action: this.openCarpetCalculator,
                            show: true,
                        },
                        {
                            label: 'Errores o sugerencias',
                            action: this.openReportModal,
                            show: true,
                        },
                        {
                            label: 'Actualizaciones',
                            route: 'admin.releases.index',
                            active: route().current('admin.releases.*'),
                            show: this.$page.props.auth.user.permissions?.includes('Gestionar actualizaciones')
                        },
                    ],
                    dropdown: true,
                    show: true
                },
                {
                    label: 'Configuración',
                    icon: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-[19px]"><path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>',
                    route: route('settings.index'),
                    active: route().current('settings.*'),
                    dropdown: false,
                    show: this.$page.props.auth.user.permissions?.includes('Ver configuraciones'),
                },
            ],
            showModal: false,
            payrollId: null,
            payrolls: null,
            showProfileCard: false,
            showAiChat: false,
        }
    },
    props: {
        loading: {
            type: Boolean,
            default: false,
        }
    },
    components: {
        DropdownNavLink,
        CancelButton,
        ProfileCard,
        UserAvatar,
        SideNavLink,
        DialogModal,
        AiAssistantChat,
        AiLogoButton,
    },
    computed: {
        // El asistente simulado se controla desde Configuraciones (global).
        aiAssistantEnabled() {
            return this.$page.props.settings?.ai_assistant_enabled ?? true;
        },
        // Conteo combinado de notificaciones CRM (cotizaciones + órdenes de venta)
        crmNotificationCount() {
            const quoteCount = this.$page.props.pending_quote_notifications ?? 0;
            const saleCount = this.$page.props.pending_sale_notifications ?? 0;
            return quoteCount + saleCount;
        },
        // Separa los menús que irán en la parte inferior
        bottomMenus() {
            const bottomLabels = [];
            return this.menus.map(menu => {
                if (menu.label === 'CRM' && this.crmNotificationCount > 0) {
                    return { ...menu, notifications: true };
                }
                return menu;
            }).filter(menu => bottomLabels.includes(menu.label));
        },
        // Filtra los menús que no están en la parte inferior
        topMenus() {
            const bottomLabels = [];
            return this.menus.map(menu => {
                if (menu.label === 'CRM' && this.crmNotificationCount > 0) {
                    // Clonamos el menú CRM e inyectamos notificaciones dinámicas en sus opciones
                    const updatedOptions = menu.options.map(option => {
                        let notifications = option.notifications || false;
                        if (option.label === 'Cotizaciones' && this.$page.props.pending_quote_notifications > 0) {
                            notifications = true;
                        }
                        if (option.label === 'Órdenes de venta / stock' && this.$page.props.pending_sale_notifications > 0) {
                            notifications = true;
                        }
                        return { ...option, notifications };
                    });
                    return { ...menu, notifications: true, options: updatedOptions };
                }

                // Proyectos / Producción: indicador reactivo de tarea en proceso (borde animado + tooltip)
                if (menu.label === 'Proyectos') {
                    return { ...menu, taskInProgress: this.$page.props.active_project_task ?? null };
                }

                if (menu.label === 'Producción') {
                    return { ...menu, taskInProgress: this.$page.props.active_production_task ?? null };
                }

                return menu;
            }).filter(menu => !bottomLabels.includes(menu.label));
        },
        carpetPricePerCm2() {
            if (this.basePriceConfig.width > 0 && this.basePriceConfig.length > 0) {
                const baseArea = this.basePriceConfig.width * this.basePriceConfig.length;
                return this.basePriceConfig.price / baseArea;
            }
            return 0;
        },
        totalCarpetPrice() {
            if (this.carpetQuote.width > 0 && this.carpetQuote.length > 0 && this.carpetPricePerCm2 > 0) {
                const quoteArea = this.carpetQuote.width * this.carpetQuote.length;
                let price = quoteArea * this.carpetPricePerCm2;
                if (this.carpetQuote.discount > 0 && this.carpetQuote.discount <= 100) {
                    const discountAmount = price * (this.carpetQuote.discount / 100);
                    price -= discountAmount;
                }
                return price;
            }
            return 0;
        },
    },
    methods: {
        openAiChat() {
            if (!this.aiAssistantEnabled) {
                ElMessage.info('El asistente IA está desactivado en Configuraciones.');
                return;
            }

            this.showAiChat = true;
        },
        /**
         * El módulo de requisiciones acepta tanto los permisos granulares
         * (Ver/Crear/Editar...) como los definidos en la especificación
         * (Gestión de almacén, Gestión de compras, Gerencia de compras, Hacer pagos).
         */
        canAccessRequisitions() {
            const permissions = this.$page.props.auth.user.permissions ?? [];
            const accepted = [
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

            return permissions.some(permission => accepted.includes(permission));
        },
        formatCurrency(value) {
            if (typeof value !== 'number') {
                return '$0.00';
            }
            return value.toLocaleString('es-MX', {
                style: 'currency',
                currency: 'MXN'
            });
        },
        openCarpetCalculator() {
            const storedConfig = localStorage.getItem('carpetBaseConfig');
            if (storedConfig) {
                this.basePriceConfig = JSON.parse(storedConfig);
                this.showCarpetCalculatorModal = true;
            } else {
                this.basePriceConfig = { price: 7500, width: 60, length: 120 };
                this.showBasePriceModal = true;
            }
        },
        saveBasePriceConfig() {
            if (this.basePriceConfig.price > 0 && this.basePriceConfig.width > 0 && this.basePriceConfig.length > 0) {
                localStorage.setItem('carpetBaseConfig', JSON.stringify(this.basePriceConfig));
                this.showBasePriceModal = false;
                this.showCarpetCalculatorModal = true;
            } else {
                // Here you can add a more sophisticated feedback, like a toast message.
                console.error("Please provide valid base configuration values.");
            }
        },
        closeCarpetCalculator() {
            this.showCarpetCalculatorModal = false;
            this.carpetQuote = {
                width: null,
                length: null,
                discount: 0,
            };
        },
        resetBaseConfig() {
            localStorage.removeItem('carpetBaseConfig');
            this.showCarpetCalculatorModal = false;
            this.openCarpetCalculator();
        },
        openReportModal() {
            this.showReportModal = true;
        },
        closeReportModal() {
            this.showReportModal = false;
            this.reportForm.reset();
        },
        processFiles(files) {
            if (this.reportForm.attachments.length + files.length > 3) {
                alert('No puedes subir más de 3 archivos.');
                return;
            }
            
            // Convertir FileList a Array y agregarlo
            const filesArray = Array.from(files);
            this.reportForm.attachments.push(...filesArray);

            filesArray.forEach(file => {
                this.filePreviews.push({
                    name: file.name,
                    url: URL.createObjectURL(file),
                });
            });
        },
        handleFileChange(event) {
            this.processFiles(event.target.files);
            event.target.value = null; // Permite seleccionar el mismo archivo de nuevo
        },
        handleFileDrop(event) {
            this.processFiles(event.dataTransfer.files);
        },
        removeFile(index) {
            this.reportForm.attachments.splice(index, 1);
            this.filePreviews.splice(index, 1);
        },
        submitReport() {
            this.reportForm.post(route('reports.store'), {
                onSuccess: () => {
                    this.closeReportModal();
                    ElMessage.success('Se ha enviado tu reporte. Gracias!');
                },
            });
        },
    },
    mounted() {
        // Permite abrir los modales globales desde el menú móvil.
        window.addEventListener('open-carpet-calculator', this.openCarpetCalculator);
        window.addEventListener('open-report-modal', this.openReportModal);
        window.addEventListener('open-ai-chat', this.openAiChat);
    },
    beforeUnmount() {
        window.removeEventListener('open-carpet-calculator', this.openCarpetCalculator);
        window.removeEventListener('open-report-modal', this.openReportModal);
        window.removeEventListener('open-ai-chat', this.openAiChat);
    }
}
</script>

<style scoped>
/* Borde animado cuando el usuario tiene una tarea de proyecto EN PROCESO */
@keyframes task-glow {
    0%   { box-shadow: 0 0 0 2px rgba(245, 158, 11, .85), 0 0 12px 2px rgba(245, 158, 11, .55); }
    33%  { box-shadow: 0 0 0 2px rgba(59, 130, 246, .85), 0 0 12px 2px rgba(59, 130, 246, .55); }
    66%  { box-shadow: 0 0 0 2px rgba(16, 185, 129, .85), 0 0 12px 2px rgba(16, 185, 129, .55); }
    100% { box-shadow: 0 0 0 2px rgba(245, 158, 11, .85), 0 0 12px 2px rgba(245, 158, 11, .55); }
}

.task-glow {
    animation: task-glow 2.4s linear infinite;
}

/* Entrada escalonada de los ítems del sidebar en cada vista */
.nav-item-enter {
    animation: nav-item-in 0.5s cubic-bezier(0.22, 1, 0.36, 1) backwards;
}

@keyframes nav-item-in {
    from {
        opacity: 0;
        transform: translateX(-10px) scale(0.92);
    }
    to {
        opacity: 1;
        transform: translateX(0) scale(1);
    }
}

@media (prefers-reduced-motion: reduce) {
    .task-glow {
        animation: none;
        box-shadow: 0 0 0 2px rgba(245, 158, 11, .9);
    }

    .nav-item-enter {
        animation: none;
    }
}
</style>