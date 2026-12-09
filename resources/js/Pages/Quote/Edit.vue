<template>
    <AppLayout title="Editar Cotización">
        <!-- Panel Flotante de Notas -->
        <BranchNotes v-if="form.branch_id" :branch-id="form.branch_id" />

        <!-- Encabezado -->
        <div class="px-4 sm:px-0 flex justify-between items-center">
            <div class="flex items-center space-x-2">
                <Back :href="route('quotes.index')" />
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                    Editar cotización COT-{{ quote.id }}
                </h2>
            </div>
        </div>

        <!-- Formulario principal -->
        <div ref="formContainer" class="py-7">
            <div class="max-w-[72rem] mx-auto sm:px-6 lg:px-8">
                <div class="bg-white dark:bg-slate-900 overflow-hidden shadow-xl sm:rounded-lg p-3 md:p-9 relative">
                    
                    <form @submit.prevent="update">
                        <!-- SECCIÓN 1: INFORMACIÓN GENERAL -->
                        <div class="flex justify-between items-center">
                            <el-divider content-position="left" class="flex-grow">
                                <span>Información General</span>
                            </el-divider>
                             <!-- Botón para ver productos del cliente -->
                            <div v-if="form.branch_id" class="ml-4">
                                <SecondaryButton type="button" @click="showClientProductsDrawer = true">
                                    <i class="fa-solid fa-box-open mr-2"></i>
                                    Ver productos
                                </SecondaryButton>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-3">
                            <div class="col-span-full mb-5">
                                <el-radio-group v-model="form.is_spanish_template" size="small">
                                    <el-radio-button :label="true">Plantilla en Español</el-radio-button>
                                    <el-radio-button :label="false">Plantilla en Inglés</el-radio-button>
                                </el-radio-group>
                            </div>
                            <!-- Selector de Cliente con creación rápida -->
                            <div>
                                <InputLabel value="Cliente*" />
                                <div class="flex items-center space-x-2">
                                    <el-select v-model="form.branch_id" filterable placeholder="Selecciona un cliente" class="!w-full">
                                        <el-option v-for="branch in localBranches" :key="branch.id" :label="branch.name" :value="branch.id" />
                                    </el-select>
                                    <el-button @click="branchModalVisible = true" type="primary" circle plain>
                                        <i class="fa-solid fa-plus"></i>
                                    </el-button>
                                </div>
                                <InputError :message="form.errors.branch_id" />
                            </div>

                            <!-- Campos que se llenan con el contacto -->
                            <div>
                                <InputLabel value="Persona que recibe*" />
                                <div class="flex items-center space-x-2 mt-1">
                                    <el-select v-model="receiver_prefix" class="!w-2/3 md:!w-2/4">
                                        <el-option label="Ing." value="Ing. " />
                                        <el-option label="Lic." value="Lic. " />
                                        <el-option label="Dr." value="Dr. " />
                                        <el-option label="Arq." value="Arq. " />
                                        <el-option label="Mtro." value="Mtro. " />
                                        <el-option label="Sr." value="Sr. " />
                                        <el-option label="Sra." value="Sra. " />
                                        <el-option label="Srita." value="Srita. " />
                                        <el-option label="Ninguno" value="" />
                                    </el-select>
                                    <input type="text" v-model="receiver_name" class="border-gray-300 dark:border-gray-700 dark:bg-slate-900 dark:text-gray-300 focus:border-indigo-500 dark:focus:border-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 rounded-md shadow-sm w-full" placeholder="Ej. Juan Pérez" required />
                                </div>
                                <InputError :message="form.errors.receiver" />
                            </div>
                            <TextInput :label="form.is_spanish_template ? 'Departamento / Puesto*' : 'Departamento / Puesto* (En inglés)'" v-model="form.department" :error="form.errors.department" placeholder="Selecciona un contacto" />
                            
                            <div>
                                <InputLabel value="Dias para primera producción*" />
                                <el-select v-model="form.first_production_days" placeholder="Selecciona">
                                    <el-option
                                        v-for="item in form.is_spanish_template ? firstProductionDaysList : firstProductionDaysListEnglish"
                                        :key="item" :label="item" :value="item" />
                                </el-select>
                                <InputError :message="form.errors.first_production_days" />
                            </div>

                            <!-- NUEVO CAMPO: Vigencia (Validity) -->
                            <TextInput 
                                :label="form.is_spanish_template ? 'Vigencia de la cotización (Opcional)' : 'Quote validity (Optional)'" 
                                v-model="form.validity" 
                                :error="form.errors.validity" 
                                :placeholder="form.is_spanish_template ? 'Ej. Cotización válida por 21 días' : 'Ej. Quote valid for 21 days'" 
                            />

                            <div>
                                <InputLabel value="Moneda general*" />
                                <el-select v-model="form.currency" placeholder="Selecciona la moneda" class="!w-full">
                                    <el-option label="MXN (Peso Mexicano)" value="MXN" />
                                    <el-option label="USD (Dólar Americano)" value="USD" />
                                </el-select>
                                <InputError :message="form.errors.currency" />
                            </div>

                            <div class="col-span-1 md:col-span-full">
                                <InputLabel :value="form.is_spanish_template ? 'Notas generales (opcional)' : 'Notas generales (opcional)(En inglés)'" />
                            
                                <editor
                                    api-key="6wv6th13eisrze7klszq4wnlmgjcgaodezi469shqsn3v1zc" 
                                    v-model="form.notes"
                                    id="quote-notes-editor"
                                    :init="tinymceInit"
                                />
                            </div>
                        </div>

                        <!-- SECCIÓN 2: COSTOS DE HERRAMENTAL Y FLETE -->
                        <el-divider content-position="left" class="!mt-8">
                            <span>Costos Adicionales</span>
                        </el-divider>

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-5 gap-y-4 items-start">
                             <TextInput :label="isToolingCostRequired ? 'Costo de Herramental*' : 'Costo de Herramental'" 
                                v-model="form.tooling_cost" 
                                :error="form.errors.tooling_cost" 
                                :placeholder="'Ej. 500.00'" :helpContent="'(Agregar Moneda manualmente $MXN/$USD)'">
                             </TextInput>
                             <div class="flex items-center space-x-2 mt-8">
                                <label class="flex items-center">
                                    <Checkbox v-model:checked="form.is_tooling_cost_stroked" class="bg-transparent border-gray-500" />
                                    <span class="ml-2 text-gray-400">Tachar:</span>
                                </label>
                                <span class="text-gray-500" :class="{ 'line-through': form.is_tooling_cost_stroked }">
                                    {{ form.tooling_cost }}
                                </span>
                             </div>
                             <div></div> <!-- Espaciador -->
                            <div>
                                <InputLabel value="Opción de flete*" />

                                <el-select
                                    v-model="form.freight_option"
                                    :placeholder="form.is_spanish_template ? 'Selecciona el flete' : 'Select freight option (Selecciona el flete)'"
                                    class="!w-full"
                                >
                                    <el-option
                                        :label="form.is_spanish_template ? 'Por cuenta del cliente' : 'Paid by the client'"
                                        :value="form.is_spanish_template ? 'Por cuenta del cliente' : 'Paid by the client'" />
                                    <el-option
                                        :label="form.is_spanish_template ? 'Cargo prorrateado en productos' : 'Freight cost prorated across products'"
                                        :value="form.is_spanish_template ? 'Cargo de flete prorrateado en productos' : 'Freight cost prorated across products'" />
                                    <el-option
                                        :label="form.is_spanish_template ? 'E3D absorbe el costo' : 'Company absorbs the cost'"
                                        :value="form.is_spanish_template ? 'E3D absorbe el costo de flete' : 'Company absorbs the freight cost'" />
                                    <el-option
                                        :label="form.is_spanish_template ? 'El cliente manda la guia' : 'Client sends the shipping label'"
                                        :value="form.is_spanish_template ? 'El cliente manda la guía' : 'Client sends the shipping label'" />
                                </el-select>

                                <InputError :message="form.errors.freight_option" />
                            </div>
                            <TextInput v-if="form.freight_option !== 'El cliente manda la guia' && form.freight_option !== 'Client sends the shipping label'" 
                                label="Costo de Flete" v-model="form.freight_cost" :helpContent="'Si no tiene costo, escribe 0 (Cero)'" 
                                :formatAsNumber="true" type="number" :placeholder="'Ej. 500.00'" :error="form.errors.freight_cost">
                               <template #icon-left><i class="fa-solid fa-dollar-sign"></i></template>
                            </TextInput>
                            <div v-if="form.freight_option !== 'El cliente manda la guia' && form.freight_option !== 'Client sends the shipping label'" class="flex items-center space-x-2 mt-8">
                                <label class="flex items-center">
                                    <Checkbox v-model:checked="form.is_freight_cost_stroked" class="bg-transparent border-gray-500" />
                                    <span class="ml-2 text-gray-400">Tachar:</span>
                                </label>
                                <span class="text-gray-500" :class="{ 'line-through': form.is_freight_cost_stroked }">
                                    ${{ formatNumber(form.freight_cost) }} {{ form.currency }}
                                </span>
                            </div>

                            <label class="flex items-center col-span-full">
                                <Checkbox v-model:checked="form.show_breakdown" class="bg-transparent border-gray-500" />
                                <span class="ml-2 text-gray-400">Mostrar totales</span>
                            </label>
                        </div>

                        <!-- SECCIÓN 3: PRODUCTOS -->
                        <el-divider content-position="left" class="!mt-8">
                            <span>Productos a Cotizar</span>
                        </el-divider>

                        <div ref="formProducts" class="bg-gray-50 dark:bg-slate-800 p-4 rounded-lg">
                            <div class="flex justify-between items-center space-x-2 mb-3">
                                <el-tooltip content="Refrescar lista de productos" placement="top">
                                    <button @click="fetchCatalogProducts" type="button" class="text-primary">
                                        <i class="fa-solid fa-arrows-rotate"></i>
                                    </button>
                                </el-tooltip>
                                <a :href="route('catalog-products.create')" target="_blank" class="text-primary hover:underline text-sm ml-2">+ Agregar nuevo producto al sistema</a>
                            </div>

                            <!-- Formulario de producto individual -->
                            <div class="grid grid-cols-1 lg:grid-cols-4 gap-3 items-start">
                                
                                <!-- Toggle Nuevo/Catalogo -->
                                <div class="col-span-full mb-1">
                                    <label class="flex items-center cursor-pointer w-max">
                                        <Checkbox v-model:checked="currentProduct.is_custom" class="bg-transparent border-blue-500 text-blue-600 focus:ring-blue-500" />
                                        <span class="ml-2 text-blue-700 font-bold dark:text-blue-400">Es producto nuevo (Fuera de catálogo)</span>
                                    </label>
                                </div>

                                <!-- PRODUCTO DE CATÁLOGO (CON PADRES Y VARIANTES) -->
                                <div v-if="!currentProduct.is_custom" class="lg:col-span-full bg-white dark:bg-slate-900/50 p-4 rounded-lg border border-gray-200 dark:border-slate-700 shadow-sm mb-3">
                                    <div class="mb-4">
                                        <p class="text-sm text-gray-700 dark:text-gray-300 mb-2 font-semibold">
                                            <span class="bg-primary text-white px-2 py-0.5 rounded-full mr-1 text-xs">1</span>
                                            Selecciona el producto base (sin personalización). <span class="font-normal text-gray-500 text-xs ml-1">Ej. Llavero chevrolet (negro) con medallón</span>
                                        </p>
                                        <div class="flex flex-wrap items-center gap-2 mb-2">
                                            <el-radio-group v-model="productSource" size="small">
                                                <el-radio-button label="all">
                                                    <i class="fa-solid fa-boxes-stacked mr-1"></i> Todos los productos
                                                </el-radio-button>
                                                <el-radio-button label="client">
                                                    <i class="fa-solid fa-user-check mr-1"></i> Solo productos del cliente
                                                </el-radio-button>
                                            </el-radio-group>
                                            <span v-if="productSource === 'client'" class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ selectableBaseProducts.length }} producto(s) del cliente disponibles.
                                            </span>
                                        </div>
                                        <el-select @change="handleBaseProductChange" v-model="selectedBaseProductId" filterable placeholder="Buscar producto base" class="w-full md:w-1/2" no-data-text="Sin productos disponibles">
                                            <el-option class="!w-[500px]" v-for="product in selectableBaseProducts" 
                                                :key="product.id" 
                                                :label="`${product.name} (${product.code})`" 
                                                :value="product.id"
                                                 />
                                        </el-select>
                                    </div>

                                    <!-- Variants Section -->
                                    <div v-if="selectedBaseProductId && availableVariants.length" class="animate-fade-in-down">
                                        <el-divider border-style="dashed" />
                                        
                                        <!-- Buscador de Variantes -->
                                        <div class="flex flex-col md:flex-row md:justify-between md:items-center mb-4 gap-3">
                                            <p class="text-sm text-gray-700 dark:text-gray-300 font-semibold">
                                                <span class="bg-primary text-white px-2 py-0.5 rounded-full mr-1 text-xs">2</span>
                                                (Opcional) Selecciona una variante o personalización:
                                            </p>
                                            <el-input
                                                v-model="variantSearchQuery"
                                                placeholder="Buscar variante por nombre o código..."
                                                clearable
                                                class="w-full md:w-72"
                                            >
                                                <template #prefix>
                                                    <i class="fa-solid fa-search"></i>
                                                </template>
                                            </el-input>
                                        </div>

                                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-4 max-h-96 overflow-auto">
                                            <!-- Base Product Card (Option to not use variant) -->
                                            <div v-show="!variantSearchQuery && showBaseProductOption" @click="selectVariant(null)"
                                                 :class="['cursor-pointer border rounded-xl p-2 transition-all shadow-sm hover:shadow-md flex flex-col items-center justify-between', selectedVariantId === null ? 'border-primary ring-2 ring-primary bg-blue-50 dark:bg-blue-900/20' : 'border-gray-200 dark:border-slate-700 hover:border-primary/50 bg-gray-50 dark:bg-slate-800/50']">
                                                <div class="w-full aspect-square bg-gray-200 dark:bg-slate-700 flex items-center justify-center rounded-lg mb-2">
                                                    <i class="fa-solid fa-box text-gray-400 text-3xl"></i>
                                                </div>
                                                <p class="text-[11px] font-bold text-center text-gray-700 dark:text-gray-300 leading-tight">Sin personalización</p>
                                                <p class="text-[10px] text-gray-500 text-center mt-1">(Usar producto base)</p>
                                            </div>

                                            <!-- Mensaje si no hay resultados en la búsqueda -->
                                            <div v-if="filteredVariants.length === 0" class="col-span-full py-4 text-center text-gray-500 text-sm">
                                                No se encontraron variantes que coincidan con "{{ variantSearchQuery }}".
                                            </div>

                                            <!-- Variants Cards -->
                                            <div v-for="variant in filteredVariants" :key="variant.id"
                                                 @click="selectVariant(variant)"
                                                 :class="['cursor-pointer border rounded-xl p-2 transition-all shadow-sm hover:shadow-md flex flex-col items-center justify-between', selectedVariantId === variant.id ? 'border-primary ring-2 ring-primary bg-blue-50 dark:bg-blue-900/20' : 'border-gray-200 dark:border-slate-700 hover:border-primary/50 bg-white dark:bg-slate-800']">
                                                <div class="w-full aspect-square mb-2 rounded-lg overflow-hidden relative group bg-gray-100 dark:bg-slate-700">
                                                    <el-image
                                                        v-if="variant.media?.length"
                                                        :src="variant.media[0].original_url"
                                                        fit="cover"
                                                        class="w-full h-full"
                                                    />
                                                    <button
                                                        v-if="variant.media?.length"
                                                        type="button"
                                                        @click.stop="openVariantImage(variant)"
                                                        title="Ver imagen ampliada"
                                                        aria-label="Ver imagen ampliada"
                                                        class="absolute top-1.5 right-1.5 z-10 flex h-7 w-7 items-center justify-center rounded-full bg-black/55 text-white shadow transition-colors hover:bg-black/75"
                                                    >
                                                        <i class="fa-solid fa-magnifying-glass-plus pointer-events-none text-xs"></i>
                                                    </button>
                                                    <div v-else class="w-full h-full flex items-center justify-center">
                                                        <i class="fa-solid fa-image text-gray-400 text-3xl"></i>
                                                    </div>
                                                </div>
                                                <p class="text-[11px] font-bold text-center text-gray-700 dark:text-gray-300 leading-tight w-full break-words">{{ variant.name }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- PRODUCTO NUEVO (CUSTOM) -->
                                <div v-else class="lg:col-span-full grid grid-cols-1 md:grid-cols-2 gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-md border border-blue-200 dark:border-blue-800">
                                    <div class="col-span-full">
                                        <InputLabel value="Nombre del producto*" />
                                        <TextInput v-model="currentProduct.custom_name" placeholder="Ej. Troquel especial" />
                                    </div>
                                    <div class="w-full">
                                        <InputLabel value="Unidad de medida" />
                                        <el-select class="!w-full" v-model="currentProduct.custom_measure_unit" filterable clearable placeholder="Selecciona la unidad de medida"
                                            no-data-text="No hay unidades de medida registradas"
                                            no-match-text="No se encontraron coincidencias">
                                            <el-option v-for="(item, index) in mesureUnits" :key="index" :label="item" :value="item" />
                                        </el-select>
                                        <InputError :message="form.errors.measure_unit" class="mt-1" />
                                    </div>
                                    <div class="col-span-full">
                                        <InputLabel value="Imagen (Opcional)" />
                                        <input type="file" accept="image/*" @change="handleImageUpload" class="mt-1 block w-full text-xs text-slate-500 file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-blue-100 file:text-blue-700 hover:file:bg-blue-200 dark:file:bg-slate-700 dark:file:text-slate-300 dark:hover:file:bg-slate-600" />
                                    </div>
                                </div>

                                <!-- Siempre visibles: Cantidad y Precio -->
                                <div class="lg:col-span-2">
                                    <TextInput label="Cantidad*" v-model="currentProduct.quantity" type="number" />
                                </div>
                                
                                <div class="lg:col-span-2">
                                    <TextInput label="Precio Unitario (Venta)*" v-model="currentProduct.unit_price" type="number" :formatAsNumber="true">
                                        <template #icon-left><i class="fa-solid fa-dollar-sign"></i></template>
                                    </TextInput>
                                </div>

                                <!-- NUEVO: Alerta y campo de justificación cuando el precio es bajo -->
                                <div v-if="isPriceLow" class="col-span-full mt-2 p-3 bg-amber-50 dark:bg-amber-900/20 rounded-md border border-amber-200 dark:border-amber-800 animate-fade-in-down">
                                    <p class="text-amber-600 dark:text-amber-400 text-xs font-bold mb-2">
                                        <i class="fa-solid fa-triangle-exclamation"></i> Precio por debajo del mínimo permitido. Por favor, justifica esta decisión para su validación.
                                    </p>
                                    <TextInput 
                                        label="Razón del precio*" 
                                        v-model="currentProduct.low_price_reason" 
                                        :isTextarea="true" 
                                        placeholder="Justifica este precio..." 
                                    />

                                    <div class="mt-3">
                                        <InputLabel value="Evidencia fotográfica*" />
                                        <input type="file" accept="image/*" @change="handleLowPriceEvidenceUpload"
                                            class="mt-1 block w-full text-xs text-slate-500 file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-amber-100 file:text-amber-700 hover:file:bg-amber-200 dark:file:bg-slate-700 dark:file:text-slate-300 dark:hover:file:bg-slate-600" />
                                        <div v-if="currentProduct.low_price_evidence_preview" class="mt-2">
                                            <img :src="currentProduct.low_price_evidence_preview" alt="Evidencia de precio bajo"
                                                class="max-h-32 rounded border border-amber-200 dark:border-amber-800" />
                                        </div>
                                        <p class="text-[10px] text-gray-500 dark:text-gray-400 mt-1">
                                            Adjunta una captura o foto que respalde el precio autorizado.
                                        </p>
                                    </div>
                                </div>

                                <!-- Estado de carga -->
                                <LoadingIsoLogo class="col-span-full" v-if="loadingProductData" />

                                <!-- Tarjeta de producto seleccionado (Previsualización) -->
                                <div class="flex items-start space-x-4 p-2 bg-gray-100 dark:bg-slate-900/50 rounded-md col-span-full mb-2" v-else-if="currentProduct.id || currentProduct.is_custom">
                                    <figure class="relative flex items-center justify-center w-32 h-32 min-w-32 rounded-2xl border border-gray-200 dark:border-slate-900 overflow-hidden shadow-lg bg-white dark:bg-slate-800 transition transform hover:shadow-xl">
                                        <!-- Imagen de producto nuevo -->
                                        <img v-if="currentProduct.is_custom && currentProduct.image_preview"
                                            :src="currentProduct.image_preview" 
                                            class="rounded-2xl w-full h-full object-cover transition duration-300 ease-in-out hover:opacity-95">
                                        <!-- Imagen de producto de catalogo -->
                                        <img v-else-if="!currentProduct.is_custom && currentProduct.media?.length"
                                            :src="currentProduct.media[0]?.original_url" 
                                            class="rounded-2xl w-full h-full object-cover transition duration-300 ease-in-out hover:opacity-95">
                                        <!-- Placeholder -->
                                        <div v-else class="flex flex-col items-center justify-center text-gray-400 dark:text-slate-500">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                            </svg>
                                            <p class="text-xs">Sin imagen</p>
                                        </div>
                                    </figure>

                                    <!-- informacion  -->
                                    <div class="text-sm">
                                        <template v-if="currentProduct.is_custom">
                                            <span class="px-2 py-1 text-xs font-semibold text-blue-800 bg-blue-200 rounded-full mb-2 inline-block">Producto Nuevo</span>
                                            <p class="text-gray-700 dark:text-gray-300">
                                                Nombre: <strong>{{ currentProduct.custom_name || 'Sin especificar' }}</strong>
                                            </p>
                                            <p class="text-gray-500 dark:text-gray-400">
                                                Precio: <strong>${{ formatNumber(currentProduct.custom_cost) }}</strong>
                                            </p>
                                        </template>
                                        <template v-else>
                                            <!-- Etiqueta de producto de cliente -->
                                            <span v-if="currentProduct.isClientProduct" class="px-2 py-1 text-xs font-semibold text-green-800 bg-green-200 rounded-full mb-2 inline-block">
                                                Producto de cliente
                                            </span>
                                            <p class="text-gray-500 dark:text-gray-300">
                                                Producto Seleccionado: <strong class="text-primary">{{ getProductName(currentProduct.id) }}</strong>
                                            </p>
                                            <p class="text-gray-500 dark:text-gray-300">
                                                Stock: <strong>{{ currentProduct.storages?.[0]?.quantity ?? 0 }}</strong> unidades
                                            </p>
                                            <p class="text-gray-500 dark:text-gray-300">
                                                Ubicación: <strong>{{ currentProduct.storages?.[0]?.location ?? 'No asignado' }}</strong>
                                            </p>
                                            <!-- <p class="text-gray-500 dark:text-gray-300">
                                                Precio base: <strong>${{ formatNumber(currentProduct.base_price) ?? '0.00' }}</strong>
                                            </p> -->
                                            <!-- Precio actual del cliente -->
                                            <p v-if="currentProduct.isClientProduct" class="text-green-600 dark:text-green-400 font-semibold mt-1">
                                                Precio actual: <strong>${{ formatNumber(currentProduct.current_price) ?? '0.00' }}</strong>
                                            </p>
                                            <p v-if="currentProduct.isClientProduct && !currentProduct.price_history?.length" class="text-xs text-gray-500 dark:text-gray-400 italic mt-1">
                                                Este cliente aún no tiene un precio de referencia registrado para este producto.
                                            </p>

                                            <!-- Precios especiales por volumen del cliente -->
                                            <el-tooltip v-if="currentProduct.isClientProduct && currentProduct.volume_prices?.length" placement="right" :teleported="false">
                                                <template #content>
                                                    <div class="text-xs max-h-56 overflow-y-auto">
                                                        <p class="font-semibold mb-1">Precios especiales por volumen</p>
                                                        <div v-for="(tier, index) in currentProduct.volume_prices" :key="tier.id ?? index" class="flex justify-between gap-4">
                                                            <span>{{ formatVolumeRange(tier) }}</span>
                                                            <span class="font-semibold">${{ tier.price }} {{ tier.currency }}</span>
                                                        </div>
                                                    </div>
                                                </template>
                                                <span class="inline-flex items-center mt-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 underline decoration-dotted cursor-help">
                                                    <i class="fa-solid fa-layer-group mr-1"></i> Ver precios especiales por volumen
                                                </span>
                                            </el-tooltip>

                                            <!-- Antigüedad del precio de referencia (semáforo) -->
                                            <div v-if="currentProduct.isClientProduct && clientPriceAge"
                                                class="mt-2 inline-flex items-center gap-2 rounded-md py-1 px-2 text-xs font-medium"
                                                :class="clientPriceAge.classMap">
                                                <i class="fa-solid fa-clock-rotate-left opacity-70"></i>
                                                Último cambio de precio: {{ clientPriceAge.text }}
                                            </div>

                                            <!-- Actualizar precio de referencia del cliente -->
                                            <button v-if="currentProduct.isClientProduct" type="button" @click="openClientPriceModal"
                                                class="mt-2 flex items-center gap-2 rounded-md bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold px-3 py-1.5 transition-colors">
                                                <i class="fa-solid fa-dollar-sign"></i>
                                                Actualizar precio de referencia para este cliente
                                            </button>
                                        </template>
                                    </div>
                                </div>

                                <!-- --- COMPONENTES Y CAPACIDAD DE PRODUCCIÓN --- -->
                                <div v-if="currentProduct.components?.length && !currentProduct.is_custom" class="lg:col-span-full mt-4 pt-4 border-t border-gray-300 dark:border-slate-800">
                                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-end mb-3 gap-2">
                                        <h4 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Componentes para Producción</h4>

                                        <!-- INDICADOR DE CAPACIDAD DE PRODUCCIÓN -->
                                        <div class="text-xs px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-700 shadow-sm flex items-center">
                                            <i class="fa-solid fa-boxes-stacked mr-2"></i>
                                            <span>
                                                Capacidad Máxima de Producción:
                                                <strong class="text-sm ml-1">{{ formatQuantity(maxProducibleQuantity) }}</strong> sets
                                            </span>
                                        </div>
                                    </div>

                                    <ul class="space-y-2">
                                        <li v-for="component in currentProduct.components" :key="component.id" class="flex items-center justify-between text-sm p-2 rounded-lg bg-white dark:bg-slate-800 shadow-sm">
                                            <div class="flex items-center space-x-3">
                                                <figure
                                                    class="relative flex items-center justify-center size-12 min-w-12 rounded-lg border border-gray-200 dark:border-slate-900 overflow-hidden shadow-sm bg-gray-50 dark:bg-slate-700">
                                                    <img v-if="component.media?.length"
                                                        :src="component.media[0]?.original_url"
                                                        alt="Imagen del componente"
                                                        class="rounded-lg w-full h-full object-cover"
                                                    >
                                                    <div v-else class="flex flex-col items-center justify-center text-gray-400 dark:text-slate-500">
                                                        <i class="fa-solid fa-image"></i>
                                                    </div>
                                                </figure>
                                                <div>
                                                    <p class="font-medium text-gray-900 dark:text-gray-100">{{ component.name }}</p>
                                                    <p class="text-xs text-gray-500 dark:text-gray-400">Requerido: {{ component.pivot.quantity }} {{ component.measure_unit }}</p>
                                                    <p class="text-[11px] text-gray-400 mt-0.5">Stock Mínimo: {{ component.min_quantity?.toLocaleString() ?? 0 }} {{ component.measure_unit }}</p>
                                                </div>
                                            </div>
                                            <div class="flex items-center space-x-3 text-right">
                                                <div v-if="(component.storages[0]?.quantity ?? 0) < component.min_quantity" class="text-yellow-500" title="El stock está por debajo del mínimo requerido">
                                                    <i class="fa-solid fa-circle-exclamation text-lg"></i>
                                                </div>
                                                <span class="font-bold text-base" :class="{
                                                    'text-red-500': (component.storages[0]?.quantity ?? 0) == 0,
                                                    'text-yellow-500': (component.storages[0]?.quantity ?? 0) > 0 && (component.storages[0]?.quantity ?? 0) < component.min_quantity,
                                                    'text-green-500 dark:text-green-400': (component.storages[0]?.quantity ?? 0) >= component.min_quantity
                                                }">
                                                    {{ formatNumber(component.storages[0]?.quantity) ?? 0 }}
                                                    <span class="font-normal text-xs text-gray-500 dark:text-gray-400">en stock</span>
                                                </span>
                                            </div>
                                        </li>
                                    </ul>
                                </div>

                                <div v-if="currentProduct.id || currentProduct.is_custom" class="col-span-full flex space-x-2 items-center">
                                    <InputLabel value="¿Mostrar imagen en cotización?" />
                                    <el-switch v-model="currentProduct.show_image" inline-prompt size="large"
                                        style="--el-switch-on-color: #0355B5; --el-switch-off-color: #CCCCCC" active-text="Si"
                                        inactive-text="No" />
                                </div>

                                <!-- CHECKBOX DE RESURTIDO A NIVEL PRODUCTO (Solo si es de catálogo) -->
                                <div v-if="currentProduct.id && !currentProduct.is_custom" class="col-span-full flex items-center bg-gray-50 dark:bg-slate-800 px-3 py-2 rounded-lg border border-gray-200 dark:border-slate-700 w-max animate-fade-in mb-2 mt-1">
                                    <label class="flex items-center cursor-pointer">
                                        <Checkbox v-model:checked="currentProduct.is_restock" class="bg-transparent border-blue-500 text-blue-600 focus:ring-blue-500" />
                                        <span class="ml-2 text-blue-700 dark:text-blue-400 font-bold text-sm">Es resurtido</span>
                                    </label>
                                    <el-tooltip placement="top">
                                        <template #content>
                                            <div class="text-center">
                                                Marca esta casilla si el cliente ya había<br>
                                                comprado este producto antes. Así, el<br>
                                                costo de herramental <b>no será obligatorio</b>.
                                            </div>
                                        </template>
                                        <div class="rounded-full border border-primary size-4 flex items-center justify-center ml-2 cursor-help transition hover:bg-primary hover:text-white">
                                            <i class="fa-solid fa-info text-primary hover:text-white text-[9px]"></i>
                                        </div>
                                    </el-tooltip>
                                </div>

                                <!-- MENSAJE INFORMATIVO PARA PRODUCTOS CUSTOM -->
                                <div v-if="currentProduct.is_custom" class="col-span-full mt-1 mb-2 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-md border border-blue-200 dark:border-blue-800 animate-fade-in-down">
                                    <p class="text-blue-600 dark:text-blue-400 text-xs font-bold">
                                        <i class="fa-solid fa-circle-info"></i> Al ser un producto nuevo (fuera de catálogo), es obligatorio un costo de herramental.
                                    </p>
                                </div>

                                <div class="lg:col-span-full">
                                     <TextInput label="Notas del producto (opcional)" v-model="currentProduct.notes" type="textarea" :isTextarea="true" :withMaxLength="true" :maxLength="500" />
                                </div>

                                <label class="flex items-center col-span-full">
                                    <Checkbox v-model:checked="form.has_customization" class="bg-transparent border-gray-500" />
                                    <span class="ml-2 text-gray-400">Agregar personalización al producto</span>
                                </label>
                                
                                <!-- SECCIÓN DE PERSONALIZACIÓN DINÁMICA -->
                                <div v-if="form.has_customization" class="lg:col-span-full mt-3 p-4 border border-dashed dark:border-slate-700 rounded-lg">
                                    <h4 class="font-semibold mb-3 text-gray-700 dark:text-gray-300">Detalles de Personalización</h4>
                                    
                                    <!-- Inputs para agregar nuevo detalle -->
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-start">
                                        <div>
                                            <InputLabel value="Tipo*" />
                                            <el-select v-model="newCustomization.type" placeholder="Selecciona" class="!w-full">
                                                <el-option v-for="item in customizationTypes" :key="item" :label="item" :value="item" />
                                            </el-select>
                                        </div>
                                        <TextInput label="Concepto*" v-model="newCustomization.key" placeholder="Ej. Teléfono" />
                                        <TextInput label="Valor" v-model="newCustomization.value" placeholder="Ej. 3312158856" />
                                    </div>
                                    <div class="flex justify-end mt-2">
                                        <SecondaryButton @click="addCustomizationDetail" type="button" :disabled="!newCustomization.type || !newCustomization.key">
                                            <i class="fa-solid fa-plus mr-2"></i>
                                            Agregar Detalle
                                        </SecondaryButton>
                                    </div>

                                    <!-- Lista de detalles agregados al producto actual -->
                                    <div v-if="currentProduct.customization_details && currentProduct.customization_details.length" class="mt-4">
                                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Detalles agregados:</p>
                                        <div class="flex flex-wrap gap-2">
                                            <el-tag
                                                v-for="(detail, index) in currentProduct.customization_details"
                                                :key="index"
                                                closable
                                                @close="removeCustomizationDetail(index)"
                                                type="info"
                                                size="large"
                                                class="!h-auto"
                                            >
                                                <span class="whitespace-normal">
                                                    <strong>{{ detail.type }}</strong> | {{ detail.key }}: {{ detail.value }}
                                                </span>
                                            </el-tag>
                                        </div>
                                    </div>
                                </div>

                                <div class="pt-2 col-span-full">
                                    <SecondaryButton @click="addProduct" type="button" :disabled="isAddProductDisabled">
                                        {{ editIndex !== null ? 'Actualizar producto' : 'Agregar producto' }}
                                    </SecondaryButton>
                                    <button @click="resetCurrentProduct" v-if="editIndex !== null" type="button" class="text-sm text-gray-500 hover:text-red-500 ml-3">
                                        Cancelar edición
                                    </button>
                                </div>
                            </div>
                        </div>
                        <InputError :message="form.errors.products" class="mt-2" />

                        <!-- Lista de productos agregados con nuevo estilo -->
                        <div v-if="form.products.length" class="mt-5">
                            <h3 class="font-bold mb-2 text-gray-800 dark:text-gray-200">Lista de productos agregados</h3>
                            <ul class="rounded-lg bg-gray-100 dark:bg-slate-800 p-3 space-y-2">
                                <li v-for="(product, index) in form.products" :key="index" class="flex justify-between items-center p-3 rounded-md transition-colors"
                                    :class="{ 'bg-blue-100 dark:bg-blue-900/50': editIndex === index }">
                                    <div class="flex items-center space-x-4">
                                        <!-- Imagen miniatura en lista -->
                                        <div class="w-12 h-12 rounded-md overflow-hidden bg-gray-200 shrink-0">
                                            <img v-if="product.is_custom && product.image_preview" :src="product.image_preview" class="w-full h-full object-cover" />
                                            <img v-else-if="!product.is_custom && product.media?.length" :src="product.media[0]?.original_url" class="w-full h-full object-cover" />
                                            <div v-else class="w-full h-full flex items-center justify-center text-gray-400"><i class="fa-solid fa-image"></i></div>
                                        </div>
                                        
                                        <span class="text-sm text-gray-800 dark:text-gray-200">
                                            <p class="font-bold text-primary flex items-center space-x-2">
                                                <span>{{ product.is_custom ? product.custom_name : getProductName(product.id) }}</span>
                                                <el-tag v-if="product.is_custom" type="primary" size="small" effect="dark">Nuevo</el-tag>
                                                <el-tag v-if="!product.is_custom && product.is_restock" type="success" size="small" effect="dark">Resurtido</el-tag>
                                            </p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                Cantidad: {{ product.quantity }} | P.U: ${{ formatNumber(product.unit_price) }} | Subtotal: ${{ formatNumber(product.quantity * product.unit_price) }}
                                            </p>
                                            
                                            <!-- Mostrar justificación si hay precio bajo -->
                                            <p v-if="product.has_low_price" class="text-xs text-amber-600 dark:text-amber-400 mt-1 font-semibold">
                                                <i class="fa-solid fa-triangle-exclamation"></i> Razón precio bajo: <span class="font-normal italic">{{ product.low_price_reason }}</span>
                                            </p>

                                            <p v-if="product.notes" class="text-xs italic text-gray-500 mt-1">Nota: {{ product.notes }}</p>
                                            
                                            <!-- Mostrar detalles de personalización en la lista -->
                                            <div v-if="product.customization_details && product.customization_details.length" class="mt-2">
                                                <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">Personalización:</p>
                                                <ul class="list-disc list-inside pl-1">
                                                    <li v-for="(detail, i) in product.customization_details" :key="i" class="text-xs text-gray-500 dark:text-gray-400">
                                                        {{ detail.type }} - {{ detail.key }}: {{ detail.value }}
                                                    </li>
                                                </ul>
                                            </div>
                                        </span>
                                    </div>
                                    <div class="flex items-center space-x-3 shrink-0">
                                        <el-tooltip content="Cancelar edición" placement="top">
                                            <button @click="resetCurrentProduct" v-if="editIndex === index" type="button" class="flex items-center justify-center text-gray-500 hover:text-red-500 transition-colors">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </el-tooltip>
                                        <el-tooltip content="Editar" placement="top">
                                            <button @click="editProduct(index)" type="button" class="text-gray-500 hover:text-blue-500 transition-colors">
                                                <i class="fa-solid fa-pencil"></i>
                                            </button>
                                        </el-tooltip>
                                        <el-tooltip content="Eliminar" placement="top">
                                            <button @click="deleteProduct(index)" type="button" class="text-gray-500 hover:text-red-500 transition-colors">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </el-tooltip>
                                    </div>
                                </li>
                            </ul>
                        </div>

                        <!-- Sección de promociones y descuentos -->
                        <el-divider v-if="$page.props.auth.user.permissions.includes('Descuentos cotizaciones')" content-position="left" class="col-span-full">Promociones</el-divider>
                        <div class="grid grid-cols-2 gap-3" v-if="$page.props.auth.user.permissions.includes('Descuentos cotizaciones')">
                            <label class="flex items-center col-span-full">
                                <Checkbox v-model:checked="form.has_early_payment_discount" class="bg-transparent border-gray-500" />
                                <span class="ml-2 text-gray-400">Descuento pago por adelantado</span>
                                <el-tooltip placement="top">
                                    <template #content>
                                        <p>
                                            Al activar esta opción, el cliente verá <br>
                                            el beneficio de descuento por pago <br>
                                            por adelantado en el portal.
                                        </p>
                                    </template>
                                    <div
                                        class="rounded-full border border-primary size-3 flex items-center justify-center ml-2">
                                        <i class="fa-solid fa-info text-primary text-[7px]"></i>
                                    </div>
                                </el-tooltip>
                            </label>
                            
                            <div v-if="form.has_early_payment_discount">
                                <TextInput label="Porcentaje de descuento*" :error="form.errors.early_payment_discount_amount" v-model="form.early_payment_discount_amount" type="number">
                                        <template #icon-left>%</template>
                                </TextInput>
                            </div>

                        </div>

                        <!-- Alerta global de precios bajos -->
                        <div v-if="hasLowPrices" class="col-span-full mt-4 p-5 bg-amber-50 border border-amber-300 rounded-lg dark:bg-amber-900/20 dark:border-amber-700 shadow-sm transition-all">
                            <div class="flex items-center text-amber-700 dark:text-amber-400 mb-3">
                                <i class="fa-solid fa-triangle-exclamation text-xl mr-3"></i>
                                <p class="font-bold">Hay productos por debajo del precio establecido. La cotización requerirá autorización después de ser actualizada.</p>
                            </div>
                        </div>

                        <!-- Botón de envío -->
                        <div class="flex justify-end mt-8 col-span-full">
                            <SecondaryButton :loading="form.processing">
                                Actualizar Cotización
                            </SecondaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Drawer de productos de cliente externalizado -->
        <ClientProductsDrawer v-if="form.branch_id"
            :show="showClientProductsDrawer"
            @update:show="showClientProductsDrawer = $event"
            :branch-id="form.branch_id"
            @products-loaded="clientProducts = $event"
            :branches="branches"
            :catalog_products="catalogProducts"
        />

        <!-- MODAL DE CREACIÓN RÁPIDA DE CLIENTE -->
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

        <!-- Actualización del precio de referencia del cliente -->
        <ClientPriceUpdateModal
            :show="showClientPriceModal"
            :branch-id="form.branch_id"
            :product="priceModalProduct"
            @close="showClientPriceModal = false"
            @updated="handleClientPriceUpdated"
        />

        <!-- Visor ampliado de la imagen de la personalización -->
        <el-image-viewer
            v-if="variantPreviewUrl"
            :url-list="[variantPreviewUrl]"
            :teleported="true"
            @close="variantPreviewUrl = null"
        />

    </AppLayout>
