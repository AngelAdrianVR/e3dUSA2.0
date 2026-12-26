<template>
    <AppLayout
        :title="`Detalles de la Órden ${folio}`"
    >
        <!-- Panel Flotante de Notas -->
        <BranchNotes v-if="sale.branch?.id" :branch-id="sale.branch?.id" />

        <!-- === ENCABEZADO === -->
        <header class="flex flex-col sm:flex-row justify-between items-center space-y-3 sm:space-y-0 pb-4 mb-1">
            <div>
                <div class="flex space-x-2 items-center">
                    <h1 class="dark:text-white font-bold text-2xl my-2">
                        <span class="text-gray-500 dark:text-gray-400">Órden de {{ typeLabel }}:</span> {{ folio }}
                    </h1>
                </div>

                <!-- Estatus de la orden de muestra/regalo (proviene del seguimiento de muestra) -->
                <div v-if="sale.type === 'muestra'" class="mb-2 flex flex-wrap items-center gap-2">
                    <el-tag :type="statusTagType(sampleDisplayStatus)" size="small">Estatus: {{ sampleDisplayStatus }}</el-tag>
                    <span v-if="linkedSampleTracking" class="text-xs text-gray-500 dark:text-gray-400">
                        Proviene del seguimiento MUE-{{ linkedSampleTracking.id.toString().padStart(4, '0') }}
                    </span>
                </div>
                <el-select
                    @change="navigateToSale"
                    v-model="selectedSale"
                    filterable
                    placeholder="Buscar otra órden..."
                    class="!w-full"
                    no-data-text="No hay órdenes registradas"
                    no-match-text="No se encontraron coincidencias"
                    :loading="loadingSales"
                >
                    <el-option 
                        v-for="item in salesList" 
                        :key="item.id"
                        :label="item.name" 
                        :value="item.id" 
                    />
                </el-select>
            </div>
            
            <!-- Aviso: la cotización de origen tiene una versión más reciente -->
            <div
                v-if="quoteUpdate"
                class="order-last sm:order-none w-full sm:flex-1 sm:max-w-3xl sm:mx-4"
            >
                <div class="relative overflow-hidden rounded-xl border border-amber-300 bg-gradient-to-r from-amber-50 via-orange-50 to-amber-100 px-3 py-2 shadow-sm shadow-amber-500/10 dark:border-amber-500/40 dark:from-amber-500/15 dark:via-orange-500/10 dark:to-amber-500/15">
                    <div class="flex items-center gap-3">
                        <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white shadow-md shadow-amber-500/40">
                            <span class="absolute inline-flex size-full animate-ping rounded-full bg-amber-400 opacity-60"></span>
                            <i class="fa-solid fa-pen-to-square relative"></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[13px] font-bold leading-snug text-amber-900 dark:text-amber-100">
                                La cotización de esta orden de venta ha sido editada. ¿Deseas actualizar la orden?
                            </p>
                            <p class="text-[11px] leading-tight text-amber-700 dark:text-amber-300/90">
                                Versión {{ quoteUpdate.current_version }} → {{ quoteUpdate.latest_version }}
                                <span v-if="quoteUpdate.new_products?.length">
                                    · {{ quoteUpdate.new_products.length }} producto(s) por vincular
                                </span>
                                <span
                                    v-if="quoteUpdate.removed_products?.length"
                                    :title="quoteUpdate.removed_products.map(p => p.name).join(', ')"
                                >
                                    · {{ quoteUpdate.removed_products.length }} producto(s) se quitarán
                                </span>
                                <span v-if="sale.authorized_at" class="font-semibold">
                                    · retira la autorización (candado) para actualizar
                                </span>
                            </p>
                        </div>
                        <button
                            v-if="canSyncQuote"
                            type="button"
                            @click="startQuoteSync"
                            :disabled="syncingQuote"
                            class="shrink-0 inline-flex items-center gap-2 rounded-lg bg-amber-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition-colors hover:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-400 focus:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <i :class="syncingQuote ? 'fa-solid fa-circle-notch fa-spin' : (sale.authorized_at ? 'fa-solid fa-lock' : 'fa-solid fa-rotate')"></i>
                            <span>{{ syncingQuote ? 'Actualizando…' : 'Actualizar orden' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex items-center space-x-2 dark:text-white">
                <el-tooltip v-if="sale.authorized_at === null && $page.props.auth.user.permissions.includes('Autorizar ordenes de venta')" content="Autorizar Órden" placement="top">
                    <button @click="authorize" class="size-9 flex items-center justify-center rounded-lg bg-green-300 hover:bg-green-400 dark:bg-green-800 dark:hover:bg-green-700 transition-colors">
                        <i class="fa-solid fa-check-double"></i>
                    </button>
                </el-tooltip>

                <el-tooltip v-if="$page.props.auth.user.permissions.includes('Ver envios')" content="Ver detalles de envío" placement="top">
                    <button @click="$inertia.visit(route('shipments.show', sale.id))" class="size-9 flex items-center justify-center rounded-lg bg-blue-300 hover:bg-blue-400 dark:bg-blue-800 dark:hover:bg-blue-700 transition-colors">
                        <i class="fa-solid fa-truck-fast"></i>
                    </button>
                </el-tooltip>

                <el-tooltip v-if="sale.invoice_id && $page.props.auth.user.permissions.includes('Ver facturas')" content="Ver factura(s)" placement="top">
                    <button @click="$inertia.visit(route('invoices.show', sale.invoice_id))" class="size-9 flex items-center justify-center rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m3.75 9v7.5m2.25-6.466a9.016 9.016 0 0 0-3.461-.203c-.536.072-.974.478-1.021 1.017a4.559 4.559 0 0 0-.018.402c0 .464.336.844.775.994l2.95 1.012c.44.15.775.53.775.994 0 .136-.006.27-.018.402-.047.539-.485.945-1.021 1.017a9.077 9.077 0 0 1-3.461-.203M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                    </button>
                </el-tooltip>

                <!-- BOTÓN DE CAMBIO DE PRODUCTO -->
                <el-tooltip v-if="['Preparando Envío', 'Enviada'].includes(sale.status)" content="Registrar Cambio / Devolución" placement="top">
                    <button @click="openExchangeModal" class="size-9 flex items-center justify-center rounded-lg bg-amber-300 hover:bg-amber-400 dark:bg-amber-800 dark:hover:bg-amber-700 transition-colors">
                        <i class="fa-solid fa-rotate text-amber-900 dark:text-amber-100"></i>
                    </button>
                </el-tooltip>

                <el-tooltip content="Imprimir Órden" placement="top">
                    <button @click="printOrder" class="size-9 flex items-center justify-center rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
                        </svg>
                    </button>
                </el-tooltip>

                <!--
                    Autorizar edición: solo se muestra con el permiso "Autorizar edición de ordenes de
                    venta" y cuando la órden ya está autorizada. Abre un modal de confirmación; al
                    aceptar se retira la autorización (la órden queda editable) y, al guardar la
                    edición, se autoriza de nuevo automáticamente conservando a quien la autorizó.
                -->
                <el-tooltip v-if="$page.props.auth.user.permissions.includes('Autorizar edición de ordenes de venta') && sale.authorized_at !== null" content="Autorizar edición" placement="top">
                    <button @click="showUnauthorizeModal = true" class="size-9 flex items-center justify-center rounded-lg bg-amber-300 hover:bg-amber-400 dark:bg-amber-800 dark:hover:bg-amber-700 transition-colors">
                        <i class="fa-solid fa-unlock"></i>
                    </button>
                </el-tooltip>

                <el-tooltip :content="sale.authorized_at ? 'Órden autorizada: no editable' : 'Editar Órden'" placement="top">
                    <button
                        @click="goToEdit"
                        class="size-9 flex items-center justify-center rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                        <i :class="sale.authorized_at ? 'fa-solid fa-pencil text-sm' : 'fa-solid fa-pencil text-sm'"></i>
                    </button>
                </el-tooltip>
                
                <Dropdown align="right" width="48">
                    <template #trigger>
                        <button class="h-9 px-3 rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 flex items-center justify-center text-sm transition-colors">
                            Más Acciones <i class="fa-solid fa-chevron-down text-[11px] ml-2"></i>
                        </button>
                    </template>
                    <template #content>
                        <!-- <DropdownLink v-if="$page.props.auth.user.permissions.includes('Crear ordenes de venta')" @click="$inertia.visit(route('sales.create'))" as="button">
                           <i class="fa-solid fa-plus w-4 mr-2"></i> Crear nueva Órden
                        </DropdownLink> -->
                        <DropdownLink v-if="sale?.sale_products?.some(item => item.product?.code.includes('EM') || item.product?.code.includes('ET'))" as="button">
                            <a class="inline-block" :href="route('sales.quality-certificate', sale.id)" target="_blank">
                                <p>Ver certificado de calidad</p>
                            </a>
                        </DropdownLink>
                        <div class="border-t border-gray-200 dark:border-gray-600" />
                        <DropdownLink v-if="$page.props.auth.user.permissions.includes('Eliminar ordenes de venta')" @click="showConfirmModal = true" as="button" class="text-red-500 hover:!bg-red-50 dark:hover:!bg-red-900/50">
                            <i class="fa-regular fa-trash-can w-4 mr-2"></i> Eliminar Órden
                        </DropdownLink>
                    </template>
                </Dropdown>

                <Link :href="route('sales.index')"
                    class="flex-shrink-0 size-9 focus:ring-2 focus:ring-offset-2 focus:ring-red-500 dark:focus:ring-offset-gray-800 flex items-center justify-center rounded-full bg-white dark:bg-slate-800/80 border border-gray-200 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-slate-700 hover:text-red-600 transition-all duration-200">
                    <i class="fa-solid fa-xmark"></i>
                </Link>
            </div>
        </header>

        <!-- === ALERTA DE PRECIO BAJO A NIVEL ORDEN === -->
        <div v-if="sale.has_low_price && sale.status === 'Pendiente'" class="mb-4 animate-fade-in-down">
            <div class="bg-amber-50 dark:bg-amber-900/20 border-l-4 border-amber-500 p-4 rounded-r-lg shadow-sm flex items-center">
                <i class="fa-solid fa-triangle-exclamation text-amber-500 text-2xl mr-4"></i>
                <div>
                    <h3 class="text-amber-800 dark:text-amber-400 font-bold">Órden pendiente de revisión de márgenes</h3>
                    <p class="text-amber-700 dark:text-amber-300 text-sm">Esta orden contiene productos con precio por debajo del margen establecido. Por favor, revisa la justificación en los productos antes de autorizar.</p>
                </div>
            </div>
        </div>

        <!-- === CONTENIDO PRINCIPAL === -->
        <main class="grid grid-cols-1 lg:grid-cols-3 gap-5 mt-3 dark:text-white items-start">
            <!-- === STEPPER DE ESTADO + CHECKLIST DEL PROCESO === -->
            <!-- Al desplegar el checklist ocupa todo el ancho y la columna derecha baja. -->
            <div
                class="lg:row-start-1 transition-all duration-500"
                :class="stepperExpanded ? 'lg:col-span-3' : 'lg:col-span-1'"
            >
                <Stepper
                    v-model:expanded="stepperExpanded"
                    :currentStatus="sampleDisplayStatus"
                    :steps="progressSteps"
                    :treatCurrentAsCompleted="sale.type === 'muestra'"
                    :checklist="saleChecklist"
                />
            </div>

            <!-- COLUMNA IZQUIERDA -->
            <div class="lg:col-span-1 lg:row-start-2 space-y-4">
                <!-- Card de Información de la Órden -->
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-5">
                    <h3 class="text-lg font-semibold border-b dark:border-gray-600 pb-3 mb-4">Detalles de la Órden</h3>
                    <ul class="space-y-3 text-sm">
                        <!-- Campos para Venta y Muestra/Regalo -->
                        <template v-if="sale.type !== 'stock'">
                            <!-- Contacto -->
                            <li class="flex justify-between">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Contacto:</span>
                                
                                <el-tooltip
                                    v-if="sale.contact"
                                    placement="right"
                                    effect="dark"
                                >
                                    <template #content>
                                    <div class="space-y-2 text-sm">
                                        <p v-if="getPrimaryDetail(sale.contact, 'Correo')" class="flex items-center gap-2">
                                        <i class="fa-solid fa-envelope text-blue-400"></i>
                                        <span>{{ getPrimaryDetail(sale.contact, 'Correo') }}</span>
                                        </p>

                                        <template v-if="getContactDetails(sale.contact, 'Teléfono').length">
                                            <p v-for="phone in getContactDetails(sale.contact, 'Teléfono')" :key="phone.id" class="flex items-center gap-2">
                                                <i class="fa-solid fa-phone text-green-400"></i>
                                                <span>{{ formatPhone(phone.value) }}</span>
                                                <el-tag v-if="phone.is_primary" type="success" size="small" class="!h-5 !px-1.5 text-[10px]">Principal</el-tag>
                                            </p>
                                        </template>
                                        <p v-else class="flex items-center gap-2">
                                            <i class="fa-solid fa-phone text-gray-400"></i>
                                            <span class="italic text-gray-400">Sin teléfono</span>
                                        </p>
                                    </div>
                                    </template>

                                    <span
                                    class="text-blue-500 font-medium hover:underline cursor-default transition-colors duration-200"
                                    >
                                    {{ sale.contact.prefix }} {{ sale.contact?.name ?? 'N/A' }}
                                    </span>
                                </el-tooltip>

                                <span v-else class="text-gray-400 italic">N/A</span>
                            </li>

                            <li class="flex justify-between items-center">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Cliente:</span>
                                <!-- AQUÍ UTILIZAMOS NUESTRO NUEVO COMPONENTE REUTILIZABLE -->
                                <BranchInfoTooltip :branch="sale.branch" />
                            </li>

                            <!-- Cotización -->
                            <li v-if="sale.type === 'venta'" class="flex justify-between">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Cotización Rel.</span>
                                <span v-if="sale.quote_id" @click="$inertia.visit(route('quotes.show', sale.quote_id))" class="text-blue-500 hover:underline cursor-pointer">
                                    COT-{{ sale.quote_id?.toString().padStart(4, '0') }}
                                </span>
                                <span v-else>N/A</span>
                            </li>

                            <!-- Seguimiento de muestra relacionado (solo muestra/regalo) -->
                            <li v-if="sale.type === 'muestra' && linkedSampleTracking" class="flex justify-between">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Muestra Rel.</span>
                                <span @click="$inertia.visit(route('sample-trackings.show', linkedSampleTracking.id))" class="text-blue-500 hover:underline cursor-pointer">
                                    MUE-{{ linkedSampleTracking.id.toString().padStart(4, '0') }}
                                </span>
                            </li>
                        </template>

                        <!-- Campos Comunes -->
                        <li class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Tipo:</span>
                            <span>{{ typeLabel }}</span>
                        </li>
                        <li v-if="sale.type !== 'muestra'" class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">OCE:</span>
                            <span>{{ sale.oce_name ?? 'No especificado' }}</span>
                        </li>
                         <li class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Creado por:</span>
                            <span>{{ sale.user?.name ?? 'N/A' }}</span>
                        </li>
                        <li class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Fecha de Creación:</span>
                            <span>{{ formattedDate }}</span>
                        </li>
                        <li class="flex justify-between gap-2">
                            <span class="font-semibold text-amber-600 dark:text-amber-400">
                                Fecha tentativa de término de producción:
                            </span>
                            <span class="text-right">
                                <template v-if="sale.production_summary?.estimated_finish_at">
                                    {{ formatDateOnly(sale.production_summary.estimated_finish_at) }}
                                </template>
                                <span v-else>-</span>
                                <span v-if="sale.production_summary?.estimated_finish_note"
                                    class="block text-xs italic text-amber-600 dark:text-amber-400">
                                    {{ sale.production_summary.estimated_finish_note }}
                                </span>
                            </span>
                        </li>
                        <li class="flex justify-between">
                            <span class="font-semibold text-red-600 dark:text-red-400">
                                Fecha tentativa de entrega:
                            </span>
                            <span>
                                {{ formatDateOnly(sale.promise_date) }}
                            </span>
                        </li>
                         <li class="flex justify-between items-center">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Prioridad:</span>
                            <el-tag v-if="sale.is_high_priority" type="danger" size="small">Alta</el-tag>
                            <el-tag v-else type="info" size="small">Normal</el-tag>
                        </li>
                        <li v-if="sale.tooling_cost" class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Costo de Herramental:</span>
                            <span class="text-amber-600 dark:text-amber-400 font-medium">${{ sale.tooling_cost?.toString()?.replace(/\B(?=(\d{3})+(?!\d))/g, ",") }}</span>
                        </li>
                         <li v-if="sale.type !== 'stock'" class="flex justify-between text-base font-bold">
                            <span class="text-gray-700 dark:text-gray-300">Monto Total:</span>
                            <span>${{ parseFloat(sale.total_amount)?.toFixed(2)?.replace(/\B(?=(\d{3})+(?!\d))/g, ",") }}</span>
                        </li>
                    </ul>
                </div>

                <!-- Card de Archivos adjuntos de Órden -->
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-5">
                    <div class="flex flex-wrap justify-between items-center gap-2 border-b dark:border-gray-600 pb-3 mb-4">
                        <h3 class="text-lg font-semibold">
                            <i class="fa-regular fa-file-lines mr-2"></i> Archivos de OCE (Orden de Compra)
                        </h3>
                        <div class="flex items-center gap-2">
                            <span v-if="oceMediaFiles.length" class="text-xs text-gray-500 dark:text-gray-400">
                                {{ oceMediaFiles.length }}/3 archivo(s)
                            </span>
                            <SecondaryButton v-if="canUploadOce && oceMediaFiles.length < 3" @click="triggerOceInput">
                                <i class="fa-solid fa-paperclip mr-2"></i>
                                {{ oceMediaFiles.length ? 'Agregar OCE' : 'Adjuntar OCE' }}
                            </SecondaryButton>
                            <input ref="oceInput" type="file" class="hidden" multiple
                                accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xml,.txt"
                                @change="handleOceUpload" />
                        </div>
                    </div>

                    <div v-if="oceMediaFiles.length" class="grid grid-cols-2 gap-3">
                        <FileView v-for="file in oceMediaFiles" :key="file.id" :file="file" :deletable="true"
                            @delete-file="deleteFile($event)" />
                    </div>

                    <div v-if="oceRequestEvidenceFiles.length" class="mt-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-2">
                            <i class="fa-solid fa-camera mr-1"></i> Evidencia de solicitud de OC
                        </p>
                        <div class="grid grid-cols-2 gap-3">
                            <FileView v-for="file in oceRequestEvidenceFiles" :key="file.id" :file="file" :deletable="false" />
                        </div>
                    </div>
                    <p v-else class="text-sm text-gray-500 dark:text-gray-400">
                        <template v-if="canUploadOce">
                            Sin archivos de OCE. Usa <strong>Adjuntar OCE</strong> para subir el archivo.
                        </template>
                        <template v-else>
                            Sin archivos de OCE. Solicita a ventas que lo adjunte.
                        </template>
                    </p>

                    <p v-if="oceMediaFiles.length" class="text-xs text-gray-400 dark:text-gray-500 mt-3">
                        Haz clic en el archivo para abrirlo en una pestaña nueva; usa el ícono de papelera para eliminarlo.
                    </p>
                </div>

                <!-- Card de Resumen de Producción -->
                <div v-if="sale.production_summary && sale.production_summary.total_productions > 0"
                    class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-4">
                    <div class="flex justify-between items-center border-b dark:border-gray-600 pb-2 mb-3">
                        <h3 class="text-lg font-semibold">Resumen de Producción</h3>
                        <!-- Estadísticas Detalladas -->
                        <div class="grid grid-cols-2 text-center text-sm">
                            <div>
                                <p class="font-bold text-lg">{{ sale.production_summary.completed_productions }} / {{ sale.production_summary.total_productions }}</p>
                                <p class="text-gray-500 dark:text-gray-400 text-xs">Productos</p>
                            </div>
                            <div>
                                <p class="font-bold text-lg">{{ sale.production_summary.completed_tasks }} / {{ sale.production_summary.total_tasks }}</p>
                                <p class="text-gray-500 dark:text-gray-400 text-xs">Tareas</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <!-- Estado General -->
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Estado:</span>
                            <span class="font-bold px-2 py-1 rounded-md text-xs"
                                :class="{
                                    'bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300': sale.production_summary.status === 'Terminada',
                                    'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300': sale.production_summary.status === 'En Proceso',
                                    'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300': sale.production_summary.status === 'Sin material',
                                    'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300': sale.production_summary.status === 'Pendiente',
                                    'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300': sale.production_summary.status === 'Pausada',
                                }">
                                {{ sale.production_summary.status }}
                            </span>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-semibold text-amber-600 dark:text-amber-400">Inicio:</span>
                            <span class="font-bold px-2 py-1 rounded-md text-xs">
                                {{ sale.production_summary.started_at ? formatDateTime(sale.production_summary.started_at) : 'No iniciada' }}
                            </span>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="font-semibold text-amber-600 dark:text-amber-400">Fin:</span>
                            <span v-if="['Preparando Envío', 'Terminada'].includes(sale.status)" class="font-bold px-2 rounded-md text-xs">
                                {{ sale.production_summary.finished_at ? formatDateTime(sale.production_summary.finished_at) : 'No finalizada' }}
                            </span>
                            <span class="text-xs" v-else>No finalizada</span>
                        </div>

                        <!-- Barra de Progreso Futurista -->
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="text-xs font-medium text-gray-700 dark:text-gray-300">Progreso General</span>
                                <span class="text-xs font-bold text-green-500">{{ sale.production_summary.percentage }}%</span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-3 dark:bg-slate-700">
                                <div class="bg-gradient-to-r from-emerald-600 to-green-500 h-3 rounded-full transition-all duration-500 ease-out"
                                    :style="{ width: sale.production_summary.percentage + '%' }">
                                </div>
                            </div>
                        </div>


                    </div>
                    <button @click="printProductionOrder" class="w-full mt-3 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition-colors flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5 mr-3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
                        </svg> Imprimir Orden de Producción
                    </button>
                </div>

                <!-- Card de Información de Envío (paquetería, guía, fecha promesa y tarifas sugeridas) -->
                <ShippingTrackingCard
                    :sale="sale"
                    :suggested-rates="suggestedShippingRates"
                    :can-edit-tracking="canEditTracking"
                    show-tracking-button
                />

            </div>

            <!-- COLUMNA DERECHA: PRODUCTOS Y CAMBIOS -->
            <div
                class="lg:col-span-2"
                :class="stepperExpanded
                    ? 'lg:row-start-2 lg:row-span-1'
                    : 'lg:row-start-1 lg:row-span-2'"
            >
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-4 min-h-[300px]">
                    
                    <!-- TABS HEADER -->
                    <div class="flex flex-wrap gap-x-6 gap-y-2 border-b dark:border-gray-600 mb-4 px-2">
                        <button 
                            @click="setActiveTab('products')" 
                            class="pb-2 text-sm font-semibold transition-colors relative"
                            :class="activeTab === 'products' ? 'text-blue-600 dark:text-blue-400 border-b-2 border-blue-600 dark:border-blue-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                        >
                            Productos de la Órden
                        </button>
                        <button 
                            @click="setActiveTab('exchanges')" 
                            class="pb-2 text-sm font-semibold transition-colors relative flex items-center gap-2"
                            :class="activeTab === 'exchanges' ? 'text-amber-600 dark:text-amber-400 border-b-2 border-amber-600 dark:border-amber-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                        >
                            Historial de Cambios
                            <span v-if="sale.product_exchanges?.length" class="bg-gray-100 dark:bg-slate-700 text-xs px-1.5 py-0.5 rounded-full">
                                {{ sale.product_exchanges.length }}
                            </span>
                        </button>
                        <button 
                            @click="setActiveTab('fiscal')" 
                            class="pb-2 text-sm font-semibold transition-colors relative flex items-center gap-2"
                            :class="activeTab === 'fiscal' ? 'text-emerald-600 dark:text-emerald-400 border-b-2 border-emerald-600 dark:border-emerald-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                        >
                            Información Fiscal
                            <span v-if="invoiceFileCount" class="bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-xs px-1.5 py-0.5 rounded-full">
                                {{ invoiceFileCount }}
                            </span>
                        </button>
                        <button 
                            @click="setActiveTab('evidence')" 
                            class="pb-2 text-sm font-semibold transition-colors relative flex items-center gap-2"
                            :class="activeTab === 'evidence' ? 'text-purple-600 dark:text-purple-400 border-b-2 border-purple-600 dark:border-purple-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                        >
                            Evidencias y testigos
                            <span class="bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300 text-xs px-1.5 py-0.5 rounded-full">
                                {{ evidenceLoaded }}/{{ evidenceExpected }}
                            </span>
                        </button>
                        <button
                            @click="setActiveTab('history')"
                            class="pb-2 text-sm font-semibold transition-colors relative flex items-center gap-2"
                            :class="activeTab === 'history' ? 'text-sky-600 dark:text-sky-400 border-b-2 border-sky-600 dark:border-sky-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                        >
                            <i class="fa-solid fa-clock-rotate-left"></i> Historial de Acciones
                        </button>
                    </div>

                    <!-- TAB 1: LISTA ORIGINAL DE PRODUCTOS -->
                    <div v-if="activeTab === 'products'">
                        <div v-if="sale.sale_products?.length" class="space-y-3 max-h-[65vh] overflow-auto">
                            <ProductSaleCard 
                                v-for="product in sale.sale_products" 
                                :key="product.id"
                                :sale-product="product"
                                :sale-type="sale.type"
                                :is-high-priority="sale.is_high_priority"
                                :branch-id="sale.branch_id"
                                :saleCurrency="sale.currency"
                                :is-sale-authorized="sale.authorized_at !== null"
                            />
                        </div>
                        <div v-else class="text-center text-gray-500 dark:text-gray-400 py-10">
                            <i class="fa-solid fa-boxes-stacked text-3xl mb-3"></i>
                            <p>Esta órden no tiene productos registrados.</p>
                        </div>
                    </div>

                    <!-- TAB 2: HISTORIAL DE CAMBIOS -->
                    <div v-if="activeTab === 'exchanges'" class="space-y-4 max-h-[65vh] overflow-auto">
                        <div v-if="sale.product_exchanges?.length === 0" class="text-center text-gray-500 dark:text-gray-400 py-10">
                            <i class="fa-solid fa-rotate-left text-3xl mb-3 opacity-50"></i>
                            <p>No se han registrado cambios en esta órden.</p>
                        </div>

                        <div v-for="(exchange, index) in sale.product_exchanges" :key="exchange.id" 
                            class="bg-gray-50 dark:bg-slate-700/50 rounded-lg p-4 border border-gray-200 dark:border-gray-600 text-sm">
                            
                            <!-- Header del cambio -->
                            <div class="flex justify-between items-start mb-3 border-b dark:border-gray-600 pb-2">
                                <div>
                                    <span class="font-bold text-amber-600 dark:text-amber-400">
                                        <i class="fa-solid fa-file-invoice mr-1"></i> Cambio #{{ index + 1 }}
                                    </span>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        Registrado por: {{ exchange.user?.name }} el {{ formatDateTime(exchange.created_at) }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <div v-if="Number(exchange.price_difference) !== 0" 
                                        class="font-mono font-bold"
                                        :class="Number(exchange.price_difference) > 0 ? 'text-blue-600' : 'text-red-500'"
                                    >
                                        {{ Number(exchange.price_difference) > 0 ? '+' : '' }} ${{ Number(exchange.price_difference).toFixed(2) }}
                                    </div>
                                    <button @click="printProductChangeFormat(exchange.id)"
                                        class="text-[11px] uppercase tracking-wider 
                                                px-4 py-2 rounded-full
                                                bg-blue-900 text-white
                                                shadow-sm
                                                hover:bg-blue-800
                                                active:scale-95
                                                transition-all duration-200"
                                        >
                                        Imprimir formato de cambio
                                    </button>
                                </div>
                            </div>

                            <!-- Contenido del cambio (Antes vs Después) -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-3">
                                <!-- Devolución -->
                                <div class="bg-red-50 dark:bg-red-900/20 p-2 rounded border border-red-100 dark:border-red-800/30">
                                    <p class="text-xs font-bold text-red-600 dark:text-red-400 mb-1 flex items-center">
                                        <i class="fa-solid fa-arrow-right-to-bracket mr-1"></i> DEVOLUCIÓN (Entrada)
                                    </p>
                                    <p class="font-medium truncate" :title="exchange.returned_product?.name">
                                        {{ exchange.returned_quantity }}x {{ exchange.returned_product?.name }}
                                    </p>
                                </div>
                                <!-- Nuevo -->
                                <div class="bg-green-50 dark:bg-green-900/20 p-2 rounded border border-green-100 dark:border-green-800/30">
                                    <p class="text-xs font-bold text-green-600 dark:text-green-400 mb-1 flex items-center">
                                        <i class="fa-solid fa-arrow-right-from-bracket mr-1"></i> ENTREGA (Salida)
                                    </p>
                                    <p class="font-medium truncate" :title="exchange.new_product?.name">
                                        {{ exchange.new_quantity }}x {{ exchange.new_product?.name }}
                                    </p>
                                </div>
                            </div>

                            <!-- Razón y Evidencia -->
                            <div class="space-y-2">
                                <div>
                                    <span class="font-semibold text-xs text-gray-500 uppercase">Motivo:</span>
                                    <p class="text-gray-700 dark:text-gray-300 italic bg-white dark:bg-slate-800 p-2 rounded text-xs border dark:border-gray-600">
                                        "{{ exchange.reason }}"
                                    </p>
                                </div>
                                <div v-if="exchange.media?.length">
                                    <span class="font-semibold text-xs text-gray-500 uppercase">Evidencia adjunta:</span>
                                    <div class="flex flex-wrap gap-2 mt-1">
                                        <a v-for="file in exchange.media" :key="file.id" :href="file.original_url" target="_blank" 
                                           class="text-xs bg-gray-200 dark:bg-slate-600 px-2 py-1 rounded hover:bg-gray-300 transition-colors flex items-center">
                                            <i class="fa-solid fa-paperclip mr-1"></i> {{ file.file_name }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: INFORMACIÓN FISCAL -->
                    <div v-if="activeTab === 'fiscal'" class="space-y-4 max-h-[65vh] overflow-auto uppercase">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-gray-50 dark:bg-slate-700/40 rounded-lg p-4 border border-gray-200 dark:border-gray-600">
                            <div>
                                <span class="text-[11px] uppercase font-bold text-gray-500 dark:text-gray-400 block">Razón Social</span>
                                <span class="text-sm font-medium text-gray-800 dark:text-gray-100 uppercase">{{ fiscalBusinessName }}</span>
                            </div>
                            <div>
                                <span class="text-[11px] uppercase font-bold text-gray-500 dark:text-gray-400 block">RFC</span>
                                <span class="text-sm font-mono font-medium text-gray-800 dark:text-gray-100 uppercase">{{ fiscalRfc }}</span>
                            </div>
                        </div>

                        <input ref="pdfUploadInput" type="file" :multiple="allowMultipleInvoiceFiles" accept=".pdf,application/pdf" class="hidden"
                            @change="onUploadSelection" />
                        <input ref="xmlUploadInput" type="file" :multiple="allowMultipleInvoiceFiles" accept=".xml,text/xml,application/xml" class="hidden"
                            @change="onUploadSelection" />

                        <p v-if="!fiscalPairs.length" class="text-xs text-gray-500 dark:text-gray-400">
                            Aún no hay folios de pre-factura registrados.
                        </p>

                        <!-- Encabezados de columnas: pre-factura (izquierda) y factura (derecha) -->
                        <div v-if="fiscalPairs.length" class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                            <div class="flex items-center gap-2 border-b-2 border-indigo-200 dark:border-indigo-900/70 pb-1.5">
                                <i class="fa-solid fa-file-invoice text-indigo-500"></i>
                                <span class="text-[11px] font-bold uppercase tracking-[0.16em] text-gray-600 dark:text-gray-300">Pre-facturas</span>
                            </div>
                            <div class="flex items-center gap-2 border-b-2 border-emerald-200 dark:border-emerald-900/70 pb-1.5">
                                <i class="fa-solid fa-file-invoice-dollar text-emerald-500"></i>
                                <span class="text-[11px] font-bold uppercase tracking-[0.16em] text-gray-600 dark:text-gray-300">Facturas</span>
                            </div>
                        </div>

                        <!-- Cada fila compara la pre-factura con su factura timbrada -->
                        <div v-for="(pair, index) in fiscalPairs" :key="'fiscal-pair-' + index"
                            class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                            <!-- Columna izquierda: pre-factura -->
                            <div v-if="pair.preInvoice" class="rounded-lg border p-3 transition-colors"
                                :class="preInvoiceCardClass(pair.preInvoice)">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <span class="text-sm font-bold uppercase text-gray-800 dark:text-gray-100">Pre-factura {{ pair.preInvoice.folio }}</span>
                                    <el-tag size="small" :type="documentStatusType(displayedVersionFor(pair.preInvoice)?.status)" effect="plain">{{ documentStatusLabel(displayedVersionFor(pair.preInvoice)?.status) }}</el-tag>
                                </div>

                                <!-- Selector de versiones: por defecto se muestra la más reciente -->
                                <div v-if="versionOptionsFor(pair.preInvoice).length" class="flex items-center gap-2 mb-2">
                                    <span class="text-[10px] font-bold uppercase text-gray-500 dark:text-gray-400">Versión</span>
                                    <el-select
                                        size="small"
                                        class="!w-56"
                                        :model-value="displayedVersionFor(pair.preInvoice)?.id"
                                        @change="selectVersionFor(pair.preInvoice, $event)"
                                    >
                                        <el-option
                                            v-for="version in versionOptionsFor(pair.preInvoice)"
                                            :key="version.id"
                                            :value="version.id"
                                            :label="versionOptionLabelFor(pair.preInvoice, version)"
                                        />
                                    </el-select>
                                </div>

                                <p v-if="displayedVersionFor(pair.preInvoice)?.uploaded_at" class="text-[10px] text-gray-500 dark:text-gray-400 mb-1">
                                    Subida por {{ displayedVersionFor(pair.preInvoice).uploaded_by_name || 'N/A' }}
                                    el {{ formatDateTime(displayedVersionFor(pair.preInvoice).uploaded_at) }}
                                </p>

                                <!-- PDF de la versión seleccionada (la pre-factura no lleva XML) -->
                                <div class="rounded border border-gray-200 dark:border-gray-600 px-2 py-1.5 mb-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <i :class="filesForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice), 'pdf').length ? 'fa-solid fa-circle-check text-emerald-500' : 'fa-regular fa-circle text-gray-300 dark:text-gray-600'"></i>
                                            <span class="text-[11px] font-bold uppercase text-gray-700 dark:text-gray-300">PDF</span>
                                            <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                                {{ filesForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice), 'pdf').length ? `${filesForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice), 'pdf').length} archivo(s)` : 'Sin archivo' }}
                                            </span>
                                        </div>
                                    </div>
                                    <ul v-if="filesForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice), 'pdf').length" class="mt-1 space-y-1">
                                        <li v-for="file in filesForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice), 'pdf')" :key="file.id" class="flex items-center justify-between gap-2">
                                            <a :href="file.original_url" target="_blank"
                                                class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate"
                                                :title="file.file_name">
                                                <i class="fa-regular fa-file-pdf mr-1"></i>{{ file.file_name }}
                                            </a>
                                            <div class="flex items-center gap-2 shrink-0">
                                                <a :href="route('sales.invoice-files.download-file', [sale.id, file.id])"
                                                    class="text-gray-400 hover:text-emerald-600 dark:hover:text-emerald-400" title="Descargar">
                                                    <i class="fa-solid fa-download text-xs"></i>
                                                </a>
                                                <button v-if="canUploadInvoiceFiles && !hasPendingChangeRequest(pair.preInvoice)" type="button" title="Eliminar archivo"
                                                    class="text-gray-400 hover:text-red-500" @click="deleteInvoiceFile(file)">
                                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                                </button>
                                            </div>
                                        </li>
                                    </ul>
                                </div>

                                <!-- Carga de la pre-factura: primera versión o versión actualizada -->
                                <div v-if="canUploadInvoiceFiles" class="mt-2">
                                    <SecondaryButton
                                        v-if="!documentHasPreInvoiceFiles(pair.preInvoice)"
                                        class="!text-xs"
                                        :disabled="uploadingInvoiceFile === (pair.preInvoice.type + '-' + pair.preInvoice.id + '-pdf')"
                                        @click="pickUpload(pair.preInvoice, 'pdf')">
                                        <i class="fa-solid fa-upload mr-1"></i> Subir PDF
                                    </SecondaryButton>
                                    <div v-else-if="hasPendingChangeRequest(pair.preInvoice)" class="space-y-1.5">
                                        <SecondaryButton class="!text-xs" @click="togglePreInvoiceUpdateForm(pair.preInvoice)">
                                            <i class="fa-solid fa-upload mr-1"></i> Subir pre-factura actualizada
                                        </SecondaryButton>
                                        <div v-if="showUpdateFormFor(pair.preInvoice)"
                                            class="rounded border border-dashed border-indigo-300 dark:border-indigo-700 bg-indigo-50/50 dark:bg-indigo-900/10 p-2">
                                            <FileDropzone
                                                accept=".pdf,application/pdf"
                                                :multiple="allowMultipleInvoiceFiles"
                                                :disabled="uploadingInvoiceFile !== null"
                                                :busy="uploadingInvoiceFile === (pair.preInvoice.type + '-' + pair.preInvoice.id + '-pdf')"
                                                label="Subir PDF actualizado"
                                                hint="Se guarda como nueva versión; la anterior y su historial se conservan"
                                                @files="uploadPreInvoiceUpdated(pair.preInvoice, $event)"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- Solicitud de cambios: el vendedor puede corregirla mientras no se reemplace la pre-factura -->
                                <div v-if="displayedVersionFor(pair.preInvoice)?.status === 'Cambios solicitados'"
                                    class="mt-2 rounded border border-amber-300 dark:border-amber-500/60 bg-amber-100/70 dark:bg-amber-900/30 p-2 text-[11px] text-amber-800 dark:text-amber-200 space-y-1">
                                    <p><span class="font-bold uppercase">Motivo del cambio:</span> {{ displayedVersionFor(pair.preInvoice).review_reason || 'Sin motivo registrado' }}</p>
                                    <p>Solicitado por {{ displayedVersionFor(pair.preInvoice).reviewed_by_name || 'N/A' }} el {{ formatDateTime(displayedVersionFor(pair.preInvoice).reviewed_at) }}</p>
                                    <el-button v-if="isDisplayedLatestVersion(pair.preInvoice) && canEditChangeRequest(pair.preInvoice)" size="small" type="warning" plain
                                        :loading="reviewingPreInvoice" class="!mt-2"
                                        @click="openReviewDialog(pair.preInvoice, { edit: true })">
                                        <i class="fa-solid fa-pen-to-square mr-1"></i> Editar solicitud
                                    </el-button>
                                </div>
                                <p v-else-if="displayedVersionFor(pair.preInvoice)?.status === 'Aceptada'" class="text-[11px] text-blue-700 dark:text-blue-300 mt-2">
                                    Aceptada por {{ displayedVersionFor(pair.preInvoice).reviewed_by_name || 'N/A' }} el {{ formatDateTime(displayedVersionFor(pair.preInvoice).reviewed_at) }}.
                                </p>
                                <p v-else-if="displayedVersionFor(pair.preInvoice)?.status === 'Timbrado solicitado'" class="text-[11px] text-emerald-700 dark:text-emerald-300 mt-2">
                                    Timbrado solicitado por {{ displayedVersionFor(pair.preInvoice).stamping_requested_by_name || 'N/A' }} el {{ formatDateTime(displayedVersionFor(pair.preInvoice).stamping_requested_at) }}.
                                </p>
                                <p v-else class="text-[11px] text-gray-500 dark:text-gray-400 mt-2">
                                    Sin revisión registrada en esta versión.
                                </p>

                                <!-- Evidencia de la revisión de la versión seleccionada -->
                                <div v-if="evidenceForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice)).length" class="mt-2 rounded border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-700/40 p-2">
                                    <span class="font-bold uppercase text-[10px] text-gray-500 dark:text-gray-400">Evidencia de la aceptación / revisión</span>
                                    <div class="flex flex-wrap gap-2 mt-1">
                                        <el-image
                                            v-for="file in evidenceForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice))"
                                            :key="file.id"
                                            :src="file.original_url"
                                            :preview-src-list="evidenceForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice)).map((item) => item.original_url)"
                                            :initial-index="evidenceForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice)).findIndex((item) => item.id === file.id)"
                                            :preview-teleported="true"
                                            fit="cover"
                                            class="size-16 rounded border border-gray-300 dark:border-slate-500 cursor-pointer"
                                        />
                                    </div>
                                </div>

                                <div v-if="isDisplayedLatestVersion(pair.preInvoice) && preInvoiceActionsVisible(pair.preInvoice)" class="flex flex-wrap gap-2 mt-2">
                                    <el-button v-if="!pair.preInvoice.status" size="small" type="success"
                                        :loading="reviewingPreInvoice" @click="acceptPreInvoice(pair.preInvoice)">
                                        <i class="fa-solid fa-circle-check mr-1"></i> Pre-factura aceptada
                                    </el-button>
                                    <el-button size="small" type="warning"
                                        :loading="reviewingPreInvoice" @click="openReviewDialog(pair.preInvoice)">
                                        <i class="fa-solid fa-pen-to-square mr-1"></i> Solicitar cambios
                                    </el-button>
                                    <el-button v-if="pair.preInvoice.status === 'Aceptada'" size="small" type="primary"
                                        :loading="reviewingPreInvoice" @click="requestStamping(pair.preInvoice)">
                                        <i class="fa-solid fa-stamp mr-1"></i> Solicitar timbrado
                                    </el-button>
                                </div>
                            </div>

                            <div v-else class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3 text-xs text-gray-500 dark:text-gray-400 flex items-center justify-center">
                                Sin pre-factura registrada
                            </div>

                            <!-- Columna derecha: factura timbrada vigente (con acceso a la cancelada) -->
                            <div v-if="pair.invoice || pair.cancelled" class="rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-slate-700/40 p-3">
                                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                                    <span class="text-sm font-bold uppercase text-gray-800 dark:text-gray-100">
                                        Factura {{ displayedInvoice(pair).folio }}
                                    </span>
                                    <div class="flex items-center gap-1">
                                        <el-tag v-if="isShowingCancelled(pair)" size="small" type="danger" effect="plain">Cancelada</el-tag>
                                        <el-tag v-else-if="pair.cancelled" size="small" type="success" effect="plain">Vigente</el-tag>
                                        <el-tooltip v-if="pair.invoice && pair.cancelled"
                                            :content="isShowingCancelled(pair) ? 'Ver factura vigente' : 'Ver factura cancelada'"
                                            placement="top">
                                            <button type="button"
                                                class="px-1.5 py-1 rounded border border-gray-300 dark:border-slate-600 text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400"
                                                @click="toggleCancelledInvoice(pair)">
                                                <i class="fa-solid fa-arrow-right-arrow-left text-xs"></i>
                                            </button>
                                        </el-tooltip>
                                    </div>
                                </div>

                                <template v-for="kind in ['pdf', 'xml']" :key="'invoice-' + displayedInvoice(pair).id + '-' + kind">
                                    <div class="rounded border border-gray-200 dark:border-gray-600 px-2 py-1.5 mb-1 last:mb-0">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <i :class="filesForDocument(displayedInvoice(pair), kind).length ? 'fa-solid fa-circle-check text-emerald-500' : 'fa-regular fa-circle text-gray-300 dark:text-gray-600'"></i>
                                                <span class="text-[11px] font-bold uppercase text-gray-700 dark:text-gray-300">{{ kind === 'pdf' ? 'PDF' : 'XML' }}</span>
                                                <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                                    {{ filesForDocument(displayedInvoice(pair), kind).length ? `${filesForDocument(displayedInvoice(pair), kind).length} archivo(s)` : 'Sin archivo' }}
                                                </span>
                                            </div>
                                            <SecondaryButton v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles" class="!text-xs"
                                                :disabled="uploadingInvoiceFile === (displayedInvoice(pair).type + '-' + displayedInvoice(pair).id + '-' + kind)"
                                                @click="pickUpload(displayedInvoice(pair), kind)">
                                                <i class="fa-solid fa-upload mr-1"></i> Subir {{ kind === 'pdf' ? 'PDF(s)' : 'XML(s)' }}
                                            </SecondaryButton>
                                        </div>
                                        <ul v-if="filesForDocument(displayedInvoice(pair), kind).length" class="mt-1 space-y-1">
                                            <li v-for="file in filesForDocument(displayedInvoice(pair), kind)" :key="file.id" class="flex items-center justify-between gap-2">
                                                <a :href="file.original_url" target="_blank"
                                                    class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate"
                                                    :title="file.file_name">
                                                    <i :class="kind === 'pdf' ? 'fa-regular fa-file-pdf' : 'fa-regular fa-file-code'" class="mr-1"></i>{{ file.file_name }}
                                                </a>
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <a :href="route('sales.invoice-files.download-file', [sale.id, file.id])"
                                                        class="text-gray-400 hover:text-emerald-600 dark:hover:text-emerald-400" title="Descargar">
                                                        <i class="fa-solid fa-download text-xs"></i>
                                                    </a>
                                                    <button v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles" type="button" title="Eliminar archivo"
                                                        class="text-gray-400 hover:text-red-500" @click="deleteInvoiceFile(file)">
                                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                                    </button>
                                                </div>
                                            </li>
                                        </ul>
                                    </div>
                                </template>

                                <!-- El vendedor confirma que la factura fue entregada y es correcta -->
                                <div v-if="!isShowingCancelled(pair) && pair.invoice && canReviewPreInvoice" class="mt-2">
                                    <el-button
                                        v-if="!pair.invoice.delivery_reviewed_at && hasDocumentFiles(pair.invoice)"
                                        size="small"
                                        type="success"
                                        :loading="confirmingInvoiceId === pair.invoice.id"
                                        @click="confirmInvoiceDelivered(pair.invoice)">
                                        <i class="fa-solid fa-circle-check mr-1"></i> Entregada y correcta
                                    </el-button>
                                    <p v-else-if="pair.invoice.delivery_reviewed_at" class="text-[11px] text-emerald-700 dark:text-emerald-300">
                                        Entrega confirmada por {{ pair.invoice.delivery_reviewed_by_name || 'N/A' }}
                                        el {{ formatDateTime(pair.invoice.delivery_reviewed_at) }}.
                                    </p>
                                </div>

                                <!-- Solicitud de cancelación de esta factura -->
                                <div v-if="cancellationForPair(pair)"
                                    class="mt-2 rounded border p-2 text-[11px] space-y-1"
                                    :class="cancellationForPair(pair).status === 'Pendiente'
                                        ? 'border-red-300 dark:border-red-500/60 bg-red-50 dark:bg-red-900/20 text-red-800 dark:text-red-200'
                                        : 'border-emerald-300 dark:border-emerald-500/60 bg-emerald-50 dark:bg-emerald-900/20 text-emerald-800 dark:text-emerald-200'">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="font-bold uppercase">
                                            <i class="fa-solid fa-file-circle-xmark mr-1"></i>
                                            Cancelación · Factura {{ cancellationForPair(pair).folio }}
                                            <el-tag size="small" :type="cancellationForPair(pair).status === 'Pendiente' ? 'danger' : 'success'" effect="plain" class="ml-1">
                                                {{ cancellationForPair(pair).status }}
                                            </el-tag>
                                        </p>
                                        <div class="flex flex-wrap items-center gap-1">
                                            <el-button v-if="canEditCancellationRequest(cancellationForPair(pair))"
                                                size="small" type="danger" plain :loading="submittingCancellation"
                                                @click="openCancellationDialog(pair.invoice || pair.cancelled, cancellationForPair(pair))">
                                                <i class="fa-solid fa-pen-to-square mr-1"></i> Editar solicitud
                                            </el-button>
                                            <button v-if="cancellationForPair(pair).status !== 'Pendiente'" type="button"
                                                class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.08em] text-white shadow-sm transition-colors hover:bg-emerald-700"
                                                @click="toggleCancellation(cancellationForPair(pair))">
                                                <i class="fa-solid" :class="isCancellationExpanded(cancellationForPair(pair)) ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                                {{ isCancellationExpanded(cancellationForPair(pair)) ? 'Ver menos' : 'Ver más...' }}
                                            </button>
                                        </div>
                                    </div>

                                    <div v-show="isCancellationExpanded(cancellationForPair(pair))" class="space-y-1">
                                    <p><span class="font-bold uppercase">Motivo:</span> <span class="font-mono font-bold">{{ cancellationForPair(pair).reason_code }}</span> · {{ cancellationForPair(pair).reason_label }}</p>
                                    <p><span class="font-bold uppercase">Sustituida por:</span> {{ cancellationForPair(pair).replacement_folio || 'N/A' }}</p>
                                    <p v-if="cancellationForPair(pair).cte"><span class="font-bold uppercase">CTE:</span> {{ cancellationForPair(pair).cte }}</p>
                                    <p v-if="cancellationForPair(pair).notes"><span class="font-bold uppercase">Anotaciones:</span> {{ cancellationForPair(pair).notes }}</p>
                                    <p>Solicitada por {{ cancellationForPair(pair).requested_by_name || 'N/A' }} el {{ formatDateTime(cancellationForPair(pair).requested_at) }}</p>
                                    <p v-if="cancellationForPair(pair).processed_at">
                                        Cancelada por {{ cancellationForPair(pair).processed_by_name || 'N/A' }} el {{ formatDateTime(cancellationForPair(pair).processed_at) }}
                                    </p>
                                    <div v-if="cancellationRequestEvidence(cancellationForPair(pair)).length" class="pt-1">
                                        <span class="font-bold uppercase">Evidencia de la solicitud:</span>
                                        <div class="flex flex-wrap gap-2 mt-1">
                                            <el-image
                                                v-for="file in cancellationRequestEvidence(cancellationForPair(pair))"
                                                :key="file.id"
                                                :src="file.original_url"
                                                :preview-src-list="cancellationRequestEvidence(cancellationForPair(pair)).map((item) => item.original_url)"
                                                :initial-index="cancellationRequestEvidence(cancellationForPair(pair)).findIndex((item) => item.id === file.id)"
                                                :preview-teleported="true"
                                                fit="cover"
                                                class="size-16 rounded border border-red-300 dark:border-red-700 cursor-pointer"
                                            />
                                        </div>
                                    </div>
                                    <div v-if="cancellationEvidenceFiles(cancellationForPair(pair)).length" class="pt-1">
                                        <span class="font-bold uppercase">Evidencia de la cancelación:</span>
                                        <div class="flex flex-wrap gap-2 mt-1">
                                            <el-image
                                                v-for="file in cancellationEvidenceFiles(cancellationForPair(pair))"
                                                :key="file.id"
                                                :src="file.original_url"
                                                :preview-src-list="cancellationEvidenceFiles(cancellationForPair(pair)).map((item) => item.original_url)"
                                                :initial-index="cancellationEvidenceFiles(cancellationForPair(pair)).findIndex((item) => item.id === file.id)"
                                                :preview-teleported="true"
                                                fit="cover"
                                                class="size-16 rounded border border-emerald-300 dark:border-emerald-700 cursor-pointer"
                                            />
                                        </div>
                                    </div>
                                    </div>
                                </div>

                                <div v-if="canRequestCancellationForPair(pair)" class="mt-2">
                                    <el-button type="danger" size="small" plain
                                        @click="openCancellationDialog(pair.invoice)">
                                        <i class="fa-solid fa-file-circle-xmark mr-1"></i> Solicitar cancelación de factura
                                    </el-button>
                                </div>
                            </div>

                            <div v-else class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3 text-xs text-gray-500 dark:text-gray-400 flex flex-col items-center justify-center text-center gap-1">
                                <i class="fa-solid fa-file-circle-xmark text-lg"></i>
                                No existe una factura timbrada aún
                            </div>
                        </div>

                        <!-- Archivos anteriores sin folio asignado -->
                        <div v-if="unassignedPreInvoicePdfs.length || unassignedInvoicePdfs.length || unassignedInvoiceXmls.length"
                            class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-2">
                            <span class="text-[11px] font-bold uppercase text-gray-500">Archivos sin folio asignado</span>
                            <ul class="mt-1 space-y-1">
                                <li v-for="file in [...unassignedPreInvoicePdfs, ...unassignedInvoicePdfs, ...unassignedInvoiceXmls]" :key="file.id"
                                    class="flex items-center justify-between gap-2">
                                    <a :href="file.original_url" target="_blank"
                                        class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate">
                                        {{ file.file_name }}
                                    </a>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <a :href="route('sales.invoice-files.download-file', [sale.id, file.id])"
                                            class="text-gray-400 hover:text-emerald-600 dark:hover:text-emerald-400" title="Descargar">
                                            <i class="fa-solid fa-download text-xs"></i>
                                        </a>
                                        <button v-if="canUploadInvoiceFiles" type="button" title="Eliminar archivo"
                                            class="text-gray-400 hover:text-red-500" @click="deleteInvoiceFile(file)">
                                            <i class="fa-solid fa-trash-can text-xs"></i>
                                        </button>
                                    </div>
                                </li>
                            </ul>
                        </div>

                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            <i class="fa-solid fa-circle-info mr-1"></i>
                            El vendedor puede descargar la pre-factura enviada al cliente desde esta sección.
                        </p>
                        <p v-if="!canUploadInvoiceFiles" class="text-xs text-gray-500 dark:text-gray-400">
                            <i class="fa-solid fa-lock mr-1"></i>
                            Solo el personal encargado de facturas puede subir o eliminar estos archivos.
                        </p>
                    </div>

                    <!-- TAB 4: EVIDENCIAS DE LOS ENVÍOS -->
                    <div v-if="activeTab === 'evidence'" class="space-y-4 max-h-[65vh] overflow-auto">
                        <div v-if="!sale.shipments?.length" class="text-center text-gray-500 dark:text-gray-400 py-10">
                            <i class="fa-solid fa-camera-retro text-3xl mb-3 opacity-50"></i>
                            <p>Esta órden no tiene envíos registrados, por lo que aún no hay evidencias de envío.</p>
                        </div>

                        <div v-for="(shipment, index) in sale.shipments" :key="shipment.id"
                            class="bg-gray-50 dark:bg-slate-700/50 rounded-lg p-4 border border-gray-200 dark:border-gray-600">
                            <!-- Encabezado de la parcialidad -->
                            <div class="flex flex-wrap justify-between items-center gap-2 border-b dark:border-gray-600 pb-2 mb-3">
                                <span class="font-bold text-gray-800 dark:text-gray-100 text-sm flex items-center gap-2">
                                    <i class="fa-solid fa-truck-fast text-gray-400"></i> Parcialidad #{{ index + 1 }}
                                    <el-tag size="small" :type="shipment.status === 'Enviado' ? 'success' : 'warning'">{{ shipment.status }}</el-tag>
                                    <span class="text-[11px] font-semibold text-purple-600 dark:text-purple-400 bg-purple-100 dark:bg-purple-900/40 px-1.5 py-0.5 rounded-full">
                                        {{ evidenceLoadedFor(shipment) }}/{{ evidenceBoxes.length }}
                                    </span>
                                </span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">
                                    <span class="mr-3"><i class="fa-solid fa-truck mr-1"></i>{{ shipment.shipping_company || 'Sin paquetería' }}</span>
                                    <span><i class="fa-solid fa-barcode mr-1"></i>{{ shipment.tracking_guide || 'Sin guía' }}</span>
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div v-for="box in evidenceBoxes" :key="box.type"
                                    class="border border-gray-200 dark:border-gray-600 rounded-lg p-3 bg-white dark:bg-slate-800/60">
                                    <div class="flex justify-between items-center mb-2">
                                        <div>
                                            <p class="text-xs font-bold uppercase text-gray-700 dark:text-gray-300">
                                                <i :class="box.icon" class="mr-1 text-gray-400"></i> {{ box.title }}
                                            </p>
                                            <p class="text-[10px] text-gray-400 dark:text-gray-500">{{ box.hint }}</p>
                                        </div>
                                        <label
                                            :class="uploadingEvidence === `${shipment.id}-${box.type}` ? 'pointer-events-none opacity-50' : 'cursor-pointer'"
                                            class="text-[11px] bg-blue-100 text-blue-700 font-semibold px-2.5 py-1 rounded hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors">
                                            <i class="fa-solid fa-plus mr-1"></i> Añadir
                                            <input type="file" class="hidden" multiple accept="image/*,.pdf"
                                                @change="uploadShipmentEvidence(shipment, box.type, $event)" />
                                        </label>
                                    </div>

                                    <div v-if="shipmentEvidence(shipment, box.type).length" class="grid grid-cols-2 gap-2">
                                        <div v-for="file in shipmentEvidence(shipment, box.type)" :key="file.id" class="relative group">
                                            <button type="button" title="Eliminar archivo"
                                                class="absolute -top-1 -right-1 z-10 bg-red-500 text-white rounded-full w-5 h-5 text-xs flex items-center justify-center opacity-0 group-hover:opacity-100 transition shadow-md hover:bg-red-600"
                                                @click="deleteShipmentEvidence(file)">✕</button>
                                            <a :href="file.original_url" target="_blank"
                                                class="flex flex-col items-center justify-center border dark:border-gray-600 rounded-lg p-2 hover:border-blue-400 transition-colors text-center shadow-sm h-full">
                                                <img v-if="file.mime_type.includes('image')" :src="file.original_url"
                                                    alt="Evidencia" class="w-full h-16 object-cover rounded mb-1" />
                                                <i v-else class="fa-regular fa-file-pdf text-2xl text-red-500 mb-1"></i>
                                                <span class="text-[10px] text-gray-600 dark:text-gray-400 truncate w-full" :title="file.file_name">{{ file.file_name }}</span>
                                            </a>
                                            <a :href="route('sales.media.download', [sale.id, file.id])"
                                                class="absolute bottom-1 right-1 z-10 bg-white/90 dark:bg-slate-800/90 text-gray-500 hover:text-emerald-600 dark:text-gray-400 dark:hover:text-emerald-400 rounded-full w-6 h-6 flex items-center justify-center shadow border border-gray-200 dark:border-slate-600"
                                                title="Descargar archivo">
                                                <i class="fa-solid fa-download text-[10px]"></i>
                                            </a>
                                        </div>
                                    </div>
                                    <div v-else class="flex items-center justify-center py-4 border border-dashed border-gray-300 dark:border-gray-600 rounded">
                                        <p class="text-[11px] text-gray-400 italic">Sin evidencia</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Testigos de producción (se suben desde los detalles de producción) -->
                        <div class="bg-gray-50 dark:bg-slate-700/50 rounded-lg p-4 border border-gray-200 dark:border-gray-600">
                            <div class="flex flex-wrap justify-between items-center gap-2 border-b dark:border-gray-600 pb-2 mb-3">
                                <span class="font-bold text-gray-800 dark:text-gray-100 text-sm flex items-center gap-2">
                                    <i class="fa-solid fa-camera-retro text-gray-400"></i> Testigos de producción
                                    <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 bg-emerald-100 dark:bg-emerald-900/40 px-1.5 py-0.5 rounded-full">
                                        {{ testigosLoaded }}/{{ testigoBoxes.length }}
                                    </span>
                                </span>
                                <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Se suben desde los detalles de producción.
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div v-for="box in testigoBoxes" :key="box.type"
                                    class="border border-gray-200 dark:border-gray-600 rounded-lg p-3 bg-white dark:bg-slate-800/60">
                                    <div class="flex items-start justify-between gap-2 mb-1">
                                        <div>
                                            <p class="text-xs font-bold uppercase text-gray-700 dark:text-gray-300">
                                                <i :class="box.icon" class="mr-1 text-gray-400"></i> {{ box.title }}
                                            </p>
                                            <p class="text-[10px] text-gray-400 dark:text-gray-500">{{ box.hint }}</p>
                                        </div>
                                        <label v-if="canManageTestigos"
                                            :class="uploadingTestigo === box.type ? 'pointer-events-none opacity-50' : 'cursor-pointer'"
                                            class="text-[11px] bg-blue-100 text-blue-700 font-semibold px-2 py-1 rounded hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors whitespace-nowrap">
                                            <i class="fa-solid fa-plus mr-1"></i>
                                            {{ testigoMedia(box.collection).length ? 'Reemplazar' : 'Añadir' }}
                                            <input type="file" class="hidden" accept="image/*"
                                                @change="uploadTestigo(box, $event)" />
                                        </label>
                                    </div>

                                    <div v-if="testigoMedia(box.collection).length" class="relative group">
                                        <button type="button" title="Eliminar testigo"
                                            v-if="canManageTestigos"
                                            class="absolute -top-1 -right-1 z-10 bg-red-500 text-white rounded-full w-5 h-5 text-xs flex items-center justify-center opacity-0 group-hover:opacity-100 transition shadow-md hover:bg-red-600"
                                            @click="deleteTestigo(testigoMedia(box.collection)[0])">✕</button>
                                        <el-image
                                            :src="testigoMedia(box.collection)[0].original_url"
                                            :preview-src-list="[testigoMedia(box.collection)[0].original_url]"
                                            :preview-teleported="true"
                                            fit="cover"
                                            class="w-full h-24 rounded border border-gray-200 dark:border-slate-700 cursor-pointer"
                                        />
                                        <a :href="route('sales.media.download', [sale.id, testigoMedia(box.collection)[0].id])"
                                            class="mt-1 inline-flex items-center gap-1 text-[10px] font-semibold text-gray-500 hover:text-emerald-600 dark:text-gray-400 dark:hover:text-emerald-400">
                                            <i class="fa-solid fa-download"></i> Descargar
                                        </a>
                                    </div>
                                    <div v-else class="flex items-center justify-center h-24 border border-dashed border-gray-300 dark:border-gray-600 rounded">
                                        <p class="text-[11px] text-gray-400 italic">Sin testigo</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 5: HISTORIAL DE ACCIONES -->
                    <div v-if="activeTab === 'history'" class="max-h-[65vh] overflow-auto pr-1">
                        <div class="flex flex-wrap justify-between items-center gap-2 mb-3">
                            <div>
                                <h4 class="text-sm font-bold text-gray-800 dark:text-gray-100">
                                    <i class="fa-solid fa-clock-rotate-left mr-1 text-sky-500"></i> Historial de la orden
                                </h4>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Todas las acciones registradas con fecha, hora y usuario.
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button"
                                    class="text-[11px] font-semibold px-2.5 py-1 rounded bg-gray-100 hover:bg-gray-200 dark:bg-slate-700 dark:hover:bg-slate-600 transition-colors"
                                    @click="timelineSort = timelineSort === 'desc' ? 'asc' : 'desc'">
                                    <i class="fa-solid mr-1" :class="timelineSort === 'desc' ? 'fa-arrow-down-wide-short' : 'fa-arrow-up-wide-short'"></i>
                                    {{ timelineSort === 'desc' ? 'Más recientes' : 'Más antiguas' }}
                                </button>
                                <button type="button"
                                    class="text-[11px] font-semibold px-2.5 py-1 rounded bg-gray-100 hover:bg-gray-200 dark:bg-slate-700 dark:hover:bg-slate-600 transition-colors"
                                    :disabled="timelineLoading"
                                    @click="loadTimeline(true)">
                                    <i class="fa-solid fa-rotate mr-1" :class="{ 'fa-spin': timelineLoading }"></i> Actualizar
                                </button>
                            </div>
                        </div>

                        <div v-if="timelineLoading && !timelineEvents.length" class="text-center py-10 text-gray-400">
                            <i class="fa-solid fa-spinner fa-spin text-2xl mb-2"></i>
                            <p class="text-xs">Cargando historial...</p>
                        </div>

                        <div v-else-if="!timelineEvents.length" class="text-center py-10 text-gray-500 dark:text-gray-400">
                            <i class="fa-regular fa-clock text-3xl mb-3 opacity-50"></i>
                            <p class="text-xs">Aún no hay acciones registradas para esta orden.</p>
                        </div>

                        <ol v-else class="relative border-l border-gray-200 dark:border-slate-700 ml-3 space-y-3">
                            <li v-for="event in sortedTimelineEvents" :key="event.id" class="relative ml-5">
                                <span class="absolute -left-[31px] top-0 flex size-6 items-center justify-center rounded-full ring-4 ring-white dark:ring-slate-800"
                                    :class="timelineColor(event.type)">
                                    <i class="text-[10px]" :class="timelineIcon(event.type)"></i>
                                </span>

                                <div class="flex flex-wrap items-start justify-between gap-1">
                                    <p class="text-xs font-semibold text-gray-800 dark:text-gray-100">{{ event.title }}</p>
                                    <span class="text-[10px] text-gray-400 dark:text-gray-500 whitespace-nowrap">
                                        {{ formatDateTime(event.created_at) }}
                                    </span>
                                </div>
                                <p v-if="event.description" class="text-[11px] text-gray-600 dark:text-gray-400 mt-0.5">
                                    {{ event.description }}
                                </p>
                                <p class="text-[10px] text-gray-500 dark:text-gray-500 mt-0.5">
                                    <i class="fa-regular fa-user mr-1"></i>{{ event.user || 'Sistema' }}
                                </p>
                            </li>
                        </ol>
                    </div>

                </div>
            </div>
        </main>

        <!-- === MODAL PARA REGISTRAR CAMBIO === -->
        <DialogModal :show="showExchangeModal" @close="showExchangeModal = false">
            <template #title>
                Registrar Cambio de Producto
            </template>
            <template #content>
                <form @submit.prevent="submitExchange" class="space-y-4">
                    
                    <!-- Sección: Producto a Devolver -->
                    <div class="p-3 bg-red-50 dark:bg-red-900/20 rounded-lg border border-red-100 dark:border-red-800/30">
                        <h4 class="font-bold text-red-700 dark:text-red-400 text-sm mb-2">Producto que regresa (Cliente)</h4>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="col-span-2">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Producto Original</label>
                                <el-select v-model="exchangeForm.returned_product_id" :teleported="false" placeholder="Selecciona..." class="w-full" filterable>
                                    <el-option 
                                        v-for="product in products" 
                                        :key="product.id" 
                                        :label="`${product.name}`" 
                                        :value="product.id" 
                                    />
                                </el-select>
                                <p v-if="exchangeForm.errors.returned_product_id" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.returned_product_id }}</p>
                            </div>
                            <div class="col-span-1">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Cantidad</label>
                                <input v-model.number="exchangeForm.returned_quantity" type="number" min="1" class="w-full rounded-md border-gray-300 dark:bg-slate-800 text-sm py-1.5" />
                                <p v-if="exchangeForm.errors.returned_quantity" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.returned_quantity }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Sección: Producto Nuevo -->
                    <div class="p-3 bg-green-50 dark:bg-green-900/20 rounded-lg border border-green-100 dark:border-green-800/30">
                        <h4 class="font-bold text-green-700 dark:text-green-400 text-sm mb-2">Producto que sale (Entrega)</h4>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="col-span-2">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Nuevo Producto</label>
                                <el-select v-model="exchangeForm.new_product_id" :teleported="false" placeholder="Buscar producto..." class="w-full" filterable>
                                    <el-option 
                                        v-for="product in products" 
                                        :key="product.id" 
                                        :label="`${product.name}`" 
                                        :value="product.id" 
                                    />
                                </el-select>
                                <p v-if="exchangeForm.errors.new_product_id" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.new_product_id }}</p>
                            </div>
                            <div class="col-span-1">
                                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Cantidad</label>
                                <input v-model.number="exchangeForm.new_quantity" type="number" min="1" class="w-full rounded-md border-gray-300 dark:bg-slate-800 text-sm py-1.5" />
                                <p v-if="exchangeForm.errors.new_quantity" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.new_quantity }}</p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Diferencia de Precio (Opcional)</label>
                        <input v-model.number="exchangeForm.price_difference" type="number" step="0.01" class="w-full rounded-md border-gray-300 dark:bg-slate-800 text-sm py-1.5" placeholder="Ingresa la diferencia de precio si aplica..." />
                        <p v-if="exchangeForm.errors.price_difference" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.price_difference }}</p>
                    </div>

                    <!-- Detalles del movimiento -->
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Razón del Cambio</label>
                        <textarea v-model="exchangeForm.reason" rows="3" class="w-full rounded-md border-gray-300 dark:bg-slate-800 text-sm" placeholder="Explica por qué se realiza el cambio..."></textarea>
                        <p v-if="exchangeForm.errors.reason" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.reason }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Evidencia (Fotos)</label>
                        <input type="file" @change="handleFileChange" multiple accept="image/*" class="block w-full text-xs text-gray-500
                            file:mr-2 file:py-1.5 file:px-3
                            file:rounded-md file:border-0
                            file:text-xs file:font-semibold
                            file:bg-blue-50 file:text-blue-700
                            hover:file:bg-blue-100" 
                        />
                        <p v-if="exchangeForm.errors.evidence_images" class="text-red-500 text-[11px] mt-1">{{ exchangeForm.errors.evidence_images }}</p>
                        
                        <!-- Previsualización de imágenes -->
                        <div v-if="evidencePreviews.length" class="mt-3 grid grid-cols-4 gap-2">
                            <div v-for="(preview, index) in evidencePreviews" :key="index" class="relative group">
                                <img :src="preview" @error="handleImageError" class="w-full h-auto object-cover rounded-md border border-gray-200" />
                            </div>
                        </div>
                    </div>

                </form>
            </template>
            <template #footer>
                <div class="flex space-x-2">
                    <CancelButton @click="showExchangeModal = false">Cancelar</CancelButton>
                    <PrimaryButton @click="submitExchange" :disabled="exchangeForm.processing">
                        {{ exchangeForm.processing ? 'Registrando...' : 'Registrar Cambio' }}
                    </PrimaryButton>
                </div>
            </template>
        </DialogModal>
        
        <!-- Modal de Confirmación para Eliminar (Sin cambios) -->
        <ConfirmationModal :show="showConfirmModal" @close="showConfirmModal = false">
            <template #title>
                Eliminar Orden de {{ typeLabel }} {{ folio }}
            </template>
            <template #content>
                ¿Estás seguro de que deseas eliminar permanentemente esta Orden? Todos los datos relacionados se perderán. Esta acción no se puede deshacer.
            </template>
            <template #footer>
                <div class="flex space-x-2">
                    <CancelButton @click="showConfirmModal = false">Cancelar</CancelButton>
                    <SecondaryButton @click="deleteItem" class="!bg-red-600 hover:!bg-red-700">Eliminar</SecondaryButton>
                </div>
            </template>
        </ConfirmationModal>

        <!-- Modal: retirar la autorización para habilitar la edición -->
        <ConfirmationModal :show="showUnauthorizeModal" @close="showUnauthorizeModal = false">
            <template #title>
                Autorizar edición de la Órden {{ folio }}
            </template>
            <template #content>
                <p>Autorizar la edición de esta Órden funciona así:</p>
                <ul class="mt-2 space-y-1 list-disc list-inside">
                    <li>Se retira la autorización y la Órden queda habilitada para editarse.</li>
                    <li>Al guardar la edición, la Órden se autoriza de nuevo automáticamente.</li>
                    <li v-if="sale.status === 'Autorizada'">
                        Mientras se edita, su estatus pasará a <strong>Pendiente</strong> y volverá a <strong>Autorizada</strong> al guardar.
                    </li>
                    <li v-else>
                        La Órden ya avanzó, así que <strong>conservará su estatus actual
                        ({{ sale.status }})</strong>: solo se retira la autorización.
                    </li>
                </ul>
            </template>
            <template #footer>
                <div class="flex space-x-2">
                    <CancelButton @click="showUnauthorizeModal = false">Cancelar</CancelButton>
                    <PrimaryButton
                        @click="unauthorize"
                        :disabled="processingUnauthorize"
                        class="!bg-amber-600 hover:!bg-amber-700">
                        {{ processingUnauthorize ? 'Retirando...' : 'Retirar autorización' }}
                    </PrimaryButton>
                </div>
            </template>
        </ConfirmationModal>

        <!-- Modal: aceptación de la pre-factura con evidencia -->
        <el-dialog v-model="acceptDialog.visible" :title="acceptDialog.title" width="500px" append-to-body>
            <div class="space-y-4">
                <p class="text-xs text-gray-600 dark:text-gray-400">
                    Adjunta de 1 a 2 imágenes como evidencia de que el cliente aceptó la pre-factura. Sin evidencia no se puede marcar como aceptada.
                </p>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Evidencia fotográfica <span class="text-red-500">*</span>
                    </label>
                    <input ref="acceptEvidenceInput" type="file" accept="image/png,image/jpeg,image/webp" multiple class="hidden"
                        @change="onAcceptEvidenceChange" />
                    <el-button size="small" :disabled="acceptEvidence.length >= 2" @click="$refs.acceptEvidenceInput.click()">
                        <i class="fa-solid fa-camera mr-1"></i> Adjuntar imágenes
                    </el-button>
                    <span class="text-xs text-gray-500 dark:text-gray-400 ml-2">{{ acceptEvidence.length }}/2 imágenes</span>
                    <div v-if="acceptEvidence.length" class="mt-2 flex flex-wrap gap-2">
                        <div v-for="(item, index) in acceptEvidence" :key="'accept-ev-' + index" class="relative">
                            <img :src="item.url" :alt="item.file.name" class="max-h-28 rounded border border-gray-200 dark:border-slate-700" />
                            <button type="button" title="Quitar imagen"
                                class="absolute -top-2 -right-2 flex h-5 w-5 items-center justify-center rounded-full bg-red-500 text-white text-xs"
                                @click="removeAcceptEvidence(index)">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <el-button @click="acceptDialog.visible = false">Cancelar</el-button>
                <el-button type="success" :loading="reviewingPreInvoice" @click="submitAccept">
                    Marcar como aceptada
                </el-button>
            </template>
        </el-dialog>

        <!-- Modal: solicitud de cambios a la pre-factura -->
        <el-dialog v-model="reviewDialog.visible" :title="reviewDialog.title" width="500px" append-to-body>
            <div class="space-y-4">
                <p class="text-xs text-gray-600 dark:text-gray-400">
                    <template v-if="reviewDialog.editing">
                        Actualiza la justificación de la solicitud. Si adjuntas una nueva imagen, reemplazará a la
                        evidencia anterior; si no, se conservará la evidencia ya registrada.
                    </template>
                    <template v-else>
                        La solicitud se enviará al área de facturación con la justificación y la evidencia adjunta.
                    </template>
                </p>

                <div v-if="reviewDialog.editing && reviewDialog.existingEvidence.length"
                    class="rounded border border-amber-200 dark:border-amber-700/60 bg-amber-50 dark:bg-amber-900/20 p-2">
                    <p class="text-[11px] font-semibold text-amber-800 dark:text-amber-200 mb-1">
                        Evidencia actual (se conservará si no adjuntas otra)
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <el-image v-for="file in reviewDialog.existingEvidence" :key="file.id"
                            :src="file.url"
                            :preview-src-list="reviewDialog.existingEvidence.map((item) => item.url)"
                            :initial-index="reviewDialog.existingEvidence.findIndex((item) => item.id === file.id)"
                            :preview-teleported="true"
                            fit="cover"
                            class="size-16 rounded border border-amber-200 dark:border-amber-700/60 cursor-pointer"
                        />
                    </div>
                </div>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Justificación / cambios solicitados <span class="text-red-500">*</span>
                    </label>
                    <el-input
                        v-model="reviewReason"
                        type="textarea"
                        :rows="3"
                        maxlength="1000"
                        show-word-limit
                        placeholder="Describe los cambios que solicita el cliente..."
                    />
                </div>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Evidencia fotográfica
                        <span v-if="!reviewDialog.editing" class="text-red-500">*</span>
                        <span v-else class="font-normal text-gray-400">(opcional)</span>
                    </label>
                    <input ref="reviewEvidenceInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden"
                        @change="onReviewEvidenceChange" />
                    <el-button size="small" @click="$refs.reviewEvidenceInput.click()">
                        <i class="fa-solid fa-camera mr-1"></i> Adjuntar imagen
                    </el-button>
                    <span v-if="reviewEvidence" class="text-xs text-gray-500 dark:text-gray-400 ml-2">{{ reviewEvidence.name }}</span>
                    <div v-if="reviewEvidencePreview" class="mt-2">
                        <img :src="reviewEvidencePreview" alt="Evidencia" class="max-h-40 rounded border border-gray-200 dark:border-slate-700" />
                    </div>
                </div>
            </div>

            <template #footer>
                <el-button @click="reviewDialog.visible = false">Cancelar</el-button>
                <el-button type="warning" :loading="reviewingPreInvoice" @click="submitReview">
                    {{ reviewDialog.editing ? 'Guardar cambios' : 'Enviar solicitud' }}
                </el-button>
            </template>
        </el-dialog>

        <!-- Modal: solicitud de cancelación de factura timbrada -->
        <el-dialog v-model="cancellationDialog.visible" :title="cancellationDialog.title" width="580px" append-to-body class="uppercase">
            <div class="space-y-4 uppercase">
                <div class="rounded border-l-4 border-red-400 bg-red-50 dark:bg-red-900/20 p-3 text-[11px] text-red-700 dark:text-red-200">
                    <i class="fa-solid fa-circle-info mr-1"></i>
                    Solicita al cliente el aviso oficial de cancelación en:
                    <a href="https://share.google/yy3ZlxVT09tKFIX0U" target="_blank" rel="noopener noreferrer"
                        class="font-bold underline break-all">https://share.google/yy3ZlxVT09tKFIX0U</a>
                </div>

                <p v-if="cancellationDialog.editing" class="text-[11px] text-gray-600 dark:text-gray-400 normal-case">
                    Corrige los datos de la solicitud. Si adjuntas una nueva imagen, reemplazará a la evidencia
                    anterior; si no, se conservará la evidencia ya registrada.
                </p>

                <div v-if="cancellationDialog.editing && cancellationDialog.existingEvidence.length"
                    class="rounded border border-red-200 dark:border-red-700/60 bg-red-50 dark:bg-red-900/20 p-2">
                    <p class="text-[11px] font-semibold text-red-800 dark:text-red-200 mb-1">
                        Evidencia actual (se conservará si no adjuntas otra)
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <div v-for="file in cancellationDialog.existingEvidence" :key="file.id" class="relative group">
                            <el-image
                                :src="file.url"
                                :preview-src-list="cancellationDialog.existingEvidence.map((item) => item.url)"
                                :initial-index="cancellationDialog.existingEvidence.findIndex((item) => item.id === file.id)"
                                :preview-teleported="true"
                                fit="cover"
                                class="size-16 rounded border border-red-200 dark:border-red-700/60 cursor-pointer"
                            />
                            <button type="button" title="Eliminar evidencia"
                                class="absolute -top-1.5 -right-1.5 size-5 rounded-full bg-red-600 text-white flex items-center justify-center shadow hover:bg-red-700 transition-colors"
                                @click="removeCancellationEvidence(file)">
                                <i class="fa-solid fa-xmark text-[10px]"></i>
                            </button>
                        </div>
                    </div>
                    <p class="mt-1 text-[10px] text-red-700/80 dark:text-red-300/80 normal-case">
                        Puedes eliminar la evidencia con la X. Si quitas todas, adjunta una nueva imagen.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                            CTE <span class="text-red-500">*</span>
                        </label>
                        <el-input v-model="cancellationForm.cte" maxlength="255" placeholder="Captura el CTE..." />
                    </div>
                    <div>
                        <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                            Folio de la factura por cancelar
                        </label>
                        <el-input :model-value="cancellationDocumentFolio" disabled />
                    </div>
                </div>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Se cancelará por <span class="text-red-500">*</span>
                    </label>
                    <el-select v-model="cancellationForm.reason_code" placeholder="Selecciona el motivo" class="!w-full">
                        <el-option label="FP: Cambio de forma de pago PUE o PPD" value="FP" />
                        <el-option label="CU: Cambio de uso de CFDI" value="CU" />
                        <el-option label="RS: Cambio de razón social" value="RS" />
                        <el-option label="EC: Error en clave, descripción o monto" value="EC" />
                    </el-select>
                </div>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Anotaciones adicionales
                    </label>
                    <el-input v-model="cancellationForm.notes" type="textarea" :rows="3" maxlength="2000" show-word-limit
                        placeholder="Agrega notas adicionales..." />
                </div>

                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">
                        Evidencia fotográfica
                        <span v-if="!cancellationDialog.editing" class="text-red-500">*</span>
                        <span v-else class="font-normal text-gray-400">(opcional)</span>
                    </label>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mb-2">
                        Adjunta una captura de WhatsApp o correo donde el cliente solicite la cancelación.
                    </p>
                    <input ref="cancellationEvidenceInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden"
                        @change="onCancellationEvidenceChange" />
                    <el-button size="small" @click="$refs.cancellationEvidenceInput.click()">
                        <i class="fa-solid fa-camera mr-1"></i> Adjuntar imagen
                    </el-button>
                    <span v-if="cancellationEvidence" class="text-xs text-gray-500 dark:text-gray-400 ml-2">{{ cancellationEvidence.name }}</span>
                    <div v-if="cancellationEvidencePreview" class="mt-2">
                        <img :src="cancellationEvidencePreview" alt="Evidencia" class="max-h-40 rounded border border-gray-200 dark:border-slate-700" />
                    </div>
                </div>
            </div>

            <template #footer>
                <el-button @click="cancellationDialog.visible = false">Cancelar</el-button>
                <el-button type="danger" :loading="submittingCancellation" @click="submitCancellationRequest">
                    {{ cancellationDialog.editing ? 'Guardar cambios' : 'Enviar solicitud' }}
                </el-button>
            </template>
        </el-dialog>

        <!-- Modal: productos nuevos de la cotización que deben vincularse al cliente -->
        <el-dialog v-model="showQuoteUpdateModal" title="Productos nuevos en la cotización" width="640px" append-to-body>
            <div class="space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    La nueva versión de la cotización incluye productos que aún no están vinculados al cliente.
                    Para actualizar la orden es necesario vincularlos a su catálogo.
                </p>

                <div class="max-h-72 divide-y divide-gray-100 overflow-y-auto rounded-lg border border-gray-200 dark:divide-slate-700 dark:border-slate-700">
                    <div
                        v-for="item in quoteUpdate?.new_products || []"
                        :key="item.quote_product_id"
                        class="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-gray-800 dark:text-white">{{ item.name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                <span v-if="item.code">{{ item.code }} · </span>
                                {{ item.quantity }} pza(s) · ${{ Number(item.unit_price).toFixed(2) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <el-tag v-if="item.is_custom" type="warning" size="small" effect="dark">Nuevo en catálogo</el-tag>
                            <el-select
                                v-if="item.is_custom"
                                v-model="customBrands[item.quote_product_id]"
                                filterable
                                placeholder="Marca *"
                                size="small"
                                class="!w-44"
                            >
                                <el-option v-for="brand in quoteUpdate?.brands || []" :key="brand.id" :label="brand.name" :value="brand.id" />
                            </el-select>
                        </div>
                    </div>
                </div>
            </div>

            <template #footer>
                <el-button @click="cancelQuoteUpdate">Cancelar</el-button>
                <el-button
                    type="warning"
                    :disabled="!canConfirmQuoteUpdate"
                    :loading="syncingQuote"
                    @click="syncQuoteOrder(true)"
                >
                    Vincular productos y actualizar
                </el-button>
            </template>
        </el-dialog>

        <!-- Modal: la orden autorizada no se puede editar -->
        <AuthorizedOrderLockedModal
            :show="showEditBlockedModal"
            :order-type="sale.type"
            @close="showEditBlockedModal = false"
        />
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import BranchNotes from "@/Components/MyComponents/BranchNotes.vue";
import FileView from "@/Components/MyComponents/FileView.vue";
import FileDropzone from "@/Components/MyComponents/FileDropzone.vue";
import ConfirmationModal from "@/Components/ConfirmationModal.vue";
import CancelButton from "@/Components/MyComponents/CancelButton.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import ProductSaleCard from "@/Components/MyComponents/ProductSaleCard.vue";
import Stepper from "@/Components/MyComponents/Stepper.vue";
import Dropdown from "@/Components/Dropdown.vue";
import DropdownLink from "@/Components/DropdownLink.vue";
import DialogModal from "@/Components/DialogModal.vue";
import BranchInfoTooltip from "@/Components/MyComponents/BranchInfoTooltip.vue"; // <-- NUEVO COMPONENTE
import ShippingTrackingCard from "@/Components/MyComponents/ShippingTrackingCard.vue"; // <-- Tarjeta de envío reutilizable
import AuthorizedOrderLockedModal from "@/Components/MyComponents/AuthorizedOrderLockedModal.vue";
import { buildSaleProcessChecklist } from "@/Composables/saleProcessChecklist.js";
import {
    documentVersions,
    latestDocumentVersion,
    selectedDocumentVersion,
    isLatestDocumentVersion,
    filesForVersion,
    evidenceForVersion,
    hasPreInvoiceFiles,
    versionOptionLabel,
    isChangeRequestPending,
} from "@/Composables/preInvoiceVersions.js";
import { useForm, router } from "@inertiajs/vue3";
import { ElMessage, ElMessageBox } from 'element-plus';
import { Link } from "@inertiajs/vue3";
import { format } from 'date-fns';
import { es } from 'date-fns/locale';
import axios from 'axios';

export default {
    name: 'SaleShow',
    components: {
        Link,
        Stepper,
        FileView,
        FileDropzone,
        Dropdown,
        AppLayout,
        BranchNotes,
        DialogModal,
        DropdownLink,
        CancelButton,
        PrimaryButton,
        SecondaryButton,
        ProductSaleCard,
        ConfirmationModal,
        BranchInfoTooltip, // <-- REGISTRADO
        ShippingTrackingCard,
        AuthorizedOrderLockedModal,
    },
    props: {
        sale: Object,
        storages: Array,
        products: Array,
        suggestedShippingRates: {
            type: Array,
            default: () => [],
        },
        linkedSampleTracking: {
            type: Object,
            default: null,
        },
        quoteUpdate: {
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            selectedSale: this.sale.id,
            salesList: [],
            loadingSales: false,
            // Checklist del proceso: desplegado a todo el ancho de la pantalla.
            stepperExpanded: false,
            showConfirmModal: false,
            showEditBlockedModal: false,
            showUnauthorizeModal: false,
            processingUnauthorize: false,
            // Sincronización con la última versión de la cotización
            showQuoteUpdateModal: false,
            syncingQuote: false,
            customBrands: {},
            saleSteps: ['Autorizada', 'En Proceso', 'En Producción', 'Preparando Envío', 'Enviada'],
            stockSteps: ['Autorizada', 'En Proceso', 'En Producción', 'Stock Terminado'],
            // Estatus posibles del seguimiento de muestra (para las OV de muestra/regalo)
            sampleStatusSteps: ['Autorizado', 'Enviado', 'Devuelto', 'Aprobado', 'Completado'],

            activeTab: 'products',
            // Historial de acciones de la orden (se carga al abrir la pestaña)
            timelineEvents: [],
            timelineLoading: false,
            timelineLoaded: false,
            timelineSort: 'desc',
            uploadingInvoiceFile: null,
            uploadingTestigo: null,
            // Versión de pre-factura seleccionada por documento (por defecto la más reciente).
            selectedVersionsByDocument: {},
            // Documentos con el campo de "Subir pre-factura actualizada" desplegado.
            preInvoiceUpdateForms: {},
            pendingUpload: {
                documentId: null,
                kind: 'pdf',
                invoiceKind: 'invoice',
            },
            acceptDialog: {
                visible: false,
                title: '',
            },
            acceptDocumentId: null,
            acceptDocumentFolio: '',
            acceptEvidence: [],
            reviewDialog: {
                visible: false,
                title: '',
                editing: false,
                existingEvidence: [],
            },
            reviewDocumentId: null,
            reviewDocumentFolio: '',
            reviewReason: '',
            reviewEvidence: null,
            reviewEvidencePreview: null,
            reviewingPreInvoice: false,
            confirmingInvoiceId: null,
            // Solicitud de cancelación de factura timbrada
            cancelledToggle: {},
            // Cancelaciones ya realizadas que el usuario desplegó.
            expandedCancellations: {},
            cancellationDialog: {
                visible: false,
                title: '',
                editing: false,
                existingEvidence: [],
                removedEvidenceIds: [],
            },
            cancellationRequestId: null,
            cancellationDocumentId: null,
            cancellationDocumentFolio: '',
            cancellationForm: {
                cte: '',
                reason_code: '',
                notes: '',
            },
            cancellationEvidence: null,
            cancellationEvidencePreview: null,
            submittingCancellation: false,
            uploadingEvidence: null,
            showExchangeModal: false,
            evidencePreviews: [], 
            exchangeForm: useForm({
                sale_id: this.sale.id,
                returned_product_id: null,
                returned_quantity: 1,
                new_product_id: null,
                new_quantity: 1,
                reason: '',
                price_difference: null,
                evidence_images: [],
            }),
            
        };
    },
    computed: {
        // Folio de la orden (OM- para muestra/regalo, OV- para venta, OS- para stock)
        folio() {
            const prefix = this.sale.type === 'stock' ? 'OS-' : (this.sale.type === 'muestra' ? 'OM-' : 'OV-');
            return prefix + this.sale.id.toString().padStart(4, '0');
        },
        // Estatus a mostrar. En las órdenes de muestra/regalo se usa el estatus ACTUAL del
        // seguimiento de muestra (el guardado en la orden puede quedar desfasado, p. ej. "Enviada").
        sampleDisplayStatus() {
            if (this.sale.type === 'muestra' && this.linkedSampleTracking?.status) {
                return this.linkedSampleTracking.status;
            }

            return this.sale.status;
        },
        // Pasos del stepper. En las órdenes de muestra/regalo el estatus puede provenir del
        // seguimiento de muestra, por lo que se muestran los pasos de ese proceso.
        progressSteps() {
            if (this.sale.type === 'muestra' && this.sampleStatusSteps.includes(this.sampleDisplayStatus)) {
                // El paso "Devuelto" solo aplica si la muestra será (o fue) devuelta
                if (this.linkedSampleTracking?.will_be_returned || this.sampleDisplayStatus === 'Devuelto') {
                    return this.sampleStatusSteps;
                }

                return this.sampleStatusSteps.filter(step => step !== 'Devuelto');
            }

            return this.sale.type === 'stock' ? this.stockSteps : this.saleSteps;
        },
        /*
         * Checklist del proceso para el stepper. Agrupa todas las etapas de la orden
         * (autorización, producción, testigos, facturación, envío y cierre) y marca
         * cada paso según la información ya registrada, para ver qué falta para el 100%.
         */
        saleChecklist() {
            return buildSaleProcessChecklist(this.sale, {
                linkedSampleTracking: this.linkedSampleTracking,
                sampleStatus: this.sampleDisplayStatus,
                sampleStatusSteps: this.sampleStatusSteps,
            });
        },
        // Etiqueta del tipo de orden
        typeLabel() {
            if (this.sale.type === 'stock') return 'Stock';
            if (this.sale.type === 'muestra') return 'Muestra/Regalo';
            return 'Venta';
        },
        // Requiere el permiso "Editar información de envío" para editar paquetería/guía
        canEditTracking() {
            return this.$page.props.auth.user?.permissions?.includes('Editar información de envío') ?? false;
        },
        oceMediaFiles() {
            return (this.sale.media || []).filter(m => m.collection_name === 'oce_media');
        },
        oceRequestEvidenceFiles() {
            return (this.sale.media || []).filter(m => m.collection_name === 'oce_request_evidence');
        },
        invoiceDocuments() {
            return this.sale?.invoice_documents || [];
        },
        preInvoiceDocuments() {
            return this.invoiceDocuments.filter(d => d.type === 'pre_invoice');
        },
        stampedInvoiceDocuments() {
            return this.invoiceDocuments.filter(d => d.type === 'invoice');
        },
        cancellationRequests() {
            return this.sale?.cancellation_requests || [];
        },
        // Empareja cada pre-factura con su factura timbrada vigente. La factura
        // cancelada se guarda aparte para poder alternar entre ambas tarjetas.
        fiscalPairs() {
            const preInvoices = [...this.preInvoiceDocuments].sort((a, b) => a.id - b.id);
            const invoices = [...this.stampedInvoiceDocuments].sort((a, b) => a.id - b.id);
            const cancelled = invoices.filter((doc) => doc.status === 'Cancelada');
            const active = invoices.filter((doc) => doc.status !== 'Cancelada');

            // Factura sustituta asociada a cada factura cancelada.
            const replacementByCancelledId = new Map();
            this.cancellationRequests.forEach((request) => {
                if (!request.sale_invoice_document_id) return;

                const replacement = invoices.find((doc) => doc.folio === request.replacement_folio);
                if (replacement) {
                    replacementByCancelledId.set(Number(request.sale_invoice_document_id), replacement);
                }
            });

            const usedActive = new Set();
            const usedCancelled = new Set();

            const pairs = preInvoices.map((preInvoice) => {
                let invoice = active.find((doc) => doc.pre_invoice_document_id === preInvoice.id);

                // Compatibilidad: las facturas sin vínculo se emparejan por orden.
                if (!invoice) {
                    invoice = active.find((doc) => !doc.pre_invoice_document_id && !doc.is_independent && !usedActive.has(doc.id));
                }

                if (invoice) usedActive.add(invoice.id);

                let cancelledInvoice = cancelled.find((doc) => doc.pre_invoice_document_id === preInvoice.id);

                if (!cancelledInvoice && invoice) {
                    for (const [cancelledId, replacement] of replacementByCancelledId.entries()) {
                        if (replacement.id === invoice.id) {
                            cancelledInvoice = cancelled.find((doc) => doc.id === cancelledId);
                            break;
                        }
                    }
                }

                if (cancelledInvoice) usedCancelled.add(cancelledInvoice.id);

                return { preInvoice, invoice: invoice ?? null, cancelled: cancelledInvoice ?? null };
            });

            active
                .filter((doc) => !usedActive.has(doc.id))
                .forEach((invoice) => {
                    let cancelledInvoice = null;

                    for (const [cancelledId, replacement] of replacementByCancelledId.entries()) {
                        if (replacement.id === invoice.id) {
                            cancelledInvoice = cancelled.find((doc) => doc.id === cancelledId) || null;
                            break;
                        }
                    }

                    if (cancelledInvoice) usedCancelled.add(cancelledInvoice.id);

                    pairs.push({ preInvoice: null, invoice, cancelled: cancelledInvoice });
                });

            cancelled
                .filter((doc) => !usedCancelled.has(doc.id))
                .forEach((cancelledInvoice) => pairs.push({ preInvoice: null, invoice: null, cancelled: cancelledInvoice }));

            return pairs;
        },
        unassignedMedia() {
            return (this.sale.media || []).filter(file => !file.custom_properties?.folio);
        },
        unassignedPreInvoicePdfs() {
            return this.unassignedMedia.filter(m => m.collection_name === 'pre_invoice_pdf');
        },
        unassignedInvoicePdfs() {
            return this.unassignedMedia.filter(m => m.collection_name === 'invoice_pdf');
        },
        unassignedInvoiceXmls() {
            return this.unassignedMedia.filter(m => m.collection_name === 'invoice_xml');
        },
        invoiceFileCount() {
            return (this.sale.media || []).filter((m) => [
                'invoice_pdf', 'invoice_xml', 'pre_invoice_pdf',
            ].includes(m.collection_name)).length;
        },
        // Las solicitudes las registra el vendedor dueño de la orden.
        canReviewPreInvoice() {
            const user = this.$page.props.auth.user;
            const permissions = user?.permissions ?? [];

            return Number(this.sale.user_id) === Number(user?.id)
                || permissions.includes('Editar ordenes de venta')
                || permissions.includes('Ver todas las ventas');
        },
        // Las evidencias de envío: una imagen para la salida de mercancía y otra para el recibido.
        evidenceBoxes() {
            return [
                {
                    type: 'shipment',
                    title: 'Salida de mercancía',
                    hint: 'Cuando la paquetería se la lleva',
                    icon: 'fa-solid fa-truck-fast',
                },
                {
                    type: 'received',
                    title: 'Recibido por el cliente',
                    hint: 'Documento de la paquetería',
                    icon: 'fa-solid fa-box-open',
                },
            ];
        },
        // Testigos de producción que se suben desde los detalles de producción.
        testigoBoxes() {
            return [
                {
                    type: 'product',
                    collection: 'production_testigo_product',
                    title: 'Imagen del producto',
                    hint: 'Producto terminado',
                    icon: 'fa-solid fa-gem',
                },
                {
                    type: 'packaging',
                    collection: 'production_testigo_packaging',
                    title: 'Producto empacado',
                    hint: 'Caja abierta',
                    icon: 'fa-solid fa-box-open',
                },
                {
                    type: 'folio',
                    collection: 'production_testigo_folio',
                    title: 'Folio de producción',
                    hint: 'Etiqueta o folio visible',
                    icon: 'fa-solid fa-barcode',
                },
            ];
        },
        testigosLoaded() {
            return this.testigoBoxes.filter((box) => this.testigoMedia(box.collection).length > 0).length;
        },
        canManageTestigos() {
            const user = this.$page.props.auth.user;
            const permissions = user?.permissions ?? [];

            return Number(this.sale.user_id) === Number(user?.id)
                || permissions.includes('Editar ordenes de venta')
                || permissions.includes('Ver todas las ventas')
                || ['Jefe de producción', 'Super Administrador', 'Samuel', 'Asistente de director'].includes(user?.role);
        },
        sortedTimelineEvents() {
            const direction = this.timelineSort === 'asc' ? 1 : -1;

            return [...this.timelineEvents].sort((a, b) => {
                const aTime = new Date(a.created_at).getTime();
                const bTime = new Date(b.created_at).getTime();

                return (aTime - bTime) * direction;
            });
        },
        // Evidencias cargadas vs esperadas: salida, recibido y los 3 testigos (x/5).
        evidenceLoaded() {
            const shipmentBoxesLoaded = this.evidenceBoxes.filter((box) =>
                (this.sale.shipments || []).some((shipment) => this.shipmentEvidence(shipment, box.type).length > 0)
            ).length;

            return shipmentBoxesLoaded + this.testigosLoaded;
        },
        evidenceExpected() {
            return this.evidenceBoxes.length + this.testigoBoxes.length;
        },
        // Solo el personal con el permiso "Crear facturas" puede subir estos archivos
        canUploadInvoiceFiles() {
            return this.$page.props.auth.user?.permissions?.includes('Crear facturas') ?? false;
        },
        // Aplicar la cotización: quien puede editar órdenes o el dueño de la orden.
        canSyncQuote() {
            const user = this.$page.props.auth.user;
            const permissions = user?.permissions ?? [];

            return permissions.includes('Editar ordenes de venta')
                || permissions.includes('Crear ordenes de venta')
                || Number(this.sale.user_id) === Number(user?.id);
        },
        // Los productos capturados a mano en la cotización necesitan marca para registrarse.
        canConfirmQuoteUpdate() {
            const pendingCustom = (this.quoteUpdate?.new_products || []).filter((item) => item.is_custom);

            return pendingCustom.every((item) => !!this.customBrands[item.quote_product_id]);
        },
        allowMultipleInvoiceFiles() {
            return this.$page.props.settings?.allow_multiple_invoice_files ?? true;
        },
        fiscalBusinessName() {
            const branch = this.sale.branch;
            if (!branch) return 'N/A';
            return branch.business_name || branch.parent?.business_name || branch.parent?.name || branch.name || 'N/A';
        },
        fiscalRfc() {
            const branch = this.sale.branch;
            if (!branch) return 'Sin RFC';
            return branch.rfc || branch.parent?.rfc || 'Sin RFC';
        },
        // Permiso para adjuntar OCE: edición/creación de órdenes o el propio vendedor dueño de la orden.
        canUploadOce() {
            const user = this.$page.props.auth.user;
            const permissions = user?.permissions ?? [];

            return permissions.includes('Editar ordenes de venta')
                || permissions.includes('Crear ordenes de venta')
                || (Number(this.sale.user_id) === Number(user?.id));
        },
        formattedDate() {
            if (!this.sale.created_at) return 'N/A';
            const date = new Date(this.sale.created_at);
            return format(date, "d 'de' MMMM, yyyy 'a las' HH:mm", { locale: es });
        }
    },
    methods: {
        // Pestañas válidas del panel derecho de la orden.
        isKnownTab(tab) {
            return ['products', 'exchanges', 'fiscal', 'evidence', 'history'].includes(tab);
        },
        restoreActiveTab() {
            const tab = new URLSearchParams(window.location.search).get('tab');

            if (this.isKnownTab(tab)) {
                this.activeTab = tab;

                if (tab === 'history') {
                    this.loadTimeline(true);
                }
            }
        },
        // Mantiene la pestaña activa en la URL para que se conserve al refrescar.
        setActiveTab(tab) {
            if (!this.isKnownTab(tab)) return;

            this.activeTab = tab;

            if (tab === 'history') {
                this.loadTimeline(true);
            }

            const url = new URL(window.location.href);
            if (tab === 'products') {
                url.searchParams.delete('tab');
            } else {
                url.searchParams.set('tab', tab);
            }
            window.history.replaceState(window.history.state, '', url.toString());
        },
        async loadTimeline(force = false) {
            if (this.timelineLoading || (this.timelineLoaded && !force)) return;

            this.timelineLoading = true;

            try {
                const { data } = await axios.get(route('sales.timeline', this.sale.id));
                this.timelineEvents = data.events || [];
                this.timelineLoaded = true;
            } catch (error) {
                ElMessage.error('No se pudo cargar el historial de la orden.');
            } finally {
                this.timelineLoading = false;
            }
        },
        timelineIcon(type) {
            const icons = {
                sale: 'fa-solid fa-file-circle-plus',
                production: 'fa-solid fa-industry',
                billing: 'fa-solid fa-file-invoice-dollar',
                files: 'fa-solid fa-paperclip',
                shipment: 'fa-solid fa-truck-fast',
                evidence: 'fa-solid fa-camera',
                review: 'fa-solid fa-clipboard-check',
                change: 'fa-solid fa-rotate',
                warning: 'fa-solid fa-triangle-exclamation',
            };

            return icons[type] ?? 'fa-solid fa-circle-info';
        },
        timelineColor(type) {
            const colors = {
                sale: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-900/50 dark:text-indigo-300',
                production: 'bg-amber-100 text-amber-600 dark:bg-amber-900/50 dark:text-amber-300',
                billing: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-900/50 dark:text-emerald-300',
                files: 'bg-blue-100 text-blue-600 dark:bg-blue-900/50 dark:text-blue-300',
                shipment: 'bg-purple-100 text-purple-600 dark:bg-purple-900/50 dark:text-purple-300',
                evidence: 'bg-rose-100 text-rose-600 dark:bg-rose-900/50 dark:text-rose-300',
                review: 'bg-cyan-100 text-cyan-600 dark:bg-cyan-900/50 dark:text-cyan-300',
                change: 'bg-orange-100 text-orange-600 dark:bg-orange-900/50 dark:text-orange-300',
                warning: 'bg-red-100 text-red-600 dark:bg-red-900/50 dark:text-red-300',
            };

            return colors[type] ?? 'bg-gray-100 text-gray-500 dark:bg-slate-700 dark:text-gray-300';
        },
        // Color de la etiqueta de estatus (incluye los estatus del seguimiento de muestra)
        statusTagType(status) {
            const statusMap = {
                'Pendiente': 'warning',
                'Autorizado': 'primary',
                'Aprobado': 'primary',
                'Enviado': 'info',
                'Devuelto': 'info',
                'Completado': 'success',
                'Rechazado': 'danger',
                'Modificación': 'warning',
                'Autorizada': 'primary',
                'En Proceso': 'warning',
                'En Producción': 'primary',
                'Preparando Envío': 'success',
                'Enviada': 'success',
                'Stock Terminado': 'success',
            };

            return statusMap[status] ?? '';
        },
        goToEdit() {
            // Una orden autorizada ya no puede editarse: se muestra retroalimentación al usuario.
            if (this.sale.authorized_at) {
                this.showEditBlockedModal = true;
                return;
            }
            this.$inertia.visit(route('sales.edit', this.sale.id));
        },
        // --- Sincronización con la última versión de la cotización ---
        startQuoteSync() {
            if (!this.quoteUpdate || this.syncingQuote) return;

            // Igual que la edición: una orden autorizada está bloqueada y primero
            // hay que retirar la autorización (candado) para poder actualizarla.
            if (this.sale.authorized_at) {
                this.showEditBlockedModal = true;
                return;
            }

            if ((this.quoteUpdate.new_products || []).length) {
                this.customBrands = {};
                this.quoteUpdate.new_products
                    .filter((item) => item.is_custom)
                    .forEach((item) => { this.customBrands[item.quote_product_id] = null; });
                this.showQuoteUpdateModal = true;
                return;
            }

            this.syncQuoteOrder(false);
        },
        cancelQuoteUpdate() {
            this.showQuoteUpdateModal = false;
        },
        syncQuoteOrder(linkNewProducts) {
            this.syncingQuote = true;

            router.post(route('sales.sync-quote', this.sale.id), {
                link_new_products: linkNewProducts,
                custom_brands: linkNewProducts ? this.customBrands : {},
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    this.showQuoteUpdateModal = false;
                    ElMessage.success('La orden se actualizó con la última versión de la cotización.');
                },
                onError: (errors) => {
                    ElMessage.error(errors?.link_new_products || errors?.quote || errors?.generic_error || 'No se pudo actualizar la orden.');
                },
                onFinish: () => {
                    this.syncingQuote = false;
                },
            });
        },
        handleImageError(event) {
            const img = event.target;
            const currentSrc = img.src;
            const prodDomain = 'https://www.intranetemblems3d.dtw.com.mx';
            
            if (img.dataset.fallbackAttempted || currentSrc.includes(prodDomain)) return;
            img.dataset.fallbackAttempted = "true";

            try {
                const urlObj = new URL(currentSrc);
                img.src = prodDomain + urlObj.pathname;
            } catch (e) {
                img.src = currentSrc.replace(/^https?:\/\/[^\/]+/, prodDomain);
            }
        },
        formatPhone(number) {
            if (!number) return '';
            const digits = number.toString().replace(/\D/g, '');
            return digits.match(/.{1,2}/g)?.join('-') || '';
        },
        // Formatea medidas/pesos sin ceros innecesarios (12.50 -> 12.5, 40.00 -> 40)
        formatMeasure(value) {
            const num = Number(value);
            if (value === null || value === undefined || isNaN(num)) return value ?? '-';
            if (Number.isInteger(num)) return String(num);
            return num.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
        },
        // Indica si esa tarifa de la familia forma parte de la sugerencia calculada
        isSuggestedBox(suggestion, quantity) {
            return (suggestion.boxes || []).some(box => box.quantity === quantity);
        },
        getContactDetails(contact, type) {
            if (!contact?.details) return [];
            return contact.details.filter(d => d.type === type);
        },
        printProductionOrder() {
            window.open(route('productions.print', this.sale.id), '_blank');
        },
        printProductChangeFormat(exangeId) {
            window.open(route('product-exchanges.print', exangeId), '_blank');
        },
        printOrder() {
            window.open(route('sales.print', this.sale.id), '_blank');
        },
        getPrimaryDetail(contact, type) {
            if (!contact.details) return 'No disponible';
            const detail = contact.details.find(d => d.type === type && d.is_primary);
            return detail ? detail.value : 'No disponible';
        },
        navigateToSale(saleId) {
            this.$inertia.visit(route('sales.show', saleId));
        },
        formatDateTime(dateString) {
            const date = new Date(dateString);
            return date.toLocaleString('es-MX', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true }).replace('.', '');
        },
        // Formatea una fecha (YYYY-MM-DD o ISO) tomando la parte de fecha tal cual,
        // para evitar el desfase de zona horaria de new Date('YYYY-MM-DD') (UTC).
        formatDateOnly(dateString) {
            if (!dateString) return '-';
            const [datePart] = String(dateString).split('T');
            const [y, m, d] = datePart.split('-').map(Number);
            if (!y || !m || !d) return dateString;
            return new Date(y, m - 1, d).toLocaleDateString('es-MX', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            });
        },
        deleteFile(fileId) {
            this.sale.media = this.sale.media.filter(m => m.id !== fileId);
        },
        triggerOceInput() {
            this.$refs.oceInput?.click();
        },
        pickUpload(document, kind) {
            if (!this.canUploadInvoiceFiles) return;
            if (document.type === 'pre_invoice' && kind !== 'pdf') return;

            this.pendingUpload = {
                documentId: document.id,
                kind,
                invoiceKind: document.type,
            };

            const input = kind === 'pdf' ? this.$refs.pdfUploadInput : this.$refs.xmlUploadInput;
            input?.click();
        },
        onUploadSelection(event) {
            const { documentId, kind, invoiceKind } = this.pendingUpload;

            this.uploadInvoiceFile(kind, event, invoiceKind, documentId);
        },
        /**
         * Sube una o varias facturas o pre-facturas (PDF o XML) desde la pestaña de
         * Información Fiscal, vinculadas al folio seleccionado.
         */
        uploadInvoiceFile(kind, event, invoiceKind = 'invoice', documentId = null) {
            const files = Array.from(event.target.files || []);
            if (!files.length) return;

            const prefix = invoiceKind === 'pre_invoice' ? 'pre_invoice_' : 'invoice_';
            const field = prefix + (kind === 'pdf' ? 'pdf' : 'xml');
            this.uploadingInvoiceFile = `${invoiceKind}-${documentId}-${kind}`;

            router.post(route('sales.invoice-media', this.sale.id), {
                [field]: files,
                invoice_kind: invoiceKind,
                document_id: documentId,
            }, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    if (invoiceKind === 'pre_invoice') {
                        // La nueva versión queda seleccionada por defecto.
                        this.resetDocumentVersionState(documentId);
                    }

                    ElMessage.success(
                        invoiceKind === 'pre_invoice'
                            ? 'Archivo(s) de pre-factura adjuntados correctamente.'
                            : 'Archivo(s) de factura adjuntados correctamente.'
                    );
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo subir el archivo.'),
                onFinish: () => {
                    this.uploadingInvoiceFile = null;
                    event.target.value = '';
                },
            });
        },
        uploadPreInvoiceUpdated(document, files) {
            if (!this.canUploadInvoiceFiles) return;

            const list = Array.isArray(files) ? files : Array.from(files || []);
            if (!list.length) return;

            this.uploadingInvoiceFile = `${document.type}-${document.id}-pdf`;

            router.post(route('sales.invoice-media', this.sale.id), {
                pre_invoice_pdf: list,
                invoice_kind: 'pre_invoice',
                document_id: document.id,
            }, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    this.resetDocumentVersionState(document.id);
                    ElMessage.success('Pre-factura actualizada adjuntada correctamente.');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo subir el archivo.'),
                onFinish: () => {
                    this.uploadingInvoiceFile = null;
                },
            });
        },
        filesForDocument(document, kind) {
            const collection = `${document.type}_${kind}`;

            return (this.sale.media || []).filter((file) =>
                file.collection_name === collection
                && (file.custom_properties?.folio || null) === document.folio
            );
        },
        // --- HISTORIAL DE VERSIONES DE LA PRE-FACTURA ---
        versionOptionsFor(document) {
            return documentVersions(document);
        },
        displayedVersionFor(document) {
            return selectedDocumentVersion(document, this.selectedVersionsByDocument[document?.id]);
        },
        versionOptionLabelFor(document, version) {
            const label = versionOptionLabel(version, latestDocumentVersion(document));

            return version.uploaded_at
                ? `${label} · ${this.formatDateTime(version.uploaded_at)}`
                : label;
        },
        selectVersionFor(document, versionId) {
            if (!document) return;

            this.selectedVersionsByDocument = {
                ...this.selectedVersionsByDocument,
                [document.id]: versionId,
            };
        },
        isDisplayedLatestVersion(document) {
            return isLatestDocumentVersion(document, this.displayedVersionFor(document));
        },
        filesForDocumentVersion(document, version, kind = 'pdf') {
            return filesForVersion(this.sale.media || [], document, version, kind);
        },
        evidenceForDocumentVersion(document, version) {
            return evidenceForVersion(this.sale.media || [], document, version);
        },
        documentHasPreInvoiceFiles(document) {
            return hasPreInvoiceFiles(this.sale.media || [], document);
        },
        hasPendingChangeRequest(document) {
            return isChangeRequestPending(document);
        },
        showUpdateFormFor(document) {
            return !!this.preInvoiceUpdateForms[document?.id];
        },
        togglePreInvoiceUpdateForm(document) {
            if (!document) return;

            this.preInvoiceUpdateForms = {
                ...this.preInvoiceUpdateForms,
                [document.id]: !this.preInvoiceUpdateForms[document.id],
            };
        },
        resetDocumentVersionState(documentId) {
            const selected = { ...this.selectedVersionsByDocument };
            delete selected[documentId];
            this.selectedVersionsByDocument = selected;
            this.preInvoiceUpdateForms = {
                ...this.preInvoiceUpdateForms,
                [documentId]: false,
            };
        },
        documentStatusLabel(status) {
            const labels = {
                'Aceptada': 'Aceptada',
                'Rechazada': 'Rechazada',
                'Cambios solicitados': 'Cambios solicitados',
                'Timbrado solicitado': 'Timbrado solicitado',
            };

            return labels[status] || 'Sin revisar';
        },
        documentStatusType(status) {
            const types = {
                'Aceptada': 'primary',
                'Rechazada': 'danger',
                'Cambios solicitados': 'warning',
                'Timbrado solicitado': 'success',
            };

            return types[status] || 'info';
        },
        preInvoiceHasFiles(document) {
            return this.hasDocumentFiles(document);
        },
        hasDocumentFiles(document) {
            if (document.type === 'pre_invoice') {
                return this.filesForDocument(document, 'pdf').length > 0;
            }

            return this.filesForDocument(document, 'pdf').length > 0
                || this.filesForDocument(document, 'xml').length > 0;
        },
        // Las acciones de revisión son por pre-factura: cada una mantiene su
        // propio proceso, aunque otra pre-factura de la orden ya esté timbrada.
        preInvoiceActionsVisible(document) {
            if (!this.canReviewPreInvoice) return false;
            if (this.preInvoiceHasStampedInvoiceFile(document)) return false;
            if (!this.preInvoiceHasFiles(document)) return false;

            return document.status !== 'Cambios solicitados';
        },
        canEditChangeRequest(document) {
            return this.canReviewPreInvoice
                && document.status === 'Cambios solicitados'
                && this.preInvoiceHasFiles(document)
                && !this.preInvoiceHasStampedInvoiceFile(document);
        },
        // Indica si esta pre-factura ya tiene su factura timbrada con archivos.
        preInvoiceHasStampedInvoiceFile(document) {
            return this.stampedInvoiceDocuments.some((invoice) =>
                Number(invoice.pre_invoice_document_id) === Number(document.id)
                && invoice.status !== 'Cancelada'
                && (this.filesForDocument(invoice, 'pdf').length > 0
                    || this.filesForDocument(invoice, 'xml').length > 0)
            );
        },
        preInvoiceCardClass(document) {
            if (document.status === 'Cambios solicitados') {
                return 'border-amber-400 dark:border-amber-500/70 bg-amber-50 dark:bg-amber-900/20';
            }

            // Pre-factura aceptada: azul.
            if (document.status === 'Aceptada') {
                return 'border-blue-400 dark:border-blue-500/70 bg-blue-50 dark:bg-blue-900/20';
            }

            // Timbrado solicitado: verde.
            if (document.status === 'Timbrado solicitado') {
                return 'border-emerald-400 dark:border-emerald-500/70 bg-emerald-50 dark:bg-emerald-900/20';
            }

            return 'border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-slate-700/40';
        },
        evidenceForDocument(document) {
            return (this.sale.media || []).filter((file) =>
                file.collection_name === 'pre_invoice_review_evidence'
                && (file.custom_properties?.folio || null) === document.folio
            );
        },
        cancellationForDocument(document) {
            return this.cancellationRequests.find((request) =>
                Number(request.sale_invoice_document_id) === Number(document.id)
            ) || null;
        },
        cancellationReasonLabel(code) {
            const labels = {
                FP: 'Cambio de forma de pago PUE o PPD',
                CU: 'Cambio de uso de CFDI',
                RS: 'Cambio de razón social',
                EC: 'Error en clave, descripción o monto',
            };

            return labels[code] || code;
        },
        cancellationRequestEvidence(request) {
            return (request?.media || []).filter((file) => file.collection_name === 'request_evidence');
        },
        cancellationEvidenceFiles(request) {
            return (request?.media || []).filter((file) => file.collection_name === 'cancellation_evidence');
        },
        pairKey(pair) {
            return `${pair.preInvoice?.id ?? 'x'}-${pair.invoice?.id ?? 'x'}-${pair.cancelled?.id ?? 'x'}`;
        },
        isShowingCancelled(pair) {
            if (!pair.cancelled) return false;
            if (!pair.invoice) return true;

            return !!this.cancelledToggle[this.pairKey(pair)];
        },
        displayedInvoice(pair) {
            return this.isShowingCancelled(pair) ? pair.cancelled : pair.invoice;
        },
        toggleCancelledInvoice(pair) {
            const key = this.pairKey(pair);
            this.cancelledToggle[key] = !this.cancelledToggle[key];
        },
        // Las cancelaciones pendientes se muestran siempre abiertas; las ya
        // realizadas quedan colapsadas y se despliegan con "Ver más...".
        isCancellationExpanded(request) {
            return request.status === 'Pendiente' || !!this.expandedCancellations[request.id];
        },
        toggleCancellation(request) {
            this.expandedCancellations = {
                ...this.expandedCancellations,
                [request.id]: !this.expandedCancellations[request.id],
            };
        },
        cancellationForPair(pair) {
            return (pair.cancelled && this.cancellationForDocument(pair.cancelled))
                || (pair.invoice && this.cancellationForDocument(pair.invoice))
                || null;
        },
        // El botón aparece únicamente en facturas timbradas que aún no tienen solicitud.
        canRequestCancellationForPair(pair) {
            return this.canReviewPreInvoice
                && !!pair.invoice
                && pair.invoice.status !== 'Cancelada'
                && !pair.cancelled
                && !this.cancellationForDocument(pair.invoice);
        },
        canEditCancellationRequest(request) {
            return !!request
                && request.status === 'Pendiente'
                && this.canReviewPreInvoice;
        },
        openCancellationDialog(document, request = null) {
            const editing = !!request;

            this.cancellationRequestId = request?.id ?? null;
            this.cancellationDocumentId = document.id;
            this.cancellationDocumentFolio = document.folio;
            this.cancellationForm = {
                cte: editing ? (request.cte || '') : '',
                reason_code: editing ? (request.reason_code || '') : '',
                notes: editing ? (request.notes || '') : '',
            };
            this.cancellationEvidence = null;
            if (this.cancellationEvidencePreview) URL.revokeObjectURL(this.cancellationEvidencePreview);
            this.cancellationEvidencePreview = null;
            if (this.$refs.cancellationEvidenceInput) this.$refs.cancellationEvidenceInput.value = '';
            this.cancellationDialog = {
                visible: true,
                editing,
                existingEvidence: editing
                    ? this.cancellationRequestEvidence(request).map((file) => ({
                        id: file.id,
                        url: file.original_url,
                        name: file.file_name,
                    }))
                    : [],
                removedEvidenceIds: [],
                title: editing
                    ? `Editar solicitud de cancelación · Factura ${document.folio}`
                    : `Solicitar cancelación de la factura ${document.folio}`,
            };
        },
        removeCancellationEvidence(file) {
            this.cancellationDialog.existingEvidence = this.cancellationDialog.existingEvidence
                .filter((item) => Number(item.id) !== Number(file.id));
            this.cancellationDialog.removedEvidenceIds = [
                ...(this.cancellationDialog.removedEvidenceIds || []),
                file.id,
            ];
        },
        onCancellationEvidenceChange(event) {
            const file = event.target.files?.[0] ?? null;
            this.cancellationEvidence = file;
            if (this.cancellationEvidencePreview) URL.revokeObjectURL(this.cancellationEvidencePreview);
            this.cancellationEvidencePreview = file ? URL.createObjectURL(file) : null;
        },
        submitCancellationRequest() {
            const editing = this.cancellationDialog.editing;
            const hasExistingEvidence = (this.cancellationDialog.existingEvidence || []).length > 0;

            if (!this.cancellationForm.cte.trim()) {
                ElMessage.warning('Escribe el CTE.');
                return;
            }
            if (!this.cancellationForm.reason_code) {
                ElMessage.warning('Selecciona el motivo de la cancelación.');
                return;
            }
            if (!this.cancellationEvidence && !(editing && hasExistingEvidence)) {
                ElMessage.warning('Adjunta la evidencia fotográfica de la solicitud del cliente.');
                return;
            }

            const formData = new FormData();

            // Se envía como POST con _method=PUT: PHP no parsea los campos de un
            // multipart enviado con PUT real, y el servidor recibiría el CTE vacío.
            if (editing) {
                formData.append('_method', 'PUT');
                (this.cancellationDialog.removedEvidenceIds || []).forEach((id) => {
                    formData.append('remove_evidence[]', id);
                });
            }

            formData.append('document_id', this.cancellationDocumentId);
            formData.append('cte', this.cancellationForm.cte.trim().toUpperCase());
            formData.append('reason_code', this.cancellationForm.reason_code);
            if (this.cancellationForm.notes.trim()) {
                formData.append('notes', this.cancellationForm.notes.trim().toUpperCase());
            }
            if (this.cancellationEvidence) {
                formData.append('evidence', this.cancellationEvidence);
            }

            const url = editing
                ? route('sales.invoice-cancellation-requests.update', {
                    sale: this.sale.id,
                    cancellationRequest: this.cancellationRequestId,
                })
                : route('sales.invoice-cancellation-requests.store', this.sale.id);

            this.submittingCancellation = true;
            const options = {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    this.cancellationDialog.visible = false;
                    ElMessage.success(
                        editing
                            ? 'Solicitud de cancelación actualizada.'
                            : 'Solicitud de cancelación registrada.'
                    );
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo registrar la solicitud.'),
                onFinish: () => {
                    this.submittingCancellation = false;
                },
            };

            router.post(url, formData, options);
        },
        openReviewDialog(document, options = {}) {
            // Si la pre-factura ya tiene una solicitud de cambios registrada, el
            // formulario se abre en modo edición y precargado.
            const editing = options?.edit === true || document.status === 'Cambios solicitados';

            this.reviewDocumentId = document.id;
            this.reviewDocumentFolio = document.folio;
            this.reviewDialog = {
                visible: true,
                editing,
                existingEvidence: editing
                    ? this.evidenceForDocumentVersion(document, this.displayedVersionFor(document)).map((file) => ({
                        id: file.id,
                        url: file.original_url,
                        name: file.file_name,
                    }))
                    : [],
                title: editing
                    ? `Editar solicitud de cambios · Pre-factura ${document.folio}`
                    : `Solicitar cambios a la pre-factura ${document.folio}`,
            };
            this.reviewReason = editing ? (document.review_reason || '') : '';
            this.reviewEvidence = null;
            this.reviewEvidencePreview = null;
            if (this.$refs.reviewEvidenceInput) this.$refs.reviewEvidenceInput.value = '';
        },
        onReviewEvidenceChange(event) {
            const file = event.target.files?.[0] ?? null;
            this.reviewEvidence = file;
            if (this.reviewEvidencePreview) URL.revokeObjectURL(this.reviewEvidencePreview);
            this.reviewEvidencePreview = file ? URL.createObjectURL(file) : null;
        },
        submitReview() {
            const editing = this.reviewDialog.editing;
            const hasExistingEvidence = (this.reviewDialog.existingEvidence || []).length > 0;

            if (!this.reviewReason.trim()) {
                ElMessage.warning('Escribe la justificación de los cambios solicitados.');
                return;
            }
            if (!this.reviewEvidence && !(editing && hasExistingEvidence)) {
                ElMessage.warning('Adjunta la evidencia fotográfica (captura de WhatsApp, correo, etc.).');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'request_changes');
            formData.append('reason', this.reviewReason.trim());
            if (this.reviewEvidence) formData.append('evidence[]', this.reviewEvidence);

            this.reviewingPreInvoice = true;
            router.post(route('sales.invoice-document-review', {
                sale: this.sale.id,
                document: this.reviewDocumentId,
            }), formData, {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    this.reviewDialog.visible = false;
                    ElMessage.success(
                        editing
                            ? 'Solicitud de cambios actualizada.'
                            : 'Solicitud de cambios registrada.'
                    );
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo registrar la solicitud.'),
                onFinish: () => {
                    this.reviewingPreInvoice = false;
                },
            });
        },
        acceptPreInvoice(document) {
            this.acceptDocumentId = document.id;
            this.acceptDocumentFolio = document.folio;
            this.acceptDialog = {
                visible: true,
                title: `Aceptar pre-factura ${document.folio}`,
            };
            this.clearAcceptEvidence();
            if (this.$refs.acceptEvidenceInput) this.$refs.acceptEvidenceInput.value = '';
        },
        onAcceptEvidenceChange(event) {
            const files = Array.from(event.target.files || []);
            const available = 2 - this.acceptEvidence.length;

            if (files.length > available) {
                ElMessage.warning('Puedes adjuntar como máximo 2 imágenes de evidencia.');
            }

            files.slice(0, Math.max(available, 0)).forEach((file) => {
                if (!file.type.startsWith('image/')) {
                    ElMessage.warning('La evidencia debe ser una imagen JPG, PNG o WEBP.');
                    return;
                }

                this.acceptEvidence.push({ file, url: URL.createObjectURL(file) });
            });

            event.target.value = '';
        },
        removeAcceptEvidence(index) {
            const [removed] = this.acceptEvidence.splice(index, 1);
            if (removed?.url) URL.revokeObjectURL(removed.url);
        },
        clearAcceptEvidence() {
            this.acceptEvidence.forEach((item) => item.url && URL.revokeObjectURL(item.url));
            this.acceptEvidence = [];
        },
        submitAccept() {
            if (!this.acceptEvidence.length) {
                ElMessage.warning('Adjunta al menos una imagen de evidencia para marcar la pre-factura como aceptada.');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'accept');
            this.acceptEvidence.forEach((item) => formData.append('evidence[]', item.file));

            this.reviewingPreInvoice = true;
            router.post(route('sales.invoice-document-review', {
                sale: this.sale.id,
                document: this.acceptDocumentId,
            }), formData, {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    this.acceptDialog.visible = false;
                    this.clearAcceptEvidence();
                    ElMessage.success('Pre-factura marcada como aceptada.');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo registrar la aceptación.'),
                onFinish: () => {
                    this.reviewingPreInvoice = false;
                },
            });
        },
        confirmInvoiceDelivered(invoice) {
            ElMessageBox.confirm(
                `Se marcará la factura ${invoice.folio} como entregada al cliente y correcta. ¿Continuar?`,
                'Confirmar entrega de factura',
                { confirmButtonText: 'Sí, confirmar', cancelButtonText: 'Cancelar', type: 'success' }
            ).then(() => {
                this.confirmingInvoiceId = invoice.id;

                router.post(route('sales.invoice-document-delivery-review', {
                    sale: this.sale.id,
                    document: invoice.id,
                }), {}, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => ElMessage.success('Factura marcada como entregada y correcta.'),
                    onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo confirmar la entrega.'),
                    onFinish: () => {
                        this.confirmingInvoiceId = null;
                    },
                });
            }).catch(() => {});
        },
        requestStamping(document) {
            ElMessageBox.confirm(
                `Se solicitará el timbrado de la pre-factura ${document.folio}. ¿Continuar?`,
                'Solicitar timbrado',
                { confirmButtonText: 'Sí, solicitar', cancelButtonText: 'Cancelar', type: 'info' }
            ).then(() => this.sendReviewAction(document, 'request_stamping')).catch(() => {});
        },
        sendReviewAction(document, action) {
            this.reviewingPreInvoice = true;
            router.post(route('sales.invoice-document-review', {
                sale: this.sale.id,
                document: document.id,
            }), { action }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => ElMessage.success('Solicitud de timbrado registrada.'),
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo registrar la acción.'),
                onFinish: () => {
                    this.reviewingPreInvoice = false;
                },
            });
        },
        deleteInvoiceFile(file) {
            ElMessageBox.confirm(`¿Eliminar el archivo "${file.file_name}"?`, 'Eliminar archivo', {
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            }).then(() => {
                router.delete(route('sales.invoice-media.destroy', { sale: this.sale.id, media: file.id }), {
                    preserveScroll: true,
                    onSuccess: () => ElMessage.success('Archivo de factura eliminado.'),
                    onError: () => ElMessage.error('No se pudo eliminar el archivo.'),
                });
            }).catch(() => {});
        },
        shipmentEvidence(shipment, type) {
            const collection = type === 'received' ? 'shipment-received-evidence' : 'shipment-evidence';
            return (shipment.media || []).filter(file => file.collection_name === collection);
        },
        testigoMedia(collection) {
            return (this.sale.media || []).filter((file) => file.collection_name === collection);
        },
        uploadTestigo(box, event) {
            const file = (event.target.files || [])[0];
            if (!file) return;

            this.uploadingTestigo = box.type;

            router.post(route('sales.testigos.store', this.sale.id), {
                testigo_type: box.type,
                image: file,
            }, {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => ElMessage.success('Testigo de producción guardado.'),
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo subir el testigo.'),
                onFinish: () => {
                    this.uploadingTestigo = null;
                    event.target.value = '';
                },
            });
        },
        deleteTestigo(file) {
            ElMessageBox.confirm(`¿Eliminar el testigo "${file.file_name}"?`, 'Eliminar testigo', {
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            }).then(() => {
                router.delete(route('sales.testigos.destroy', { sale: this.sale.id, media: file.id }), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => ElMessage.success('Testigo eliminado.'),
                    onError: () => ElMessage.error('No se pudo eliminar el testigo.'),
                });
            }).catch(() => {});
        },
        evidenceLoadedFor(shipment) {
            return this.evidenceBoxes.filter(box => this.shipmentEvidence(shipment, box.type).length > 0).length;
        },
        uploadShipmentEvidence(shipment, type, event) {
            const files = Array.from(event.target.files || []);
            if (!files.length) return;

            this.uploadingEvidence = `${shipment.id}-${type}`;

            router.post(route('shipments.store-evidence', shipment.id), {
                evidence_files: files,
                evidence_type: type,
            }, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => ElMessage.success('Evidencia subida correctamente.'),
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo subir la evidencia.'),
                onFinish: () => {
                    this.uploadingEvidence = null;
                    event.target.value = '';
                },
            });
        },
        deleteShipmentEvidence(file) {
            ElMessageBox.confirm(`¿Eliminar el archivo "${file.file_name}"?`, 'Eliminar evidencia', {
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            }).then(async () => {
                try {
                    await axios.delete(route('media.delete-file', file.id));
                    ElMessage.success('Evidencia eliminada correctamente.');
                    router.reload({ only: ['sale'], preserveScroll: true });
                } catch (error) {
                    ElMessage.error('No se pudo eliminar el archivo.');
                }
            }).catch(() => {});
        },
        handleOceUpload(event) {
            const files = Array.from(event.target.files || []);

            if (!files.length) return;

            router.post(route('sales.oce-media', this.sale.id), { oce_media: files }, {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => ElMessage.success('Archivo(s) de OCE adjuntados.'),
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudieron subir los archivos.'),
                onFinish: () => { event.target.value = ''; },
            });
        },
        openExchangeModal() {
            this.exchangeForm.reset();
            this.evidencePreviews = []; 
            this.showExchangeModal = true;
        },
        handleFileChange(e) {
            const files = Array.from(e.target.files);
            this.exchangeForm.evidence_images = files;

            this.evidencePreviews = [];
            files.forEach(file => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    this.evidencePreviews.push(e.target.result);
                };
                reader.readAsDataURL(file);
            });
        },
        submitExchange() {
            this.exchangeForm.post(route('product-exchanges.store'), {
                onSuccess: () => {
                    this.showExchangeModal = false;
                    ElMessage.success('Cambio registrado exitosamente');
                    this.setActiveTab('exchanges');
                },
                onError: (errors) => {
                    ElMessage.error('Error al registrar el cambio. Revisa los campos marcados.');
                    console.error(errors);
                }
            });
        },
        async authorize() {
            try {
                const response = await axios.put(route('sales.authorize', this.sale.id));
                if (response.status === 200) {
                    // El backend responde con la orden actualizada en "item"
                    this.sale.authorized_at = response.data.item?.authorized_at ?? new Date().toISOString();
                    this.sale.authorized_user_name = response.data.item?.authorized_user_name ?? this.sale.authorized_user_name;
                    this.sale.status = response.data.item?.status ?? 'Autorizada';
                    ElMessage.success(response.data.message);
                }
            } catch (err) {
                ElMessage.error('Ocurrió un error al autorizar la venta');
                console.error(err);
            }
        },
        // Retira la autorización para habilitar la edición de la órden (permiso "Autorizar edición de
        // ordenes de venta"). Flujo: autorizada -> se retira la autorización -> se edita -> al guardar
        // la edición se autoriza de nuevo automáticamente.
        // Estatus (comportamiento híbrido, definido en el backend):
        //   - Si estaba "Autorizada" pasa a "Pendiente" mientras se edita.
        //   - Si ya avanzó (En Proceso, En Producción, Enviada, etc.) conserva su estatus, y la
        //     reautorización tampoco lo sobrescribe.
        async unauthorize() {
            this.processingUnauthorize = true;

            try {
                const response = await axios.put(route('sales.unauthorize', this.sale.id));
                if (response.status === 200) {
                    this.sale.authorized_at = null;
                    // El nombre de quien autorizó se conserva en el backend
                    this.sale.authorized_user_name = response.data.item?.authorized_user_name ?? this.sale.authorized_user_name;
                    // Si la órden ya avanzó (producción, envío) el backend conserva su estatus
                    this.sale.status = response.data.item?.status ?? this.sale.status;
                    ElMessage.success(response.data.message);
                    this.showUnauthorizeModal = false;
                }
            } catch (err) {
                ElMessage.error(err.response?.data?.message || 'Ocurrió un error al retirar la autorización');
                console.error(err);
            } finally {
                this.processingUnauthorize = false;
            }
        },
        async deleteItem() {
            try {
                const response = await axios.post(route('sales.destroy', this.sale.id), {
                _method: 'DELETE'
                });

                if (response.status === 200) {
                    ElMessage.success(response.data.message || 'Venta eliminada con éxito.');
                    this.$inertia.visit(route('sales.index'));
                }
            } catch (err) {
                ElMessage.error('Ocurrió un error al eliminar el Venta.');
                console.error(err);
            } finally {
                this.showConfirmModal = false;
            }
        },
        async fetchSalesList() {
            this.loadingSales = true;
            try {
                const response = await axios.get(route('sales.fetch-all'));
                this.salesList = response.data;
            } catch (error) {
                console.error('Error fetching sales list:', error);
            } finally {
                this.loadingSales = false;
            }
        }
    },
    watch: {
        // Si se navega a esta misma orden con ?tab=... desde una notificación,
        // se aplica la pestaña indicada sin recargar la página.
        '$page.url'() {
            this.restoreActiveTab();
        },
    },
    mounted() {
        this.restoreActiveTab();
        this.fetchSalesList();
    }
};
</script>