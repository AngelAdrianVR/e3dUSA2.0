<template>
    <AppLayout :title="pageTitle">
        <!-- Panel Flotante de Notas -->
        <BranchNotes v-if="form.branch_id" :branch-id="form.branch_id" />

        <!-- Encabezado -->
        <div class="px-4 sm:px-0 flex justify-between items-center">
            <div class="flex items-center space-x-2">
                <Back :href="route('sales.index')" />
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    {{ pageTitle }}
                </h2>
            </div>
        </div>

        <!-- Formulario principal -->
        <div ref="formContainer" class="py-7">
            <div class="max-w-[72rem] mx-auto sm:px-6 lg:px-8">
                <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-3 md:p-9 relative">
                    <form @submit.prevent="update">
                        <!-- AVISO: ORDEN DE MUESTRA/REGALO -->
                        <div v-if="form.type === 'muestra'" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 dark:bg-emerald-900/20 dark:border-emerald-800 px-4 py-3 text-sm text-emerald-800 dark:text-emerald-300 flex items-start gap-3">
                            <i class="fa-solid fa-gift text-lg mt-0.5"></i>
                            <span>
                                <strong>Orden de Muestra/Regalo.</strong>
                                Se generó para facturar una muestra que no será devuelta o un producto regalado.
                                El precio es opcional y esta orden no mueve inventario ni genera producción.
                                <template v-if="linkedSampleTracking">
                                    Vinculada al seguimiento
                                    <a :href="route('sample-trackings.show', linkedSampleTracking.id)" target="_blank" class="underline font-semibold">
                                        MUE-{{ linkedSampleTracking.id.toString().padStart(4, '0') }}
                                    </a>.
                                </template>
                            </span>
                        </div>

                        <!-- SECCIÓN 1: INFORMACIÓN GENERAL -->
                        <div class="flex justify-between items-center">
                            <el-divider content-position="left" class="flex-grow">
                                <span>Información General</span>
                            </el-divider>
                            <div v-if="form.type === 'venta' && form.branch_id" class="ml-4">
                                <SecondaryButton type="button" @click="showClientProductsDrawer = true">
                                    <i class="fa-solid fa-box-open mr-2"></i>
                                    Ver productos del cliente
                                </SecondaryButton>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
                            <div class="col-span-full mb-5">
                                <InputLabel value="Tipo de órden*" />
                                <el-radio-group v-model="form.type" size="small">
                                    <el-radio-button label="venta">Orden de Venta</el-radio-button>
                                    <el-radio-button label="stock">Orden de Stock</el-radio-button>
                                    <el-radio-button label="muestra">Orden de Muestra/Regalo</el-radio-button>
                                </el-radio-group>
                            </div>
                            
                            <!-- Cotización: solo para órdenes de venta normales -->
                            <template v-if="form.type === 'venta'">
                                <div>
                                    <InputLabel value="Cotización relacionada (Opcional)" />
                                    <el-select :disabled="sale.quote_id ? true : false" v-model="form.quote_id" filterable clearable placeholder="Selecciona una cotización" class="!w-full">
                                        <el-option v-for="quote in quotes" :key="quote.id" :label="`COT-${quote.id} - ${quote.branch?.name}`" :value="quote.id" />
                                    </el-select>
                                </div>
                            </template>

                            <!-- Cliente y contacto: órdenes de venta y de muestra/regalo -->
                            <template v-if="isSaleLike">
                                <div :class="{ 'sale-field-missing': missingFields.branch_id }">
                                    <InputLabel value="Cliente*" />
                                    <div class="flex items-center space-x-2">
                                        <el-select v-model="form.branch_id" :disabled="form.quote_id ? true : false" filterable placeholder="Selecciona un cliente" class="!w-full" @change="handleBranchChange">
                                            <el-option v-for="branch in localBranches" :key="branch.id" :label="branch.name" :value="branch.id" />
                                        </el-select>
                                        <el-button @click="branchModalVisible = true" type="primary" circle plain :disabled="form.quote_id ? true : false">
                                            <i class="fa-solid fa-plus"></i>
                                        </el-button>
                                    </div>
                                    <InputError :message="form.errors.branch_id" />
                                </div>

                                 <div :class="{ 'sale-field-missing': missingFields.contact_id }">
                                    <InputLabel value="Contacto*" />
                                    <div class="flex items-center space-x-2">
                                        <el-select v-model="form.contact_id" filterable placeholder="Selecciona un contacto" class="!w-full" no-data-text="Selecciona un cliente primero" :disabled="!form.branch_id">
                                            <el-option v-for="contact in availableContacts" :key="contact.id" :label="`${contact.name} (${contact.charge})`" :value="contact.id" />
                                        </el-select>
                                        <el-button @click="contactModalVisible = true" type="primary" circle plain :disabled="!form.branch_id">
                                            <i class="fa-solid fa-plus"></i>
                                        </el-button>
                                    </div>
                                    <InputError :message="form.errors.contact_id" />
                                </div>
                            </template>
                        </div>

                        <!-- Estado de carga -->
                        <LoadingIsoLogo class="my-5" v-if="loadingClientProducts" />

                        <!-- COMPONENTE HIJO PARA PRODUCTOS -->
                        <div v-else :class="{ 'sale-field-missing': missingFields.products || missingFields.product_prices || missingFields.product_quantities }" class="rounded-lg">
                            <SaleProductManager
                                ref="saleProductManager"
                                v-model="form.products"
                                :branch-id="form.branch_id"
                                :sale-type="form.type"
                                :available-products="availableBaseProducts"
                                :client-products="clientProducts"
                                :products-error="form.errors.products"
                                :is-price-locked="form.type === 'venta' && !canEditPrices"
                                :is-quantity-locked="form.type === 'venta' && !!form.quote_id && !canEditPrices"
                                @base-product-assigned="handleBaseProductAssigned"
                            />
                        </div>

                        <!-- ALERTA GLOBAL DE PRECIO BAJO -->
                        <div v-if="hasLowPrices" class="col-span-full mt-4 p-5 bg-amber-50 border border-amber-300 rounded-lg dark:bg-amber-900/20 dark:border-amber-700 shadow-sm transition-all">
                            <div class="flex items-center text-amber-700 dark:text-amber-400 mb-3">
                                <i class="fa-solid fa-triangle-exclamation text-xl mr-3"></i>
                                <p class="font-bold">Hay productos por debajo del precio establecido. Especifica la razón en cada producto. La orden requerirá autorización.</p>
                            </div>
                        </div>
                        
                        <!-- SECCIÓN 3: LOGÍSTICA (VENTA Y MUESTRA/REGALO) -->
                        <template v-if="isSaleLike">
                            <el-divider content-position="left" class="!mt-8">
                                <span>Logística de la Orden</span>
                            </el-divider>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
                                <div :class="{ 'sale-field-missing': missingFields.shipping_option }">
                                    <InputLabel value="Opciones de envío*" />
                                    <el-select :disabled="!form.products.length" v-model="form.shipping_option"
                                        placeholder="Selecciona">
                                        <el-option v-for="item in shippingOptions" :key="item" :label="item"
                                            :value="item" />
                                    </el-select>
                                    <small v-if="!form.products.length" class="text-amber-500 text-xs">Agrega un producto a la lista</small>
                                    <InputError :message="form.errors.shipping_option" />
                                </div>
                                
                                <div :class="{ 'sale-field-missing': missingFields.freight_option }">
                                    <InputLabel value="Opción de Flete" />
                                    <el-select @change="handleFreightOption" v-model="form.freight_option" placeholder="Selecciona el flete" class="!w-full" :disabled="!!form.quote_id">
                                        <el-option label="Por cuenta del cliente" value="Por cuenta del cliente" />
                                        <el-option label="Cargo prorrateado en productos" value="Cargo de flete prorrateado en productos" />
                                        <el-option label="E3D absorbe el costo" value="E3D absorbe el costo de flete" />
                                        <el-option label="El cliente manda la guia" value="El cliente manda la guia" />
                                    </el-select>
                                    <p v-if="form.quote_id" class="text-xs text-amber-600 dark:text-amber-400 mt-1">
                                        La opción de flete se define en la cotización
                                        <a :href="route('quotes.show', form.quote_id)" target="_blank" class="text-blue-500 hover:underline font-medium">COT-{{ form.quote_id }}</a>
                                    </p>
                                </div>
                                <div v-if="form.quote_id">
                                    <InputLabel value="Costo de Flete" />
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-700 dark:text-gray-200 font-medium">${{ form.freight_cost || '0' }}</span>
                                    </div>
                                    <p class="text-xs text-amber-600 dark:text-amber-400 mt-1">
                                        El costo de flete se edita desde la cotización
                                        <a :href="route('quotes.show', form.quote_id)" target="_blank" class="text-blue-500 hover:underline font-medium">COT-{{ form.quote_id }}</a>
                                    </p>
                                </div>
                                <TextInput v-else-if="form.freight_option !== 'El cliente manda la guia'" label="Costo de Flete*" :error="form.errors.freight_option" v-model="form.freight_cost" type="number" :formatAsNumber="true" :class="{ 'sale-field-missing': missingFields.freight_cost }">
                                    <template #icon-left><i class="fa-solid fa-dollar-sign"></i></template>
                                </TextInput>

                                <!-- Costo de Herramental: solo para órdenes de venta (la muestra/regalo no lleva herramental) -->
                                <template v-if="form.type === 'venta'">
                                    <div v-if="form.quote_id">
                                        <InputLabel value="Costo de Herramental" />
                                        <div class="flex items-center gap-2">
                                            <span class="text-gray-700 dark:text-gray-200 font-medium">${{ form.tooling_cost || '0' }}</span>
                                        </div>
                                        <p class="text-xs text-amber-600 dark:text-amber-400 mt-1">
                                            El costo de herramental se edita desde la cotización
                                            <a :href="route('quotes.show', form.quote_id)" target="_blank" class="text-blue-500 hover:underline font-medium">COT-{{ form.quote_id }}</a>
                                        </p>
                                    </div>
                                    <TextInput v-else label="Costo de Herramental" :error="form.errors.tooling_cost" v-model="form.tooling_cost">
                                        <template #icon-left><i class="fa-solid fa-dollar-sign"></i></template>
                                    </TextInput>
                                </template>

                                <!-- ENVÍOS / PARCIALIDADES -->
                                <div v-if="form.products.length" class="col-span-full" :class="{ 'sale-field-missing-section': missingFields.shipments }">
                                    <div v-if="!form.shipping_option" class="text-sm text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-slate-800 p-3 rounded-lg">
                                        <p>Por favor, selecciona una opción de envío para configurar las parcialidades.</p>
                                    </div>
                                    <div v-else class="space-y-6">
                                        <div v-for="(shipment, s_index) in form.shipments" :key="s_index" class="bg-gray-50 dark:bg-slate-800 p-4 rounded-lg border dark:border-slate-700">
                                            <h3 class="font-bold text-lg mb-3 text-gray-800 dark:text-gray-200">Parcialidad {{ s_index + 1 }}</h3>
                                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
                                                <div :class="{ 'sale-field-missing': missingFields[`shipment_date_${s_index}`] }">
                                                    <InputLabel value="Fecha tentativa de entrega *" />
                                                    <el-date-picker
                                                        v-model="shipment.promise_date"
                                                        type="date"
                                                        placeholder="Selecciona una fecha"
                                                        format="YYYY-MM-DD"
                                                        value-format="YYYY-MM-DD"
                                                        :disabled-date="disabledBeforeToday"
                                                        @change="clearMissingField('shipment_date_' + s_index)"
                                                    />
                                                    <div v-if="form.errors[`shipments.${s_index}.promise_date`]" class="text-red-500 text-sm mt-1">
                                                    {{ form.errors[`shipments.${s_index}.promise_date`] }}
                                                    </div>
                                                </div>
                                                <div>
                                                    <InputLabel value="Paquetería" />
                                                    <el-select v-model="shipment.shipping_company" filterable clearable placeholder="Selecciona" class="!w-full">
                                                        <el-option v-for="company in shippingCompanies" :key="company" :label="company" :value="company" />
                                                    </el-select>
                                                    <InputError :message="form.errors[`shipments.${s_index}.shipping_company`]" />
                                                </div>
                                                <TextInput label="Guía de rastreo" :error="form.errors[`shipments.${s_index}.tracking_guide`]" v-model="shipment.tracking_guide" />
                                                <div class="col-span-full my-2">
                                                    <InputLabel :value="`Acuse de envío para parcialidad ${s_index + 1}`" />
                                                    <FileUploader @files-selected="shipment.acknowledgement_file = $event[0]" :multiple="false" acceptedFormat="Todo" />
                                                    <InputError :message="form.errors[`shipments.${s_index}.acknowledgement_file`]" />
                                                </div>
                                            </div>
                                            <!-- Productos de la parcialidad -->
                                            <div class="mt-4">
                                                <h4 class="font-semibold text-md mb-2 text-gray-700 dark:text-gray-300">Productos en esta parcialidad</h4>
                                                <div class="overflow-x-auto">
                                                    <table class="w-full text-sm">
                                                        <thead>
                                                            <tr class="text-left text-gray-600 dark:text-gray-400">
                                                                <th class="font-semibold p-2">Producto</th>
                                                                <th class="font-semibold p-2">Total en Venta</th>
                                                                <th class="font-semibold p-2">Cantidad en este envío</th>
                                                                <th class="font-semibold p-2">Restantes por asignar</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <tr v-for="(product, p_index) in shipment.products" :key="p_index" class="border-t dark:border-slate-700">
                                                                <td class="p-2">
                                                                    <p class="font-medium text-gray-800 dark:text-gray-200">{{ product.name }}</p>
                                                                </td>
                                                                <td class="p-2 text-center dark:text-white">{{ getProductTotalQuantity(product.product_id) }}</td>
                                                                <td class="p-2">
                                                                    <el-input-number 
                                                                        v-model="product.quantity" 
                                                                        :min="0" 
                                                                        :max="getMaxShippableQuantity(product.product_id, s_index)" 
                                                                        :disabled="form.shipments.length === 1"
                                                                        size="small" 
                                                                        controls-position="right" 
                                                                        class="!w-28" />
                                                                </td>
                                                                <td class="p-2 text-center" :class="getRemainingQuantity(product.product_id) < 0 ? 'text-red-500 font-bold' : 'text-green-600'">
                                                                    {{ getRemainingQuantity(product.product_id) }}
                                                                </td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- SECCIÓN 4: DETALLES GENERALES DE LA ORDEN -->
                        <el-divider content-position="left" class="!mt-8 col-span-full">
                            <span>Detalles generales</span>
                        </el-divider>

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
                            <TextInput v-if="form.type === 'venta'" label="OCE (Orden Compra Externa)" :error="form.errors.oce_name" v-model="form.oce_name" />
                            
                            <div :class="{ 'sale-field-missing': missingFields.currency }">
                                <InputLabel value="Moneda general*" />
                                <el-select v-model="form.currency" placeholder="Selecciona la moneda" class="!w-full">
                                    <el-option label="MXN (Peso Mexicano)" value="MXN" />
                                    <el-option label="USD (Dólar Americano)" value="USD" />
                                </el-select>
                                <InputError :message="form.errors.currency" />
                            </div>

                            <div v-if="form.type === 'venta'">
                                <InputLabel value="Medio de petición" />
                                <el-select v-model="form.order_via" placeholder="Selecciona el medio">
                                    <el-option v-for="item in orderVias" :key="item" :label="item" :value="item" />
                                </el-select>
                                <InputError :message="form.errors.order_via" />
                            </div>
                            
                            <!-- Archivos adjuntos de la orden (OCE) -->
                            <div v-if="oceMediaFiles.length" label="Archivos de OCE" class="grid grid-cols-2 lg:grid-cols-3 gap-3 col-span-full mb-3">
                                <label class="col-span-full text-gray-700 dark:text-white text-sm" for="">
                                    <i class="fa-regular fa-file-lines mr-1"></i> Archivos de OCE
                                </label>
                                <FileView v-for="file in oceMediaFiles" :key="file.id" :file="file" :deletable="true"
                                    @delete-file="deleteFile($event)" />
                            </div>

                            <!-- Archivos de OCE -->
                            <div v-if="form.type === 'venta'" class="col-span-full my-2">
                                <InputLabel value="Archivos de OCE (máx. 3 archivos) max. 10 MB" />
                                <FileUploader @files-selected="form.oce_media = $event" :multiple="true" acceptedFormat="Todo" :max-files="3" :max-file-size="10" />
                            </div>

                            <div v-if="oceRequestEvidenceFiles.length" class="grid grid-cols-2 lg:grid-cols-3 gap-3 col-span-full mb-3">
                                <label class="col-span-full text-gray-700 dark:text-white text-sm">
                                    <i class="fa-solid fa-camera mr-1"></i> Evidencia de solicitud de OC
                                </label>
                                <FileView v-for="file in oceRequestEvidenceFiles" :key="file.id" :file="file" :deletable="true"
                                    @delete-file="deleteFile($event)" />
                            </div>
                            <div></div> <!-- Espaciador -->

                            <div v-if="form.type === 'venta' && !hasOceFile" class="col-span-full" :class="{ 'sale-field-missing': missingFields.oce_status }">
                                <InputLabel value="Estatus de OCE* (Dejar en blanco si adjuntas archivo)" />
                                <el-select v-model="form.oce_status" placeholder="Selecciona el estatus" class="!w-full">
                                    <el-option label="NO MANEJA OC" value="NO MANEJA OC" />
                                    <el-option label="EN ESPERA DE OC" value="EN ESPERA DE OC" />
                                    <el-option label="ENTREGA OC VS FACTURA" value="ENTREGA OC VS FACTURA" />
                                </el-select>
                                <InputError :message="form.errors.oce_status" />
                            </div>

                            <div v-if="form.type === 'venta' && form.oce_status === 'EN ESPERA DE OC'" class="col-span-full my-2" :class="{ 'sale-field-missing': missingFields.oce_request_evidence }">
                                <InputLabel :value="requireOcRequestEvidence ? 'Evidencia fotográfica de solicitud de OC*' : 'Evidencia fotográfica de solicitud de OC (opcional)'" />
                                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2">
                                    Adjunta una fotografía o captura de la solicitud de la OC al cliente (JPG, PNG o WEBP, máx. 5 MB).
                                </p>
                                <FileUploader @files-selected="form.oce_request_evidence = $event" :multiple="true" format="Imagen" :max-files="3" :max-file-size="5" />
                                <InputError :message="form.errors.oce_request_evidence" />
                            </div>

                            <div class="col-span-full">
                                <TextInput label="Datos para pie de factura" v-model="form.invoice_footer" :error="form.errors.invoice_footer" :isTextarea="true" placeholder="Texto que aparecerá exclusivamente en el pie de la factura..." />
                            </div>

                            <div class="col-span-full">
                                <TextInput label="Observaciones de facturación" v-model="form.invoice_observations" :error="form.errors.invoice_observations" :isTextarea="true" placeholder="Ej. El cliente quiere 2 facturas; se factura una parte ahora y la otra en un mes..." />
                            </div>
                            
                            <label v-if="form.type === 'venta'" class="flex items-center">
                                <Checkbox v-model:checked="form.is_high_priority" class="bg-transparent border-gray-500" />
                                <span class="ml-2 text-sm text-gray-500 dark:text-gray-300">Prioridad Alta</span>
                            </label>
                        </div>

                        <!-- Botón de envío -->
                        <div class="flex justify-end mt-8 col-span-full">
                            <SecondaryButton :loading="form.processing" :disabled="!form.products.length">
                                Guardar cambios
                            </SecondaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- COMPONENTE HIJO PARA DRAWER (SOLO PARA VENTA) -->
        <ClientProductsDrawer v-if="form.type === 'venta'"
            :show="showClientProductsDrawer"
            @update:show="showClientProductsDrawer = $event"
            :branch-id="form.branch_id"
            @products-loaded="clientProducts = $event"
            :branches="branches"
            :catalog_products="catalog_products"
        />

        <!-- MODALES DE CREACIÓN RÁPIDA -->
        <el-dialog v-model="branchModalVisible" title="Crear Cliente/Prospecto Rápido" width="30%">
            <form @submit.prevent="storeQuickBranch">
                <div class="space-y-4">
                    <TextInput label="Nombre*" v-model="quickBranchForm.name" type="text" :error="quickBranchForm.errors.name" />
                    <TextInput label="RFC" v-model="quickBranchForm.rfc" type="text" :error="quickBranchForm.errors.rfc" />
                </div>
            </form>
            <template #footer>
                <span class="dialog-footer">
                    <el-button @click="branchModalVisible = false">Cancelar</el-button>
                    <el-button type="primary" @click="storeQuickBranch" :loading="quickBranchForm.processing">
                        Guardar
                    </el-button>
                </span>
            </template>
        </el-dialog>

        <el-dialog v-model="contactModalVisible" title="Crear Contacto Rápido" width="30%">
            <form @submit.prevent="storeQuickContact">
                <div class="space-y-4">
                    <div>
                        <InputLabel value="Área" />
                        <el-select v-model="quickContactForm.area" placeholder="Por definir" class="!w-full" clearable>
                            <el-option v-for="area in contactAreas" :key="area" :label="area" :value="area" />
                        </el-select>
                    </div>
                    <TextInput label="Nombre*" v-model="quickContactForm.name" type="text" :error="quickContactForm.errors.name" />
                    <TextInput label="Cargo" v-model="quickContactForm.charge" type="text" :error="quickContactForm.errors.charge" />
                </div>
            </form>
            <template #footer>
                <span class="dialog-footer">
                    <el-button @click="contactModalVisible = false">Cancelar</el-button>
                    <el-button type="primary" @click="storeQuickContact" :loading="quickContactForm.processing">
                        Guardar
                    </el-button>
                </span>
            </template>
        </el-dialog>

        <!-- MODAL NUEVO: ASIGNAR PRODUCTO DESDE COTIZACIÓN -->
        <el-dialog v-model="assignProductModalVisible" title="Asignar producto al cliente" width="30%" :before-close="cancelAssignProduct">
            <div v-if="productToAssign" class="flex flex-col items-center text-center">
                <img :src="productToAssign.image_url || 'https://placehold.co/200x200/e2e8f0/e2e8f0?text=N/A'" class="w-48 h-48 rounded-lg object-cover border mb-4" />
                
                <!-- PRODUCTO NUEVO: No está registrado en el catálogo -->
                <div v-if="productToAssign.isNewProduct" class="mb-4">
                    <p class="mb-3">
                        El producto <strong>"{{ productToAssign.name }}"</strong> es un producto nuevo que
                        <strong>no está registrado en el catálogo de productos</strong>.
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        Para poder vincularlo automáticamente a este cliente, primero es necesario registrarlo en el catálogo.
                        Una vez registrado, regresa a esta orden para completarla.
                    </p>
                </div>
                <p v-else-if="!productToAssign.isVariant" class="mb-4">
                    El producto <strong>"{{ productToAssign.name }}"</strong> no está asignado a este cliente. ¿Deseas asignarlo para continuar?
                </p>
                <p v-else class="mb-4">
                    La variante <strong>"{{ productToAssign.name }}"</strong> no está asignada a este cliente. 
                    <span v-if="productToAssign.missingParent">
                        Además, el producto base <strong>"{{ productToAssign.parent.name }}"</strong> tampoco está asignado.
                        Para trabajar correctamente con esta variante, se asignarán ambos al cliente.
                    </span>
                    ¿Deseas proceder para continuar?
                </p>
                
                <div v-if="!productToAssign.isNewProduct" class="w-full text-left bg-gray-50 dark:bg-slate-800 p-4 rounded-lg">
                    <p class="text-xs text-gray-500 mb-2">Establece el precio que tendrá este producto para el cliente:</p>
                    <div class="grid grid-cols-2 gap-3 items-end">
                        <TextInput label="Precio de referencia (Opcional)" v-model="assignProductForm.price" type="number" step="0.01" />
                        <div>
                            <InputLabel value="Moneda" />
                            <el-select v-model="assignProductForm.currency" class="!w-full">
                                <el-option label="MXN" value="MXN" />
                                <el-option label="USD" value="USD" />
                            </el-select>
                        </div>
                    </div>
                </div>
            </div>
            <template #footer>
                <span class="dialog-footer">
                    <el-button @click="cancelAssignProduct">Omitir producto</el-button>
                    <!-- Producto nuevo: primero debe registrarse en el catálogo -->
                    <el-button v-if="productToAssign?.isNewProduct" type="primary" @click="goRegisterProduct">
                        <i class="fa-solid fa-box mr-1"></i> Registrar producto
                    </el-button>
                    <el-button v-else type="primary" @click="confirmAssignProduct">Asignar y continuar</el-button>
                </span>
            </template>
        </el-dialog>
    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import BranchNotes from "@/Components/MyComponents/BranchNotes.vue";
