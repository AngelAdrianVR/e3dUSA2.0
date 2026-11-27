<template>
    <Head :title="tabTitle" />
    <div class="bg-gray-100 font-sans print:bg-white relative">
        
        <!-- MARCA DE AGUA - NO AUTORIZADA -->
        <div v-if="!quote.authorized_by_user_id" 
             class="fixed inset-0 pointer-events-none flex items-center justify-center z-[100] overflow-hidden">
            <div class="text-red-500 opacity-15 print:opacity-20 font-black text-[80px] md:text-[120px] print:text-[100px] -rotate-45 whitespace-nowrap uppercase select-none tracking-widest">
                {{ quote.is_spanish_template ? 'NO AUTORIZADA' : 'UNAUTHORIZED' }}
            </div>
        </div>

        <div class="container mx-auto p-4 print:max-w-full print:w-full print:p-0">
            <!-- Contenedor principal de la cotización -->
            <div class="bg-white rounded-lg shadow-lg p-5 text-gray-800 relative print:shadow-none print:rounded-none print:p-0">

                <!-- Botón de Imprimir Flotante -->
                <button v-show="showAdditionalElements" @click="printQuote" title="Imprimir Cotización"
                    class="fixed bottom-6 right-6 bg-sky-600 text-white rounded-full size-14 shadow-lg hover:bg-sky-700 transition-all z-50 flex items-center justify-center">
                    <i class="fa-solid fa-print text-2xl"></i>
                </button>

                <!-- Botón maestro de variantes (esquina inferior izquierda) -->
                <button v-show="showAdditionalElements" @click="showVariantToggles = !showVariantToggles"
                    class="fixed bottom-6 left-6 rounded-full shadow-lg transition-all duration-300 z-50 flex items-center justify-center opacity-10 hover:opacity-100"
                    :class="showVariantToggles ? 'bg-sky-600 text-white size-14' : 'bg-gray-500 text-white size-10'"
                    :title="showVariantToggles ? 'Ocultar opciones de variante' : 'Mostrar opciones de variante'">
                    <i class="fa-solid fa-code-branch" :class="showVariantToggles ? 'text-xl' : 'text-sm'"></i>
                </button>

                <!-- Encabezado -->
                <header class="flex justify-between items-start pb-6 mb-6 border-b">
                    <div class="w-1/2">
                        <ApplicationLogo class="h-16 w-auto" />
                        <p class="text-gray-500 mt-2 text-sm">{{ quote.is_spanish_template ? 'Especialistas en Emblemas de alta calidad' : 'Specialists in High-Quality Emblems' }}</p>
                    </div>
                    <div class="text-right w-1/2">
                        <div class="flex items-center justify-end space-x-3 mb-2">
                            <!-- NUEVO BOTÓN PARA IR AL INDEX DE COTIZACIONES -->
                            <button @click="$inertia.visit(route('quotes.index'))"
                                class="flex items-center gap-2 px-3 py-1 bg-gray-500 text-white rounded-lg hover:bg-gray-600 text-sm transition shadow-sm print:hidden">
                                <i class="fa-solid fa-arrow-left"></i>
                                {{ quote.is_spanish_template ? 'Volver' : 'Back' }}
                            </button>

                            <!-- BOTÓN DE EDITAR -->
                            <button @click="$inertia.visit(route('quotes.edit', quote.id))"
                                class="flex items-center gap-2 px-3 py-1 bg-blue-400 text-white rounded-lg hover:bg-blue-500 text-sm transition shadow-sm print:hidden">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 3.487l3.651 3.651M4.5 20.25l4.125-.516a2.25 2.25 0 001.266-.633L19.5 9.75a2.25 2.25 0 000-3.182l-2.568-2.568a2.25 2.25 0 00-3.182 0L4.5 14.25v6z" />
                                </svg>
                                Editar
                            </button>
                            <h1 class="text-2xl sm:text-3xl font-bold text-sky-700 uppercase">{{ quote.is_spanish_template ? 'Cotización' : 'Quote' }}</h1>
                        </div>

                        <div class="text-sm font-semibold text-gray-600 flex items-center space-x-2 justify-end">
                            <span class="text-lg">COT-{{ quote.root_quote_id?.toString()?.padStart(4, '0') }}</span>
                            <span class="ml-2 px-3 py-1 bg-sky-100 text-sky-700 text-xs font-bold rounded-full align-middle">v{{ quote.version }}</span>
                            
                            <!-- Navegación entre VERSIONES -->
                            <div class="flex items-center justify-end space-x-4 pl-4 print:hidden">
                                <button @click="$inertia.visit(route('quotes.show', prev_version_id))" :disabled="!prev_version_id" title="Versión Anterior" class="bg-gray-200 hover:bg-gray-300 text-gray-700 size-7 rounded-full transition-colors disabled:opacity-50 disabled:cursor-not-allowed"><i class="fa-solid fa-chevron-left"></i></button>
                                <span class="px-2 py-1 !text-xs rounded-md bg-blue-100">Versión</span>
                                <button @click="$inertia.visit(route('quotes.show', next_version_id))" :disabled="!next_version_id" title="Versión Siguiente" class="bg-gray-200 hover:bg-gray-300 text-gray-700 size-7 rounded-full transition-colors disabled:opacity-50 disabled:cursor-not-allowed"><i class="fa-solid fa-chevron-right"></i></button>
                            </div>
                        </div>

                        <div class="mt-2 print:hidden" v-if="allVersions && allVersions.length > 1">
                            <label for="version_select" class="text-xs text-gray-500 mr-2">Ver versión:</label>
                            <select id="version_select" :value="quote.id" @change="navigateToVersion($event.target.value)" class="text-sm border-gray-300 rounded-md shadow-sm h-8 py-0 focus:border-sky-500 focus:ring-sky-500">
                                <option v-for="version in allVersions" :key="version.id" :value="version.id">Versión {{ version.version }} ({{ formatDate(version.created_at) }})</option>
                            </select>
                        </div>
                        
                        <p class="text-sm text-gray-500 mt-2">{{ quote.is_spanish_template ? 'Fecha' : 'Date' }}: {{ formatDate(quote.created_at) }}</p>
                        
                        <!-- Navegación entre cotizaciones -->
                        <div v-show="showAdditionalElements" class="flex items-center justify-end space-x-4 mt-4">
                            <button @click="$inertia.visit(route('quotes.show', prev_quote))" title="Anterior" class="bg-gray-200 hover:bg-gray-300 text-gray-700 size-7 rounded-full transition-colors"><i class="fa-solid fa-chevron-left"></i></button>
                            <span class="px-2 py-1 text-xs rounded-md bg-blue-100 font-semibold text-gray-600">Cambiar cotización</span>
                            <button @click="$inertia.visit(route('quotes.show', next_quote))" title="Siguiente" class="bg-gray-200 hover:bg-gray-300 text-gray-700 size-7 rounded-full transition-colors"><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                    </div>
                </header>

                <!-- Información del Cliente y Autorización -->
                <section class="flex justify-between items-start mb-8">
                    <div class="w-2/3">
                        <p class="text-sm text-gray-500 mb-1">{{ quote.is_spanish_template ? 'Atención a' : 'Attention to' }}:</p>
                        <span class="text-lg font-bold text-gray-900">{{ quote.branch?.name }}</span>
                        <span v-if="quote.branch?.business_name" class="text-lg font-bold text-gray-900"> - {{ quote.branch.business_name }}</span>
                        <p class="text-gray-700">{{ quote.receiver }} - {{ quote.department }}</p>
                    </div>
                    <div class="text-right relative" v-if="$page.props.auth.user?.permissions?.includes('Autorizar cotizaciones')">
                        <div v-if="quote.authorized_by_user_id && showAdditionalElements">
                            <div class="inline-flex items-center bg-green-100 text-green-700 font-semibold px-4 py-2 rounded-lg"><i class="fa-solid fa-check-circle mr-2"></i>Autorizado</div>
                            <p class="text-xs text-gray-500 mt-1">{{ quote.is_spanish_template ? 'Por' : 'By' }}: {{ quote.authorized_by?.name }}</p>
                        </div>
                        <div class="relative inline-block" v-else>
                            <button @click="authorize" v-show="showAdditionalElements" :disabled="!quote.user" class="bg-blue-500 text-white font-bold py-2 px-4 rounded-lg hover:bg-blue-600 transition-colors shadow disabled:bg-gray-400 disabled:cursor-not-allowed">
                                <i class="fa-solid fa-shield-halved mr-2"></i> Autorizar Cotización
                            </button>
                            <div v-if="!quote.user" class="absolute left-1/2 -translate-x-1/2 mt-2 w-max bg-gray-700 text-white text-xs rounded-md px-3 py-1 shadow-lg">
                                Para autorizar cotización es necesario editarla y guardarla. clic <span @click="$inertia.visit(route('quotes.edit', quote.id))" class="hover:underline text-blue-200 cursor-pointer"> aqui </span>
                            </div>
                        </div>
                    </div>
                </section>

                <p class="my-6 text-sm text-gray-700">
                    {{ quote.is_spanish_template ? 'Por medio de la presente reciba un cordial saludo y a su vez le proporciono la cotización que nos solicitó, con base en la plática sostenida con ustedes y sabiendo de sus condiciones del producto a aplicar:' : 'Through this letter, receive a cordial greeting, and at the same time, I provide you with the quote you requested, based on our conversation and understanding the conditions of the product to be applied:' }}
                </p>

                <!-- SELECTOR RÁPIDO: AVISO DE CONDICIONES DE PAGO (solo en pantalla, no se imprime) -->
                <div v-show="showAdditionalElements" class="mb-5 print:hidden">
                    <div class="flex flex-wrap items-center justify-center gap-2 rounded-xl border-2 border-dashed border-amber-400 bg-amber-50/70 px-4 py-3 shadow-sm">
                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-700">
                            <i class="fa-solid fa-credit-card mr-1"></i>
                            {{ quote.is_spanish_template ? 'Aviso de pago al cliente' : 'Customer payment notice' }}:
                        </span>
                        <button v-for="option in paymentTermsOptions" :key="option.key" type="button"
                            @click="setPaymentTermsNotice(option.value)"
                            :disabled="savingPaymentTerms"
                            class="px-3 py-1.5 rounded-full text-xs font-bold border-2 transition-all shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
                            :class="(quote.payment_terms_notice || null) === option.value
                                ? 'bg-amber-500 border-amber-500 text-white scale-105'
                                : 'bg-white border-amber-300 text-amber-700 hover:bg-amber-100'">
                            <i class="mr-1" :class="option.icon"></i>{{ option.label }}
                        </button>
                        <i v-if="savingPaymentTerms" class="fa-solid fa-spinner fa-spin text-amber-600"></i>
                    </div>
                </div>

                <!-- AVISO DE CONDICIONES DE PAGO (visible también en la impresión) -->
                <section v-if="quote.payment_terms_notice" class="mb-6 print:break-inside-avoid"
                         style="page-break-inside: avoid; break-inside: avoid;">
                    <div class="relative overflow-hidden rounded-xl border-2 border-amber-400 bg-gradient-to-r from-amber-100 via-amber-50 to-amber-100 shadow-md">
                        <div class="absolute inset-y-0 left-0 w-2 bg-amber-500"></div>
                        <div class="flex items-center gap-4 py-4 pl-7 pr-5">
                            <div class="flex-shrink-0 w-12 h-12 rounded-full bg-amber-500 text-white flex items-center justify-center shadow-lg print:w-10 print:h-10">
                                <i class="fa-solid fa-hand-holding-dollar text-2xl print:text-lg"></i>
                            </div>
                            <div>
                                <p class="text-[11px] font-extrabold uppercase tracking-widest text-amber-700">
                                    {{ quote.is_spanish_template ? 'Aviso importante' : 'Important notice' }}
                                </p>
                                <p class="text-base sm:text-lg font-extrabold text-amber-900 leading-snug print:text-sm">
                                    {{ paymentTermsNoticeText }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Promoción -->
                <section v-if="quote.has_early_payment_discount" class="mb-6">
                    <div class="flex items-start space-x-2">
                        <div v-show="showPromotion" class="flex-grow bg-gradient-to-r from-sky-600 to-cyan-500 text-white p-4 rounded-lg shadow-lg flex items-center space-x-4 transition-all duration-300">
                            <i class="fa-solid fa-tags text-3xl opacity-80"></i>
                            <div>
                                <h3 class="font-bold text-lg">{{ quote.is_spanish_template ? '¡Promoción Exclusiva!' : 'Exclusive Promotion!' }}</h3>
                                <p class="text-sm">
                                    {{ quote.is_spanish_template ? 'Paga por adelantado y recibe un' : 'Pay in advance and receive an exclusive' }}
                                    <span class="font-extrabold text-amber-300">{{ quote.early_payment_discount_amount }}% {{ quote.is_spanish_template ? 'de descuento' : 'discount' }}</span>.
                                </p>
                            </div>
                        </div>
                        <button @click="showPromotion = !showPromotion" class="flex-shrink-0 bg-gray-200 text-gray-600 size-9 rounded-full hover:bg-gray-300 transition-colors print:hidden" :title="showPromotion ? (quote.is_spanish_template ? 'Ocultar promoción' : 'Hide promotion') : (quote.is_spanish_template ? 'Mostrar promoción' : 'Show promotion')">
                            <i class="fa-solid" :class="showPromotion ? 'fa-eye-slash' : 'fa-eye'"></i>
                        </button>
                    </div>
                </section>

                <!-- Componentes de Tarjetas de Productos -->
                <section>
                    <h2 class="text-xl font-bold text-gray-700 mb-4 border-b pb-2">{{ quote.is_spanish_template ? 'Conceptos de la Cotización' : 'Quote Concepts' }}</h2>
                    <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-4 print:grid-cols-2 print:gap-2">
                        
                        <div v-for="(item, index) in quote.quote_products" 
                             :key="item.id"
                             style="page-break-inside: avoid; break-inside: avoid;" 
                             class="print:break-inside-avoid h-full">
                            <!-- Inyectamos nuestro nuevo componente de Tarjeta -->
                            <QuoteProductCard 
                                :item="item" 
                                :quote="quote" 
                                :show-additional-elements="showAdditionalElements"
                                :label-changed="labelChanged"
                                :show-variant-toggles="showVariantToggles"
                                :show-taxes="showTaxes"
                                :tax-percentage="Number(taxPercentage) || 0"
                                :sales-histories="salesHistories"
                                @update-status="updateProductStatus" 
                            />
                        </div>
                        
                    </div>
                    <button v-show="showAdditionalElements" @click="labelChanged = !labelChanged" class="mt-4 text-xs bg-gray-700 text-white rounded-full px-3 py-1 hover:bg-black transition-colors">
                        <i class="fa-solid fa-shuffle mr-1"></i> {{ !labelChanged ? (quote.is_spanish_template ? 'Cambiar a MOQ' : 'Change to MOQ') : (quote.is_spanish_template ? 'Cambiar a Unidades' : 'Change to Units') }}
                    </button>
                </section>
                
                <!-- Totales -->
                <section v-if="quote.show_breakdown" class="mt-10 flex justify-end print:mt-5">
                    <div class="w-full sm:w-2/3 lg:w-1/2 xl:w-2/5 print:w-3/5 print:break-inside-avoid rounded-2xl border-2 border-sky-200 shadow-xl bg-white overflow-hidden"
                        style="page-break-inside: avoid; break-inside: avoid;">
                        <!-- Encabezado del resumen de costos -->
                        <div class="bg-gradient-to-r from-sky-600 to-cyan-500 px-5 py-3.5 flex flex-wrap items-center justify-between gap-3 print:px-3 print:py-2 print:bg-white print:border-b print:border-gray-300">
                            <h3 class="text-white font-extrabold text-lg print:text-sm print:text-white tracking-wide uppercase flex items-center gap-2">
                                <i class="fa-solid fa-file-invoice-dollar"></i>
                                {{ quote.is_spanish_template ? 'Resumen de Costos' : 'Cost Summary' }}
                            </h3>
                            <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold select-none bg-white/20 hover:bg-white/30 transition-colors text-white px-3 py-1.5 rounded-full print:hidden">
                                <input type="checkbox" v-model="showTaxes" class="rounded text-sky-600 focus:ring-sky-500">
                                {{ quote.is_spanish_template ? 'Mostrar precios con IVA' : 'Show prices with Tax' }}
                            </label>
                        </div>

                        <div class="px-5 py-4 space-y-3 text-base print:px-3 print:py-2 print:space-y-1 print:text-xs">
                            <div v-if="showTaxes" class="flex items-center justify-between print:hidden">
                                <span class="text-xs font-bold uppercase tracking-wide text-gray-500">
                                    {{ quote.is_spanish_template ? 'Porcentaje de IVA' : 'Tax rate' }}
                                </span>
                                <div class="flex items-center gap-1">
                                    <input type="number" v-model.number="taxPercentage"
                                        class="w-20 h-9 text-sm text-right border-gray-300 rounded-lg focus:ring-sky-500 focus:border-sky-500" min="0" step="0.1">
                                    <span class="text-sm font-bold text-gray-500">%</span>
                                </div>
                            </div>

                            <div class="flex justify-between items-center rounded-lg bg-gray-100 px-3 py-2">
                                <span class="font-semibold text-gray-600">{{ quote.is_spanish_template ? 'Subtotal (Mostrados)' : 'Subtotal (Shown)' }}:</span>
                                <span class="font-bold text-lg print:text-sm text-gray-900">{{ formatNumber(quote.total_data.subtotal) }} {{ quote.currency }}</span>
                            </div>

                            <div v-if="!quote.is_freight_cost_stroked" class="flex justify-between items-center px-1">
                                <span class="text-gray-600">{{ quote.is_spanish_template ? 'Costo de Flete' : 'Freight Cost' }}:</span>
                                <span class="font-semibold text-gray-800">{{ formatNumber(quote.freight_cost) }} {{ quote.currency }}</span>
                            </div>

                            <div v-if="!quote.is_tooling_cost_stroked" class="flex justify-between items-center px-1">
                                <span class="text-gray-600">{{ quote.is_spanish_template ? 'Costo de Herramental' : 'Tooling Cost' }}:</span>
                                <span class="font-semibold text-gray-800">{{ formatNumber(quote.tooling_cost) }}</span>
                            </div>

                            <div v-if="quote.has_early_payment_discount" class="flex justify-between items-center rounded-lg bg-green-50 border-l-4 border-green-400 px-3 py-2 text-green-700">
                                <span class="font-bold">{{ quote.is_spanish_template ? 'Descuento' : 'Discount' }} ({{ quote.early_payment_discount_amount }}%):</span>
                                <span class="font-extrabold text-lg print:text-sm">- {{ formatNumber(quote.total_data.discount_amount) }} {{ quote.currency }}</span>
                            </div>

                            <!-- IVA destacado -->
                            <div v-if="showTaxes" class="flex justify-between items-center rounded-lg bg-amber-50 border-l-4 border-amber-400 px-3 py-2.5 print:py-1.5 shadow-sm">
                                <span class="font-extrabold uppercase tracking-wide text-amber-700 flex items-center gap-2">
                                    <i class="fa-solid fa-percent text-sm"></i>
                                    IVA ({{ taxPercentage }}%):
                                </span>
                                <span class="font-extrabold text-xl print:text-sm text-amber-700">{{ formatNumber(taxAmount) }} {{ quote.currency }}</span>
                            </div>

                            <div class="flex justify-between items-center rounded-xl bg-gradient-to-r from-slate-900 to-slate-700 px-4 py-3 print:px-3 print:py-2 text-white shadow-lg print:bg-white print:text-white print:border-2 print:border-gray-800 print:shadow-none">
                                <span class="text-lg print:text-sm font-extrabold uppercase tracking-wide">
                                    {{ showTaxes ? (quote.is_spanish_template ? 'Total Neto' : 'Net Total') : (quote.is_spanish_template ? 'Total sin IVA' : 'Total before taxes') }}:
                                </span>
                                <span class="text-2xl print:text-base font-extrabold">{{ formatNumber(showTaxes ? totalWithTax : quote.total_data.total_after_discount) }} {{ quote.currency }}</span>
                            </div>

                            <p v-if="!showTaxes" class="text-right text-[11px] print:text-[9px] font-bold uppercase tracking-wide text-gray-500">
                                {{ quote.is_spanish_template ? 'Precios más IVA' : 'Prices plus tax' }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Notas Importantes -->
                <section class="w-full border-t-4 border-amber-400 bg-amber-50 px-5 py-5 mt-10 rounded-b-lg text-gray-700 text-[15px] leading-relaxed print:text-xs print:break-inside-avoid" style="page-break-inside: avoid; break-inside: avoid;">
                    <h2 class="text-center font-extrabold text-xl print:text-base uppercase mb-4">{{ quote.is_spanish_template ? 'Información Importante' : 'Important Information' }}</h2>
                    <ol class="list-decimal list-inside space-y-2.5 print:space-y-1.5">
                        <li v-if="quote.notes" v-html="quote.notes"></li>
                        <li>{{ quote.is_spanish_template ? 'Precios antes de IVA' : 'Prices before taxes' }}.</li>
                        <li>{{ quote.is_spanish_template ? 'Costo de herramental' : 'Tooling cost' }}: <span class="font-bold text-blue-600" :class="{ 'line-through': quote.is_tooling_cost_stroked }">{{ formatNumber(quote.tooling_cost) }}</span>.</li>
                        <li>{{ quote.is_spanish_template ? 'Tiempo de entrega para la primer producción' : 'Lead time for first production' }}: <span class="font-bold text-blue-600">{{ quote.first_production_days }}</span>.</li>
                        <li>{{ quote.is_spanish_template ? 'Fletes y acarreos' : 'Freight & handling' }}: <span class="font-bold text-blue-600">{{ quote.freight_option }}</span> <span v-if="quote.freight_cost > 0" :class="{ 'line-through': quote.is_freight_cost_stroked }">({{ formatNumber(quote.freight_cost) }} {{ quote.currency }})</span>.</li>
                        <li>{{ quote.is_spanish_template ? 'Precios en' : 'Prices in' }}: <span class="font-bold text-blue-600">{{ quote.currency }}</span>.</li>
                        <li>{{ quote.validity || (quote.is_spanish_template ? 'Cotización válida por 21 días' : 'Quote valid for 21 days') }}.</li>
                        <li class="font-bold texs-xl">{{ quote.is_spanish_template ? '** Facturación: PUE si se liquida antes o al momento de emitir; PPD (con complemento de pago posterior) si se paga después de emitida.**' : '**Quote: PUE if paid before issuance; PPD (with post-issuance payment complement) if paid after issuance.**' }}.</li>
                    </ol>
                </section>
                
                <section class="mt-9 text-sm text-gray-700 print:break-inside-avoid" style="page-break-inside: avoid; break-inside: avoid;">
                     <p>{{ quote.is_spanish_template ? 'Sin más por el momento y en espera de su preferencia, quedo a sus órdenes para cualquier duda o comentario.' : 'Without further ado and awaiting your preference, I remain at your service for any questions or comments.' }}</p>
                    <div class="mt-4">
                        <p v-if="quote.user">{{ quote.is_spanish_template ? 'Creado por' : 'Created by' }}: <span class="font-semibold">{{ quote.user?.name }}</span> ({{ quote.user?.email }}), ({{ quote.user?.phone }})</p>
                        <p v-else class="bg-orange-200 px-2 py-1">{{ quote.is_spanish_template ? 'Creado por cliente desde portal de clientes' : 'Created by customer' }}</p>
                    </div>
                </section>
            </div>
            
            <!-- Inyectamos nuestro nuevo componente Footer -->
            <QuoteFooter :quote="quote" />
        </div>
    </div>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import QuoteProductCard from './Components/QuoteProductCard.vue';
import QuoteFooter from './Components/QuoteFooter.vue';
import { ElMessage } from 'element-plus';
import { Head, router } from '@inertiajs/vue3';
import { format } from 'date-fns';
import { es } from 'date-fns/locale';

export default {
    components: {
        AppLayout,
        ApplicationLogo,
        Head,
        QuoteProductCard,
        QuoteFooter
    },
    props: {
        quote: Object,
        allVersions: Array,
        next_version_id: Number,
        prev_version_id: Number,
        next_quote: Number,
        prev_quote: Number,
        // Últimas ventas por producto de catálogo, indexadas por product_id.
        salesHistories: { type: Object, default: () => ({}) },
    },
    data() {
        return {
            showAdditionalElements: true,
            labelChanged: false,
            showPromotion: true,
            showTaxes: false,
            taxPercentage: 16,
            showVariantToggles: false,
            savingPaymentTerms: false,
        }
    },
    computed: {
        tabTitle() {
            return `Cot. ${this.quote.root_quote_id}-v${this.quote.version} - ${this.quote.branch.name}`;
        },
        // Opciones del aviso de condiciones de pago (A: anticipado, B: 50/50, C: no mostrar)
        paymentTermsOptions() {
            const isSpanish = this.quote.is_spanish_template;
            return [
                { key: 'advance', value: 'advance', label: isSpanish ? 'A) Anticipado' : 'A) Advance', icon: 'fa-solid fa-money-bill-wave' },
                { key: 'split_50_50', value: 'split_50_50', label: isSpanish ? 'B) 50% / 50%' : 'B) 50% / 50%', icon: 'fa-solid fa-scale-balanced' },
                { key: 'none', value: null, label: isSpanish ? 'C) Ocultar' : 'C) Hide', icon: 'fa-solid fa-eye-slash' },
            ];
        },
        // Texto del aviso que verá el cliente, según la plantilla (español / inglés)
        paymentTermsNoticeText() {
            const notice = this.quote.payment_terms_notice;
            const isSpanish = this.quote.is_spanish_template;

            if (notice === 'advance') {
                return isSpanish
                    ? 'Estos precios son válidos en pagos por anticipado.'
                    : 'These prices are valid for advance payments.';
            }

            if (notice === 'split_50_50') {
                return isSpanish
                    ? 'Estos precios son válidos con el 50% de anticipo y 50% en contra entrega.'
                    : 'These prices are valid with 50% down payment and 50% on delivery.';
            }

            return '';
        },
        taxAmount() {
            if (!this.showTaxes) return 0;
            // Base gravable: productos aprobados + flete + herramental (total_after_discount ya los incluye, sin tachados)
            const base = Number(this.quote.total_data.total_after_discount) || 0;
            const percentage = Number(this.taxPercentage) || 0;
            return base * (percentage / 100);
        },
        totalWithTax() {
            const currentTotal = Number(this.quote.total_data.total_after_discount) || 0;
            return currentTotal + this.taxAmount;
        }
    },
    methods: {
        navigateToVersion(selectedId) {
            if (selectedId != this.quote.id) {
                router.visit(route('quotes.show', selectedId), { preserveScroll: true });
            }
        },
        async updateProductStatus(item, newStatus) {
            try {
                const response = await axios.put(route('quotes.products.updateStatus', item.id), { status: newStatus });
                if (response.status === 200) {
                    router.reload({ 
                        preserveScroll: true,
                        onSuccess: () => {
                             ElMessage({ message: response.data.message || 'Estatus actualizado.', type: 'success' });
                        }
                    });
                }
            } catch (err) {
                ElMessage({ title: 'Error al actualizar', message: err.response?.data?.message || 'No se pudo cambiar el estatus del producto.', type: 'error' });
            }
        },
        async setPaymentTermsNotice(value) {
            if (this.savingPaymentTerms) return;
            if ((this.quote.payment_terms_notice || null) === value) return;

            this.savingPaymentTerms = true;
            try {
                const response = await axios.put(route('quotes.payment-terms-notice', this.quote.id), { payment_terms_notice: value });
                if (response.status === 200) {
                    router.reload({
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => {
                            ElMessage({ message: response.data.message || 'Aviso actualizado.', type: 'success' });
                        }
                    });
                }
            } catch (err) {
                ElMessage({ title: 'Error al actualizar', message: err.response?.data?.message || 'No se pudo guardar el aviso de condiciones de pago.', type: 'error' });
            } finally {
                this.savingPaymentTerms = false;
            }
        },
        printQuote() {
            this.showAdditionalElements = false;
            this.$nextTick(() => { setTimeout(() => { window.print(); }, 200); });
        },
        handleBeforePrint() { this.showAdditionalElements = false; },
        handleAfterPrint() { this.showAdditionalElements = true; },
        formatDate(dateString) {
            if (!dateString) return '';
            return format(new Date(dateString), "d 'de' MMMM, yyyy", { locale: es });
        },
        formatNumber(value) {
            if (value === null || value === undefined || value === '') return '0.00';
            const num = Number(value);
            return isNaN(num) ? value : new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num);
        },
        async authorize() {
            if (this.quote.authorized_by) return;
            try {
                const response = await axios.put(route('quotes.authorize', this.quote.id));
                if (response.status === 200) {
                    router.reload({ preserveScroll: true, preserveState: true });
                    ElMessage({ title: 'Éxito', message: response.data.message, type: 'success' });
                } else {
                    ElMessage({ title: 'Error', message: response.data.message || 'No se pudo completar la autorización.', type: 'error' });
                }
            } catch (err) {
                ElMessage({ title: 'Algo salió mal', message: err.response?.data?.message || err.message, type: 'error' });
            }
        },
    },
    mounted() {
        window.addEventListener('beforeprint', this.handleBeforePrint);
        window.addEventListener('afterprint', this.handleAfterPrint);
    },
    beforeUnmount() {
        window.removeEventListener('beforeprint', this.handleBeforePrint);
        window.removeEventListener('afterprint', this.handleAfterPrint);
    }
};
</script>