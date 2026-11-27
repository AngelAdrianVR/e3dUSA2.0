<template>
    <el-dialog
        :model-value="show"
        @update:model-value="$emit('update:show', $event)"
        :title="'Detalles para Facturación - ' + folio"
        width="840px"
        destroy-on-close
    >
        <div v-if="sale" class="pr-2">
            <!-- PESTAÑAS -->
            <div class="flex gap-6 border-b border-gray-200 dark:border-gray-700 mb-4 px-1">
                <button
                    type="button"
                    @click="activeTab = 'fiscal'"
                    class="pb-2 text-sm font-semibold transition-colors"
                    :class="activeTab === 'fiscal' ? 'text-emerald-600 dark:text-emerald-400 border-b-2 border-emerald-600 dark:border-emerald-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                >
                    <i class="fa-solid fa-file-invoice mr-1"></i> Información Fiscal
                </button>
                <button
                    type="button"
                    @click="activeTab = 'sale'"
                    class="pb-2 text-sm font-semibold transition-colors"
                    :class="activeTab === 'sale' ? 'text-indigo-600 dark:text-indigo-400 border-b-2 border-indigo-600 dark:border-indigo-400' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200'"
                >
                    <i class="fa-solid fa-cart-shopping mr-1"></i> Información de la Venta
                </button>
            </div>

            <!-- ================= PESTAÑA: INFORMACIÓN FISCAL ================= -->
            <div v-show="activeTab === 'fiscal'" class="space-y-4 max-h-[72vh] overflow-y-auto">
                <div class="bg-gray-50 dark:bg-slate-800 p-4 rounded-lg text-sm border border-gray-200 dark:border-gray-700 uppercase">
                    <h4 class="text-sm font-bold text-gray-700 dark:text-gray-300 mb-3 border-b border-gray-200 dark:border-gray-700 pb-1">
                        <i class="fa-solid fa-file-invoice mr-2"></i>Información Fiscal
                    </h4>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Razón Social</span>
                            <span class="text-gray-800 dark:text-gray-100 font-medium uppercase">{{ getBusinessName(sale) }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">RFC</span>
                            <span class="text-gray-800 dark:text-gray-100 font-medium uppercase font-mono">{{ getRfc(sale) }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Método de Pago</span>
                            <span class="text-gray-800 dark:text-gray-100">
                                {{ sale.branch?.payment_method || 'No especificado' }}
                                <span v-if="sale.branch?.payment_submethod" class="text-gray-500 dark:text-gray-400">({{ sale.branch.payment_submethod }})</span>
                            </span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Uso de CFDI</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.branch?.cfdi_use || 'No especificado' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Cuenta Bancaria</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.branch?.bank_account || 'No especificada' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Grupo</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.branch?.group_name || 'No especificado' }}</span>
                        </div>
                        <div class="col-span-2">
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold mb-1">Constancia de Situación Fiscal (CSF)</span>
                            <template v-if="csfMedia">
                                <el-image
                                    v-if="isCsfImage"
                                    :src="csfMedia.original_url"
                                    :preview-src-list="[csfMedia.original_url]"
                                    :preview-teleported="true"
                                    fit="cover"
                                    class="size-24 rounded-md border border-gray-200 dark:border-slate-700 cursor-pointer"
                                >
                                    <template #error>
                                        <div class="flex items-center justify-center size-24 text-gray-400">
                                            <i class="fa-solid fa-file-lines text-2xl"></i>
                                        </div>
                                    </template>
                                </el-image>
                                <a v-else :href="csfMedia.original_url" target="_blank" class="text-blue-600 dark:text-blue-400 hover:underline">
                                    <i class="fa-regular fa-file-pdf mr-1"></i> Ver documento
                                </a>
                            </template>
                            <span v-else class="text-gray-500 dark:text-gray-400">No cargada</span>
                        </div>
                    </div>
                </div>

                <p v-if="!fiscalPairs.length" class="text-xs text-gray-500 dark:text-gray-400">
                    Aún no hay folios de pre-factura registrados. Captura un folio abajo para comenzar.
                </p>

                <!-- Cada fila compara la pre-factura con la factura timbrada que le corresponde -->
                <div v-for="(pair, index) in fiscalPairs" :key="'pair-' + index" class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    <!-- Columna izquierda: pre-factura -->
                    <div v-if="pair.preInvoice" class="rounded-lg border p-3 transition-colors"
                        :class="preInvoiceCardClass(pair.preInvoice)">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <span class="text-xs font-bold uppercase text-gray-800 dark:text-gray-100">
                                <i class="fa-solid fa-file-invoice text-indigo-500 mr-1"></i>Pre-factura {{ pair.preInvoice.folio }}
                            </span>
                            <div class="flex items-center gap-1">
                                <el-tag size="small" :type="documentStatusType(pair.preInvoice.status)" effect="plain">
                                    {{ documentStatusLabel(pair.preInvoice.status) }}
                                </el-tag>
                                <button v-if="canUploadInvoiceFiles" type="button" title="Eliminar folio de pre-factura"
                                    class="text-gray-400 hover:text-red-500 px-1" @click.stop="deleteInvoiceDocument(pair.preInvoice)">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <template v-for="kind in ['pdf', 'xml']" :key="'pre-' + pair.preInvoice.id + '-' + kind">
                            <div class="rounded border border-gray-200 dark:border-slate-700 px-2 py-1.5 mb-1 last:mb-0 bg-white/60 dark:bg-slate-900/40">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i :class="filesForDocument(pair.preInvoice, kind).length ? 'fa-solid fa-circle-check text-emerald-500' : 'fa-regular fa-circle text-gray-300 dark:text-gray-600'"></i>
                                        <span class="text-[11px] font-bold uppercase text-gray-700 dark:text-gray-300">{{ kind === 'pdf' ? 'PDF' : 'XML' }}</span>
                                        <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ filesForDocument(pair.preInvoice, kind).length ? `${filesForDocument(pair.preInvoice, kind).length} archivo(s)` : 'Sin archivo' }}
                                        </span>
                                    </div>
                                </div>
                                <FileDropzone
                                    v-if="canUploadInvoiceFiles && (allowMultipleInvoiceFiles || !filesForDocument(pair.preInvoice, kind).length)"
                                    class="mt-1.5"
                                    :accept="kind === 'pdf' ? '.pdf,application/pdf' : '.xml,text/xml,application/xml'"
                                    :multiple="allowMultipleInvoiceFiles"
                                    :disabled="uploadingFile !== null"
                                    :busy="uploadingFile === (pair.preInvoice.type + '-' + pair.preInvoice.id + '-' + kind)"
                                    :label="`Subir ${kind === 'pdf' ? 'PDF' : 'XML'}`"
                                    hint="Arrastra aquí o haz clic para seleccionar"
                                    @files="sendInvoiceFiles(kind, $event, pair.preInvoice.type, pair.preInvoice.id)"
                                />
                                <ul v-if="filesForDocument(pair.preInvoice, kind).length" class="mt-1 space-y-1">
                                    <li v-for="file in filesForDocument(pair.preInvoice, kind)" :key="file.id" class="flex items-center justify-between gap-2">
                                        <a :href="file.original_url" target="_blank"
                                            class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate"
                                            :title="file.file_name">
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
                        </template>

                        <!-- Estado de la revisión de este folio -->
                        <div v-if="pair.preInvoice.status === 'Cambios solicitados'"
                            class="bg-amber-100/70 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-500/60 rounded p-2 text-[11px] mt-2 space-y-1 text-amber-800 dark:text-amber-200">
                            <p>
                                <span class="font-bold uppercase">Motivo del cambio:</span>
                                {{ pair.preInvoice.review_reason || 'Sin motivo registrado' }}
                            </p>
                            <p>
                                Solicitado por {{ pair.preInvoice.reviewed_by_name || 'N/A' }} el {{ formatDateTime(pair.preInvoice.reviewed_at) }}
                            </p>
                            <div v-if="evidenceForDocument(pair.preInvoice).length">
                                <span class="font-bold uppercase">Evidencia:</span>
                                <div class="flex flex-wrap gap-2 mt-1">
                                    <el-image
                                        v-for="file in evidenceForDocument(pair.preInvoice)"
                                        :key="file.id"
                                        :src="file.original_url"
                                        :preview-src-list="evidenceForDocument(pair.preInvoice).map((item) => item.original_url)"
                                        :initial-index="evidenceForDocument(pair.preInvoice).findIndex((item) => item.id === file.id)"
                                        :preview-teleported="true"
                                        fit="cover"
                                        class="size-16 rounded border border-amber-300 dark:border-amber-700 cursor-pointer"
                                    />
                                </div>
                            </div>
                        </div>
                        <p v-else-if="pair.preInvoice.status === 'Aceptada'" class="text-[11px] text-blue-700 dark:text-blue-300 mt-2">
                            Aceptada por {{ pair.preInvoice.reviewed_by_name || 'N/A' }} el {{ formatDateTime(pair.preInvoice.reviewed_at) }}.
                        </p>
                        <p v-else-if="pair.preInvoice.status === 'Timbrado solicitado'" class="text-[11px] text-emerald-700 dark:text-emerald-300 mt-2">
                            Timbrado solicitado por {{ pair.preInvoice.stamping_requested_by_name || 'N/A' }} el {{ formatDateTime(pair.preInvoice.stamping_requested_at) }}.
                        </p>
                        <p v-else class="text-[11px] text-gray-500 dark:text-gray-400 mt-2">
                            El vendedor puede aceptar, solicitar cambios o timbrado desde los detalles de la orden.
                        </p>
                    </div>

                    <div v-else class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3 text-xs text-gray-500 dark:text-gray-400 flex items-center justify-center text-center">
                        No existe pre-factura
                    </div>

                    <!-- Columna derecha: factura timbrada -->
                    <div v-if="pair.invoice" class="rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-slate-700/40 p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <span class="text-xs font-bold uppercase text-gray-800 dark:text-gray-100">
                                <i class="fa-solid fa-file-invoice-dollar text-emerald-500 mr-1"></i>Factura {{ pair.invoice.folio }}
                            </span>
                            <div class="flex items-center gap-1">
                                <el-tag v-if="!pair.invoice.pre_invoice_document_id" size="small" type="info" effect="plain">
                                    Sin pre-factura
                                </el-tag>
                                <button v-if="canUploadInvoiceFiles" type="button" title="Eliminar folio de factura"
                                    class="text-gray-400 hover:text-red-500 px-1" @click.stop="deleteInvoiceDocument(pair.invoice)">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <template v-for="kind in ['pdf', 'xml']" :key="'inv-' + pair.invoice.id + '-' + kind">
                            <div class="rounded border border-gray-200 dark:border-slate-700 px-2 py-1.5 mb-1 last:mb-0 bg-white dark:bg-slate-900">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i :class="filesForDocument(pair.invoice, kind).length ? 'fa-solid fa-circle-check text-emerald-500' : 'fa-regular fa-circle text-gray-300 dark:text-gray-600'"></i>
                                        <span class="text-[11px] font-bold uppercase text-gray-700 dark:text-gray-300">{{ kind === 'pdf' ? 'PDF' : 'XML' }}</span>
                                        <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ filesForDocument(pair.invoice, kind).length ? `${filesForDocument(pair.invoice, kind).length} archivo(s)` : 'Sin archivo' }}
                                        </span>
                                    </div>
                                </div>
                                <FileDropzone
                                    v-if="canUploadInvoiceFiles && (allowMultipleInvoiceFiles || !filesForDocument(pair.invoice, kind).length)"
                                    class="mt-1.5"
                                    :accept="kind === 'pdf' ? '.pdf,application/pdf' : '.xml,text/xml,application/xml'"
                                    :multiple="allowMultipleInvoiceFiles"
                                    :disabled="uploadingFile !== null"
                                    :busy="uploadingFile === (pair.invoice.type + '-' + pair.invoice.id + '-' + kind)"
                                    :label="`Subir ${kind === 'pdf' ? 'PDF' : 'XML'}`"
                                    hint="Arrastra aquí o haz clic para seleccionar"
                                    @files="sendInvoiceFiles(kind, $event, pair.invoice.type, pair.invoice.id)"
                                />
                                <ul v-if="filesForDocument(pair.invoice, kind).length" class="mt-1 space-y-1">
                                    <li v-for="file in filesForDocument(pair.invoice, kind)" :key="file.id" class="flex items-center justify-between gap-2">
                                        <a :href="file.original_url" target="_blank"
                                            class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate"
                                            :title="file.file_name">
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
                        </template>
                    </div>

                    <div v-else-if="pair.preInvoice" class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            <i class="fa-solid fa-file-circle-xmark mr-1"></i>
                            No hay factura timbrada aún, registra un folio
                        </p>
                        <div v-if="canUploadInvoiceFiles" class="flex gap-2 mt-2">
                            <el-input
                                v-model="invoiceFolioInputs[pair.preInvoice.id]"
                                size="small"
                                placeholder="Folio de la factura timbrada"
                                @keyup.enter="registerInvoice(pair.preInvoice)"
                            />
                            <el-button size="small" type="primary"
                                :loading="registeringInvoiceKey === 'pre-' + pair.preInvoice.id"
                                @click="registerInvoice(pair.preInvoice)">
                                Registrar
                            </el-button>
                        </div>
                        <p v-else class="text-[11px] text-gray-400 dark:text-gray-500 mt-1">
                            Solo el personal de facturas puede registrar el folio.
                        </p>
                    </div>

                    <div v-else class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3"></div>
                </div>

                <!-- Factura sin pre-factura -->
                <!-- <div v-if="canUploadInvoiceFiles" class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3">
                    <p class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-2">
                        <i class="fa-solid fa-plus mr-1"></i>Registrar factura timbrada sin pre-factura
                    </p>
                    <div class="flex gap-2">
                        <el-input
                            v-model="unrelatedInvoiceFolio"
                            size="small"
                            placeholder="Folio de la factura timbrada"
                            @keyup.enter="registerUnrelatedInvoice"
                        />
                        <el-button size="small" type="primary"
                            :loading="registeringInvoiceKey === 'unrelated'"
                            @click="registerUnrelatedInvoice">
                            Agregar factura
                        </el-button>
                    </div>
                </div> -->

                <!-- Archivos sin folio asignado -->
                <div v-if="unassignedMedia.length"
                    class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-2">
                    <span class="text-[11px] font-bold uppercase text-gray-500">Archivos sin folio asignado</span>
                    <ul class="mt-1 space-y-1">
                        <li v-for="file in unassignedMedia" :key="file.id" class="flex items-center justify-between gap-2">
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

                <!-- Captura de folios -->
                <form @submit.prevent="submitUpdate" class="bg-indigo-50 dark:bg-indigo-900/10 p-4 rounded-lg border border-indigo-100 dark:border-indigo-900">
                    <h4 class="text-sm font-bold text-indigo-800 dark:text-indigo-300 mb-2">Folios de Pre-factura</h4>
                    <p class="text-xs text-indigo-600 dark:text-indigo-400 mb-3">
                        Escribe el folio y presiona 'Enter'. Cada folio genera su propia tarjeta para subir archivos y registrar su factura timbrada.
                    </p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">Folios Pre-factura (Externa)</label>
                            <el-select
                                v-model="folios.pre_invoice"
                                multiple
                                filterable
                                allow-create
                                default-first-option
                                :reserve-keyword="false"
                                placeholder="Escribe y presiona Enter..."
                                class="!w-full"
                                no-data-text="Escribe un folio y presiona Enter"
                            >
                            </el-select>
                            <span v-if="form.errors.pre_invoice_folio" class="text-red-500 text-xs mt-1">{{ form.errors.pre_invoice_folio }}</span>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1 block">Folios Factura Timbrada</label>
                            <el-select
                                v-model="folios.stamped_invoice"
                                multiple
                                filterable
                                allow-create
                                default-first-option
                                :reserve-keyword="false"
                                placeholder="Escribe y presiona Enter..."
                                class="!w-full"
                                no-data-text="Escribe un folio y presiona Enter"
                            >
                            </el-select>
                            <span v-if="form.errors.stamped_invoice_folio" class="text-red-500 text-xs mt-1">{{ form.errors.stamped_invoice_folio }}</span>
                        </div>
                    </div>

                    <p v-if="!canUploadInvoiceFiles" class="text-[11px] text-gray-500 dark:text-gray-400 mt-3">
                        Solo el personal encargado de facturas puede subir archivos y registrar folios.
                    </p>
                    <p v-else-if="!allowMultipleInvoiceFiles" class="text-[11px] text-gray-500 dark:text-gray-400 mt-3">
                        La carga de múltiples archivos por folio está deshabilitada en Configuraciones.
                    </p>
                </form>
            </div>

            <!-- ================= PESTAÑA: INFORMACIÓN DE LA VENTA ================= -->
            <div v-show="activeTab === 'sale'" class="space-y-4 max-h-[72vh] overflow-y-auto">
                <div class="bg-gray-50 dark:bg-slate-800 p-4 rounded-lg text-sm border border-gray-200 dark:border-gray-700 space-y-3 uppercase">
                    <h4 class="text-sm font-bold text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700 pb-1">
                        <i class="fa-solid fa-cart-shopping mr-2"></i>Información de la Venta
                    </h4>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Tipo de flete</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.freight_option || 'No especificado' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Costo de flete</span>
                            <span class="text-gray-800 dark:text-gray-100">${{ formatCurrency(sale.freight_cost) }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">OC (Orden de Compra Cliente)</span>
                            <span class="text-indigo-600 dark:text-indigo-400 font-medium uppercase">{{ sale.oce_name || 'No proporcionada' }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Monto Total de Venta</span>
                            <span class="text-emerald-600 dark:text-emerald-400 font-bold">${{ formatCurrency(sale.total_amount) }}</span>
                        </div>
                        <div v-if="sale.user?.name">
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Vendedor</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.user.name }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Sucursal/Alias Orig.</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.branch?.name }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Costo de Herramental</span>
                            <span v-if="toolingCostText" class="text-amber-600 dark:text-amber-400 font-bold">{{ toolingCostText }}</span>
                            <span v-else class="text-amber-600 dark:text-amber-400 font-bold">Sin costo de herramental</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Fecha de creación</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ formatDate(sale.created_at) }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">OCE</span>
                            <span class="text-gray-800 dark:text-gray-100">{{ sale.oce_name }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Estatus de OCE</span>
                            <span class="text-amber-600 dark:text-amber-400 font-bold">{{ sale.oce_status || 'No especificado' }}</span>
                        </div>
                    </div>

                    <!-- Archivos de OCE -->
                    <div v-if="oceMediaFiles.length" class="mt-4 border-t border-gray-200 dark:border-gray-700 pt-3">
                        <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold mb-2">Archivos de OCE (Orden de Compra externa)</span>
                        <div class="grid grid-cols-2 gap-2">
                            <FileView v-for="file in oceMediaFiles" :key="file.id" :file="file" />
                        </div>
                    </div>

                    <!-- Datos para factura -->
                    <div class="mt-4 border-t border-gray-200 dark:border-gray-700 pt-3 space-y-3">
                        <div>
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Datos para Pie de Factura</span>
                            <div class="bg-gray-100 dark:bg-gray-900 p-3 rounded mt-2 border border-gray-200 dark:border-gray-700">
                                <div class="text-gray-800 dark:text-gray-200 uppercase font-mono text-xs whitespace-pre-line">
                                    <p>{{ stripHtml(sale.invoice_footer) || 'No especificado' }}</p>
                                </div>
                            </div>
                        </div>

                        <div v-if="sale.invoice_observations">
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Observaciones de Facturación</span>
                            <div class="bg-amber-50 dark:bg-amber-900/20 p-3 rounded mt-2 border border-amber-200 dark:border-amber-800">
                                <div class="text-amber-800 dark:text-amber-200 uppercase font-mono text-xs whitespace-pre-line">
                                    <p>{{ stripHtml(sale.invoice_observations) }}</p>
                                </div>
                            </div>
                        </div>

                        <div v-if="sale.notes">
                            <span class="text-gray-500 dark:text-gray-400 block text-xs uppercase font-bold">Notas Generales</span>
                            <div class="bg-gray-100 dark:bg-gray-900 p-3 rounded mt-2 border border-gray-200 dark:border-gray-700">
                                <div class="text-gray-800 dark:text-gray-200 uppercase font-mono text-xs whitespace-pre-line">
                                    <p>{{ stripHtml(sale.notes) }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Productos -->
                <div class="bg-gray-50 dark:bg-slate-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <h4 class="text-sm font-bold text-gray-700 dark:text-gray-300 mb-2 border-b border-gray-200 dark:border-gray-700 pb-1">Productos a Facturar</h4>
                    <div class="max-h-72 overflow-y-auto pr-2">
                        <table class="w-full text-xs text-left">
                            <thead class="text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-slate-900 sticky top-0 z-10">
                                <tr>
                                    <th class="p-2 font-medium rounded-l-md w-16">Imagen</th>
                                    <th class="p-2 font-medium">Descripción</th>
                                    <th class="p-2 font-medium text-center">Cantidad</th>
                                    <th class="p-2 font-medium rounded-r-md text-right">Precio U.</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="item in sale.sale_products" :key="item.id" class="hover:bg-gray-50 dark:hover:bg-slate-800">
                                    <td class="p-2">
                                        <el-image
                                            v-if="getDisplayProduct(item).media?.length"
                                            style="width: 40px; height: 40px; border-radius: 4px;"
                                            :src="getDisplayProduct(item).media[0].original_url"
                                            :zoom-rate="1.2"
                                            :max-scale="7"
                                            :min-scale="0.2"
                                            :preview-src-list="getDisplayProduct(item).media[0].original_url ? [getDisplayProduct(item).media[0].original_url] : []"
                                            :initial-index="0"
                                            fit="cover"
                                            hide-on-click-modal
                                        />
                                        <div v-else class="w-10 h-10 bg-gray-200 dark:bg-gray-700 rounded flex items-center justify-center text-gray-400">
                                            <i class="fa-solid fa-image"></i>
                                        </div>
                                    </td>
                                    <td class="p-2 text-gray-800 dark:text-gray-200 uppercase">
                                        {{ getDisplayProduct(item).name || 'Producto Desconocido' }}
                                        <div v-if="getDisplayProduct(item).material" class="mt-1">
                                            <el-tag size="small" type="warning" effect="plain" class="!text-[10px]">
                                                Material: {{ getDisplayProduct(item).material }}
                                            </el-tag>
                                        </div>
                                        <div v-if="isMuestraProduct(item)" class="mt-1">
                                            <el-tag size="small" type="success" effect="plain" class="!text-[10px]">
                                                <i class="fa-solid fa-gift mr-1"></i> Muestra/Regalo
                                            </el-tag>
                                        </div>
                                    </td>
                                    <td class="p-2 text-gray-600 dark:text-gray-400 text-center">{{ item.quantity }} pzas</td>
                                    <td class="p-2 text-gray-600 dark:text-gray-400 text-right">${{ formatCurrency(item.price) }}</td>
                                </tr>
                                <tr v-if="!sale.sale_products?.length">
                                    <td colspan="4" class="p-4 text-center text-gray-400 italic">No hay productos en esta OV.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <template #footer>
            <span class="dialog-footer">
                <el-button @click="$emit('update:show', false)">Cerrar</el-button>
                <el-button v-if="activeTab === 'fiscal'" type="primary" @click="submitUpdate" :loading="form.processing">
                    Guardar Folios
                </el-button>
            </span>
        </template>
    </el-dialog>
</template>

<script>
import FileView from "@/Components/MyComponents/FileView.vue";
import FileDropzone from "@/Components/MyComponents/FileDropzone.vue";
import { useForm, router } from "@inertiajs/vue3";
import { ElMessage, ElMessageBox } from 'element-plus';

export default {
    name: 'SaleDetailsModal',
    components: { FileView, FileDropzone },
    props: {
        show: Boolean,
        sale: Object,
    },
    emits: ['update:show', 'saved', 'sale-updated'],
    computed: {
        oceMediaFiles() {
            return (this.sale?.media || []).filter(m => m.collection_name === 'oce_media');
        },
        // Documentos de facturación: cada folio (pre-factura o factura timbrada)
        // es independiente y agrupa sus propios archivos.
        invoiceDocuments() {
            return this.sale?.invoice_documents || [];
        },
        preInvoiceDocuments() {
            return [...this.invoiceDocuments.filter(d => d.type === 'pre_invoice')].sort((a, b) => a.id - b.id);
        },
        stampedInvoiceDocuments() {
            return [...this.invoiceDocuments.filter(d => d.type === 'invoice')].sort((a, b) => a.id - b.id);
        },
        // Empareja cada pre-factura con su factura timbrada. Las facturas
        // registradas sin vínculo se emparejan por orden (compatibilidad) y las
        // que sobran se muestran del lado derecho con "No existe pre-factura".
        fiscalPairs() {
            const used = new Set();
            const pairs = this.preInvoiceDocuments.map((preInvoice) => {
                let invoice = this.stampedInvoiceDocuments.find(
                    (doc) => doc.pre_invoice_document_id === preInvoice.id
                );

                if (!invoice) {
                    invoice = this.stampedInvoiceDocuments.find(
                        (doc) => !doc.pre_invoice_document_id && !doc.is_independent && !used.has(doc.id)
                    );
                }

                if (invoice) used.add(invoice.id);

                return { preInvoice, invoice: invoice ?? null };
            });

            this.stampedInvoiceDocuments
                .filter((doc) => !used.has(doc.id))
                .forEach((invoice) => pairs.push({ preInvoice: null, invoice }));

            return pairs;
        },
        mediaFiles() {
            return this.sale?.media || [];
        },
        // Archivos que quedaron sin folio (cargas anteriores o sin folio registrado).
        unassignedMedia() {
            return this.mediaFiles.filter(file => !file.custom_properties?.folio);
        },
        canUploadInvoiceFiles() {
            return this.$page.props.auth.user?.permissions?.includes('Crear facturas') ?? false;
        },
        allowMultipleInvoiceFiles() {
            return this.$page.props.settings?.allow_multiple_invoice_files ?? true;
        },
        toolingCostText() {
            const value = this.sale?.quote?.tooling_cost ?? this.sale?.tooling_cost;

            return value !== null && value !== undefined && String(value).trim() !== ''
                ? String(value)
                : '';
        },
        csfMedia() {
            return (this.sale?.branch?.media || []).find(m => m.collection_name === 'csf') || null;
        },
        isCsfImage() {
            const media = this.csfMedia;
            if (!media) return false;
            if (media.mime_type) return String(media.mime_type).startsWith('image/');
            const name = media.file_name || '';
            const ext = name.split('.').pop().toLowerCase();
            return ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext);
        },
        // Folio de la orden (OM- para las órdenes de muestra/regalo)
        folio() {
            if (!this.sale) return '';
            return (this.sale.type === 'muestra' ? 'OM-' : 'OV-') + this.sale.id;
        },
    },
    data() {
        return {
            activeTab: 'fiscal',
            // Arrays temporales para el manejo visual múltiple en Element Plus
            folios: {
                pre_invoice: [],
                stamped_invoice: []
            },
            form: useForm({
                pre_invoice_folio: '',
                stamped_invoice_folio: '',
            }),
            // Objeto para trackear el toggle padre/variante por saleProduct.id
            parentToggles: {},
            // Tipo de archivo que se está subiendo
            uploadingFile: null,
            // Folio de factura que se captura para cada pre-factura
            invoiceFolioInputs: {},
            unrelatedInvoiceFolio: '',
            registeringInvoiceKey: null,
        };
    },
    watch: {
        sale: {
            immediate: true,
            handler(newVal, oldVal) {
                if (newVal) {
                    // Si se actualizó la misma venta (p. ej. al subir un archivo de factura),
                    // conservamos los folios capturados por el usuario.
                    if (oldVal && oldVal.id === newVal.id) return;

                    this.applyFoliosFromSale(newVal);

                    this.parentToggles = {};
                    this.invoiceFolioInputs = {};
                    this.unrelatedInvoiceFolio = '';
                }
            }
        }
    },
    methods: {
        // --- MÉTODOS DE HERENCIA RAZÓN SOCIAL/RFC ---
        applyFoliosFromSale(sale) {
            this.folios.pre_invoice = sale?.pre_invoice_folio
                ? sale.pre_invoice_folio.split(',').map(s => s.trim()).filter(s => s)
                : [];
            this.folios.stamped_invoice = sale?.stamped_invoice_folio
                ? sale.stamped_invoice_folio.split(',').map(s => s.trim()).filter(s => s)
                : [];
        },
        getBusinessName(sale) {
            if (!sale || !sale.branch) return 'N/A';
            if (sale.branch.business_name) return sale.branch.business_name;
            if (sale.branch.parent && sale.branch.parent.business_name) return sale.branch.parent.business_name;
            return sale.branch.parent?.name || sale.branch.name || 'N/A';
        },
        getRfc(sale) {
            if (!sale || !sale.branch) return 'Sin RFC';
            if (sale.branch.rfc) return sale.branch.rfc;
            if (sale.branch.parent && sale.branch.parent.rfc) return sale.branch.parent.rfc;
            return 'Sin RFC';
        },
        // --- TOGGLE PRODUCTO PADRE / VARIANTE ---
        getDisplayProduct(saleProductItem) {
            if (!saleProductItem || !saleProductItem.product) return {};
            if (!this.parentToggles[saleProductItem.id] && saleProductItem.product.parent) {
                return saleProductItem.product.parent;
            }
            return saleProductItem.product;
        },
        toggleParentView(saleProductId) {
            this.parentToggles[saleProductId] = !this.parentToggles[saleProductId];
            this.parentToggles = { ...this.parentToggles };
        },
        isMuestraProduct(saleProductItem) {
            return this.getDisplayProduct(saleProductItem)?.product_type === 'Muestra';
        },
        formatCurrency(value) {
            return parseFloat(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        // --- ARCHIVOS POR FOLIO ---
        sendInvoiceFiles(kind, files, invoiceKind, documentId) {
            if (!Array.isArray(files)) {
                files = Array.from(files || []);
            }

            if (!files.length) return;

            const prefix = invoiceKind === 'pre_invoice' ? 'pre_invoice_' : 'invoice_';
            const field = prefix + (kind === 'pdf' ? 'pdf' : 'xml');
            this.uploadingFile = `${invoiceKind}-${documentId}-${kind}`;

            router.post(route('sales.invoice-media', this.sale.id), {
                [field]: files,
                invoice_kind: invoiceKind,
                document_id: documentId,
            }, {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    this.syncSaleFromPage(page);
                    this.$emit('saved');
                    ElMessage.success(
                        invoiceKind === 'pre_invoice'
                            ? 'Archivo(s) de pre-factura adjuntados correctamente.'
                            : 'Archivo(s) de factura adjuntados correctamente.'
                    );
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo subir el archivo.'),
                onFinish: () => {
                    this.uploadingFile = null;
                },
            });
        },
        filesForDocument(document, kind) {
            const collection = `${document.type}_${kind}`;

            return this.mediaFiles.filter((file) =>
                file.collection_name === collection
                && (file.custom_properties?.folio || null) === document.folio
            );
        },
        evidenceForDocument(document) {
            return this.mediaFiles.filter((file) =>
                file.collection_name === 'pre_invoice_review_evidence'
                && (file.custom_properties?.folio || null) === document.folio
            );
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
        preInvoiceCardClass(document) {
            if (document.status === 'Cambios solicitados') {
                return 'border-amber-400 dark:border-amber-500/70 bg-amber-50 dark:bg-amber-900/20';
            }

            if (document.status === 'Aceptada') {
                return 'border-blue-400 dark:border-blue-500/70 bg-blue-50 dark:bg-blue-900/20';
            }

            if (document.status === 'Timbrado solicitado') {
                return 'border-emerald-400 dark:border-emerald-500/70 bg-emerald-50 dark:bg-emerald-900/20';
            }

            return 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900';
        },
        registerInvoice(preInvoice) {
            if (!this.canUploadInvoiceFiles) return;

            const folio = (this.invoiceFolioInputs[preInvoice.id] || '').trim();

            if (!folio) {
                ElMessage.warning('Escribe el folio de la factura timbrada.');
                return;
            }

            this.createInvoiceDocument(folio, preInvoice.id, 'pre-' + preInvoice.id);
        },
        registerUnrelatedInvoice() {
            if (!this.canUploadInvoiceFiles) return;

            const folio = this.unrelatedInvoiceFolio.trim();

            if (!folio) {
                ElMessage.warning('Escribe el folio de la factura timbrada.');
                return;
            }

            this.createInvoiceDocument(folio, null, 'unrelated');
        },
        createInvoiceDocument(folio, preInvoiceDocumentId, loadingKey) {
            this.registeringInvoiceKey = loadingKey;

            router.post(route('billing.invoice-documents.store', this.sale.id), {
                folio,
                pre_invoice_document_id: preInvoiceDocumentId,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: async (page) => {
                    // Se conserva el nuevo folio en el selector para que un guardado
                    // posterior no elimine la factura recién registrada.
                    if (!this.folios.stamped_invoice.includes(folio)) {
                        this.folios.stamped_invoice.push(folio);
                    }

                    if (loadingKey === 'unrelated') {
                        this.unrelatedInvoiceFolio = '';
                    } else {
                        this.invoiceFolioInputs = {};
                    }

                    await this.syncSaleFromPage(page);
                    this.$emit('saved');
                    ElMessage.success('Folio de factura timbrada registrado.');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo registrar el folio.'),
                onFinish: () => {
                    this.registeringInvoiceKey = null;
                },
            });
        },
        deleteInvoiceDocument(document) {
            if (!this.canUploadInvoiceFiles) return;

            const isPreInvoice = document.type === 'pre_invoice';
            const label = isPreInvoice ? 'Pre-factura' : 'Factura';

            ElMessageBox.confirm(
                `¿Eliminar ${label.toLowerCase()} ${document.folio}? También se eliminarán sus archivos PDF/XML y la evidencia de revisión.`,
                `Eliminar ${label}`,
                {
                    confirmButtonText: 'Eliminar',
                    cancelButtonText: 'Cancelar',
                    type: 'warning',
                }
            ).then(async () => {
                try {
                    // Se envía el tipo para que el servidor valide que el folio
                    // eliminado es exactamente el seleccionado.
                    const { data } = await window.axios.delete(
                        route('billing.invoice-documents.destroy', {
                            sale: this.sale.id,
                            document: document.id,
                        }),
                        { data: { type: document.type } },
                    );

                    // Se quita del selector para que un guardado posterior no lo recree.
                    const folios = isPreInvoice ? this.folios.pre_invoice : this.folios.stamped_invoice;
                    const index = folios.indexOf(document.folio);

                    if (index > -1) folios.splice(index, 1);

                    // El modal se actualiza con el estado exacto devuelto por el servidor.
                    if (data?.sale) {
                        this.$emit('sale-updated', data.sale);
                    } else {
                        await this.syncSaleFromPage({ props: {} });
                    }

                    this.$emit('saved');
                    ElMessage.success(data?.message ?? `${label} ${document.folio} eliminada.`);
                } catch (error) {
                    ElMessage.error(
                        error?.response?.data?.message
                        ?? 'No se pudo eliminar el folio.'
                    );
                }
            }).catch(() => {});
        },
        deleteInvoiceFile(file) {
            ElMessageBox.confirm(`¿Eliminar el archivo "${file.file_name}"?`, 'Eliminar archivo', {
                confirmButtonText: 'Eliminar',
                cancelButtonText: 'Cancelar',
                type: 'warning',
            }).then(() => {
                router.delete(route('sales.invoice-media.destroy', { sale: this.sale.id, media: file.id }), {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: (page) => {
                        this.syncSaleFromPage(page);
                        this.$emit('saved');
                        ElMessage.success('Archivo eliminado.');
                    },
                    onError: () => ElMessage.error('No se pudo eliminar el archivo.'),
                });
            }).catch(() => {});
        },
        async syncSaleFromPage(page, overrides = {}) {
            // Se consultan los datos actualizados para conservar el modal sincronizado
            // aunque la orden ya no aparezca en las tablas del dashboard.
            try {
                const { data } = await window.axios.get(route('billing.sale-details', this.sale.id));
                const updated = { ...data, ...overrides };

                this.$emit('sale-updated', updated);

                return updated;
            } catch {
                const fallback = { ...this.sale, ...overrides };

                this.$emit('sale-updated', fallback);

                return fallback;
            }
        },
        stripHtml(value) {
            if (!value) return '';
            const withBreaks = String(value)
                .replace(/<br\s*\/?>/gi, '\n')
                .replace(/<\/(p|div|li|h[1-6])>/gi, '\n');
            const element = document.createElement('div');
            element.innerHTML = withBreaks;
            return (element.textContent || '').replace(/\n{3,}/g, '\n\n').trim();
        },
        formatDateTime(value) {
            if (!value) return 'N/A';
            return new Date(value).toLocaleString('es-MX', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        },
        formatDate(value) {
            if (!value) return 'N/A';
            return new Date(value).toLocaleString('es-MX', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        },
        submitUpdate() {
            // Unimos el array de nuevo en una sola cadena separada por comas para enviarla al controlador
            this.form.pre_invoice_folio = this.folios.pre_invoice.join(', ');
            this.form.stamped_invoice_folio = this.folios.stamped_invoice.join(', ');

            this.form.put(route('billing.update-folios', this.sale.id), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: async (page) => {
                    // El modal permanece abierto: al refrescar la orden aparecen las
                    // tarjetas de cada folio recién capturado. Los folios ya
                    // registrados se conservan (se eliminan solo con el basurero).
                    const updated = await this.syncSaleFromPage(page);

                    this.applyFoliosFromSale(updated);
                    this.$emit('saved');
                    ElMessage.success('Folios guardados. Ya puedes subir los archivos de cada folio.');
                },
            });
        }
    }
}
</script>