import FileView from "@/Components/MyComponents/FileView.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import TextInput from "@/Components/TextInput.vue";
import Checkbox from "@/Components/Checkbox.vue";
import Back from "@/Components/MyComponents/Back.vue";
import FileUploader from "@/Components/MyComponents/FileUploader.vue";
import LoadingIsoLogo from '@/Components/MyComponents/LoadingIsoLogo.vue';
import SaleProductManager from "@/Pages/Sale/Components/SaleProductManager.vue";
import ClientProductsDrawer from "@/Pages/Sale/Components/ClientProductsDrawer.vue";
import { ElMessage, ElMessageBox, ElNotification } from 'element-plus';
import { useForm, router } from "@inertiajs/vue3";
import { h } from 'vue';
import axios from 'axios';

export default {
    components: {
        Back,
        Checkbox,
        FileView,
        TextInput,
        AppLayout,
        InputError,
        InputLabel,
        BranchNotes,
        FileUploader,
        PrimaryButton,
        LoadingIsoLogo,
        SecondaryButton,
        SaleProductManager,
        ClientProductsDrawer,
    },
    props: {
        sale: Object,
        branches: Array,
        quotes: Array,
        catalog_products: Array,
        muestra_products: {
            type: Array,
            default: () => [],
        },
        linkedSampleTracking: {
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            missingFields: {},
            form: useForm({
                _method: 'put',
                type: this.sale.type,
                branch_id: this.sale.branch_id,
                contact_id: this.sale.contact_id,
                quote_id: this.sale.quote_id,
                oce_name: this.sale.oce_name,
                oce_status: this.sale.oce_status || '',
                oce_media: [],
                oce_request_evidence: [],
                order_via: this.sale.order_via,
                freight_option: this.sale.freight_option,
                freight_cost: this.sale.freight_cost,
                tooling_cost: this.sale.tooling_cost || '',
                notes: this.sale.notes,
                invoice_footer: this.sale.invoice_footer || '',
                invoice_observations: this.sale.invoice_observations || '',
                currency: this.sale.currency,
                is_high_priority: this.sale.is_high_priority,
                has_low_price: this.sale.has_low_price, // NUEVO
                products: this.sale.sale_products.map(p => ({
                    id: p.product_id,
                    name: p.product?.name || '',     // Inyectado para SaleProductManager
                    media: p.product?.media || null, // Inyectado para SaleProductManager
                    quantity: p.quantity,
                    price: p.price,
                    notes: p.notes,
                    customization_details: p.customization_details || [],
                    has_low_price: p.has_low_price, // NUEVO
                    low_price_reason: p.low_price_reason, // NUEVO
                    is_new_design: false,
                })),
                shipping_option: this.sale.shipping_option, // Deberás cargar esto si lo guardas en la BD
                // Mapea los shipments existentes de la venta al formato del formulario
                shipments: this.sale.shipments?.map(shipment => ({
                    id: shipment.id, // Conserva el ID para la actualización
                    promise_date: shipment.promise_date,
                    shipping_company: shipment.shipping_company,
                    tracking_guide: shipment.tracking_guide,
                    acknowledgement_file: null, // El archivo se maneja por separado
                    products: shipment.shipment_products.map(sp => ({
                        product_id: sp.sale_product.product_id,
                        quantity: sp.quantity,
                        name: sp.sale_product.product.name,
                        part_number: sp.sale_product.product.code,
                    }))
                })) || [],
            }),
            localBranches: [],
            branchModalVisible: false,
            contactModalVisible: false,
            quickBranchForm: { name: '', rfc: '', processing: false, errors: {} },
            quickContactForm: { area: '', name: '', charge: '', processing: false, errors: {} },
            contactAreas: ['Comercial', 'Finanzas', 'Pagos'],
            availableContacts: [],
            clientProducts: [],
            showClientProductsDrawer: false,
            loadingClientProducts: false,

            // Variables para el modal de asignar desde cotización
            assignProductModalVisible: false,
            productToAssign: null,
            resolveAssignProduct: null,
            rejectAssignProduct: null,
            assignProductForm: {
                price: null,
                currency: 'MXN'
            },
            // Evita seguir procesando productos mientras se navega a registrar uno nuevo
            isLeavingToRegisterProduct: false,

            orderVias: ['Correo electrónico', 'WhatsApp', 'Llamada telefónica', 'Resurtido programado', 'Otro'],
            shippingOptions: ['Entrega única', '2 parcialidades', '3 parcialidades', '4 parcialidades'],
            shippingCompanies: [
                'DHL', 'UPS', 'LOCAL', 'FEDEX', 'ESTAFETA', 'PAQUETEXPRESS', 'THINY PACK', 'ELLOS RECOLECTAN', 'JR', 'POTOSINOS', 'ENVÍO PROPIO', 'OTRO',
            ],
        };
    },
    computed: {
        // Título de la página según el tipo de orden
        pageTitle() {
            const folio = this.sale.id.toString().padStart(4, '0');
            if (this.form.type === 'venta') return `Editar órden de venta OV-${folio}`;
            if (this.form.type === 'muestra') return `Editar órden de muestra/regalo OM-${folio}`;
            return `Editar órden de stock OS-${folio}`;
        },
        // En 'venta' y 'muestra' se requiere cliente, contacto y logística (envíos).
        isSaleLike() {
            return this.form.type !== 'stock';
        },
        oceMediaFiles() {
            return (this.sale.media || []).filter(m => m.collection_name === 'oce_media');
        },
        oceRequestEvidenceFiles() {
            return (this.sale.media || []).filter(m => m.collection_name === 'oce_request_evidence');
        },
        requireOcRequestEvidence() {
            return this.$page.props.settings?.require_oce_request_evidence !== false;
        },
        availableBaseProducts() {
            if (this.form.type === 'muestra') {
                // Muestra/regalo: catálogo completo + productos de "Muestras y regalos"
                // (no requieren estar vinculados a ningún cliente).
                return [...this.catalog_products, ...this.muestra_products];
            }

            if (this.form.type === 'stock') {
                return this.catalog_products;
            }

            if (!this.clientProducts.length) return [];
            const clientProductIds = new Set(this.clientProducts.map(p => p.id));

            // Padres del catálogo activo que el cliente (o su grupo) tiene asignados,
            // ya sea el propio padre o alguna de sus variantes.
            const fromCatalog = this.catalog_products.filter(parent => {
                const isParentAssigned = clientProductIds.has(parent.id);
                const hasAssignedVariant = parent.variants && parent.variants.some(v => clientProductIds.has(v.id));
                return isParentAssigned || hasAssignedVariant;
            });

            // Productos del cliente/grupo que no están en el catálogo activo (p. ej. obsoletos):
            // se agregan como productos base para poder seleccionarlos.
            const catalogIds = new Set();
            this.catalog_products.forEach(parent => {
                catalogIds.add(parent.id);
                (parent.variants || []).forEach(v => catalogIds.add(v.id));
            });

            const extras = this.clientProducts
                .filter(p => !catalogIds.has(p.id))
                .map(p => ({ id: p.id, name: p.name, code: p.code, media: p.media, variants: [] }));

            return [...fromCatalog, ...extras];
        },
        // Solo el Super Administrador (Dirección) puede capturar o modificar precios en la OV.
        canEditPrices() {
            return this.$page.props.auth.user.role === 'Super Administrador';
        },
        hasLowPrices() {
            if (this.form.type !== 'venta' || !this.form.products.length) return false;
            
            return this.form.products.some(p => {
                // Si el producto ya tiene la bandera (desde BD o por el ProductManager)
                if (p.has_low_price) return true;

                const original = this.getProductInfo(p.id);
                if (!original) return false;
                
                let minPrice = original.base_price || 0;
                
                // Tratar de obtener el precio vigente del cliente
                if (original.price_history && original.price_history.length > 0) {
                    const validPrice = original.price_history.find(h => !h.valid_to);
                    if (validPrice) {
                        minPrice = validPrice.price;
                    }
                } else if (original.current_price !== undefined && original.current_price !== null) {
                    minPrice = original.current_price;
                }
                
                // Permitir margen de centavos para redondeo
                return parseFloat(p.price) < (parseFloat(minPrice) - 0.01);
            });
        },
        // El estatus de OCE solo se captura cuando aún no se tiene el archivo de la OC.
        hasOceFile() {
            const pending = Array.isArray(this.form.oce_media) ? this.form.oce_media.length : 0;

            return pending > 0 || this.oceMediaFiles.length > 0;
        }
    },
    watch: {
        hasLowPrices(newVal) {
            this.form.has_low_price = newVal;
        },
        hasOceFile: {
            immediate: true,
            handler(hasFile) {
                if (hasFile && ['EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'].includes(this.form.oce_status)) {
                    this.form.oce_status = 'OC CARGADO';
                } else if (!hasFile && this.form.oce_status === 'OC CARGADO') {
                    this.form.oce_status = '';
                }
            },
        },
        branches(newVal) {
            this.localBranches = [...newVal];
        },
        'form.type'(newType) {
            // Limpia el formulario al cambiar de tipo para evitar enviar datos incorrectos
            if (newType === 'stock') {
                this.form.reset(
                    'branch_id', 'quote_id', 'contact_id', 'order_via', 
                    'freight_option', 'freight_cost', 'tooling_cost', 'shipping_option', 'products', 'shipments', 'has_low_price'
                );
                this.availableContacts = [];
                this.clientProducts = [];
            } else if (newType === 'muestra') {
                // La orden de muestra/regalo no usa cotización, OCE, medio de petición, herramental ni banderas de precio bajo.
                this.form.reset('quote_id', 'oce_name', 'order_via', 'tooling_cost', 'has_low_price', 'products');
            } else {
                 this.form.reset('products');
            }
        },
        'form.quote_id'(newQuoteId) {
            if (newQuoteId) {
                this.fetchQuoteDetails(newQuoteId);
            } else if (this.form.type === 'venta') {
                this.form.reset('branch_id', 'contact_id', 'freight_option', 'freight_cost', 'tooling_cost', 'notes', 'products');
                this.availableContacts = [];
                this.clientProducts = [];
            }
        },
        'form.shipping_option'(newValue) {
            this.generateShipmentPartials(newValue);
            this.clearMissingField('shipping_option');
        },
        'form.branch_id'() {
            this.clearMissingField('branch_id');
            this.clearMissingField('contact_id');
        },
        'form.contact_id'() {
            this.clearMissingField('contact_id');
        },
        'form.currency'() {
            this.clearMissingField('currency');
        },
        'form.freight_option'() {
            this.clearMissingField('freight_option');
            this.clearMissingField('freight_cost');
        },
        'form.freight_cost'() {
            this.clearMissingField('freight_cost');
        },
        'form.oce_status'() {
            this.clearMissingField('oce_status');
            this.clearMissingField('oce_request_evidence');
        },
        'form.oce_request_evidence': {
            deep: true,
            handler() {
                this.clearMissingField('oce_request_evidence');
            }
        },
        'form.products': {
            handler() {
                if (this.isSaleLike) {
                    this.generateShipmentPartials(this.form.shipping_option);
                }
                this.clearMissingField('products');
                this.clearMissingField('product_prices');
                this.clearMissingField('product_quantities');
            },
            deep: true
        }
    },
    methods: {
        clearMissingField(key) {
            if (this.missingFields[key]) {
                this.missingFields = { ...this.missingFields, [key]: false };
            }
        },
        scrollToFirstMissingField() {
            this.$nextTick(() => {
                const root = this.$refs.formContainer || this.$el;
                const firstMissing = root?.querySelector?.('.sale-field-missing, .sale-field-missing-section');
                if (firstMissing) {
                    firstMissing.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        },
        notifyMissingFields(labels, title = 'Faltan datos por llenar') {
            ElNotification({
                title,
                message: labels.map(label => `• ${label}`).join('<br>'),
                type: title === 'Faltan datos por llenar' ? 'warning' : 'error',
                dangerouslyUseHTMLString: true,
                duration: 6500,
                position: 'top-right',
            });
        },
        handleServerValidationErrors(errors = {}) {
            const missing = {};
            const labels = [];

            Object.entries(errors || {}).forEach(([key, message]) => {
                const messages = Array.isArray(message) ? message : [message];

                if (['branch_id', 'contact_id', 'shipping_option', 'freight_option', 'freight_cost', 'currency', 'oce_status', 'oce_request_evidence'].includes(key)) {
                    missing[key] = true;
                }

                if (key === 'products' || key.startsWith('products.')) {
                    missing.products = true;
                }

                if (key.startsWith('shipments.')) {
                    const parts = key.split('.');
                    if (parts[1] !== undefined && parts[2] === 'promise_date') {
                        missing[`shipment_date_${parts[1]}`] = true;
                    }
                    missing.shipments = true;
                }

                messages.forEach((text) => {
                    if (text && !labels.includes(text)) {
                        labels.push(text);
                    }
                });
            });

            this.missingFields = missing;

            if (labels.length) {
                this.notifyMissingFields(labels, 'Revisa el formulario');
            }

            this.scrollToFirstMissingField();
        },
        validateSaleForm() {
            const missing = {};
            const labels = [];
            const mark = (key, label) => {
                missing[key] = true;
                if (!labels.includes(label)) {
                    labels.push(label);
                }
            };

            if (this.isSaleLike) {
                if (!this.form.branch_id) mark('branch_id', 'Cliente');
                if (!this.form.contact_id) mark('contact_id', 'Contacto');
            }

            if (!this.form.products.length) {
                mark('products', 'Agrega al menos un producto');
            } else {
                if (this.form.type === 'venta' && this.form.products.some(product => product.price === '' || product.price === null || product.price === undefined || Number(product.price) < 0)) {
                    mark('product_prices', 'Precio de todos los productos');
                }
                if (this.form.products.some(product => !(Number(product.quantity) > 0))) {
                    mark('product_quantities', 'Cantidad de todos los productos');
                }
            }

            if (this.isSaleLike) {
                if (!this.form.shipping_option) mark('shipping_option', 'Opciones de envío');
                if (!this.form.freight_option) mark('freight_option', 'Opción de flete');
                if (!this.form.quote_id
                    && this.form.freight_option !== 'El cliente manda la guia'
                    && (this.form.freight_cost === '' || this.form.freight_cost === null || this.form.freight_cost === undefined)) {
                    mark('freight_cost', 'Costo de flete');
                }

                if (this.form.shipping_option) {
                    this.form.shipments.forEach((shipment, index) => {
                        if (!shipment.promise_date) {
                            mark(`shipment_date_${index}`, `Fecha tentativa de entrega (Parcialidad ${index + 1})`);
                        }
                    });

                    if (this.form.products.length) {
                        const uneven = this.form.products.some(product => this.getRemainingQuantity(product.id) !== 0);
                        if (uneven) {
                            mark('shipments', 'Asignar todas las cantidades en las parcialidades');
                        }
                    }
                }
            }

            if (!this.form.currency) mark('currency', 'Moneda general');

            if (this.form.type === 'venta' && !this.hasOceFile && !this.form.oce_status) {
                mark('oce_status', 'Estatus de OCE');
            }

            const hasNewEvidencia = Array.isArray(this.form.oce_request_evidence) && this.form.oce_request_evidence.length > 0;
            if (this.form.type === 'venta'
                && this.form.oce_status === 'EN ESPERA DE OC'
                && this.requireOcRequestEvidence
                && !hasNewEvidencia
                && this.oceRequestEvidenceFiles.length === 0) {
                mark('oce_request_evidence', 'Evidencia fotográfica de solicitud de OC');
            }

            this.missingFields = missing;

            if (labels.length) {
                this.notifyMissingFields(labels);
                this.scrollToFirstMissingField();
                return false;
            }

            return true;
        },
        update() {
            if (!this.validateSaleForm()) {
                return;
            }

            if (this.isSaleLike) {
                this.form.shipments.forEach(shipment => {
                    if (shipment.acknowledgement_file && typeof shipment.acknowledgement_file === 'object' && shipment.acknowledgement_file.file) {
                        shipment.acknowledgement_file = shipment.acknowledgement_file.file;
                    }
                });
            }

            // Normalizar archivos OCE: garantizar que sean objetos File reales para el envío
            if (Array.isArray(this.form.oce_media)) {
                this.form.oce_media = this.form.oce_media.map(f => f?.file || f);
            }

            if (Array.isArray(this.form.oce_request_evidence)) {
                this.form.oce_request_evidence = this.form.oce_request_evidence.map(f => f?.file || f);
            }

            this.form.post(route("sales.update", this.sale.id), {
                onSuccess: () => {
                    ElMessage.success('Órden actualizada correctamente');
                },
                onError: (errors) => {
                    console.error(errors);
                    this.handleServerValidationErrors(errors);
                }
            });
        },
        handleFreightOption() {
            if (this.form.freight_option === 'El cliente manda la guia') {
                this.form.freight_cost = 0;
            }
        },
        deleteFile(fileId) {
            this.sale.media = this.sale.media.filter(m => m.id !== fileId);
        },
        generateShipmentPartials(option) {
            if (!option || !this.form.products.length || this.form.type === 'stock') {
                this.form.shipments = [];
                return;
            }

            const count = parseInt(option.split(' ')[0]) || 1;
            const newShipments = [];

            for (let i = 0; i < count; i++) {
                const existingShipment = this.form.shipments[i] || {};
                
                newShipments.push({
                    promise_date: existingShipment.promise_date || null,
                    shipping_company: existingShipment.shipping_company || null,
                    tracking_guide: existingShipment.tracking_guide || '',
                    acknowledgement_file: existingShipment.acknowledgement_file || null,
                    products: this.form.products.map(p => {
                        const existingProduct = existingShipment.products?.find(sp => sp.product_id === p.id);
                        
                        let quantity = 0;
                        if (count === 1) {
                            quantity = p.quantity;
                        } else {
                            quantity = existingProduct?.quantity || 0;
                        }

                        return {
                            product_id: p.id,
                            quantity: quantity,
                            name: p.name,
                            part_number: p.part_number, // Solo si lo conservas, sino name basta
                        };
                    })
                });
            }
            this.form.shipments = newShipments;
        },
        getProductInfo(productId) {
            const source = this.form.type === 'venta' ? this.clientProducts : this.catalog_products;
            return source.find(p => p.id === productId);
        },
        getProductTotalQuantity(productId) {
            const productInSale = this.form.products.find(p => p.id === productId);
            return productInSale ? productInSale.quantity : 0;
        },
        getRemainingQuantity(productId) {
            const totalQuantity = this.getProductTotalQuantity(productId);
            const assignedQuantity = this.form.shipments.reduce((sum, shipment) => {
                const productInShipment = shipment.products.find(p => p.product_id === productId);
                return sum + (productInShipment ? productInShipment.quantity : 0);
            }, 0);
            return totalQuantity - assignedQuantity;
        },
        getMaxShippableQuantity(productId, currentShipmentIndex) {
            const totalQuantity = this.getProductTotalQuantity(productId);
            let assignedInOtherShipments = 0;

            this.form.shipments.forEach((shipment, s_index) => {
                if (s_index !== currentShipmentIndex) {
                    const productInShipment = shipment.products.find(p => p.product_id === productId);
                    if (productInShipment) {
                        assignedInOtherShipments += productInShipment.quantity;
                    }
                }
            });

            return totalQuantity - assignedInOtherShipments;
        },
        disabledBeforeToday(date) {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            return date < today;
        },
        async handleBranchChange(branchId) {
            this.form.contact_id = null;
            
            const selectedBranch = this.localBranches.find(b => b.id === branchId);
            this.availableContacts = selectedBranch ? selectedBranch.contacts : [];

            await this.fetchClientProducts();
        },
        async fetchClientProducts() {
            if (!this.form.branch_id) return;
            this.clientProducts = [];
            this.loadingClientProducts = true;
            try {
                const response = await axios.get(route('branches.fetch-products', this.form.branch_id));
                this.clientProducts = response.data;
            } catch (error) {
                console.error("Error fetching client products:", error);
                ElMessage.error('No se pudieron cargar los productos del cliente.');
            } finally {
                this.loadingClientProducts = false;
            }
        },
        // Tras asignar un producto base desde el selector de variantes, se refresca
        // la lista del cliente y se deja seleccionado el producto base.
        async handleBaseProductAssigned({ shouldSelect = false } = {}) {
            await this.fetchClientProducts();
            if (shouldSelect) {
                this.$nextTick(() => this.$refs.saleProductManager?.selectVariant(null));
            }
        },
        async fetchQuoteDetails(quoteId) {
            try {
                const response = await axios.get(route('quotes.details-for-sale', quoteId));
                const quoteData = response.data;

                this.form.branch_id = quoteData.branch_id;
                this.form.freight_option = quoteData.freight_option;
                this.form.freight_cost = quoteData.freight_cost;
                this.form.tooling_cost = quoteData.tooling_cost || '';
                this.form.currency = quoteData.currency;
                this.form.notes = quoteData.notes;

                await this.handleBranchChange(quoteData.branch_id);
                this.form.contact_id = quoteData.contact_id;
                
                this.processQuoteProducts(quoteData.products);

            } catch (error) {
                console.error("Error fetching quote details:", error);
                ElMessage.error('No se pudo cargar la información de la cotización.');
            }
        },
        async processQuoteProducts(quoteProducts) {
            this.form.products = [];
            const clientProductIds = new Set(this.clientProducts.map(p => p.id));

            for (const product of quoteProducts) {
                // Si el usuario está yendo a registrar un producto nuevo, detenemos el procesamiento
                if (this.isLeavingToRegisterProduct) return;

                const hasProduct = clientProductIds.has(product.id);

                if (hasProduct) {
                    this.addProductToSaleForm(product);
                    continue;
                }

                this.productToAssign = product;

                // ¿El producto existe en el catálogo por ID (como padre o como variante)?
                const baseProduct = this.catalog_products.find(p => p.variants?.some(v => v.id === product.id));
                const isInCatalogById = this.catalog_products.some(p => p.id === product.id) || !!baseProduct;

                // Si no está por ID, se busca por NOMBRE EXACTO (para detectar productos ya registrados)
                const nameMatch = !isInCatalogById ? this.findCatalogProductByName(product.name) : null;

                // Si se encontró por nombre y ya está asignado al cliente, se agrega directamente
                if (nameMatch && clientProductIds.has(nameMatch.product.id)) {
                    this.addProductToSaleForm({ ...product, id: nameMatch.product.id, name: nameMatch.product.name });
                    continue;
                }

                if (isInCatalogById && baseProduct) {
                    // Ya registrado como variante
                    this.productToAssign.isNewProduct = false;
                    this.productToAssign.isVariant = true;
                    this.productToAssign.parent = baseProduct;
                    this.productToAssign.missingParent = !clientProductIds.has(baseProduct.id);
                } else if (isInCatalogById) {
                    // Ya registrado como producto base
                    this.productToAssign.isNewProduct = false;
                    this.productToAssign.isVariant = false;
                    this.productToAssign.missingParent = false;
                } else if (nameMatch) {
                    // Ya registrado en el catálogo: se usa el id real del catálogo
                    this.productToAssign.id = nameMatch.product.id;
                    this.productToAssign.name = nameMatch.product.name;
                    this.productToAssign.isNewProduct = false;
                    this.productToAssign.isVariant = !!nameMatch.parent;
                    this.productToAssign.parent = nameMatch.parent;
                    this.productToAssign.missingParent = nameMatch.parent ? !clientProductIds.has(nameMatch.parent.id) : false;
                } else {
                    // PRODUCTO NUEVO: no está registrado en el catálogo de productos
                    this.productToAssign.isNewProduct = true;
                    this.productToAssign.isVariant = false;
                    this.productToAssign.missingParent = false;
                    // Guardamos el id de la línea de cotización para pre-cargar y vincular al registrar
                    this.productToAssign.quote_product_id = (typeof product.id === 'string' && product.id.startsWith('custom_'))
                        ? product.id.replace('custom_', '')
                        : null;
                }

                this.assignProductForm.price = product.unit_price; 
                this.assignProductForm.currency = this.form.currency || 'MXN';
                
                this.assignProductModalVisible = true;

                try {
                    await new Promise((resolve, reject) => {
                        this.resolveAssignProduct = resolve;
                        this.rejectAssignProduct = reject;
                    });
                    // Los productos nuevos no se pueden asociar hasta registrarse en el catálogo
                    if (!this.productToAssign.isNewProduct) {
                        await this.associateAndAddProduct(this.productToAssign);
                    } else {
                        ElMessage.info(`El producto "${product.name}" quedó pendiente. Regístralo en el catálogo y vuelve a esta orden para completarla.`);
                    }
                } catch (e) {
                    ElMessage.info(`Se omitió el producto: "${product.name}"`);
                }
            }
        },
        // Busca un producto en el catálogo por nombre EXACTO (ignorando mayúsculas/minúsculas).
        // Devuelve { product, parent } donde parent es el producto base si es variante, o null.
        findCatalogProductByName(name) {
            if (!name) return null;
            const normalized = name.trim().toLowerCase();

            // Buscar en productos base del catálogo
            const parentMatch = this.catalog_products.find(p => p.name?.trim().toLowerCase() === normalized);
            if (parentMatch) return { product: parentMatch, parent: null };

            // Buscar en variantes del catálogo
            for (const parent of this.catalog_products) {
                const variant = parent.variants?.find(v => v.name?.trim().toLowerCase() === normalized);
                if (variant) return { product: variant, parent };
            }

            return null;
        },
        confirmAssignProduct() {
            if (this.resolveAssignProduct) {
                this.resolveAssignProduct();
                this.assignProductModalVisible = false;
            }
        },
        cancelAssignProduct() {
            if (this.rejectAssignProduct) {
                this.rejectAssignProduct();
                this.assignProductModalVisible = false;
            }
        },
        goRegisterProduct() {
            // Evitamos seguir mostrando modales mientras navegamos a registrar el producto
            this.isLeavingToRegisterProduct = true;
            this.cancelAssignProduct();

            // Pre-cargamos en el formulario el nombre, imagen y precio de la cotización,
            // y el id de la línea para vincular el producto al registrarlo.
            const product = this.productToAssign || {};
            const params = {
                redirect_to: route('sales.edit', this.sale.id),
                name: product.name || '',
            };
            if (product.image_url) params.image_url = product.image_url;
            if (product.quote_product_id) params.quote_product_id = product.quote_product_id;
            if (product.unit_price) params.price = product.unit_price;

            // Al registrarlo en el catálogo se regresará a completar esta orden
            router.visit(route('catalog-products.create', params));
        },
        async associateAndAddProduct(product) {
            try {
                const productsToAssociate = [];
                
                if (product.isVariant && product.missingParent) {
                    productsToAssociate.push({ 
                        product_id: product.parent.id, 
                        price: null, 
                        currency: this.assignProductForm.currency
                    });
                }
                
                productsToAssociate.push({ 
                    product_id: product.id, 
                    price: this.assignProductForm.price,
                    currency: this.assignProductForm.currency
                });
                
                const payload = {
                    products: productsToAssociate
                };
                
                await axios.post(route('branches.add-products', this.form.branch_id), payload);
                ElMessage.success(`Producto(s) asociado(s) al cliente exitosamente.`);
                
                await this.fetchClientProducts();
                
                this.addProductToSaleForm(product);
            } catch (error) {
                console.error("Error associating product:", error);
                ElMessage.error(`No se pudo asociar el producto.`);
            }
        },
        addProductToSaleForm(product) {
            const parent = this.catalog_products.find(p => p.id === product.id) ||
                           this.catalog_products.find(p => p.variants?.some(v => v.id === product.id))?.variants?.find(v => v.id === product.id);

            this.form.products.push({
                id: product.id,
                name: product.name || parent?.name || '',
                media: parent?.media || null,
                quantity: product.quantity,
                price: product.unit_price,
                notes: product.notes,
                customization_details: product.customization_details || [],
                is_new_design: false,
                has_low_price: false,
                low_price_reason: '',
                from_quote: true, // Producto proveniente de cotización, no se puede eliminar
            });
        },
        async storeQuickBranch() {
            this.quickBranchForm.processing = true;
            this.quickBranchForm.errors = {};
            try {
                const response = await axios.post(route('branches.quick-store'), this.quickBranchForm);
                if (response.status === 200) {
                    const newBranch = response.data;
                    this.localBranches.push(newBranch);
                    this.form.branch_id = newBranch.id;
                    await this.handleBranchChange(newBranch.id);
                    this.branchModalVisible = false;
                    this.quickBranchForm.name = '';
                    this.quickBranchForm.rfc = '';
                    ElMessage.success('Cliente/Prospecto creado exitosamente');
                }
            } catch (error) {
                if (error.response && error.response.status === 422) {
                    this.quickBranchForm.errors = error.response.data.errors;
                } else {
                    console.error(error);
                    ElMessage.error('Ocurrió un error al crear el cliente.');
                }
            } finally {
                this.quickBranchForm.processing = false;
            }
        },
        async storeQuickContact() {
            if (!this.form.branch_id) {
                 ElMessage.warning('Primero debes seleccionar un cliente.');
                 return;
            }
            this.quickContactForm.processing = true;
            this.quickContactForm.errors = {};
            try {
                const response = await axios.post(route('branches.quick-store.contact', { branch: this.form.branch_id }), this.quickContactForm);
                if (response.status === 200) {
                    const newContact = response.data;
                    this.availableContacts.push(newContact);
                    
                    const parentBranch = this.localBranches.find(b => b.id === this.form.branch_id);
                    if (parentBranch) {
                        parentBranch.contacts.push(newContact);
                    }

                    this.form.contact_id = newContact.id;
                    this.contactModalVisible = false;
                    this.quickContactForm.name = '';
                    this.quickContactForm.charge = '';
                    this.quickContactForm.area = '';
                    ElMessage.success('Contacto creado exitosamente');
                }
            } catch (error)
            {
                if (error.response && error.response.status === 422) {
                    this.quickContactForm.errors = error.response.data.errors;
                } else {
                    console.error(error);
                    ElMessage.error('Ocurrió un error al crear el contacto.');
                }
            } finally {
                this.quickContactForm.processing = false;
            }
        },
    },
    created() {
        this.localBranches = [...this.branches];
    },
    async mounted() {
        if (this.form.type !== 'stock' && this.form.branch_id) {
            const selectedBranch = this.branches.find(b => b.id === this.form.branch_id);
            this.availableContacts = selectedBranch ? selectedBranch.contacts : [];
            await this.fetchClientProducts();
        }

        // Asegura que las parcialidades se muestren correctamente al cargar la página
        if (this.form.type !== 'stock') {
           this.generateShipmentPartials(this.form.shipping_option);
        }
    }
};
</script>

<style scoped>
.sale-field-missing :deep(.el-input__wrapper),
.sale-field-missing :deep(.el-select__wrapper),
.sale-field-missing :deep(.el-textarea__inner),
.sale-field-missing :deep(input),
.sale-field-missing :deep(textarea),
.sale-field-missing :deep(.el-input-number) {
    border-color: #ef4444 !important;
    box-shadow: 0 0 0 1px #ef4444 inset !important;
}

.sale-field-missing :deep(label),
.sale-field-missing :deep(.el-select__placeholder) {
    color: #dc2626 !important;
}

.sale-field-missing :deep(.border-dashed) {
    border-color: #ef4444 !important;
}

.sale-field-missing-section {
    border: 2px solid #ef4444;
    border-radius: 0.75rem;
    padding: 0.75rem;
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.12);
}
</style>