</template>

<script>
import AppLayout from "@/Layouts/AppLayout.vue";
import BranchNotes from "@/Components/MyComponents/BranchNotes.vue";
import SecondaryButton from "@/Components/SecondaryButton.vue";
import PrimaryButton from "@/Components/PrimaryButton.vue";
import CancelButton from "@/Components/MyComponents/CancelButton.vue";
import ConfirmationModal from "@/Components/ConfirmationModal.vue";
import LoadingIsoLogo from "@/Components/MyComponents/LoadingIsoLogo.vue";
import InputError from "@/Components/InputError.vue";
import InputLabel from "@/Components/InputLabel.vue";
import TextInput from "@/Components/TextInput.vue";
import Checkbox from "@/Components/Checkbox.vue";
import Back from "@/Components/MyComponents/Back.vue";
import { format, formatDistanceToNow } from 'date-fns';
import { es } from 'date-fns/locale';
import { ElMessage } from 'element-plus';
import { useForm, router } from "@inertiajs/vue3";
import axios from 'axios';
import Editor from '@tinymce/tinymce-vue';
import ClientProductsDrawer from "@/Pages/Sale/Components/ClientProductsDrawer.vue";
import ClientPriceUpdateModal from "@/Components/MyComponents/ClientPriceUpdateModal.vue";

