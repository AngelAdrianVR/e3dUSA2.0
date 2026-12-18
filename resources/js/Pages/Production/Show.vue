<template>
    <AppLayout :title="`Detalles de la Órden ${sale.type === 'venta' ? 'OV-' : 'OS-'}${sale.id.toString().padStart(4, '0')}`">

        <!-- === ENCABEZADO === -->
        <header class="flex flex-col sm:flex-row justify-between items-center space-y-3 sm:space-y-0 pb-4 mb-1">
            <div>
                <div class="flex space-x-2 items-center">
                    <h1 class="dark:text-white font-bold text-2xl my-2">
                        <span v-if="sale.type === 'venta'" class="text-gray-500 dark:text-gray-400">Producción de Órden: OV-{{sale.id.toString().padStart(4, '0') }}</span> 
                        <span v-else class="text-gray-500 dark:text-gray-400">Producción de Órden: OS-{{sale.id.toString().padStart(4, '0') }}</span>
                    </h1>
                </div>
            </div>

            <div class="flex items-center space-x-2 dark:text-white">
                <el-tooltip v-if="$page.props.auth.user.permissions.includes('Ver envios')" content="Ver detalles de envío" placement="top">
                    <button @click="$inertia.visit(route('shipments.show', sale.id))" class="size-9 flex items-center justify-center rounded-lg bg-blue-300 hover:bg-blue-400 dark:bg-blue-800 dark:hover:bg-blue-700 transition-colors">
                        <i class="fa-solid fa-truck-fast"></i>
                    </button>
                </el-tooltip>
                <el-tooltip content="Imprimir Órden" placement="top">
                    <button @click="printOrder" class="size-9 flex items-center justify-center rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" />
                        </svg>
                    </button>
                </el-tooltip>
                <el-tooltip v-if="hasQualityCertificate" content="Ver certificado de calidad" placement="top">
                    <a :href="route('sales.quality-certificate', sale.id)" target="_blank" rel="noopener noreferrer"
                        class="size-9 flex items-center justify-center rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors">
                        <i class="fa-solid fa-certificate"></i>
                    </a>
                </el-tooltip>
                <el-tooltip v-if="$page.props.auth.user.permissions.includes('Editar ordenes de produccion')" content="Editar Órden" placement="top">
                    <Link :href="route('productions.edit', sale.id)"
                        class="h-9 px-3 rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 flex items-center justify-center text-sm transition-colors">
                    <i class="fa-solid fa-pen text-xs"></i>
                    </Link>
                </el-tooltip>
                <Link :href="route('sales.show', sale.id)"
                    class="h-9 px-3 rounded-lg bg-gray-200 hover:bg-gray-300 dark:bg-slate-800 dark:hover:bg-slate-700 flex items-center justify-center text-sm transition-colors">
                <i class="fa-solid fa-eye mr-2 text-xs"></i> Ver Órden de Venta
                </Link>
                <el-tooltip v-if="$page.props.auth.user.permissions.includes('Eliminar ordenes de produccion') || sale.production_summary.status !== 'Terminada'" content="Eliminar Orden de producción" placement="top">
                    <button @click="confirmDelete(sale)" class="size-9 flex items-center justify-center rounded-lg bg-red-300 hover:bg-red-400 dark:bg-red-800 dark:hover:bg-red-700 transition-colors">
                        <i class="fa-solid fa-trash-can"></i>
                    </button>
                </el-tooltip>
                <Link :href="route('productions.index')"
                    class="flex-shrink-0 size-9 focus:ring-2 focus:ring-offset-2 focus:ring-red-500 dark:focus:ring-offset-gray-800 flex items-center justify-center rounded-full bg-white dark:bg-slate-800/80 border border-gray-200 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-slate-700 hover:text-red-600 transition-all duration-200">
                <i class="fa-solid fa-xmark"></i>
                </Link>
            </div>
        </header>

        <!-- === ALERTA DE FECHA DE TÉRMINO VENCIDA === -->
        <div v-if="isProductionOverdue"
            class="mb-3 animate-fade-in rounded-xl border-2 border-red-500 bg-red-50 dark:bg-red-900/30 p-4 shadow-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-red-500 text-white text-xl">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </span>
                <div>
                    <p class="font-extrabold uppercase tracking-wide text-red-700 dark:text-red-300">Fecha de término vencida</p>
                    <p class="text-sm text-red-700 dark:text-red-200">
                        La producción debía terminar el
                        <span class="font-bold">{{ formatDateOnly(estimatedFinishAt) }}</span>
                        y aún no está terminada ({{ overdueDays === 1 ? 'hace 1 día' : `hace ${overdueDays} días` }}).
                    </p>
                </div>
            </div>
            <el-tag type="danger" size="large" effect="dark" class="!font-bold">VENCIDA</el-tag>
        </div>

        <!-- === FECHA TENTATIVA DE TÉRMINO DE PRODUCCIÓN === -->
        <div v-if="estimatedFinishAt || estimatedFinishNote || canEditEstimatedFinish"
            class="mb-4 rounded-xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-4 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div class="flex items-center gap-3">
                <i class="fa-regular fa-calendar-check text-2xl text-amber-500"></i>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">
                        Fecha tentativa de término de producción
                    </p>
                    <p v-if="estimatedFinishAt" class="text-xl font-extrabold text-amber-600 dark:text-amber-400">
                        {{ formatDateOnly(estimatedFinishAt) }}
                    </p>
                    <p v-if="estimatedFinishNote"
                        class="text-amber-700 dark:text-amber-300"
                        :class="estimatedFinishAt ? 'text-sm font-semibold italic' : 'text-xl font-extrabold'">
                        {{ estimatedFinishNote }}
                    </p>
                    <p v-if="!estimatedFinishAt && !estimatedFinishNote" class="text-sm text-gray-500 dark:text-gray-400 italic">
                        Sin fecha tentativa registrada
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <el-tag v-if="isProductionFinished" type="success" size="small" effect="light">
                    <i class="fa-solid fa-check mr-1"></i> Producción terminada
                </el-tag>
                <el-tooltip v-if="canEditEstimatedFinish" content="Editar fecha tentativa o nota" placement="top">
                    <button @click="openEstimatedFinishModal"
                        class="h-9 px-3 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold flex items-center gap-2 transition-colors">
                        <i class="fa-solid fa-pen-to-square"></i> Editar
                    </button>
                </el-tooltip>
            </div>
        </div>

        <!-- === CONTENIDO PRINCIPAL === -->
        <main class="grid grid-cols-1 lg:grid-cols-3 gap-5 mt-3 dark:text-white">
            <!-- COLUMNA IZQUIERDA -->
            <div class="lg:col-span-1 space-y-5">
                <!-- Card de Información de la Órden -->
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-5">
                    <h3 class="text-lg font-semibold border-b dark:border-gray-600 pb-3 mb-4">Detalles de la Órden</h3>
                    <ul class="space-y-3 text-sm">
                        <!-- Campos para Venta -->
                        <template v-if="sale.type === 'venta'">
                            <li class="flex justify-between items-center">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Cliente:</span>
                                <BranchInfoTooltip v-if="sale.branch" :branch="sale.branch" />
                                <span v-else class="font-semibold text-gray-600 dark:text-gray-400">N/A</span>
                            </li>
                            <li class="flex justify-between">
                                <span class="font-semibold text-gray-600 dark:text-gray-400">Contacto:</span>
                                
                                <el-tooltip
                                    v-if="sale.contact"
                                    placement="right"
                                >
                                    <template #content>
                                        <div class="space-y-2 text-sm">
                                            <p v-if="getPrimaryDetail(sale.contact, 'Correo')" class="flex items-center gap-2">
                                            <i class="fa-solid fa-envelope text-blue-400"></i>
                                            <span>{{ getPrimaryDetail(sale.contact, 'Correo') }}</span>
                                            </p>
                                            <p v-if="getPrimaryDetail(sale.contact, 'Teléfono')" class="flex items-center gap-2">
                                            <i class="fa-solid fa-phone text-green-400"></i>
                                            <span>{{ getPrimaryDetail(sale.contact, 'Teléfono') }}</span>
                                            </p>
                                        </div>
                                    </template>

                                    <span
                                    class="text-blue-500 font-medium hover:underline cursor-default transition-colors duration-200"
                                    >
                                    {{ sale.contact?.prefix ?? '' }} {{ sale.contact?.name ?? 'N/A' }}
                                    </span>
                                </el-tooltip>

                                <span v-else class="text-gray-400 italic">N/A</span>
                            </li>
                        </template>

                        <!-- Campos Comunes -->
                        <li class="flex justify-between">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Tipo:</span>
                            <span>{{ sale.type === 'venta' ? 'Venta' : 'Stock' }}</span>
                        </li>
                        <li class="flex justify-between">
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
                        <li class="flex justify-between items-center">
                            <span class="font-semibold text-gray-600 dark:text-gray-400">Prioridad:</span>
                            <el-tag v-if="sale.is_high_priority" type="danger" size="small">Alta</el-tag>
                            <el-tag v-else type="info" size="small">Normal</el-tag>
                        </li>
                        <li v-if="sale.type === 'venta'" class="flex justify-between text-base font-bold">
                            <span class="text-gray-700 dark:text-gray-300">Monto Total:</span>
                            <span>${{ parseFloat(sale.total_amount)?.toFixed(2)?.replace(/\B(?=(\d{3})+(?!\d))/g, ",") }}</span>
                        </li>
                    </ul>
                </div>

                <!-- Card de Productos en la Órden -->
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-5">
                    <h3 class="text-lg font-semibold border-b dark:border-gray-600 pb-3 mb-4">Productos en la Órden</h3>
                    <ul v-if="sale.sale_products?.length" class="space-y-2 text-sm max-h-[calc(100vh-20rem)] overflow-y-auto pr-2">
                        <li v-for="item in sale.sale_products" :key="item.id" @click="selectProduct(item)"
                            class="p-3 rounded-lg cursor-pointer relative" :class="{
                                'bg-blue-100 dark:bg-sky-800/50 border-2 border-blue-400 dark:border-sky-600': selectedSaleProduct?.id === item.id,
                                'hover:bg-gray-100 dark:hover:bg-slate-700/50': selectedSaleProduct?.id !== item.id
                            }">
                             <div class="flex items-center">
                                <div class="flex-shrink-0 size-14 bg-gray-100 dark:bg-slate-900/50 rounded-xl flex items-center justify-center relative group">
                                    <img v-if="item?.product.media?.length" :src="item.product.media[0].original_url" @error="handleImageError" alt="Imagen del producto" class="w-full h-full object-contain rounded-xl">
                                    <div v-else class="text-gray-300 dark:text-gray-600 text-center">
                                        <i class="fa-regular fa-image text-5xl"></i>
                                    </div>
                                    <!-- Adeudo pendiente: piezas que se deben de este producto/componente -->
                                    <el-tooltip v-if="pendingShortages(item).length" placement="top" effect="dark">
                                        <template #content>
                                            <div class="text-xs space-y-1 min-w-[170px]">
                                                <p class="font-semibold border-b border-slate-600 pb-1 mb-1">Adeudo pendiente</p>
                                                <div v-for="shortage in pendingShortages(item)" :key="shortage.id" class="flex justify-between gap-3">
                                                    <span>{{ shortage.product?.name }}</span>
                                                    <span class="font-bold dark:text-amber-700 text-amber-400">{{ Number(shortage.quantity_pending).toLocaleString('es-MX') }}</span>
                                                </div>
                                            </div>
                                        </template>
                                        <span class="absolute -top-1.5 -left-1.5 size-5 rounded-full bg-amber-500 text-white flex items-center justify-center shadow ring-2 ring-white dark:ring-slate-900">
                                            <i class="fa-solid fa-triangle-exclamation text-[10px]"></i>
                                        </span>
                                    </el-tooltip>
                                    <!-- Sustituciones registradas: el adeudo ya no está pendiente -->
                                    <el-tooltip v-else-if="substitutedShortages(item).length" placement="top" effect="dark">
                                        <template #content>
                                            <div class="text-xs space-y-1 min-w-[190px]">
                                                <p class="font-semibold border-b border-slate-600 pb-1 mb-1">Sustitución de producto</p>
                                                <div v-for="shortage in substitutedShortages(item)" :key="shortage.id">
                                                    {{ shortage.product?.name }} → {{ shortage.substitute_product?.name }}
                                                </div>
                                            </div>
                                        </template>
                                        <span class="absolute -top-1.5 -left-1.5 size-5 rounded-full bg-emerald-500 text-white flex items-center justify-center shadow ring-2 ring-white dark:ring-slate-900">
                                            <i class="fa-solid fa-right-left text-[10px]"></i>
                                        </span>
                                    </el-tooltip>
                                </div>
                                <div class="flex-1 ml-4">
                                    <p class="font-semibold">{{ item.product.name }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">SKU: {{ item.product.code }}</p>
                                    <p v-if="pendingShortages(item).length" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 flex items-start gap-1 mt-0.5">
                                        <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
                                        <span>{{ shortageSummary(item) }}</span>
                                    </p>
                                    <p v-else-if="substitutedShortages(item).length" class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 flex items-start gap-1 mt-0.5">
                                        <i class="fa-solid fa-right-left mt-0.5"></i>
                                        <span>Sustitución de producto</span>
                                    </p>
                                </div>
                                <span class="font-bold text-gray-700 dark:text-gray-300">{{ item.quantity.toLocaleString() }} pz.</span>
                            </div>
                            <el-tag :type="statusTagType(getProductionStatus(item))" size="small" effect="light" class="absolute top-2 right-2 !text-[10px]">
                                {{ getProductionStatus(item) }}
                            </el-tag>
                        </li>
                    </ul>
                    <Empty v-else text="Esta órden no tiene productos." />

                    <div class="border-t dark:border-gray-600">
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
                    </div>
                </div>

                <!-- Card de Testigos de Producción -->
                <div class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-5">
                    <div class="flex items-start justify-between gap-2 border-b dark:border-gray-600 pb-3 mb-4">
                        <div>
                            <h3 class="text-lg font-semibold">Testigos de Producción</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                Imágenes de testigo del producto, empaque y folio de producción.
                            </p>
                        </div>
                        <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                            {{ testigoBoxes.filter((box) => testigoMedia(box.collection).length).length }}/{{ testigoBoxes.length }}
                        </span>
                    </div>

                    <div class="space-y-3">
                        <div v-for="box in testigoBoxes" :key="box.type"
                            class="rounded-lg border border-gray-200 dark:border-slate-700 p-3 bg-gray-50 dark:bg-slate-900/40">
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <div>
                                    <p class="text-xs font-bold uppercase text-gray-700 dark:text-gray-300">
                                        <i :class="box.icon" class="mr-1 text-gray-400"></i> {{ box.title }}
                                    </p>
                                    <p class="text-[10px] text-gray-400 dark:text-gray-500">{{ box.hint }}</p>
                                </div>
                                <label v-if="canManageTestigos"
                                    :class="uploadingTestigo === box.type ? 'pointer-events-none opacity-50' : 'cursor-pointer'"
                                    class="text-[11px] bg-blue-100 text-blue-700 font-semibold px-2.5 py-1 rounded hover:bg-blue-200 dark:bg-blue-900/50 dark:text-blue-300 transition-colors whitespace-nowrap">
                                    <i class="fa-solid fa-camera mr-1"></i>
                                    {{ testigoMedia(box.collection).length ? 'Reemplazar' : 'Subir' }}
                                    <input type="file" class="hidden" accept="image/*"
                                        @change="uploadTestigo(box, $event)" />
                                </label>
                            </div>

                            <div v-if="testigoMedia(box.collection).length" class="relative group">
                                <button type="button" title="Eliminar testigo"
                                    class="absolute top-1 right-1 z-10 bg-red-500 text-white rounded-full w-5 h-5 text-xs flex items-center justify-center opacity-0 group-hover:opacity-100 transition shadow-md hover:bg-red-600"
                                    @click="deleteTestigo(testigoMedia(box.collection)[0])">✕</button>
                                <el-image
                                    :src="testigoMedia(box.collection)[0].original_url"
                                    :preview-src-list="[testigoMedia(box.collection)[0].original_url]"
                                    :preview-teleported="true"
                                    fit="cover"
                                    class="w-full h-32 rounded-md border border-gray-200 dark:border-slate-700 cursor-pointer"
                                />
                                <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate mt-1" :title="testigoMedia(box.collection)[0].file_name">
                                    {{ testigoMedia(box.collection)[0].file_name }}
                                </p>
                            </div>
                            <div v-else class="flex items-center justify-center h-20 border border-dashed border-gray-300 dark:border-slate-600 rounded">
                                <p class="text-[11px] text-gray-400 italic">Sin testigo</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Card de Información de Envío (paquetería, guía, fecha promesa y tarifas sugeridas) -->
                <ShippingTrackingCard
                    :sale="sale"
                    :suggested-rates="suggestedShippingRates"
                    :can-edit-tracking="canEditTracking"
                />
            </div>

            <!-- COLUMNA DERECHA: KANBAN DEL PRODUCTO SELECCIONADO -->
            <div class="lg:col-span-2">
                <!-- Placeholder when no product is selected -->
                <div v-if="!selectedSaleProduct"
                    class="bg-white dark:bg-slate-800/50 shadow-lg rounded-lg p-10 min-h-[500px] flex flex-col items-center justify-center text-center">
                    <svg class="h-16 w-16 text-gray-400 dark:text-gray-500 mb-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a1.5 1.5 0 01-1.5 1.5H5.25a1.5 1.5 0 01-1.5-1.5v-8.25M12 4.875A2.625 2.625 0 1012 10.125A2.625 2.625 0 0012 4.875z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10.125a2.625 2.625 0 100 5.25 2.625 2.625 0 000-5.25z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15.375a2.625 2.625 0 100 5.25 2.625 2.625 0 000-5.25z" />
                    </svg>
                    <h3 class="text-xl font-semibold text-gray-700 dark:text-gray-300 mt-2">Detalles de Producción</h3>
                    <p class="text-md text-gray-500 dark:text-gray-400 mt-1">Selecciona un producto de la lista para ver su estado.</p>
                </div>

                <!-- Kanban View when a product is selected -->
                <div v-else class="bg-white dark:bg-slate-800/80 shadow-2xl rounded-xl p-7 transition-all duration-300 ease-in-out animate-fade-in max-h-[77vh]">
                    <!-- Kanban Header -->
                    <div class="flex justify-between items-start pb-4 mb-4 border-b border-gray-200 dark:border-gray-700">
                        <div>
                            <h2 class="text-2xl font-bold text-primary dark:text-sky-400">{{ selectedSaleProduct.product.name }}</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400">SKU: {{ selectedSaleProduct.product.code }}</p>
                        </div>
                        <el-tag v-if="selectedProduction" :type="statusTagType(selectedProduction.status)" size="large" effect="light" class="!text-sm">
                            <i :class="statusIcon(selectedProduction.status) + ' mr-2'"></i>
                            {{ selectedProduction.status }}
                        </el-tag>
                        <el-tag v-else type="info" size="large" effect="light" class="!text-sm">
                            <i class="fa-regular fa-clock mr-2"></i>
                            Sin iniciar
                        </el-tag>
                    </div>

                    <!-- Kanban Body Grid -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mt-5">
                        <!-- Main Column: Timeline Chart -->
                        <div class="lg:col-span-2">
                            <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200 mb-4">Línea de Tiempo de Tareas</h3>
                             <div v-if="modernTimeline.tasks.length" class="bg-gray-100 dark:bg-slate-900/50 p-4 rounded-lg space-y-4">
                                <!-- Modern Timeline Rows -->
                                <div v-for="task in modernTimeline.tasks" :key="task.id" class="group">
                                    <div class="flex justify-between items-center text-xs mb-1.5">
                                        <p v-if="task.started_at" class="text-amber-400 font-bold">Inicio: <span class="font-thin text-gray-700 dark:text-gray-300"> {{ formatDateTime(task.started_at )}}</span></p>
                                        <p v-if="task.finished_at" class="text-amber-400 font-bold">Fin: <span class="font-thin text-gray-700 dark:text-gray-300"> {{ task.finished_at ? formatDateTime(task.finished_at) : '-' }}</span></p>
                                    </div>
                                    <div class="flex items-center text-xs mb-1.5">
                                         <img :src="task.operator?.profile_photo_url" :alt="task.operator?.name" class="size-5 object-cover rounded-full mr-2">
                                        <span class="font-medium text-gray-700 dark:text-gray-300 w-1/3 truncate">{{ task.name }}</span>
                                        <span class="text-gray-500 dark:text-gray-400 ml-auto">Duración total: {{ getTaskDuration(task.started_at, task.finished_at) }}</span>
                                    </div>

                                    <section class="flex items-center space-x-2">
                                        <div class="w-full bg-gray-200 dark:bg-slate-700 rounded-full h-5 relative flex overflow-hidden">
                                            <el-tooltip v-for="(segment, index) in task.segments" :key="index" placement="top" effect="dark" :content="`Tiempo ${segment.status}: ${getTaskDuration(segment.start, segment.end)}`">
                                                <div class="h-full" 
                                                    :class="taskStatusColor(segment.status)" 
                                                    :style="{ width: segment.width + '%' }">
                                                </div>
                                            </el-tooltip>
                                        </div>

                                        <div class=" size-5 rounded-full bg-green-500 flex items-center justify-center text-white"
                                                v-if="task.status === 'Terminada'">
                                            <i class="fa-solid fa-check text-xs"></i>
                                        </div>
                                    </section>
                                </div>
                             </div>
                             <Empty v-else text="No hay tareas con seguimiento de tiempo para mostrar." class="!py-12" />
                        </div>

                        <!-- Sidebar Column: Details -->
                        <div class="lg:col-span-1 space-y-5 h-[55vh] overflow-y-auto overflow-x-hidden">
                             <!-- Quantities -->
                            <div>
                                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200 mb-3">Cantidades</h3>
                                <div class="space-y-3">
                                    <div class="bg-sky-50 dark:bg-sky-900/40 rounded-lg p-4 text-center">
                                        <p class="text-sm font-medium text-sky-600 dark:text-sky-300">A Producir (Original)</p>
                                        <p class="text-3xl font-bold text-sky-800 dark:text-sky-100 mt-1">{{ (selectedSaleProduct.quantity_to_produce).toLocaleString() }}</p>
                                        <!-- <p class="text-3xl font-bold text-sky-800 dark:text-sky-100 mt-1">{{ (selectedProduction?.quantity_to_produce ?? selectedSaleProduct.quantity_to_produce).toLocaleString() }}</p> -->
                                    </div>
                                    <div class="bg-emerald-50 dark:bg-emerald-900/40 rounded-lg p-4 text-center">
                                        <p class="text-sm font-medium text-emerald-600 dark:text-emerald-300">Tomado de Stock</p>
                                        <p class="text-3xl font-bold text-emerald-800 dark:text-emerald-100 mt-1">{{ (selectedSaleProduct.quantity - selectedSaleProduct.quantity_to_produce).toLocaleString() }}</p>
                                    </div>

                                    <!-- Adeudo de piezas pendientes de rebajar (desaparece al liquidarlo) -->
                                    <div v-if="selectedPendingShortages.length"
                                        class="bg-amber-50 dark:bg-amber-900/30 rounded-lg p-4 border border-amber-200 dark:border-amber-800">
                                        <p class="text-sm font-medium text-amber-700 dark:text-amber-300 text-center mb-2">
                                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>Adeudo pendiente
                                        </p>
                                        <ul class="space-y-2">
                                            <li v-for="shortage in selectedPendingShortages" :key="shortage.id"
                                                class="flex items-center justify-between gap-2 bg-white dark:bg-slate-800 p-2 rounded border border-amber-100 dark:border-amber-800">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <img v-if="shortage.product?.media?.length"
                                                        :src="shortage.product.media[0].original_url"
                                                        @error="handleImageError"
                                                        :alt="shortage.product?.name"
                                                        class="size-8 rounded object-cover bg-gray-100 flex-shrink-0">
                                                    <div v-else class="size-8 rounded bg-gray-200 dark:bg-slate-700 flex items-center justify-center flex-shrink-0">
                                                        <i class="fa-solid fa-image text-gray-400 text-xs"></i>
                                                    </div>
                                                    <div class="min-w-0">
                                                        <a v-if="shortage.product?.id"
                                                            :href="route('catalog-products.show', shortage.product.id)"
                                                            target="_blank" rel="noopener noreferrer"
                                                            class="block text-xs font-semibold text-gray-700 dark:text-gray-200 truncate hover:text-primary dark:hover:text-sky-400 hover:underline"
                                                            :title="`${shortage.product?.name} · Abrir detalles en otra pestaña`">
                                                            {{ shortage.product?.name }}
                                                            <i class="fa-solid fa-arrow-up-right-from-square text-[8px] ml-1"></i>
                                                        </a>
                                                        <p v-else class="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate">
                                                            Producto
                                                        </p>
                                                        <p class="text-[10px] text-gray-500 dark:text-gray-400 truncate">
                                                            {{ shortage.is_component ? 'Componente' : 'Producto terminado' }}
                                                            · Código: {{ shortage.product?.code || '--' }}
                                                        </p>
                                                    </div>
                                                </div>
                                                <span class="font-bold text-amber-600 dark:text-amber-400 shrink-0 text-sm">
                                                    {{ Number(shortage.quantity_pending).toLocaleString('es-MX') }} {{ shortage.product?.measure_unit || 'pz' }}
                                                </span>
                                            </li>
                                        </ul>
                                    </div>

                                    <!-- Adeudos cubiertos con un producto sustituto: registro de lo que pasó -->
                                    <div v-if="selectedSubstitutedShortages.length"
                                        class="bg-emerald-50 dark:bg-emerald-900/30 rounded-lg p-4 border border-emerald-200 dark:border-emerald-800">
                                        <p class="text-sm font-medium text-emerald-700 dark:text-emerald-300 text-center mb-2">
                                            <i class="fa-solid fa-right-left mr-1"></i>Sustitución de producto
                                        </p>
                                        <ul class="space-y-2">
                                            <li v-for="shortage in selectedSubstitutedShortages" :key="shortage.id"
                                                class="bg-white dark:bg-slate-800 p-2 rounded border border-emerald-100 dark:border-emerald-800">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <el-image v-if="shortage.product?.media?.length"
                                                        :src="shortage.product.media[0].original_url"
                                                        :preview-src-list="[shortage.product.media[0].original_url]"
                                                        :preview-teleported="true"
                                                        :z-index="3000"
                                                        fit="cover"
                                                        :alt="shortage.product?.name"
                                                        :title="`Ver imagen de ${shortage.product?.name || 'producto'}`"
                                                        class="size-9 rounded-md overflow-hidden bg-gray-100 flex-shrink-0 cursor-zoom-in" />
                                                    <div v-else class="size-9 rounded-md bg-gray-200 dark:bg-slate-700 flex items-center justify-center flex-shrink-0">
                                                        <i class="fa-solid fa-image text-gray-400 text-xs"></i>
                                                    </div>
                                                    <i class="fa-solid fa-arrow-right-long text-emerald-500 flex-shrink-0"></i>
                                                    <el-image v-if="shortage.substitute_product?.media?.length"
                                                        :src="shortage.substitute_product.media[0].original_url"
                                                        :preview-src-list="[shortage.substitute_product.media[0].original_url]"
                                                        :preview-teleported="true"
                                                        :z-index="3000"
                                                        fit="cover"
                                                        :alt="shortage.substitute_product?.name"
                                                        :title="`Ver imagen de ${shortage.substitute_product?.name || 'sustituto'}`"
                                                        class="size-9 rounded-md overflow-hidden bg-gray-100 flex-shrink-0 cursor-zoom-in" />
                                                    <div v-else class="size-9 rounded-md bg-gray-200 dark:bg-slate-700 flex items-center justify-center flex-shrink-0">
                                                        <i class="fa-solid fa-image text-gray-400 text-xs"></i>
                                                    </div>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate" :title="shortage.product?.name">
                                                            {{ shortage.product?.name || 'Producto' }}
                                                        </p>
                                                        <p class="text-[10px] font-semibold text-emerald-700 dark:text-emerald-300 truncate" :title="shortage.substitute_product?.name">
                                                            <i class="fa-solid fa-arrow-right text-[9px] mr-1"></i>{{ shortage.substitute_product?.name || 'Sustituto' }}
                                                        </p>
                                                    </div>
                                                </div>
                                                <!-- Cantidad en su propia fila para dejar más espacio a los nombres -->
                                                <div class="mt-1.5 flex items-center justify-between gap-2 border-t border-emerald-100 dark:border-emerald-800/60 pt-1.5">
                                                    <span class="text-[10px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                                        Piezas sustituidas
                                                    </span>
                                                    <span class="font-bold text-emerald-600 dark:text-emerald-400 shrink-0 text-sm">
                                                        {{ Number(shortage.substituted_quantity).toLocaleString('es-MX') }}
                                                        {{ shortage.substitute_product?.measure_unit || shortage.product?.measure_unit || 'pz' }}
                                                    </span>
                                                </div>
                                            </li>
                                        </ul>
                                    </div>
                                    
                                    <!-- Nueva vista para Merma -->
                                    <div class="bg-red-50 dark:bg-red-900/40 rounded-lg p-4">
                                        <p class="text-sm font-medium text-red-600 dark:text-red-300 text-center mb-2">Merma Reportada</p>
                                        
                                        <!-- Si hay detalles desglosados (requiere que el backend los mande) -->
                                        <ul v-if="selectedProduction?.scrap_details?.length" class="space-y-2 mt-3">
                                            <li v-for="(item, index) in selectedProduction.scrap_details" :key="index" class="flex justify-between items-center bg-white dark:bg-slate-800 p-2 rounded border border-red-100 dark:border-red-800">
                                                <div class="flex items-center gap-2 overflow-hidden">
                                                    <span class="truncate text-xs font-semibold text-gray-700 dark:text-gray-300" :title="item.product.name">{{ item.product.name }}</span>
                                                </div>
                                                <span class="font-bold text-red-600 dark:text-red-400 shrink-0">{{ item.quantity }} pz</span>
                                            </li>
                                        </ul>
                                        <!-- Fallback por si solo hay un número total o no se ha implementado el desglose -->
                                        <div v-else class="text-center">
                                            <p class="text-3xl font-bold text-red-800 dark:text-red-100 mt-1">{{ selectedProduction?.scrap?.toLocaleString() || 0 }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Production Tasks -->
                            <div>
                                <div class="flex justify-between items-center mb-3">
                                    <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">Tareas y Operadores</h3>
                                    <button @click="openHistoryModal" class="px-3 py-1.5 bg-gray-200 dark:bg-slate-600 hover:bg-gray-300 dark:hover:bg-slate-500 rounded-md text-xs font-semibold transition">
                                        <i class="fa-solid fa-clock-rotate-left mr-2"></i>Historial de Acciones
                                    </button>
                                </div>
                                <div v-if="selectedProduction?.tasks?.length" class="space-y-3">
                                    <div v-for="task in selectedProduction.tasks" :key="task.id" class="bg-gray-100 dark:bg-slate-700/50 p-3 rounded-lg">
                                        <div class="flex flex-col items-start">
                                            <div class="flex items-center space-x-3">
                                                <img :src="task.operator?.profile_photo_url" :alt="task.operator?.name" class="size-10 rounded-full ring-2 ring-offset-2 dark:ring-offset-slate-800 transition-transform object-cover" :class="taskStatusRingColor(task.status)">
                                                <div>
                                                    <p class="font-semibold text-sm text-gray-800 dark:text-gray-200">{{ task.name }}</p>
                                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ task.operator?.name }}</p>
                                                </div>
                                            </div>
                                            <!-- Action buttons -->
                                            <div v-if="task.operator.id === $page.props.auth.user.id || ['Jefe de producción', 'Samuel', 'Super Administrador'].includes($page.props.auth.user.role)" class="flex items-center space-x-1 mt-3">
                                                <el-tooltip content="Reportar Falta de Material" placement="top">
                                                    <button @click="reportIssue(task)" v-if="['Pendiente', 'En Proceso', 'Pausada'].includes(task.status)" class="h-7 w-7 rounded-full text-gray-500 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-900/50 transition text-xs">
                                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                                    </button>
                                                </el-tooltip>
                                                <el-tooltip content="Pausar Tarea" placement="top">
                                                    <button @click="pauseTask(task)" v-if="task.status === 'En Proceso'" class="h-7 w-7 rounded-full text-gray-500 hover:bg-orange-100 hover:text-orange-600 dark:hover:bg-orange-900/50 transition text-xs">
                                                        <i class="fa-solid fa-pause"></i>
                                                    </button>
                                                </el-tooltip>
                                                <el-tooltip content="Iniciar Tarea" placement="top">
                                                    <button @click="startTask(task)" v-if="task.status === 'Pendiente'" class="h-7 w-7 rounded-full text-gray-500 hover:bg-blue-100 hover:text-blue-600 dark:hover:bg-blue-900/50 transition text-xs">
                                                        <i class="fa-solid fa-play"></i>
                                                    </button>
                                                </el-tooltip>
                                                <el-tooltip content="Reanudar Tarea" placement="top">
                                                    <button @click="resumeTask(task)" v-if="task.status === 'Pausada' || task.status === 'Sin material'" class="h-7 w-7 rounded-full text-gray-500 hover:bg-blue-100 hover:text-blue-600 dark:hover:bg-blue-900/50 transition text-xs">
                                                        <i class="fa-solid fa-play"></i>
                                                    </button>
                                                </el-tooltip>
                                                <button @click="finishTask(task)" v-if="['En Proceso', 'Pausada'].includes(task.status)" class="px-2 py-1 bg-green-600 border border-transparent rounded-md text-xs font-semibold text-white uppercase hover:bg-green-500 transition">
                                                    Finalizar
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <Empty v-else text="Sin tareas asignadas." class="!py-8" />
                            </div>
                            <!-- Customizations -->
                             <div>
                                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200 mb-3">Personalizaciones</h3>
                                <div v-if="Object.keys(groupedCustomizations).length" class="space-y-3">
                                    <div v-for="(details, type) in groupedCustomizations" :key="type" class="bg-gray-100 dark:bg-slate-700/50 p-3 rounded-lg">
                                        <p class="font-semibold text-sm text-gray-800 dark:text-gray-100 mb-2">{{ type }}</p>
                                        <ul class="space-y-1 text-xs list-disc list-inside">
                                            <li v-for="(detail, index) in details" :key="index">
                                                <span class="font-medium text-gray-600 dark:text-gray-400">{{ detail.key }}:</span>
                                                <span class="text-gray-700 dark:text-gray-300 ml-1">{{ detail.value }}</span>
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <p class="text-sm dark:text-white italic text-center" v-else>Sin personalizaciones</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <!-- History Modal -->
        <el-dialog v-model="historyModalVisible" title="Historial de Acciones de Producción" width="500px">
            <div class="space-y-4 max-h-[60vh] overflow-y-auto p-2">
                 <div v-for="log in fullProductionLogs" :key="log.id" class="flex items-start space-x-3 text-sm">
                    <div class="flex-shrink-0 size-8 rounded-full flex items-center justify-center" :class="logTypeBgColor(log.type)">
                        <i class="fa-solid text-xs" :class="logTypeIcon(log.type)"></i>
                    </div>
                    <div class="flex-grow">
                        <div class="flex items-center space-x-2 mb-1">
                            <img :src="log.operator?.profile_photo_url" :alt="log.operator?.name" class="size-5 rounded-full object-cover">
                            <span class="font-semibold text-gray-600 dark:text-gray-300">{{ log.operator?.name }}</span>
                        </div>
                        <p class="text-gray-800 dark:text-gray-200 pl-7">{{ log.notes }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 pl-7">
                           {{ formatDistanceToNowWithLocale(log.created_at) }}
                        </p>
                    </div>
                </div>
                <Empty v-if="!fullProductionLogs.length" text="No hay eventos registrados para esta producción." />
            </div>
        </el-dialog>

        <!-- Modal para finalizar tarea -->
        <el-dialog v-model="finishTaskModalVisible" title="Finalizar Producción" width="600px" class="dark:bg-slate-800">
            <div class="space-y-5">
                <!-- Merma -->
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-gray-200 mb-1">Reportar Merma (Unidades con defecto)</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
                        Indica la cantidad dañada de cada producto/componente. Se descontará de su respectivo inventario. Haz clic en la imagen para verla en grande.
                    </p>
                    
                    <div class="space-y-2 max-h-[35vh] overflow-y-auto pr-2">
                        <div v-for="(item, index) in finishTaskForm.scrap_items" :key="index" class="flex items-center gap-3 p-3 bg-gray-50 dark:bg-slate-900/50 border border-gray-200 dark:border-slate-700 rounded-lg">
                            <!-- Image with Preview -->
                            <el-image 
                                :src="item.media?.[0]?.original_url || 'https://placehold.co/100x100/EBF4FF/7F9CF5?text=Sin+Imagen'" 
                                :preview-src-list="[item.media?.[0]?.original_url || 'https://placehold.co/800x800/EBF4FF/7F9CF5?text=Sin+Imagen']"
                                fit="cover"
                                :preview-teleported="true"
                                class="w-14 h-14 rounded-md border dark:border-gray-600 shadow-sm shrink-0 cursor-pointer hover:ring-2 ring-primary transition"
                            />
                            
                            <!-- Info & Input -->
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

                <!-- Razón -->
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

        <!-- Modal para editar la fecha tentativa de término (solo Jefe de Producción) -->
        <el-dialog v-model="estimatedFinishModalVisible" title="Fecha tentativa de término" width="560px" class="dark:bg-slate-800">
            <div class="space-y-4">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Fecha tentativa</label>
                        <button v-if="estimatedFinishForm.estimated_finish_at"
                            type="button"
                            @click="estimatedFinishForm.estimated_finish_at = null"
                            class="text-xs font-semibold text-red-500 hover:text-red-600 hover:underline">
                            <i class="fa-solid fa-xmark mr-1"></i>Quitar fecha
                        </button>
                    </div>
                    <el-date-picker
                        v-model="estimatedFinishForm.estimated_finish_at"
                        :teleported="false"
                        type="date"
                        value-format="YYYY-MM-DD"
                        placeholder="Selecciona una fecha"
                        clearable
                        class="!w-full"
                    />
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300">Nota libre</label>
                        <button v-if="estimatedFinishForm.estimated_finish_note"
                            type="button"
                            @click="estimatedFinishForm.estimated_finish_note = ''"
                            class="text-xs font-semibold text-red-500 hover:text-red-600 hover:underline">
                            <i class="fa-solid fa-xmark mr-1"></i>Quitar texto
                        </button>
                    </div>
                    <el-input
                        v-model="estimatedFinishForm.estimated_finish_note"
                        type="textarea"
                        :rows="2"
                        maxlength="255"
                        show-word-limit
                        clearable
                        placeholder="Ej. Esperando respuesta de fábrica"
                    />
                </div>

                <div class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">Se mostrará así</p>
                    <p class="text-sm font-semibold text-amber-800 dark:text-amber-200">
                        {{ estimatedFinishPreview }}
                    </p>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Puedes dejar solo la fecha, solo la nota, ambas o ninguna.
                </p>
            </div>

            <template #footer>
                <div class="flex justify-end gap-2">
                    <el-button @click="estimatedFinishModalVisible = false">Cancelar</el-button>
                    <el-button type="primary" :loading="estimatedFinishSaving" @click="saveEstimatedFinish">Guardar</el-button>
                </div>
            </template>
        </el-dialog>
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import Empty from "@/Components/MyComponents/Empty.vue";
import BranchInfoTooltip from "@/Components/MyComponents/BranchInfoTooltip.vue"; 
import ShippingTrackingCard from "@/Components/MyComponents/ShippingTrackingCard.vue";
import { Link, router } from "@inertiajs/vue3";
import { format, formatDistanceToNow, differenceInMinutes, differenceInMilliseconds } from 'date-fns';
import { ElMessageBox, ElMessage } from 'element-plus';
import { es } from 'date-fns/locale';

export default {
    components: {
        AppLayout,
        SecondaryButton,
        BranchInfoTooltip,
        ShippingTrackingCard,
        Empty,
        Link
    },
    props: {
        sale: Object,
        // Sugerencias de cajas (una por familia de producto de la orden)
        suggestedShippingRates: {
            type: Array,
            default: () => [],
        },
    },
    data() {
        return {
            selectedSaleProduct: null,
            historyModalVisible: false,
            fullProductionLogs: [],
            // Nuevas variables para el modal de finalizar tarea
            finishTaskModalVisible: false,
            currentTaskToFinish: null,
            isSubmittingTask: false,
            finishTaskForm: {
                scrap_items: [],
                scrap_reason: '',
            },
            // Modal para editar la fecha tentativa de término (Jefe de Producción)
            estimatedFinishModalVisible: false,
            estimatedFinishSaving: false,
            estimatedFinishForm: {
                estimated_finish_at: null,
                estimated_finish_note: '',
            },
            // Testigo de producción que se está subiendo (product/packaging/folio)
            uploadingTestigo: null,
        };
    },
    computed: {
        // Requiere el permiso "Editar información de envío" para editar paquetería/guía
        canEditTracking() {
            return this.$page.props.auth.user?.permissions?.includes('Editar información de envío') ?? false;
        },
        // Testigos de producción: producto, empaque con caja abierta y folio.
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
        // Producción (jefe/administración) y operadores asignados pueden subir testigos.
        canManageTestigos() {
            const user = this.$page.props.auth.user;
            const permissions = user?.permissions ?? [];

            if (['Jefe de producción', 'Super Administrador', 'Samuel', 'Asistente de director'].includes(user?.role)) {
                return true;
            }

            if (permissions.includes('Editar ordenes de produccion')) {
                return true;
            }

            return (this.sale.productions || []).some((production) =>
                (production.tasks || []).some((task) => Number(task.operator_id) === Number(user?.id))
            );
        },
        // Mismo criterio que el show de venta: aplicar a productos EM / ET.
        hasQualityCertificate() {
            return this.sale.sale_products?.some(
                (item) => item.product?.code?.includes('EM') || item.product?.code?.includes('ET')
            ) ?? false;
        },
        formattedDate() {
            if (!this.sale.created_at) return 'N/A';
            const date = new Date(this.sale.created_at);
            return format(date, "d 'de' MMMM, yyyy", { locale: es });
        },
        // Fecha tentativa de término más lejana entre las producciones de la venta.
        estimatedFinishAt() {
            return this.sale.production_summary?.estimated_finish_at ?? null;
        },
        // Nota libre registrada cuando no se tiene una fecha tentativa.
        estimatedFinishNote() {
            return this.sale.production_summary?.estimated_finish_note ?? null;
        },
        // Solo producción/dirección puede ajustar la fecha tentativa desde el show.
        canEditEstimatedFinish() {
            return ['Jefe de producción', 'Super Administrador', 'Samuel']
                .includes(this.$page.props.auth?.user?.role);
        },
        // Vista previa de lo que se guardará (fecha, nota, ambas o ninguna).
        estimatedFinishPreview() {
            const parts = [];
            if (this.estimatedFinishForm.estimated_finish_at) {
                parts.push(this.formatDateOnly(this.estimatedFinishForm.estimated_finish_at));
            }
            const note = (this.estimatedFinishForm.estimated_finish_note ?? '').trim();
            if (note) {
                parts.push(note);
            }
            return parts.length ? parts.join(' — ') : 'Sin fecha tentativa registrada';
        },
        // La orden se considera terminada cuando todas sus producciones lo están.
        isProductionFinished() {
            return this.sale.production_summary?.status === 'Terminada';
        },
        // Vencida solo si la fecha ya pasó y la producción sigue sin terminar.
        isProductionOverdue() {
            if (!this.estimatedFinishAt || this.isProductionFinished) return false;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            return this.parseDateOnly(this.estimatedFinishAt) < today;
        },
        overdueDays() {
            if (!this.isProductionOverdue) return 0;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            return Math.round((today - this.parseDateOnly(this.estimatedFinishAt)) / 86400000);
        },
        selectedProduction() {
            if (!this.selectedSaleProduct) return null;
            return this.sale.productions.find(p => p.sale_product_id === this.selectedSaleProduct.id);
        },
        // Adeudos que siguen pendientes de rebajar (se muestran en ámbar).
        selectedPendingShortages() {
            return (this.selectedSaleProduct?.shortages || []).filter(
                (shortage) => Number(shortage.quantity_pending) > 0
            );
        },
        // Adeudos que se cubrieron con un producto sustituto (se muestran en verde).
        selectedSubstitutedShortages() {
            return (this.selectedSaleProduct?.shortages || []).filter(
                (shortage) => Number(shortage.substituted_quantity) > 0
            );
        },
        groupedCustomizations() {
            if (!this.selectedSaleProduct?.customization_details?.length) return {};
            return this.selectedSaleProduct.customization_details.reduce((acc, current) => {
                const { type, key, value } = current;
                if (!acc[type]) {
                    acc[type] = [];
                }
                acc[type].push({ key, value });
                return acc;
            }, {});
        },
        modernTimeline() {
            if (!this.selectedProduction?.tasks?.length) return { tasks: [] };

            const validTasks = this.selectedProduction.tasks.filter(t => t.started_at);
            if (!validTasks.length) return { tasks: [] };

            const tasksWithSegments = validTasks.map(task => {
                const taskStart = new Date(task.started_at);
                const taskEnd = task.finished_at ? new Date(task.finished_at) : new Date();
                const totalDuration = differenceInMilliseconds(taskEnd, taskStart);

                if (totalDuration <= 0) return { ...task, segments: [] };
                
                const taskLogs = this.selectedProduction.logs
                    .filter(log => log.user_id === task.operator.id)
                    .sort((a, b) => new Date(a.created_at) - new Date(b.created_at));

                let segments = [];
                let lastDate = taskStart;
                let lastStatus = 'En Proceso';

                taskLogs.forEach(log => {
                    const logDate = new Date(log.created_at);
                    if (logDate > lastDate) {
                        const duration = differenceInMilliseconds(logDate, lastDate);
                        segments.push({
                            status: lastStatus,
                            start: lastDate,
                            end: logDate,
                            width: (duration / totalDuration) * 100,
                        });
                    }
                    lastStatus = this.logTypeToStatus(log.type, lastStatus);
                    lastDate = logDate;
                });
                
                if (lastDate < taskEnd) {
                    const duration = differenceInMilliseconds(taskEnd, lastDate);
                     segments.push({
                        status: task.status === 'Terminada' ? 'Terminada' : lastStatus,
                        start: lastDate,
                        end: taskEnd,
                        width: (duration / totalDuration) * 100,
                    });
                }
                
                return { ...task, segments };
            });

            return {
                tasks: tasksWithSegments,
            };
        }
    },
    methods: {
        // Adeudos que siguen pendientes de rebajar para una línea de la orden.
        pendingShortages(item) {
            return (item?.shortages || []).filter(
                (shortage) => Number(shortage.quantity_pending) > 0
            );
        },
        // Adeudos que se cubrieron con un producto sustituto.
        substitutedShortages(item) {
            return (item?.shortages || []).filter(
                (shortage) => Number(shortage.substituted_quantity) > 0
            );
        },
        // Resumen del adeudo de una línea de la orden (componentes y piezas pendientes).
        shortageSummary(item) {
            const shortages = this.pendingShortages(item);

            return 'Adeudo: ' + shortages
                .map(shortage => `${shortage.product?.name || 'Componente'} (${Number(shortage.quantity_pending).toLocaleString('es-MX')})`)
                .join(', ');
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
        printOrder() {
            window.open(route('productions.print', this.sale.id), '_blank');
        },
        selectProduct(product) {
            this.selectedSaleProduct = product;
        },
        testigoMedia(collection) {
            return (this.sale.media || []).filter((file) => file.collection_name === collection);
        },
        uploadTestigo(box, event) {
            const file = (event.target.files || [])[0];
            if (!file) return;

            this.uploadingTestigo = box.type;

            router.post(route('productions.testigos.store', this.sale.id), {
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
                router.delete(route('productions.testigos.destroy', { sale: this.sale.id, media: file.id }), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => ElMessage.success('Testigo eliminado.'),
                    onError: () => ElMessage.error('No se pudo eliminar el testigo.'),
                });
            }).catch(() => {});
        },
        openHistoryModal() {
            if (!this.selectedProduction?.logs) {
                this.fullProductionLogs = [];
                this.historyModalVisible = true;
                return;
            }

            const operatorMap = this.selectedProduction.tasks.reduce((map, task) => {
                if (task.operator) {
                    map[task.operator.id] = task.operator;
                }
                return map;
            }, {});

            this.fullProductionLogs = this.selectedProduction.logs
                .map(log => ({
                    ...log,
                    operator: operatorMap[log.user_id] || { name: 'Operador Desconocido', profile_photo_url: 'https://placehold.co/100x100/EBF4FF/7F9CF5?text=?' }
                }))
                .sort((a, b) => new Date(b.created_at) - new Date(a.created_at));

            this.historyModalVisible = true;
        },
        getPrimaryDetail(contact, type) {
            if (!contact.details) return null;
            const primary = contact.details.find(d => d.type === type && d.is_primary);
            if (primary) return primary.value;
            const first = contact.details.find(d => d.type === type);
            return first ? first.value : null;
        },
        formatDateTime(dateString) {
            const date = new Date(dateString);
            return date.toLocaleString('es-MX', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true }).replace('.', '');
        },
        // Interpreta una fecha YYYY-MM-DD (o ISO) sin desfase de zona horaria.
        parseDateOnly(dateString) {
            const [y, m, d] = String(dateString).split('T')[0].split('-').map(Number);
            return new Date(y, (m || 1) - 1, d || 1);
        },
        openEstimatedFinishModal() {
            this.estimatedFinishForm = {
                estimated_finish_at: this.estimatedFinishAt ? String(this.estimatedFinishAt).slice(0, 10) : null,
                estimated_finish_note: this.estimatedFinishNote ?? '',
            };
            this.estimatedFinishModalVisible = true;
        },
        saveEstimatedFinish() {
            this.estimatedFinishSaving = true;
            const payload = {
                estimated_finish_at: this.estimatedFinishForm.estimated_finish_at || null,
                estimated_finish_note: (this.estimatedFinishForm.estimated_finish_note ?? '').trim() || null,
            };

            router.put(route('productions.updateEstimatedFinish', this.sale.id), payload, {
                preserveScroll: true,
                onSuccess: () => {
                    this.estimatedFinishModalVisible = false;
                    ElMessage.success('Fecha tentativa actualizada correctamente.');
                },
                onError: () => ElMessage.error('No se pudo actualizar la fecha tentativa.'),
                onFinish: () => {
                    this.estimatedFinishSaving = false;
                },
            });
        },
        formatDateOnly(dateString) {
            if (!dateString) return '-';
            return this.parseDateOnly(dateString).toLocaleDateString('es-MX', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            });
        },
        formatDistanceToNowWithLocale(dateString) {
            if (!dateString) return '';
            return formatDistanceToNow(new Date(dateString), { addSuffix: true, locale: es });
        },
        formatRelative(dateString) {
            if (!dateString) return "Sin registro";
            const date = new Date(dateString);
            return formatDistanceToNow(date, { addSuffix: true, locale: es });
        },
        getTaskDuration(start, end) {
            if (!start) return 'N/A';
            const startDate = new Date(start);
            const endDate = end ? new Date(end) : new Date();
            
            const minutes = differenceInMinutes(endDate, startDate);
            if (minutes < 1) return '< 1m';
            if (minutes < 60) return `${minutes}m`;
            
            const hours = Math.floor(minutes / 60);
            const remMinutes = minutes % 60;
            if (hours < 24) return `${hours}h ${remMinutes}m`;

            const days = Math.floor(hours/24);
            return `${days}d ${hours % 24}h`;
        },
        getProductionStatus(saleProduct) {
            const production = this.sale.productions.find(p => p.sale_product_id === saleProduct.id);
            return production ? production.status : 'Pendiente';
        },
        statusTagType(status) {
            const types = {
                'Terminada': 'success', 'En Proceso': 'primary', 'Sin material': 'danger',
                'Pendiente': 'info', 'Pausada': 'warning',
            };
            return types[status] || 'info';
        },
        statusIcon(status) {
            const icons = {
                'Terminada': 'fa-solid fa-check-double', 'En Proceso': 'fa-solid fa-person-digging',
                'Sin material': 'fa-solid fa-circle-exclamation', 'Pendiente': 'fa-regular fa-clock',
                'Pausada': 'fa-solid fa-pause',
            };
            return icons[status] || 'fa-solid fa-question-circle';
        },
        taskStatusRingColor(status) {
            const colors = {
                'Terminada': 'ring-green-500', 'En Proceso': 'ring-blue-500', 'Sin material': 'ring-red-500',
                'Pendiente': 'ring-gray-400', 'Pausada': 'ring-yellow-500',
            };
            return colors[status] || 'ring-gray-400';
        },
        taskStatusColor(status) {
            const colors = {
                'Terminada': 'bg-green-500', 'En Proceso': 'bg-blue-500', 'Sin material': 'bg-red-500',
                'Pendiente': 'bg-gray-400', 'Pausada': 'bg-yellow-500',
            };
            return colors[status] || 'bg-gray-400';
        },
        logTypeBgColor(type) {
            const colors = {
                'pausa': 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300',
                'reanudacion': 'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300',
                'progreso': 'bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300',
                'alerta': 'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300',
            };
            return colors[type] || 'bg-gray-100 text-gray-700 dark:bg-gray-600 dark:text-gray-200';
        },
        logTypeIcon(type) {
            const icons = {
                'pausa': 'fa-pause', 'reanudacion': 'fa-play', 'progreso': 'fa-check',
                'alerta': 'fa-triangle-exclamation',
            };
            return icons[type] || 'fa-info';
        },
        logTypeToStatus(logType, currentStatus) {
            const statusMap = {
                'pausa': 'Pausada',
                'reanudacion': 'En Proceso',
                'alerta': 'Sin material',
                'progreso': 'En Proceso'
            };
            return statusMap[logType] || currentStatus;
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
                    this.$inertia.visit(route('productions.index'))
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
        },
        updateTaskStatus(taskId, newStatus, additionalData = {}) {
            this.isSubmittingTask = true;
            this.$inertia.put(route('production-tasks.updateStatus', taskId), {
                status: newStatus,
                ...additionalData
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    ElMessage.success(`Tarea actualizada a "${newStatus}"`);
                    this.finishTaskModalVisible = false;
                },
                onError: (errors) => {
                    // Muestra el primer error recibido del servidor
                    const errorMessage = Object.values(errors)[0] || 'No se pudo actualizar la tarea.';
                    ElMessage.error(errorMessage);
                },
                onFinish: () => {
                    this.isSubmittingTask = false;
                }
            });
        },
        startTask(task) { this.updateTaskStatus(task.id, 'En Proceso'); },
        resumeTask(task) { this.updateTaskStatus(task.id, 'En Proceso'); },
        
        pauseTask(task) {
            ElMessageBox.prompt(
                'Por favor, ingresa la razón de la pausa. Si ya llevas piezas hechas, puedes anotar también la cantidad (ej. "Ajuste de máquina, 50 piezas hechas"). Esa cantidad es solo informativa y NO modifica el inventario.',
                'Pausar Tarea', {
                confirmButtonText: 'Confirmar Pausa',
                cancelButtonText: 'Cancelar',
                inputType: 'textarea',
                inputPlaceholder: 'Ej: Cambio de herramienta, ajuste de máquina (50 piezas hechas)...',
                inputValidator: (v) => {
                    if (!v || v.trim() === '') return 'La razón de la pausa es obligatoria.';
                    if (v.length > 250) return 'La razón no puede exceder 250 caracteres.';
                    return true;
                },
            }).then(({ value: pause_reason }) => {
                this.updateTaskStatus(task.id, 'Pausada', { pause_reason });
            }).catch(() => ElMessage.info('Acción cancelada'));
        },
        
        reportIssue(task) {
            const quantityToProduce = this.selectedProduction?.quantity_to_produce ?? this.selectedSaleProduct.quantity_to_produce;
            const producedSoFar = this.selectedProduction?.good_units || 0;
            const remainingToProduce = Math.max(0, quantityToProduce - producedSoFar);

             ElMessageBox.confirm(
                `¿Estás seguro de reportar falta de material para la tarea "${task.name}"?`, 'Confirmar Reporte',
                { confirmButtonText: 'Sí, reportar', cancelButtonText: 'Cancelar', type: 'warning' }
            ).then(() => {
                
                if (remainingToProduce > 0) {
                    ElMessageBox.prompt(`Si ya terminaste unidades parciales, ingresa la cantidad (Máximo: ${remainingToProduce}). Si no, ingresa 0. La cantidad se sumará al stock`, 'Unidades Parciales Terminadas', {
                        confirmButtonText: 'Confirmar',
                        cancelButtonText: 'Omitir',
                        inputType: 'number',
                        inputValue: 0,
                        inputValidator: (v) => {
                            if (v === null || v === '') return true;
                            if (v < 0) return 'No puede ser negativo.';
                            if (v > remainingToProduce) return `No puedes exceder el restante (${remainingToProduce}).`;
                            return true;
                        },
                    }).then(({ value: partial_units }) => {
                        this.updateTaskStatus(task.id, 'Sin material', { partial_units: Number(partial_units) });
                    }).catch(() => {
                        this.updateTaskStatus(task.id, 'Sin material', { partial_units: 0 });
                    });
                } else {
                    this.updateTaskStatus(task.id, 'Sin material', { partial_units: 0 });
                }

            }).catch(() => ElMessage.info('Acción cancelada'));
        },

        async finishTask(task) {
            // Identificar si es la última tarea
            const pendingTasks = this.selectedProduction.tasks.filter(t => t.status !== 'Terminada' && t.id !== task.id);
            const isLastTask = pendingTasks.length === 0;

            // La última tarea no puede finalizarse mientras el producto conserve un
            // adeudo sin rebajar ni sustituir. El backend valida lo mismo.
            if (isLastTask && this.selectedPendingShortages.length) {
                ElMessageBox.alert(
                    'Esta es la última tarea del producto y tiene un adeudo pendiente. Rebaja el adeudo desde el catálogo (al registrar la entrada del producto) o sustitúyelo por otro producto componente. Mientras tanto puedes pausar la tarea o reportar falta de material.',
                    'No se puede finalizar',
                    { confirmButtonText: 'Entendido', type: 'warning' }
                );
                return;
            }

            // Validación de tiempos de producción mínimos
            if ((task.status === 'En Proceso' || task.status === 'Pausada') && task.started_at) {
                const startTime = new Date(task.started_at);
                const now = new Date();
                const elapsedTimeMinutes = (now.getTime() - startTime.getTime()) / (1000 * 60);
                const requiredTimeMinutes = task.estimated_time_minutes / 2;

                if (elapsedTimeMinutes < requiredTimeMinutes) {
                    const remainingMinutes = Math.ceil(requiredTimeMinutes - elapsedTimeMinutes);
                    ElMessage.warning(`Aún no puedes finalizar. Debes esperar al menos ${remainingMinutes} minuto(s) más.`);
                    return;
                }
            }

            // Si no es la última tarea, solo actualizar estatus sin preguntar mermas
            if (!isLastTask) {
                this.updateTaskStatus(task.id, 'Terminada');
                return;
            }

            // --- CONFIGURACIÓN DEL NUEVO MODAL ---
            this.currentTaskToFinish = task;
            
            const product = this.selectedSaleProduct.product;
            
            // Reiniciamos el formulario
            this.finishTaskForm = {
                scrap_items: [],
                scrap_reason: '',
            };

            // Lógica para obtener los componentes (directos o heredados del padre)
            let actualComponents = [];
            if (product.components && product.components.length > 0) {
                actualComponents = product.components;
            } else if (product.parent && product.parent.components && product.parent.components.length > 0) {
                actualComponents = product.parent.components;
            }

            // Detectamos si tiene componentes o usamos el producto simple
            if (actualComponents.length > 0) {
                this.finishTaskForm.scrap_items = actualComponents.map(comp => ({
                    product_id: comp.id,
                    name: comp.name,
                    media: comp.media,
                    quantity: 0
                }));
            } else {
                this.finishTaskForm.scrap_items = [{
                    product_id: product.id,
                    name: product.name,
                    media: product.media,
                    quantity: 0
                }];
            }

            // Abrimos nuestro modal
            this.finishTaskModalVisible = true;
        },

        submitFinishTask() {
            // Filtramos solo los items que tengan merma real asignada
            const scrapItemsToReport = this.finishTaskForm.scrap_items
                .filter(item => item.quantity > 0)
                .map(item => ({
                    product_id: item.product_id,
                    quantity: item.quantity
                }));

            // Suma general por si el backend viejo aún requiere la variable "scrap"
            const totalScrap = scrapItemsToReport.reduce((acc, item) => acc + item.quantity, 0);

            const payload = {
                scrap: totalScrap, // Retrocompatibilidad para tu tabla original
                scrap_reason: this.finishTaskForm.scrap_reason,
                scrap_items: scrapItemsToReport // ¡Nuevo arreglo detallado para descontar inventario!
            };

            this.updateTaskStatus(this.currentTaskToFinish.id, 'Terminada', payload);
        }
    }
};
</script>

<style>
.animate-fade-in {
    animation: fadeIn 0.5s ease-in-out;
}

@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>