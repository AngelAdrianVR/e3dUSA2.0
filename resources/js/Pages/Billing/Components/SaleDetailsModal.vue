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

                <!-- ================= SOLICITUDES DE CANCELACIÓN ================= -->
                <div v-if="cancellationRequests.length" class="space-y-3">
                    <div v-for="request in cancellationRequests" :key="'cancellation-' + request.id"
                        class="rounded-lg border-2 p-3 space-y-2"
                        :class="request.status === 'Pendiente'
                            ? 'border-red-400 dark:border-red-500 bg-red-50 dark:bg-red-900/20'
                            : 'border-emerald-300 dark:border-emerald-600 bg-emerald-50 dark:bg-emerald-900/20'">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase text-gray-800 dark:text-gray-100">
                                <i class="fa-solid fa-file-circle-xmark text-red-500 mr-1"></i>
                                Solicitud de cancelación · Factura {{ request.folio }}
                            </span>
                            <div class="flex items-center gap-2">
                                <el-tag size="small" :type="request.status === 'Pendiente' ? 'danger' : 'success'" effect="plain">
                                    {{ request.status }}
                                </el-tag>
                                <button v-if="request.status !== 'Pendiente'" type="button" @click="toggleCancellation(request)"
                                    class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.08em] text-white shadow-sm transition-colors hover:bg-emerald-700">
                                    <i class="fa-solid" :class="isCancellationExpanded(request) ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                    {{ isCancellationExpanded(request) ? 'Ver menos' : 'Ver más...' }}
                                </button>
                            </div>
                        </div>

                        <div v-show="isCancellationExpanded(request)" class="space-y-2">

                        <div class="grid grid-cols-2 gap-2 text-[11px] uppercase">
                            <div>
                                <span class="text-gray-500 dark:text-gray-400 block font-bold">CTE</span>
                                <span class="text-gray-800 dark:text-gray-100">{{ request.cte || 'N/A' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-500 dark:text-gray-400 block font-bold">Sustituida Por</span>
                                <span class="text-gray-800 dark:text-gray-100 font-mono">{{ request.replacement_folio || 'N/A' }}</span>
                            </div>
                            <div class="col-span-2">
                                <span class="text-gray-500 dark:text-gray-400 block font-bold">Se Cancelará Por</span>
                                <span class="text-gray-800 dark:text-gray-100">
                                    <span class="font-mono font-bold">{{ request.reason_code }}</span>
                                    · {{ request.reason_label }}
                                </span>
                            </div>
                            <div v-if="request.notes" class="col-span-2">
                                <span class="text-gray-500 dark:text-gray-400 block font-bold">Anotaciones Adicionales</span>
                                <span class="text-gray-800 dark:text-gray-100 whitespace-pre-line">{{ request.notes }}</span>
                            </div>
                            <div class="col-span-2">
                                <span class="text-gray-500 dark:text-gray-400 block font-bold">Solicitada</span>
                                <span class="text-gray-800 dark:text-gray-100">
                                    {{ request.requested_by_name || 'N/A' }} el {{ formatDateTime(request.requested_at) }}
                                </span>
                            </div>
                        </div>

                        <div class="text-[11px] uppercase">
                            <span class="text-gray-500 dark:text-gray-400 block font-bold">Aviso oficial de cancelación</span>
                            <a href="https://share.google/yy3ZlxVT09tKFIX0U" target="_blank" rel="noopener noreferrer"
                                class="font-bold text-blue-600 dark:text-blue-400 underline break-all">
                                https://share.google/yy3ZlxVT09tKFIX0U
                            </a>
                        </div>

                        <div v-if="cancellationRequestEvidence(request).length">
                            <span class="text-[11px] text-gray-500 dark:text-gray-400 block font-bold uppercase">Evidencia de la solicitud del cliente</span>
                            <div class="flex flex-wrap gap-2 mt-1">
                                <el-image
                                    v-for="file in cancellationRequestEvidence(request)"
                                    :key="file.id"
                                    :src="file.original_url"
                                    :preview-src-list="cancellationRequestEvidence(request).map((item) => item.original_url)"
                                    :initial-index="cancellationRequestEvidence(request).findIndex((item) => item.id === file.id)"
                                    :preview-teleported="true"
                                    fit="cover"
                                    class="size-16 rounded border border-red-300 dark:border-red-700 cursor-pointer"
                                />
                            </div>
                        </div>

                        <div v-if="request.processed_at" class="text-[11px] uppercase text-emerald-700 dark:text-emerald-300">
                            <p>
                                <span class="font-bold">Cancelada por</span> {{ request.processed_by_name || 'N/A' }}
                                el {{ formatDateTime(request.processed_at) }}.
                            </p>
                            <p v-if="request.processing_notes"><span class="font-bold">Observaciones:</span> {{ request.processing_notes }}</p>
                            <div v-if="cancellationEvidence(request).length" class="mt-1">
                                <span class="font-bold">Evidencia de la cancelación:</span>
                                <div class="flex flex-wrap gap-2 mt-1">
                                    <el-image
                                        v-for="file in cancellationEvidence(request)"
                                        :key="file.id"
                                        :src="file.original_url"
                                        :preview-src-list="cancellationEvidence(request).map((item) => item.original_url)"
                                        :initial-index="cancellationEvidence(request).findIndex((item) => item.id === file.id)"
                                        :preview-teleported="true"
                                        fit="cover"
                                        class="size-16 rounded border border-emerald-300 dark:border-emerald-700 cursor-pointer"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Captura de la cancelación por parte de facturación -->
                        <div v-else-if="canUploadInvoiceFiles" class="rounded border border-red-200 dark:border-red-800 bg-white/70 dark:bg-slate-900/40 p-2 space-y-2">
                            <p class="text-[11px] font-bold uppercase text-red-700 dark:text-red-300">
                                Registra la cancelación y la factura que la sustituye
                            </p>

                            <div>
                                <span class="text-[10px] text-gray-500 dark:text-gray-400 block font-bold uppercase mb-1">Folio de la factura nueva</span>
                                <el-input v-model="cancellationFormFor(request).folio" size="small" maxlength="255"
                                    placeholder="Escribe el folio de la factura que sustituye a la cancelada..." />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                    <span class="text-[10px] text-gray-500 dark:text-gray-400 block font-bold uppercase mb-1">PDF de la factura sustituta</span>
                                    <FileDropzone
                                        v-if="!cancellationFormFor(request).pdf.length"
                                        accept=".pdf,application/pdf"
                                        :multiple="false"
                                        :disabled="cancellationFormFor(request).busy"
                                        label="Subir PDF"
                                        hint="Arrastra aquí o haz clic"
                                        @files="onCancellationFiles(request, 'pdf', $event)"
                                    />
                                    <ul v-if="cancellationFormFor(request).pdf.length" class="mt-1 space-y-1">
                                        <li v-for="(file, index) in cancellationFormFor(request).pdf" :key="'pdf-' + index"
                                            class="flex items-center justify-between gap-2 text-[11px] rounded border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 px-2 py-1">
                                            <span class="truncate text-gray-600 dark:text-gray-300">
                                                <i class="fa-regular fa-file-pdf mr-1 text-red-500"></i>{{ file.name }}
                                            </span>
                                            <button type="button" class="text-gray-400 hover:text-red-500" @click="removeCancellationFile(request, 'pdf', index)">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </li>
                                    </ul>
                                </div>

                                <div>
                                    <span class="text-[10px] text-gray-500 dark:text-gray-400 block font-bold uppercase mb-1">XML de la factura sustituta</span>
                                    <FileDropzone
                                        v-if="!cancellationFormFor(request).xml.length"
                                        accept=".xml,text/xml,application/xml"
                                        :multiple="false"
                                        :disabled="cancellationFormFor(request).busy"
                                        label="Subir XML"
                                        hint="Arrastra aquí o haz clic"
                                        @files="onCancellationFiles(request, 'xml', $event)"
                                    />
                                    <ul v-if="cancellationFormFor(request).xml.length" class="mt-1 space-y-1">
                                        <li v-for="(file, index) in cancellationFormFor(request).xml" :key="'xml-' + index"
                                            class="flex items-center justify-between gap-2 text-[11px] rounded border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 px-2 py-1">
                                            <span class="truncate text-gray-600 dark:text-gray-300">
                                                <i class="fa-regular fa-file-code mr-1 text-blue-500"></i>{{ file.name }}
                                            </span>
                                            <button type="button" class="text-gray-400 hover:text-red-500" @click="removeCancellationFile(request, 'xml', index)">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            </div>

                            <div>
                                <span class="text-[10px] text-gray-500 dark:text-gray-400 block font-bold uppercase mb-1">Evidencia de que la cancelación se realizó (máx. 3 imágenes)</span>
                                <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden"
                                    :ref="'cancellationEvidenceInput-' + request.id"
                                    @change="onCancellationEvidence(request, $event)" />
                                <el-button size="small" :disabled="cancellationFormFor(request).evidence.length >= 3"
                                    @click="triggerCancellationEvidence(request)">
                                    <i class="fa-solid fa-camera mr-1"></i> Adjuntar imagen
                                </el-button>
                                <div v-if="cancellationFormFor(request).evidence.length" class="mt-2 flex flex-wrap gap-2">
                                    <div v-for="(item, index) in cancellationFormFor(request).evidence" :key="'ev-' + index"
                                        class="relative group">
                                        <img :src="item.url" :alt="item.file.name"
                                            class="size-16 object-cover rounded border border-gray-300 dark:border-slate-600" />
                                        <button type="button" title="Eliminar evidencia"
                                            class="absolute -top-1.5 -right-1.5 size-5 flex items-center justify-center rounded-full bg-red-600 text-white shadow"
                                            @click="removeCancellationEvidence(request, index)">
                                            <i class="fa-solid fa-xmark text-[10px]"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <span class="text-[10px] text-gray-500 dark:text-gray-400 block font-bold uppercase mb-1">Observaciones adicionales</span>
                                <el-input v-model="cancellationFormFor(request).notes" type="textarea" :rows="2" maxlength="2000"
                                    placeholder="Observaciones de la cancelación..." />
                            </div>

                            <el-button type="danger" size="small" :loading="cancellationFormFor(request).busy"
                                @click="submitCancellation(request)">
                                <i class="fa-solid fa-check mr-1"></i> Confirmar cancelación y cargar factura sustituta
                            </el-button>
                        </div>
                        </div>
                    </div>
                </div>

                <p v-if="!fiscalPairs.length" class="text-xs text-gray-500 dark:text-gray-400">
                    Aún no hay folios de pre-factura registrados. Captura un folio abajo para comenzar.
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
                                <el-tag size="small" :type="documentStatusType(displayedVersionFor(pair.preInvoice)?.status)" effect="plain">
                                    {{ documentStatusLabel(displayedVersionFor(pair.preInvoice)?.status) }}
                                </el-tag>
                                <button v-if="canUploadInvoiceFiles && !hasPendingChangeRequest(pair.preInvoice)" type="button"
                                    :title="isEditingDocument(pair.preInvoice) ? 'Terminar edición' : 'Editar folio y archivos'"
                                    class="text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 px-1"
                                    @click.stop="toggleDocumentEdit(pair.preInvoice)">
                                    <i class="fa-solid text-xs"
                                        :class="isEditingDocument(pair.preInvoice) ? 'fa-xmark' : 'fa-pen-to-square'"></i>
                                </button>
                                <button v-if="canUploadInvoiceFiles && !hasPendingChangeRequest(pair.preInvoice)" type="button" title="Eliminar folio de pre-factura"
                                    class="text-gray-400 hover:text-red-500 px-1" @click.stop="deleteInvoiceDocument(pair.preInvoice)">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Renombrar el folio sin eliminarlo -->
                        <div v-if="isEditingDocument(pair.preInvoice)" class="flex items-end gap-2 mb-2">
                            <el-input v-model="documentFolioInputs[pair.preInvoice.id]" size="small"
                                placeholder="Nombre del folio"
                                @keyup.enter="renameInvoiceDocument(pair.preInvoice)" />
                            <el-button size="small" type="primary"
                                :loading="renamingDocumentId === pair.preInvoice.id"
                                @click="renameInvoiceDocument(pair.preInvoice)">
                                Guardar
                            </el-button>
                        </div>

                        <!-- Versión visible de la pre-factura (por defecto la más reciente) -->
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
                        <div class="rounded border border-gray-200 dark:border-slate-700 px-2 py-1.5 bg-white/60 dark:bg-slate-900/40">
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
                                        {{ file.file_name }}
                                    </a>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <el-select v-if="canUploadInvoiceFiles && isEditingDocument(pair.preInvoice)" size="small" style="width: 140px"
                                            :model-value="fileFolioSelection(file)" placeholder="Mover a folio"
                                            @change="assignInvoiceFile(file, $event)">
                                            <el-option v-for="option in assignableFolios" :key="option.value"
                                                :label="option.label" :value="option.value" />
                                        </el-select>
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
                            <FileDropzone
                                v-if="!documentHasPreInvoiceFiles(pair.preInvoice)"
                                :accept="'.pdf,application/pdf'"
                                :multiple="allowMultipleInvoiceFiles"
                                :disabled="uploadingFile !== null"
                                :busy="uploadingFile === (pair.preInvoice.type + '-' + pair.preInvoice.id + '-pdf')"
                                label="Subir PDF"
                                hint="Primera versión de la pre-factura"
                                @files="sendInvoiceFiles('pdf', $event, pair.preInvoice.type, pair.preInvoice.id)"
                            />
                            <div v-else-if="hasPendingChangeRequest(pair.preInvoice)" class="space-y-1.5">
                                <el-button size="small" type="primary" plain
                                    @click="togglePreInvoiceUpdateForm(pair.preInvoice)">
                                    <i class="fa-solid fa-upload mr-1"></i> Subir pre-factura actualizada
                                </el-button>
                                <div v-if="showUpdateFormFor(pair.preInvoice)"
                                    class="rounded border border-dashed border-indigo-300 dark:border-indigo-700 bg-indigo-50/50 dark:bg-indigo-900/10 p-2">
                                    <FileDropzone
                                        :accept="'.pdf,application/pdf'"
                                        :multiple="allowMultipleInvoiceFiles"
                                        :disabled="uploadingFile !== null"
                                        :busy="uploadingFile === (pair.preInvoice.type + '-' + pair.preInvoice.id + '-pdf')"
                                        label="Subir PDF actualizado"
                                        hint="Se guarda como nueva versión; la anterior y su historial se conservan"
                                        @files="sendInvoiceFiles('pdf', $event, pair.preInvoice.type, pair.preInvoice.id)"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Estado de la revisión de la versión seleccionada -->
                        <div v-if="displayedVersionFor(pair.preInvoice)?.status === 'Cambios solicitados'"
                            class="bg-amber-100/70 dark:bg-amber-900/30 border border-amber-300 dark:border-amber-500/60 rounded p-2 text-[11px] mt-2 space-y-1 text-amber-800 dark:text-amber-200">
                            <p>
                                <span class="font-bold uppercase">Motivo del cambio:</span>
                                {{ displayedVersionFor(pair.preInvoice).review_reason || 'Sin motivo registrado' }}
                            </p>
                            <p class="font-bold uppercase">
                                Sube la pre-factura actualizada; la versión anterior se conserva en el historial
                            </p>
                            <p>
                                Solicitado por {{ displayedVersionFor(pair.preInvoice).reviewed_by_name || 'N/A' }}
                                el {{ formatDateTime(displayedVersionFor(pair.preInvoice).reviewed_at) }}
                            </p>
                        </div>
                        <p v-else-if="displayedVersionFor(pair.preInvoice)?.status === 'Aceptada'" class="text-[11px] text-blue-700 dark:text-blue-300 mt-2">
                            Aceptada por {{ displayedVersionFor(pair.preInvoice).reviewed_by_name || 'N/A' }}
                            el {{ formatDateTime(displayedVersionFor(pair.preInvoice).reviewed_at) }}.
                        </p>
                        <p v-else-if="displayedVersionFor(pair.preInvoice)?.status === 'Timbrado solicitado'" class="text-[11px] text-emerald-700 dark:text-emerald-300 mt-2">
                            Timbrado solicitado por {{ displayedVersionFor(pair.preInvoice).stamping_requested_by_name || 'N/A' }}
                            el {{ formatDateTime(displayedVersionFor(pair.preInvoice).stamping_requested_at) }}.
                        </p>
                        <p v-else class="text-[11px] text-gray-500 dark:text-gray-400 mt-2">
                            Sin revisión registrada en esta versión.
                        </p>

                        <!-- Evidencia de la revisión de la versión seleccionada -->
                        <div v-if="evidenceForDocumentVersion(pair.preInvoice, displayedVersionFor(pair.preInvoice)).length"
                            class="mt-2 rounded border border-gray-200 dark:border-slate-600 bg-gray-50 dark:bg-slate-700/40 p-2">
                            <span class="text-[10px] font-bold uppercase text-gray-500 dark:text-gray-400">Evidencia de la aceptación / revisión</span>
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
                    </div>

                    <div v-else class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3 text-xs text-gray-500 dark:text-gray-400 flex items-center justify-center text-center">
                        No existe pre-factura
                    </div>

                    <!-- Columna derecha: factura timbrada vigente (con acceso a la cancelada) -->
                    <!-- El XML solo se muestra en la factura timbrada, nunca en la pre-factura. -->
                    <div v-if="pair.invoice || pair.cancelled" class="rounded-lg border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-slate-700/40 p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <span class="text-xs font-bold uppercase text-gray-800 dark:text-gray-100">
                                <i class="fa-solid fa-file-invoice-dollar text-emerald-500 mr-1"></i>Factura {{ displayedInvoice(pair).folio }}
                            </span>
                            <div class="flex items-center gap-1">
                                <el-tag v-if="isShowingCancelled(pair)" size="small" type="danger" effect="plain">
                                    Cancelada
                                </el-tag>
                                <el-tag v-else-if="pair.cancelled" size="small" type="success" effect="plain">
                                    Vigente
                                </el-tag>
                                <el-tag v-if="!displayedInvoice(pair).pre_invoice_document_id" size="small" type="info" effect="plain">
                                    Sin pre-factura
                                </el-tag>
                                <el-tooltip v-if="pair.invoice && pair.cancelled"
                                    :content="isShowingCancelled(pair) ? 'Ver factura vigente' : 'Ver factura cancelada'"
                                    placement="top">
                                    <button type="button"
                                        class="text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400 px-1"
                                        @click.stop="toggleCancelledInvoice(pair)">
                                        <i class="fa-solid fa-arrow-right-arrow-left text-xs"></i>
                                    </button>
                                </el-tooltip>
                                <button v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles" type="button"
                                    :title="isEditingDocument(pair.invoice) ? 'Terminar edición' : 'Editar folio y archivos'"
                                    class="text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 px-1"
                                    @click.stop="toggleDocumentEdit(pair.invoice)">
                                    <i class="fa-solid text-xs"
                                        :class="isEditingDocument(pair.invoice) ? 'fa-xmark' : 'fa-pen-to-square'"></i>
                                </button>
                                <button v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles" type="button" title="Eliminar folio de factura"
                                    class="text-gray-400 hover:text-red-500 px-1" @click.stop="deleteInvoiceDocument(pair.invoice)">
                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Renombrar el folio sin eliminarlo -->
                        <div v-if="!isShowingCancelled(pair) && isEditingDocument(pair.invoice)" class="flex items-end gap-2 mb-2">
                            <el-input v-model="documentFolioInputs[pair.invoice.id]" size="small"
                                placeholder="Nombre del folio"
                                @keyup.enter="renameInvoiceDocument(pair.invoice)" />
                            <el-button size="small" type="primary"
                                :loading="renamingDocumentId === pair.invoice.id"
                                @click="renameInvoiceDocument(pair.invoice)">
                                Guardar
                            </el-button>
                        </div>

                        <template v-for="kind in ['pdf', 'xml']" :key="'inv-' + displayedInvoice(pair).id + '-' + kind">
                            <div class="rounded border border-gray-200 dark:border-slate-700 px-2 py-1.5 mb-1 last:mb-0 bg-white dark:bg-slate-900">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i :class="filesForDocument(displayedInvoice(pair), kind).length ? 'fa-solid fa-circle-check text-emerald-500' : 'fa-regular fa-circle text-gray-300 dark:text-gray-600'"></i>
                                        <span class="text-[11px] font-bold uppercase text-gray-700 dark:text-gray-300">{{ kind === 'pdf' ? 'PDF' : 'XML' }}</span>
                                        <span class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ filesForDocument(displayedInvoice(pair), kind).length ? `${filesForDocument(displayedInvoice(pair), kind).length} archivo(s)` : 'Sin archivo' }}
                                        </span>
                                    </div>
                                </div>
                                <FileDropzone
                                    v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles && (allowMultipleInvoiceFiles || !filesForDocument(displayedInvoice(pair), kind).length)"
                                    class="mt-1.5"
                                    :accept="kind === 'pdf' ? '.pdf,application/pdf' : '.xml,text/xml,application/xml'"
                                    :multiple="allowMultipleInvoiceFiles"
                                    :disabled="uploadingFile !== null"
                                    :busy="uploadingFile === (displayedInvoice(pair).type + '-' + displayedInvoice(pair).id + '-' + kind)"
                                    :label="`Subir ${kind === 'pdf' ? 'PDF' : 'XML'}`"
                                    hint="Arrastra aquí o haz clic para seleccionar"
                                    @files="sendInvoiceFiles(kind, $event, displayedInvoice(pair).type, displayedInvoice(pair).id)"
                                />
                                <ul v-if="filesForDocument(displayedInvoice(pair), kind).length" class="mt-1 space-y-1">
                                    <li v-for="file in filesForDocument(displayedInvoice(pair), kind)" :key="file.id" class="flex items-center justify-between gap-2">
                                        <a :href="file.original_url" target="_blank"
                                            class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate"
                                            :title="file.file_name">
                                            {{ file.file_name }}
                                        </a>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <el-select v-if="!isShowingCancelled(pair) && canUploadInvoiceFiles && isEditingDocument(pair.invoice)"
                                                size="small" style="width: 140px"
                                                :model-value="fileFolioSelection(file)" placeholder="Mover a folio"
                                                @change="assignInvoiceFile(file, $event)">
                                                <el-option v-for="option in assignableFolios" :key="option.value"
                                                    :label="option.label" :value="option.value" />
                                            </el-select>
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
                    </div>

                    <div v-else-if="pair.preInvoice" class="rounded-lg border border-dashed border-gray-300 dark:border-slate-600 p-3">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            <i class="fa-solid fa-file-circle-xmark mr-1"></i>
                            No hay factura timbrada aún, registra un folio
                        </p>

                        <p v-if="!canUploadInvoiceFiles" class="text-[11px] text-gray-400 dark:text-gray-500 mt-1">
                            Solo el personal de facturas puede registrar el folio.
                        </p>

                        <template v-else>
                            <div class="flex gap-2 mt-2">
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

                            <p v-if="!canRegisterInvoiceFor(pair.preInvoice)"
                                class="mt-2 flex items-start gap-1.5 rounded border border-amber-300 dark:border-amber-500/60 bg-amber-50 dark:bg-amber-900/20 px-2 py-1.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300">
                                <i class="fa-solid fa-circle-info mt-0.5"></i>
                                <span>La pre-factura aún no se ha aceptado; el folio se puede registrar de todos modos.</span>
                            </p>
                        </template>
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
                    <p v-if="canUploadInvoiceFiles && assignableFolios.length" class="text-[11px] text-gray-400 dark:text-gray-500 mt-0.5">
                        Selecciona el folio de cada archivo para colocarlo en su columna.
                    </p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="file in unassignedMedia" :key="file.id" class="flex items-center justify-between gap-2">
                            <a :href="file.original_url" target="_blank"
                                class="text-xs text-blue-600 dark:text-blue-400 hover:underline truncate">
                                {{ file.file_name }}
                            </a>
                            <div class="flex items-center gap-2 shrink-0">
                                <el-select v-if="canUploadInvoiceFiles && assignableFolios.length" size="small"
                                    style="width: 180px" model-value="" placeholder="Asignar a folio..."
                                    @change="assignInvoiceFile(file, $event)">
                                    <el-option v-for="option in assignableFolios" :key="option.value"
                                        :label="option.label" :value="option.value" />
                                </el-select>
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
                        <span v-if="form.errors.stamped_invoice_folio" class="block text-red-500 text-xs mt-1">{{ form.errors.stamped_invoice_folio }}</span>
                    </div>

                    <p v-if="!canUploadInvoiceFiles" class="text-[11px] text-gray-500 dark:text-gray-400 mt-3">
                        Solo el personal encargado de facturas puede subir archivos y registrar folios.
                    </p>
                    <p v-else-if="!allowMultipleInvoiceFiles" class="text-[11px] text-gray-500 dark:text-gray-400 mt-3">
                        La carga de múltiples archivos por folio está deshabilitada en Configuraciones.
                    </p>
                </form>

                <!-- Factura timbrada sin pre-factura previa -->
                <div v-if="canUploadInvoiceFiles" class="space-y-2">
                    <el-button class="!w-full" type="warning" plain @click="toggleUnrelatedInvoiceForm">
                        <i class="fa-solid fa-plus mr-1"></i>
                        Registrar folio de factura timbrada sin pre-factura previa
                    </el-button>

                    <div v-if="showUnrelatedInvoiceForm" ref="unrelatedInvoiceForm"
                        class="bg-amber-50 dark:bg-amber-900/20 border border-amber-300 dark:border-amber-700 rounded-lg p-3 space-y-2">
                        <p class="text-[11px] leading-snug text-amber-800 dark:text-amber-200">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                            Aquí solo se registran facturas timbradas <strong>que no llevan pre-factura previa</strong>.
                            Si la factura pertenece a una pre-factura, registra su folio en el recuadro derecho de esa pre-factura (arriba).
                        </p>
                        <div class="flex gap-2">
                            <el-input
                                v-model="unrelatedInvoiceFolio"
                                size="small"
                                placeholder="Folio de la factura timbrada"
                                @keyup.enter="registerUnrelatedInvoice"
                            />
                            <el-button size="small" type="warning"
                                :loading="registeringInvoiceKey === 'unrelated'"
                                @click="registerUnrelatedInvoice">
                                Registrar
                            </el-button>
                        </div>
                    </div>
                </div>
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
import axios from 'axios';
import {
    documentVersions,
    latestDocumentVersion,
    selectedDocumentVersion,
    filesForVersion,
    evidenceForVersion,
    hasPreInvoiceFiles,
    versionOptionLabel,
    isChangeRequestPending,
} from "@/Composables/preInvoiceVersions.js";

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
        cancellationRequests() {
            return [...(this.sale?.cancellation_requests || [])].sort((a, b) => a.id - b.id);
        },
        // Empareja cada pre-factura con su factura timbrada vigente. La factura
        // cancelada se guarda aparte para alternar entre ambas tarjetas.
        fiscalPairs() {
            const invoices = this.stampedInvoiceDocuments;
            const cancelled = invoices.filter((doc) => doc.status === 'Cancelada');
            const active = invoices.filter((doc) => doc.status !== 'Cancelada');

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

            const pairs = this.preInvoiceDocuments.map((preInvoice) => {
                let invoice = active.find((doc) => doc.pre_invoice_document_id === preInvoice.id);

                if (!invoice) {
                    invoice = active.find(
                        (doc) => !doc.pre_invoice_document_id && !doc.is_independent && !usedActive.has(doc.id)
                    );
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
        mediaFiles() {
            return this.sale?.media || [];
        },
        // Archivos que quedaron sin folio (cargas anteriores o sin folio registrado).
        // Solo se consideran archivos de facturación: los de OCE u otros no son folios.
        unassignedMedia() {
            const invoiceCollections = ['pre_invoice_pdf', 'invoice_pdf', 'invoice_xml'];

            return this.mediaFiles.filter(
                (file) => invoiceCollections.includes(file.collection_name) && !file.custom_properties?.folio
            );
        },
        // Folios disponibles para asignar o mover los archivos ya cargados.
        assignableFolios() {
            return [...this.invoiceDocuments]
                .sort((a, b) => (a.type === b.type ? a.id - b.id : a.type.localeCompare(b.type)))
                .map((document) => ({
                    value: `${document.type}:${document.folio}`,
                    label: `${document.type === 'pre_invoice' ? 'Pre-factura' : 'Factura'} ${document.folio}`,
                }));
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
            // Muestra el recuadro ámbar para registrar una factura sin pre-factura.
            showUnrelatedInvoiceForm: false,
            registeringInvoiceKey: null,
            // Estado de captura de cada solicitud de cancelación (archivos, evidencia y notas).
            cancellationForms: {},
            // Solicitudes de cancelación ya procesadas que el usuario desplegó.
            expandedCancellations: {},
            // Alterna entre la factura vigente y la cancelada de cada par.
            cancelledToggle: {},
            // Folio cuya edición (nombre y reasignación de archivos) está activa.
            editingDocumentId: null,
            documentFolioInputs: {},
            renamingDocumentId: null,
            // Versión de pre-factura seleccionada por documento (por defecto la más reciente).
            selectedVersionsByDocument: {},
            // Documentos con el campo de "Subir pre-factura actualizada" desplegado.
            preInvoiceUpdateForms: {},
        };
    },
    watch: {
        sale: {
            immediate: true,
            handler(newVal, oldVal) {
                if (!newVal) return;

                if (oldVal && oldVal.id !== newVal.id) {
                    this.cancellationForms = {};
                    this.expandedCancellations = {};
                }

                // Cada solicitud necesita su estado de captura disponible desde el primer render.
                (newVal.cancellation_requests || []).forEach((request) => {
                    if (!this.cancellationForms[request.id]) {
                        this.cancellationForms[request.id] = {
                            pdf: [],
                            xml: [],
                            evidence: [],
                            folio: '',
                            notes: '',
                            busy: false,
                        };
                    }
                });

                // Si se actualizó la misma venta (p. ej. al subir un archivo de factura),
                // conservamos los folios capturados por el usuario.
                if (oldVal && oldVal.id === newVal.id) return;

                this.applyFoliosFromSale(newVal);

                this.parentToggles = {};
                this.invoiceFolioInputs = {};
                this.unrelatedInvoiceFolio = '';
                this.showUnrelatedInvoiceForm = false;
                this.editingDocumentId = null;
                this.documentFolioInputs = {};
                this.selectedVersionsByDocument = {};
                this.preInvoiceUpdateForms = {};
            }
        }
    },
    methods: {
    toggleUnrelatedInvoiceForm() {
        this.showUnrelatedInvoiceForm = !this.showUnrelatedInvoiceForm;

        if (this.showUnrelatedInvoiceForm) {
            this.$nextTick(() => {
                this.$refs.unrelatedInvoiceForm?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'end',
                });
            });
        }
    },
        // --- MÉTODOS DE HERENCIA RAZÓN SOCIAL/RFC ---
        applyFoliosFromSale(sale) {
            this.folios.pre_invoice = sale?.pre_invoice_folio
                ? sale.pre_invoice_folio.split(',').map(s => s.trim()).filter(s => s)
                : [];
            this.folios.stamped_invoice = sale?.stamped_invoice_folio
                ? sale.stamped_invoice_folio.split(',').map(s => s.trim()).filter(s => s)
                : [];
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
        cancellationFormFor(request) {
            if (!this.cancellationForms[request.id]) {
                this.cancellationForms[request.id] = {
                    pdf: [],
                    xml: [],
                    evidence: [],
                    folio: '',
                    notes: '',
                    busy: false,
                };
            }

            return this.cancellationForms[request.id];
        },
        // Las cancelaciones pendientes se muestran siempre abiertas (requieren
        // acción); las ya realizadas se pueden colapsar.
        isCancellationExpanded(request) {
            return request.status === 'Pendiente' || !!this.expandedCancellations[request.id];
        },
        toggleCancellation(request) {
            this.expandedCancellations = {
                ...this.expandedCancellations,
                [request.id]: !this.expandedCancellations[request.id],
            };
        },
        onCancellationFiles(request, kind, files) {
            const form = this.cancellationFormFor(request);
            form[kind] = files;
        },
        removeCancellationFile(request, kind, index) {
            const form = this.cancellationFormFor(request);
            form[kind].splice(index, 1);
        },
        triggerCancellationEvidence(request) {
            const ref = this.$refs['cancellationEvidenceInput-' + request.id];
            const input = Array.isArray(ref) ? ref[0] : ref;
            input?.click();
        },
        onCancellationEvidence(request, event) {
            const form = this.cancellationFormFor(request);
            const files = Array.from(event.target.files || []);

            if (form.evidence.length + files.length > 3) {
                ElMessage.warning('Puedes adjuntar como máximo 3 imágenes de evidencia.');
                event.target.value = '';
                return;
            }

            form.evidence = [
                ...form.evidence,
                ...files.map((file) => ({ file, url: URL.createObjectURL(file) })),
            ];
            event.target.value = '';
        },
        removeCancellationEvidence(request, index) {
            const form = this.cancellationFormFor(request);
            const [removed] = form.evidence.splice(index, 1);

            if (removed?.url) {
                URL.revokeObjectURL(removed.url);
            }
        },
        cancellationEvidence(request) {
            return (request?.media || []).filter((file) => file.collection_name === 'cancellation_evidence');
        },
        cancellationRequestEvidence(request) {
            return (request?.media || []).filter((file) => file.collection_name === 'request_evidence');
        },
        submitCancellation(request) {
            const form = this.cancellationFormFor(request);

            if (!form.folio.trim()) {
                ElMessage.warning('Escribe el folio de la factura nueva que sustituye a la cancelada.');
                return;
            }

            if (!form.pdf.length && !form.xml.length) {
                ElMessage.warning('Adjunta al menos un archivo PDF o XML de la factura que sustituye a la cancelada.');
                return;
            }

            const formData = new FormData();
            form.pdf.forEach((file) => formData.append('replacement_pdf[]', file));
            form.xml.forEach((file) => formData.append('replacement_xml[]', file));
            form.evidence.forEach((item) => formData.append('cancellation_evidence[]', item.file));
            formData.append('replacement_folio', form.folio.trim().toUpperCase());
            if (form.notes.trim()) {
                formData.append('processing_notes', form.notes.trim().toUpperCase());
            }

            form.busy = true;
            router.post(route('billing.invoice-cancellation-requests.complete', {
                sale: this.sale.id,
                cancellationRequest: request.id,
            }), formData, {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onSuccess: async () => {
                    ElMessage.success('Cancelación registrada y factura sustituta cargada.');
                    (form.evidence || []).forEach((item) => item.url && URL.revokeObjectURL(item.url));
                    delete this.cancellationForms[request.id];
                    await this.refreshSale();
                    this.$emit('saved');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo completar la cancelación.'),
                onFinish: () => {
                    form.busy = false;
                },
            });
        },
        async refreshSale() {
            try {
                const { data } = await axios.get(route('billing.sale-details', this.sale.id));

                // Los folios vigentes cambian tras una cancelación (se quita el
                // folio cancelado y se agrega el sustituto).
                this.applyFoliosFromSale(data);
                this.$emit('sale-updated', data);
            } catch (error) {
                // El padre recarga los datos de la tabla aunque falle este refresco.
            }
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
                onSuccess: async (page) => {
                    if (invoiceKind === 'pre_invoice') {
                        // La nueva versión queda seleccionada por defecto.
                        this.resetDocumentVersionState(documentId);
                    }
                    await this.syncSaleFromPage(page);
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
        // Valor del selector de folio de un archivo ya cargado.
        fileFolioSelection(file) {
            const folio = file?.custom_properties?.folio;

            if (!folio) return '';

            const type = file.custom_properties?.document_type
                || (file.collection_name?.startsWith('pre_invoice_') ? 'pre_invoice' : 'invoice');

            return `${type}:${folio}`;
        },
        // Muestra u oculta la edición de un folio (nombre y reasignación de archivos).
        toggleDocumentEdit(document) {
            if (!document) return;

            if (this.editingDocumentId === document.id) {
                this.editingDocumentId = null;
                return;
            }

            this.editingDocumentId = document.id;
            this.documentFolioInputs = { ...this.documentFolioInputs, [document.id]: document.folio };
        },
        isEditingDocument(document) {
            return !!document && this.editingDocumentId === document.id;
        },
        // Cambia el nombre del folio sin eliminarlo; sus archivos lo acompañan.
        renameInvoiceDocument(document) {
            if (!this.canUploadInvoiceFiles || !document) return;

            const folio = (this.documentFolioInputs[document.id] || '').trim();

            if (!folio) {
                ElMessage.warning('Escribe el folio.');
                return;
            }

            if (folio === document.folio) {
                this.editingDocumentId = null;
                return;
            }

            this.renamingDocumentId = document.id;

            router.put(route('billing.invoice-documents.update', { sale: this.sale.id, document: document.id }), {
                folio,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: async (page) => {
                    this.editingDocumentId = null;
                    this.documentFolioInputs = {};

                    const updated = await this.syncSaleFromPage(page);
                    this.applyFoliosFromSale(updated);
                    this.$emit('saved');
                    ElMessage.success('Folio actualizado.');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo actualizar el folio.'),
                onFinish: () => {
                    this.renamingDocumentId = null;
                },
            });
        },
        // Reasigna un archivo ya cargado a otro folio (corrección de cargas antiguas).
        assignInvoiceFile(file, selection) {
            if (!this.canUploadInvoiceFiles || !selection) return;

            const separator = selection.indexOf(':');
            const invoiceKind = selection.slice(0, separator);
            const folio = selection.slice(separator + 1);

            if (!invoiceKind || !folio) return;

            router.post(route('billing.invoice-media.assign', { sale: this.sale.id, media: file.id }), {
                folio,
                invoice_kind: invoiceKind,
            }, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: async (page) => {
                    await this.syncSaleFromPage(page);
                    this.$emit('saved');
                    ElMessage.success('Archivo asignado al folio.');
                },
                onError: (errors) => ElMessage.error(Object.values(errors)[0] ?? 'No se pudo asignar el archivo.'),
            });
        },
        evidenceForDocument(document) {
            return this.mediaFiles.filter((file) =>
                file.collection_name === 'pre_invoice_review_evidence'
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
        filesForDocumentVersion(document, version, kind = 'pdf') {
            return filesForVersion(this.mediaFiles, document, version, kind);
        },
        evidenceForDocumentVersion(document, version) {
            return evidenceForVersion(this.mediaFiles, document, version);
        },
        documentHasPreInvoiceFiles(document) {
            return hasPreInvoiceFiles(this.mediaFiles, document);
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
        // La pre-factura aceptada habilita el flujo normal; si aún no se acepta se
        // muestra el aviso, pero el folio se puede registrar igualmente.
        canRegisterInvoiceFor(preInvoice) {
            return ['Aceptada', 'Timbrado solicitado'].includes(preInvoice?.status);
        },
        registerInvoice(preInvoice) {
            if (!this.canUploadInvoiceFiles) return;

            if (!this.canRegisterInvoiceFor(preInvoice)) {
                ElMessage.warning('La pre-factura aún no está aceptada. El folio se registrará de todos modos.');
            }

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
                        this.showUnrelatedInvoiceForm = false;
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
                `¿Eliminar ${label.toLowerCase()} ${document.folio}? También se eliminarán sus archivos y el historial de versiones.`,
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