export default {
    data() {
        return {
            form: useForm({
                branch_id: null,
                receiver: '',
                department: '',
                currency: 'MXN',
                tooling_cost: null,
                is_tooling_cost_stroked: false,
                freight_cost: null,
                is_freight_cost_stroked: false,
                freight_option: 'Por cuenta del cliente',
                first_production_days: null,
                validity: this.quote?.validity || 'Cotización válida por 21 días',
                notes: '',
                is_spanish_template: true,
                show_breakdown: true,
                has_early_payment_discount: false,
                early_payment_discount_amount: null,
                has_customization: false,
                has_low_price: false, 
                products: [], 
            }),

            receiver_prefix: 'Ing. ',
            receiver_name: '',

            localBranches: [],
            availableContacts: [],
            selected_contact_id: null,
            branchModalVisible: false,
            contactModalVisible: false,
            quickBranchForm: { name: '', rfc: '', processing: false, errors: {} },
            quickContactForm: { name: '', charge: '', processing: false, errors: {} },

            branchNotes: [],

            // Variables para manejar los padres, variantes y la búsqueda
            selectedBaseProductId: null,
            selectedVariantId: null,
            availableVariants: [],
            variantSearchQuery: '', // <- Búsqueda de variantes
            variantPreviewUrl: null, // URL de la imagen que se muestra ampliada
            // Fuente de productos en el selector: 'all' (todos) o 'client' (solo del cliente)
            productSource: 'all',

            currentProduct: {
                quote_product_id: null,
                id: null,
                is_custom: false,
                is_restock: false,
                custom_name: '',
                custom_cost: 0,
                custom_measure_unit: '',
                image: null,
                image_preview: null,
                quantity: 1,
                unit_price: null,
                min_price: 0,
                has_low_price: false,
                low_price_reason: '',
                low_price_evidence: null,
                low_price_evidence_preview: null,
                notes: '',
                customization_details: [],
                isClientProduct: false,
                current_price: null,
                price_history: [],
                volume_prices: [],
                show_image: true,
                media: null,
                storages: [],
                base_price: null,
            },

            mesureUnits: [
                'Pieza(s)', 'Litro(s)', 'Par(es)', 'kilogramo(s)', 'Metro(s)', 'Centímetros(cm)', 'Rollo(s)', 'Galon(es)', 'Cubeta(s)', 'Bote(s)',
            ],

            newCustomization: { type: null, key: '', value: '' },
            customizationTypes: ['Grabado de medallón', 'Estampado', 'Bordado', 'Impresión digital', 'Otro'],
            editIndex: null,
            localCatalogProducts: this.catalogProducts,
            showClientProductsDrawer: false,
            clientProducts: [],
            loadingClientProducts: false,
            loadingProductData: false,
            // Actualización del precio de referencia del cliente
            showClientPriceModal: false,
            priceModalProduct: null,
            firstProductionDaysList: ['Inmediata', '1 a 2 días', '2 a 3 días', '3 a 4 días', '4 a 5 días', '5 a 6 días', '1 semana', '1 a 2 semanas', '3 a 4 semanas', '5 a 6 semanas', '7 a 8 semanas', '9 a 10 semanas', '11 a 12 semanas', '13 a 14 semanas', '15 a 16 semanas', '17 a 18 semanas'],
            firstProductionDaysListEnglish: ['Immediate', '1 to 2 days', '2 to 3 days', '3 to 4 days', '4 to 5 days', '5 to 6 days', '1 to 2 weeks', '3 to 4 weeks', '5 to 6 weeks', '7 to 8 weeks', '9 to 10 weeks', '11 to 12 weeks', '13 to 14 weeks', '15 to 16 weeks', '17 to 18 weeks'],
            tinyApiKey: '6wv6th13eisrze7klszq4wnlmgjcgaodezi469shqsn3v1zc',
        };
    },
    components: {
        Back, Editor, Checkbox, TextInput, AppLayout, InputError, InputLabel, BranchNotes,
        CancelButton, PrimaryButton, LoadingIsoLogo, SecondaryButton, ConfirmationModal,
        ClientProductsDrawer, ClientPriceUpdateModal,
    },
    props: {
        catalogProducts: Array,
        branches: Array,
        quote: Object, // Trae todo el modelo cargado con $quote->load('quoteProducts.media', 'quoteProducts.product.media')
    },
    computed: {
        // Cantidad máxima que se puede fabricar con el stock actual de los componentes.
        maxProducibleQuantity() {
            if (!this.currentProduct.components?.length) return 0;

            const limits = this.currentProduct.components.map(component => {
                const stock = Number(component.storages?.[0]?.quantity || 0);
                const required = Number(component.pivot?.quantity || 1);
                if (required === 0) return Infinity;
                return Math.floor(stock / required);
            });

            return Math.min(...limits);
        },
        // Antigüedad del precio de referencia del cliente (semáforo como en el drawer de productos del cliente).
        clientPriceAge() {
            const history = this.currentProduct.price_history ?? [];
            const active = history.find(h => !h.valid_to) ?? history[0];

            if (!active?.valid_from) return null;

            const from = new Date(active.valid_from);
            const now = new Date();
            const diffMonths = (now - from) / (1000 * 60 * 60 * 24 * 30);

            let text;

            if (diffMonths < 1) {
                text = 'menos de un mes';
            } else if (diffMonths < 12) {
                const months = Math.floor(diffMonths);
                text = `hace ${months} mes${months > 1 ? 'es' : ''}`;
            } else {
                const years = Math.floor(diffMonths / 12);
                text = `hace ${years} año${years > 1 ? 's' : ''}`;
            }

            const classMap = diffMonths <= 6
                ? 'bg-green-200 text-green-900'
                : (diffMonths < 12 ? 'bg-amber-300 text-amber-900' : 'bg-red-400 text-red-950');

            return { text, classMap };
        },
        // Filtrar las variantes mostradas según la búsqueda
        // Productos disponibles en el selector según la fuente elegida (todos o solo del cliente).
        selectableBaseProducts() {
            if (this.productSource === 'all') return this.localCatalogProducts;

            const clientProductIds = this.clientProductIds;

            return this.localCatalogProducts.filter(base =>
                clientProductIds.has(String(base.id)) ||
                (base.variants || []).some(variant => clientProductIds.has(String(variant.id)))
            );
        },
        clientProductIds() {
            return new Set(this.clientProducts.map(product => String(product.id)));
        },
        showBaseProductOption() {
            return this.productSource === 'all'
                || this.clientProductIds.has(String(this.selectedBaseProductId));
        },
        filteredVariants() {
            let variants = this.availableVariants;

            if (this.productSource === 'client') {
                variants = variants.filter(variant => this.clientProductIds.has(String(variant.id)));
            }

            if (!this.variantSearchQuery) {
                return variants;
            }
            const query = this.variantSearchQuery.toLowerCase().trim();
            return variants.filter(variant => {
                return (variant.name && variant.name.toLowerCase().includes(query)) ||
                       (variant.code && variant.code.toLowerCase().includes(query));
            });
        },
        
        isPriceLow() {
            if (!this.currentProduct.unit_price || this.currentProduct.is_custom) return false;
            
            const price = parseFloat(this.currentProduct.unit_price);
            const min = parseFloat(this.currentProduct.min_price);
            const isLow = (min > 0 && price < (min - 0.01));
            
            this.currentProduct.has_low_price = isLow;
            return isLow;
        },
        hasLowPrices() {
            return this.form.products.some(p => p.has_low_price);
        },
        isToolingCostRequired() {
            // Es obligatorio si al menos un producto NO es resurtido O ES un producto custom
            return this.form.products.some(p => !p.is_restock || p.is_custom);
        },
        isAddProductDisabled() {
            if (this.currentProduct.is_custom) {
                if (!this.currentProduct.custom_name) return true;
            } else {
                if (!this.currentProduct.id) return true;
            }

            if (!this.currentProduct.quantity || !this.currentProduct.unit_price) return true;
            
            // Si tiene precio bajo, requiere justificación y evidencia fotográfica.
            if (this.isPriceLow && !this.currentProduct.low_price_reason) return true;
            if (this.isPriceLow && !this.currentProduct.low_price_evidence && !this.currentProduct.low_price_evidence_preview) return true;

            return false;
        },
        tinymceInit() {
            return {
                height: 250, menubar: false,
                plugins: ['advlist', 'autolink', 'lists', 'link', 'charmap', 'preview', 'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen', 'insertdatetime', 'media', 'table', 'help', 'wordcount'],
                toolbar: 'undo redo | formatselect | bold italic backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | removeformat | help',
                skin: 'oxide', content_css: 'default',
                content_style: `body { font-family:Helvetica,Arial,sans-serif; font-size:14px; } body.dark { background-color: #2d3748; color: #e2e8f0; } body.dark p { color: #e2e8f0; } body.dark strong { color: #fff; }`,
                language_url: `https://cdn.tiny.cloud/1/${this.tinyApiKey}/tinymce/7/langs/es_MX.js`,
                language: 'es_MX',
                setup: (editor) => { editor.on('init', () => { this.syncEditorTheme(); }); }
            };
        }
    },
    methods: {
        syncEditorTheme() {
            const isDark = document.documentElement.classList.contains('dark');
            const editorContainer = document.querySelector('.tox-tinymce'); 
            if (editorContainer) {
                isDark ? editorContainer.classList.add('tinymce-dark') : editorContainer.classList.remove('tinymce-dark');
            }
            const editor = tinymce.get('quote-notes-editor'); 
            if (editor) {
                const editorBody = editor.getBody();
                if (editorBody) {
                    isDark ? editorBody.classList.add('dark') : editorBody.classList.remove('dark');
                }
            }
        },
        
        handleImageUpload(event) {
            const file = event.target.files[0];
            if (file) {
                this.currentProduct.image = file;
                this.currentProduct.image_preview = URL.createObjectURL(file);
            } else {
                this.currentProduct.image = null;
                this.currentProduct.image_preview = null;
            }
        },
        handleLowPriceEvidenceUpload(event) {
            const file = event.target.files[0];
            if (file) {
                this.currentProduct.low_price_evidence = file;
                this.currentProduct.low_price_evidence_preview = URL.createObjectURL(file);
            } else {
                this.currentProduct.low_price_evidence = null;
                this.currentProduct.low_price_evidence_preview = null;
            }
        },

        async recoverCustomProductImages() {
            const qProducts = this.quote.quote_products || this.quote.quoteProducts || [];
            for (let i = 0; i < this.form.products.length; i++) {
                const product = this.form.products[i];
                if (product.is_custom && product.image_preview && !product.image) {
                    try {
                        const response = await fetch(product.image_preview);
                        const blob = await response.blob();
                        const mediaObj = qProducts[i]?.media?.[0];
                        const filename = mediaObj?.file_name || `imagen_recuperada_${i}.jpg`;
                        const mimeType = mediaObj?.mime_type || blob.type || 'image/jpeg';
                        
                        product.image = new File([blob], filename, { type: mimeType });
                    } catch (error) {
                        console.warn("No se pudo rehidratar la imagen. Verifica configuraciones CORS si los archivos están en otro dominio.", error);
                    }
                }
            }
        },
        
        // --- MANEJO DE SELECCIÓN DE PRODUCTOS PADRE E HIJOS ---
        handleBaseProductChange(productId) {
            const baseProduct = this.localCatalogProducts.find(p => p.id === productId);
            this.availableVariants = baseProduct ? (baseProduct.variants || []) : [];
            this.selectedVariantId = null; // Reiniciar selección de variante
            this.variantSearchQuery = ''; // Reiniciar la búsqueda al cambiar de padre
            this.currentProduct.id = productId; // Por default se cotiza el padre
            this.getProductData();
        },
        
        selectVariant(variant) {
            if (!variant) {
                this.selectedVariantId = null;
                this.currentProduct.id = this.selectedBaseProductId; // Volver al padre
            } else {
                this.selectedVariantId = variant.id;
                this.currentProduct.id = variant.id; // Cotizar la variante
            }
            this.getProductData();
        },

        openVariantImage(variant) {
            const url = variant?.media?.[0]?.original_url;
            if (url) {
                this.variantPreviewUrl = url;
            }
        },

        update() {
            this.form.receiver = this.receiver_prefix + this.receiver_name.trim();
            if (this.isToolingCostRequired) {
                const cost = parseFloat(this.form.tooling_cost);
                if (!this.form.tooling_cost || isNaN(cost) || cost <= 0) {
                    ElMessage.error('El costo de herramental es obligatorio y debe ser mayor a 0 debido a que hay productos nuevos o de primera venta (no resurtido).');
                    return;
                }
            }

            this.form.transform((data) => ({
                ...data,
                _method: 'put', 
            })).post(route("quotes.update", this.quote.id), {
                onSuccess: () => {
                    ElMessage.success('Cotización actualizada correctamente');
                },
                onError: () => {
                    this.$refs.formContainer.scrollIntoView({ behavior: 'smooth' });
                    ElMessage.error('Por favor, revisa los errores en el formulario.');
                }
            });
        },
        addProduct() {
            const productToAdd = { ...this.currentProduct };
            // Los componentes solo se usan para la vista previa de capacidad, no se envían.
            delete productToAdd.components;
            
            // Si es un producto nuevo, forzar que no sea resurtido
            if (productToAdd.is_custom) {
                productToAdd.is_restock = false;
            }

            // Asigna el estado final del cálculo de precio bajo antes de agregarlo
            productToAdd.has_low_price = this.isPriceLow;

            if (this.editIndex !== null) {
                this.form.products[this.editIndex] = productToAdd;
            } else {
                this.form.products.push(productToAdd);
            }
            this.resetCurrentProduct();
        },
        editProduct(index) {
            this.currentProduct = JSON.parse(JSON.stringify(this.form.products[index]));
            
            if (this.form.products[index].image) {
                this.currentProduct.image = this.form.products[index].image;
                this.currentProduct.image_preview = this.form.products[index].image_preview;
            }

            // Refrescar los precios por volumen vigentes del cliente para la previsualización.
            const clientProduct = this.clientProducts.find(p => p.id === this.currentProduct.id);
            if (clientProduct) {
                this.currentProduct.volume_prices = clientProduct.volume_prices ?? [];
            }
            if (!this.currentProduct.volume_prices) {
                this.currentProduct.volume_prices = [];
            }

            // Restaurar visualmente si se trataba de un producto base o variante
            if (!this.currentProduct.is_custom && this.currentProduct.id) {
                let foundBase = this.localCatalogProducts.find(p => p.id === this.currentProduct.id);
                if (foundBase) {
                    // Era un producto padre
                    this.selectedBaseProductId = foundBase.id;
                    this.availableVariants = foundBase.variants || [];
                    this.selectedVariantId = null;
                } else {
                    // Era una variante, hay que buscar cuál era su padre
                    for (const base of this.localCatalogProducts) {
                        const foundVariant = base.variants?.find(v => v.id === this.currentProduct.id);
                        if (foundVariant) {
                            this.selectedBaseProductId = base.id;
                            this.availableVariants = base.variants || [];
                            this.selectedVariantId = foundVariant.id;
                            break;
                        }
                    }
                }
            }
            
            this.variantSearchQuery = ''; // Reiniciar la búsqueda al editar
            this.editIndex = index;
            this.loadProductComponents();
            this.$refs.formProducts.scrollIntoView({ behavior: 'smooth' });
        },
        deleteProduct(index) {
            this.form.products.splice(index, 1);
            ElMessage.info('Producto eliminado de la lista');
        },
        resetCurrentProduct() {
            this.currentProduct = { 
                quote_product_id: null,
                id: null, 
                is_custom: false,
                is_restock: false,
                custom_name: '',
                custom_cost: null, 
                custom_measure_unit: '', 
                image: null, 
                image_preview: null, 
                quantity: 1, 
                unit_price: null,
                min_price: 0,
                has_low_price: false,
                low_price_reason: '',
                low_price_evidence: null,
                low_price_evidence_preview: null,
                notes: '', 
                customization_details: [],
                isClientProduct: false,
                current_price: null,
                price_history: [],
                volume_prices: [],
                media: null,
                storages: [],
                has_customization: false,
                base_price: null,
                show_image: true,
                components: [],
                min_quantity: null,
                max_quantity: null,
            };
            this.selectedBaseProductId = null;
            this.selectedVariantId = null;
            this.availableVariants = [];
            this.variantSearchQuery = ''; // Reiniciar búsqueda al cancelar o agregar
            this.editIndex = null;
        },
        addCustomizationDetail() {
            if (!this.newCustomization.type || !this.newCustomization.key || !this.newCustomization.value) {
                ElMessage.warning('Completa todos los campos de personalización.');
                return;
            }
            this.currentProduct.customization_details.push({ ...this.newCustomization });
            this.newCustomization = { type: null, key: '', value: '' };
        },
        removeCustomizationDetail(index) {
            this.currentProduct.customization_details.splice(index, 1);
            ElMessage.info('Detalle de personalización eliminado.');
        },
        getProductName(productId) {
            // Buscar nombre tanto en bases como en sus variantes
            for (const base of this.localCatalogProducts) {
                if (base.id === productId) return base.name;
                const variant = base.variants?.find(v => v.id === productId);
                if (variant) return variant.name;
            }
            return 'Producto no encontrado';
        },
        formatDate(dateString) {
            if (!dateString) return '';
            return format(new Date(dateString), "d 'de' MMMM, yyyy", { locale: es });
        },
        formatNumber(value) {
            if (value === null || value === undefined) return '0.00';
            const num = Number(value);
            if (isNaN(num)) return '0.00';
            return new Intl.NumberFormat('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).format(num);
        },
        formatQuantity(value) {
            const number = Number(value);
            if (isNaN(number)) return value;
            return number.toLocaleString('es-MX', { maximumFractionDigits: 2 });
        },
        formatVolumeRange(tier) {
            const min = this.formatQuantity(tier.min_quantity);
            if (tier.max_quantity === null || tier.max_quantity === undefined) {
                return `${min} en adelante`;
            }
            return `${min} - ${this.formatQuantity(tier.max_quantity)}`;
        },
        // Abre el modal para actualizar el precio de referencia del cliente.
        openClientPriceModal() {
            const clientProduct = this.clientProducts.find(p => p.id === this.currentProduct.id);

            if (!clientProduct) {
                ElMessage.warning('Este producto no está registrado para este cliente.');
                return;
            }

            this.priceModalProduct = clientProduct;
            this.showClientPriceModal = true;
        },
        // Refresca el precio vigente del producto seleccionado tras actualizarlo.
        async handleClientPriceUpdated() {
            await this.fetchClientProducts(this.form.branch_id);

            const clientProduct = this.clientProducts.find(p => p.id === this.currentProduct.id);
            if (!clientProduct) return;

            this.currentProduct.price_history = clientProduct.price_history ?? [];
            this.currentProduct.current_price = (!clientProduct.price_history?.[0]?.valid_to && clientProduct.price_history?.[0]?.price)
                ? clientProduct.price_history[0].price
                : clientProduct.base_price;
            this.currentProduct.unit_price = this.currentProduct.current_price;
            this.currentProduct.min_price = this.currentProduct.unit_price || 0;
            this.currentProduct.volume_prices = clientProduct.volume_prices ?? [];
        },
        // Limpia la selección de producto base cuando deja de estar disponible (cambio de fuente).
        resetBaseProductSelection() {
            this.selectedBaseProductId = null;
            this.selectedVariantId = null;
            this.availableVariants = [];
            this.variantSearchQuery = '';
            this.currentProduct.id = null;
            this.currentProduct.isClientProduct = false;
            this.currentProduct.current_price = null;
            this.currentProduct.price_history = [];
            this.currentProduct.unit_price = null;
            this.currentProduct.min_price = 0;
            this.currentProduct.volume_prices = [];
        },
        async getProductData() {
            if (!this.currentProduct.id) return;
            this.loadingProductData = true;
            try {
                const response = await axios.get(route('products.get-media', this.currentProduct.id));
                if (response.status === 200) {
                    const productData = response.data.product;
                    this.currentProduct.media = productData.media;
                    this.currentProduct.storages = productData.storages;
                    this.currentProduct.base_price = productData.base_price;
                    this.currentProduct.unit_price = productData.base_price;
                    this.currentProduct.min_quantity = productData.min_quantity;
                    this.currentProduct.max_quantity = productData.max_quantity;

                    // Los componentes del padre aplican también a sus variantes/personalizaciones.
                    let components = productData.components || [];
                    if (components.length === 0 && this.selectedBaseProductId && this.selectedBaseProductId !== this.currentProduct.id) {
                        try {
                            const parentResponse = await axios.get(route('products.get-media', this.selectedBaseProductId));
                            components = parentResponse.data.product.components || [];
                        } catch (e) {
                            console.error('No se pudieron cargar los componentes del padre.');
                        }
                    }
                    this.currentProduct.components = components;

                    const clientProduct = this.clientProducts.find(p => p.id === this.currentProduct.id);
                    if (clientProduct) {
                        this.currentProduct.isClientProduct = true;
                        this.currentProduct.price_history = clientProduct.price_history ?? [];
                        this.currentProduct.current_price = (!clientProduct.price_history?.[0]?.valid_to && clientProduct.price_history?.[0]?.price) 
                            ? clientProduct.price_history[0].price : clientProduct.base_price;
                        this.currentProduct.unit_price = this.currentProduct.current_price;
                        this.currentProduct.volume_prices = clientProduct.volume_prices ?? [];
                    } else {
                        this.currentProduct.isClientProduct = false;
                        this.currentProduct.current_price = null;
                        this.currentProduct.price_history = [];
                        this.currentProduct.volume_prices = [];
                    }
                    this.currentProduct.min_price = this.currentProduct.unit_price || 0;
                }
            } catch (error) {
                ElMessage.error('No se pudo cargar la información del producto')
            } finally {
                this.loadingProductData = false;
            }
        },
        async loadProductComponents() {
            if (!this.currentProduct.id || this.currentProduct.is_custom) {
                this.currentProduct.components = [];
                return;
            }

            try {
                const response = await axios.get(route('products.get-media', this.currentProduct.id));
                let components = response.data.product.components || [];

                if (components.length === 0 && this.selectedBaseProductId && this.selectedBaseProductId !== this.currentProduct.id) {
                    const parentResponse = await axios.get(route('products.get-media', this.selectedBaseProductId));
                    components = parentResponse.data.product.components || [];
                }

                this.currentProduct.components = components;
            } catch (error) {
                console.error('No se pudieron cargar los componentes del producto.');
                this.currentProduct.components = [];
            }
        },
        async fetchCatalogProducts() {
            // Usar router.reload para recargar de la base de datos y traer
            // padres + variantes de forma correcta, como se hace en Create
            router.reload({
                only: ['catalogProducts'],
                onSuccess: () => {
                    this.localCatalogProducts = [...this.catalogProducts];
                    ElMessage.success('Lista de productos actualizada');
                }
            });
        },
        async fetchClientProducts(branchId) {
            if (!branchId) return;
            this.loadingClientProducts = true;
            try {
                const response = await axios.get(route('branches.fetch-products', branchId));
                this.clientProducts = response.data;
            } catch (error) {
                ElMessage.error('Error al cargar productos del cliente');
            } finally {
                this.loadingClientProducts = false;
            }
        },
        handleBranchChange(branchId) {
            // Lógica para cambiar contactos (puede ser personalizada si se maneja aquí)
            const selectedBranch = this.localBranches.find(b => b.id === branchId);
            this.availableContacts = selectedBranch ? selectedBranch.contacts : [];
        },
        
        // MÉTODOS DE CREACIÓN RÁPIDA DE CLIENTE
        async storeQuickBranch() {
            this.quickBranchForm.processing = true;
            this.quickBranchForm.errors = {};
            try {
                const response = await axios.post(route('branches.quick-store'), this.quickBranchForm);
                if (response.status === 200) {
                    const newBranch = response.data;
                    this.localBranches.push(newBranch);
                    
                    // Al asginarlo al formulario, el watcher llamará de nuevo a fetchClientProducts
                    this.form.branch_id = newBranch.id;
                    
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
    },
    created() { 
        this.localBranches = [...this.branches]; 

        // Precarga de información general en el formulario
        this.form.branch_id = this.quote.branch_id;
        this.form.receiver = this.quote.receiver;

        // Separa el nombre del contacto guardado en prefijo + nombre
        // para rellenar los campos visibles y no perderlo al actualizar.
        const receiver = this.quote.receiver || '';
        const receiverPrefixes = ['Ing. ', 'Lic. ', 'Dr. ', 'Arq. ', 'Mtro. ', 'Sr. ', 'Sra. ', 'Srita. '];
        const matchedPrefix = receiverPrefixes.find(prefix => receiver.startsWith(prefix));
        if (matchedPrefix !== undefined) {
            this.receiver_prefix = matchedPrefix;
            this.receiver_name = receiver.slice(matchedPrefix.length);
        } else {
            this.receiver_prefix = '';
            this.receiver_name = receiver;
        }

        this.form.department = this.quote.department;
        this.form.currency = this.quote.currency;
        this.form.tooling_cost = this.quote.tooling_cost;
        this.form.is_tooling_cost_stroked = Boolean(this.quote.is_tooling_cost_stroked);
        this.form.freight_cost = this.quote.freight_cost;
        this.form.is_freight_cost_stroked = Boolean(this.quote.is_freight_cost_stroked);
        this.form.freight_option = this.quote.freight_option;
        this.form.first_production_days = this.quote.first_production_days;
        this.form.notes = this.quote.notes || '';
        this.form.is_spanish_template = Boolean(this.quote.is_spanish_template);
        this.form.show_breakdown = Boolean(this.quote.show_breakdown);
        this.form.has_early_payment_discount = Boolean(this.quote.has_early_payment_discount);
        this.form.early_payment_discount_amount = this.quote.early_payment_discount_amount;
        this.form.has_low_price = Boolean(this.quote.has_low_price);
        
        // Precarga de los productos agregados iterando sobre las relaciones retornadas de backend
        const qProducts = this.quote.quote_products || this.quote.quoteProducts || [];
        
        this.form.products = qProducts.map(qp => {
            const isCustom = qp.product_id === null;
            return {
                quote_product_id: qp.id, 
                id: qp.product_id,
                is_custom: isCustom,
                is_restock: Boolean(qp.is_restock),
                custom_name: qp.custom_name,
                custom_cost: qp.custom_cost,
                custom_measure_unit: qp.custom_measure_unit,
                image: null, 
                image_preview: isCustom ? (qp.media || []).find((file) => file.collection_name === 'custom_product_images')?.original_url || null : null,
                quantity: qp.quantity,
                unit_price: qp.unit_price,
                min_price: qp.product ? (qp.product.base_price || 0) : 0,
                has_low_price: Boolean(qp.has_low_price),
                low_price_reason: qp.low_price_reason || '',
                low_price_evidence: null,
                low_price_evidence_preview: (qp.media || []).find((file) => file.collection_name === 'low_price_evidence')?.original_url || null,
                notes: qp.notes || '',
                customization_details: qp.customization_details || [],
                isClientProduct: qp.product_id ? true : false, 
                current_price: qp.unit_price,
                media: !isCustom && qp.product?.media ? qp.product.media : null,
                storages: qp.product?.storages || [],
                has_customization: (qp.customization_details && qp.customization_details.length > 0),
                base_price: qp.product?.base_price || null,
                show_image: Boolean(qp.show_image),
            };
        });

        // Disparamos la recuperación automática de archivos de imagen
        this.recoverCustomProductImages();
    },
    watch: {
        'form.branch_id'(newVal) {
            this.clientProducts = [];
            this.handleBranchChange(newVal);
            if (newVal) this.fetchClientProducts(newVal);
        },
        productSource() {
            if (this.selectedBaseProductId && !this.selectableBaseProducts.some(p => p.id === this.selectedBaseProductId)) {
                this.resetBaseProductSelection();
            }
        },
        branches(newVal) { this.localBranches = [...newVal]; },
        hasLowPrices(newVal) {
            this.form.has_low_price = newVal;
        }
    }
};
</script>