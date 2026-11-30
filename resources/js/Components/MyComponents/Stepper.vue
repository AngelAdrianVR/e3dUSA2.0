<template>
    <div class="w-full bg-white dark:bg-slate-800/50 rounded-xl shadow-lg p-3 sm:p-4 mb-3 font-sans">
        <!-- Encabezado: título, avance y botón para ver el checklist completo -->
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-bold text-lg dark:text-white text-center sm:text-left">Línea de Proceso</h2>
                <p v-if="hasChecklist" class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5 text-center sm:text-left">
                    {{ completedItems }} de {{ totalItems }} pasos completados
                </p>
            </div>

            <div v-if="hasChecklist" class="flex items-center gap-2">
                <span class="text-sm font-extrabold tabular-nums" :style="progressTextStyle">
                    {{ progressPercentage }}%
                </span>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-primary/40"
                    :class="expanded
                        ? 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-slate-700 dark:text-gray-200 dark:hover:bg-slate-600'
                        : 'bg-gradient-to-r from-sky-500 to-primary text-white shadow-md hover:shadow-lg hover:-translate-y-0.5'"
                    :aria-expanded="expanded"
                    @click="toggleExpanded"
                >
                    <i class="fa-solid" :class="expanded ? 'fa-chevron-up' : 'fa-list-check'"></i>
                    <span class="hidden sm:inline">{{ expanded ? 'Ocultar pasos' : 'Ver todos los pasos' }}</span>
                    <span class="sm:hidden">{{ expanded ? 'Ocultar' : 'Ver pasos' }}</span>
                </button>
            </div>
        </div>

        <!-- Barra de progreso del proceso -->
        <div v-if="hasChecklist" class="mt-3">
            <div class="relative h-3 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-slate-700 shadow-inner">
                <div
                    class="absolute inset-y-0 left-0 overflow-hidden rounded-full transition-all duration-700 ease-out"
                    :style="progressBarStyle"
                >
                    <span class="progress-shine"></span>
                </div>
            </div>
        </div>

        <div class="flex items-center w-full mt-4">
            <!-- Usamos un template para iterar y manejar la lógica de las líneas conectoras -->
            <template v-for="(step, index) in steps" :key="step">

                <!-- Contenedor del Step (Círculo + Label) -->
                <div class="flex flex-col items-center justify-center">
                    <!-- Círculo del Step -->
                    <div
                        class="relative flex items-center justify-center rounded-full transition-all duration-500 ease-in-out"
                        :class="getNodeClasses(index)"
                    >
                        <!-- Efecto Sonar para el paso en progreso -->
                        <div v-if="index === activeStepIndex" class="absolute h-full w-full rounded-full animate-sonar"></div>

                        <!-- Icono de Check para pasos completados -->
                        <svg v-if="index <= completedStepIndex" class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" class="animate-checkmark"></path>
                        </svg>
                        <!-- Número del Step para pasos activos o pendientes -->
                        <span v-else class="font-bold text-sm">{{ index + 1 }}</span>
                    </div>

                    <!-- Label del Step -->
                    <p class="text-xs text-center mt-3" :class="getLabelClasses(index)">
                        {{ step }}
                    </p>
                </div>

                <!-- Línea Conectora (no se muestra después del último paso) -->
                <div v-if="index < steps.length - 1" class="flex-1 h-1 mx-1 bg-gray-200 dark:bg-slate-700 rounded-full">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-sky-400 to-primary transition-all duration-700 ease-out"
                        :style="{ width: getLineWidth(index) }"
                    ></div>
                </div>

            </template>
        </div>

        <!-- Checklist completo del proceso. Se despliega con una transición de altura. -->
        <div v-if="hasChecklist" class="checklist-collapse" :class="{ 'is-open': expanded }" :aria-hidden="!expanded">
            <div class="overflow-hidden">
                <div class="pt-5 mt-4 border-t border-gray-200 dark:border-slate-700">
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                        <section
                            v-for="(group, index) in checklistGroups"
                            :key="group.key ?? index"
                            class="stage-card"
                            :class="{ 'stage-card--done': isGroupDone(group) }"
                        >
                            <header class="flex items-start gap-2.5">
                                <span
                                    class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br text-white shadow-md"
                                    :class="accentClass(group.accent)"
                                >
                                    <i :class="group.icon || 'fa-solid fa-circle-check'"></i>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold text-gray-800 dark:text-gray-100 leading-tight">
                                        {{ group.label }}
                                    </p>
                                    <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                        {{ completedInGroup(group) }}/{{ groupItems(group).length }} completado
                                    </p>
                                </div>
                                <i
                                    v-if="isGroupDone(group)"
                                    class="fa-solid fa-trophy text-amber-400 animate-trophy-pop"
                                    title="Etapa completada"
                                ></i>
                            </header>

                            <ul class="mt-3 space-y-2">
                                <li
                                    v-for="(item, itemIndex) in groupItems(group)"
                                    :key="item.label ?? itemIndex"
                                    class="flex items-start gap-2"
                                >
                                    <span class="checklist-dot" :class="item.done ? 'is-done' : 'is-pending'">
                                        <i v-if="item.done" class="fa-solid fa-check text-[8px]"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="text-xs font-semibold leading-snug"
                                            :class="item.done
                                                ? 'text-gray-700 dark:text-gray-200'
                                                : 'text-gray-400 dark:text-gray-500'"
                                        >
                                            {{ item.label }}
                                        </p>
                                        <p v-if="item.hint" class="text-[10px] text-gray-400 dark:text-gray-500 leading-snug">
                                            {{ item.hint }}
                                        </p>
                                    </div>
                                </li>
                                <li v-if="!groupItems(group).length" class="text-[11px] text-gray-400 italic">
                                    Sin pasos registrados.
                                </li>
                            </ul>
                        </section>
                    </div>

                    <p
                        v-if="progressPercentage === 100"
                        class="mt-4 text-center text-sm font-bold text-emerald-600 dark:text-emerald-400"
                    >
                        <i class="fa-solid fa-trophy mr-1"></i> ¡Orden completada al 100%!
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { progressColor, progressGradient } from '@/Composables/progressColors.js';

export default {
    data() {
        return {
        }
    },
    emits: ['update:expanded'],
    props:{
        currentStatus: {
            type: String,
            required: true
        },
        steps: {
            type: Array,
            required: true
        },
        // --- AGREGADO: Nueva propiedad para cambiar el comportamiento ---
        treatCurrentAsCompleted: {
            type: Boolean,
            default: false
        },
        /*
         * Número de pasos ya completados. Cuando se define, tiene prioridad sobre
         * `currentStatus`: los pasos previos se marcan como hechos y el siguiente
         * queda como el paso en proceso.
         */
        completedCount: {
            type: Number,
            default: null
        },
        /*
         * Checklist detallado del proceso, agrupado por etapas:
         * [{ key, label, icon, accent, items: [{ label, hint, done }] }]
         * Si se envía, se muestra la barra de avance y el botón para desplegarlo.
         */
        checklist: {
            type: Array,
            default: () => [],
        },
        // Porcentaje manual (opcional). Si no se envía se calcula del checklist.
        percentage: {
            type: Number,
            default: null,
        },
        // Estado del checklist desplegado (v-model:expanded).
        expanded: {
            type: Boolean,
            default: false,
        },
    },
    computed: {
        checklistGroups() {
            return (this.checklist || []).filter((group) => group && group.items);
        },
        hasChecklist() {
            return this.checklistGroups.length > 0;
        },
        totalItems() {
            return this.checklistGroups.reduce((total, group) => total + group.items.length, 0);
        },
        completedItems() {
            return this.checklistGroups.reduce(
                (total, group) => total + group.items.filter((item) => item.done).length,
                0,
            );
        },
        checklistPercentage() {
            return this.totalItems ? Math.round((this.completedItems / this.totalItems) * 100) : 0;
        },
        progressPercentage() {
            if (this.percentage !== null && this.percentage !== undefined) {
                return Math.min(Math.max(Math.round(this.percentage), 0), 100);
            }

            return this.checklistPercentage;
        },
        progressTextStyle() {
            return { color: progressColor(this.progressPercentage) };
        },
        progressBarStyle() {
            return {
                width: `${this.progressPercentage}%`,
                backgroundImage: progressGradient(this.progressPercentage),
            };
        },
        // Devuelve el índice del estado actual en el arreglo de pasos.
        currentIndex() {
            return this.steps.indexOf(this.currentStatus);
        },

        // Devuelve el índice del último paso que se considera "completado".
        completedStepIndex() {
            if (this.completedCount !== null) {
                return Math.min(Math.max(this.completedCount, 0), this.steps.length) - 1;
            }

            const currentIndex = this.currentIndex;

            // --- MODIFICADO: Lógica para tratar el paso actual como completado ---
            if (this.treatCurrentAsCompleted) {
                return currentIndex;
            }

            // Lógica original
            if (currentIndex === this.steps.length - 1) {
                return currentIndex;
            }
            if (currentIndex === 0) {
                return 0;
            }
            return currentIndex - 1;
        },
        
        // Devuelve el índice del paso que está actualmente "en progreso".
        activeStepIndex() {
            const nextStep = this.completedStepIndex + 1;
            return nextStep < this.steps.length ? nextStep : -1;
        }
    },
    methods:{
        toggleExpanded() {
            this.$emit('update:expanded', !this.expanded);
        },
        groupItems(group) {
            return (group?.items ?? []).filter(Boolean);
        },
        completedInGroup(group) {
            return this.groupItems(group).filter((item) => item.done).length;
        },
        isGroupDone(group) {
            const items = this.groupItems(group);

            return items.length > 0 && items.every((item) => item.done);
        },
        // Colores de la etapa. Las clases se declaran aquí para que Tailwind las genere.
        accentClass(accent) {
            const accents = {
                sky: 'from-sky-400 to-blue-600',
                amber: 'from-amber-400 to-orange-600',
                emerald: 'from-emerald-400 to-teal-600',
                violet: 'from-violet-400 to-purple-600',
                rose: 'from-rose-400 to-pink-600',
                slate: 'from-slate-400 to-slate-600',
            };

            return accents[accent] ?? accents.sky;
        },
        getNodeClasses(index) {
            const classes = [];
            if (index <= this.completedStepIndex) {
                classes.push('w-8 h-8 bg-gradient-to-br from-sky-400 to-primary shadow-md');
            } else if (index === this.activeStepIndex) {
                classes.push('w-10 h-10 bg-white dark:bg-slate-800 border-2 border-primary dark:border-sky-400 text-primary dark:text-sky-400 shadow-lg');
            } else {
                classes.push('w-8 h-8 bg-gray-200 dark:bg-slate-700 text-gray-400 dark:text-gray-400');
            }
            return classes.join(' ');
        },
        getLabelClasses(index) {
            if (index <= this.activeStepIndex) {
                return 'font-semibold text-gray-700 dark:text-gray-200';
            }
            return 'text-gray-400 dark:text-gray-500';
        },
        getLineWidth(index) {
            return this.completedStepIndex >= index ? '100%' : '0%';
        }
    }
}
</script>

<style scoped>
/* Animación para el efecto de sonar/pulso en el paso actual */
@keyframes sonar-pulse {
    0% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(29, 78, 216, 0.7);
    }
    70% {
        transform: scale(1.5);
        box-shadow: 0 0 0 10px rgba(29, 78, 216, 0);
    }
    100% {
        transform: scale(0.95);
        box-shadow: 0 0 0 0 rgba(29, 78, 216, 0);
    }
}

/* Aplicamos la animación al pseudo-elemento para no afectar el tamaño del círculo */
.dark .animate-sonar {
    border-color: #38bdf8; /* sky-400 for dark mode */
}
.animate-sonar {
    border: 2px solid #3b82f6; /* primary-600 */
    animation: sonar-pulse 2s infinite cubic-bezier(0.66, 0, 0, 1);
}

/* Animación para dibujar el checkmark */
@keyframes draw {
    to {
        stroke-dashoffset: 0;
    }
}
.animate-checkmark {
    stroke-dasharray: 24;
    stroke-dashoffset: 24;
    animation: draw 0.5s ease-out forwards;
    animation-delay: 0.3s; /* Pequeño retraso para un efecto más agradable */
}

/* Usamos una fuente más moderna si está disponible */
.font-sans {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif;
}

/* --- Checklist desplegable (animación de altura automática) --- */
.checklist-collapse {
    display: grid;
    grid-template-rows: 0fr;
    opacity: 0;
    transition: grid-template-rows 0.45s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.35s ease;
}
.checklist-collapse.is-open {
    grid-template-rows: 1fr;
    opacity: 1;
}

/* --- Tarjetas de etapa --- */
.stage-card {
    border-radius: 0.85rem;
    border: 1px solid rgb(229 231 235);
    background-image: linear-gradient(145deg, #ffffff, #f8fafc);
    padding: 0.75rem;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
}
.stage-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px -16px rgb(15 23 42 / 0.45);
}
.dark .stage-card {
    border-color: rgb(51 65 85);
    background-image: linear-gradient(145deg, rgb(30 41 59 / 0.85), rgb(30 41 59 / 0.55));
}
.stage-card--done {
    border-color: rgb(52 211 153 / 0.7);
    box-shadow: 0 0 0 1px rgb(16 185 129 / 0.25), 0 12px 28px -18px rgb(16 185 129 / 0.75);
}
.dark .stage-card--done {
    border-color: rgb(16 185 129 / 0.55);
    box-shadow: 0 0 0 1px rgb(16 185 129 / 0.35), 0 12px 28px -18px rgb(16 185 129 / 0.9);
}

/* --- Punto de cada paso del checklist --- */
.checklist-dot {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 1rem;
    height: 1rem;
    margin-top: 0.1rem;
    border-radius: 9999px;
    border: 2px solid #cbd5e1;
    color: #fff;
}
.checklist-dot.is-pending {
    background: transparent;
}
.dark .checklist-dot.is-pending {
    border-color: #475569;
}
.checklist-dot.is-done {
    border-color: transparent;
    background-image: linear-gradient(135deg, #34d399, #0ea5e9);
    box-shadow: 0 0 0 3px rgb(16 185 129 / 0.12);
}

/* --- Barra de progreso: brillo tipo videojuego --- */
.progress-shine {
    position: absolute;
    inset: 0;
    background: linear-gradient(100deg, transparent 20%, rgb(255 255 255 / 0.6) 50%, transparent 80%);
    transform: translateX(-100%);
    animation: shine 2.6s ease-in-out infinite;
}
@keyframes shine {
    to { transform: translateX(100%); }
}

/* --- Trofeo de etapa completada --- */
@keyframes trophy-pop {
    0% { transform: scale(0.4) rotate(-12deg); opacity: 0; }
    60% { transform: scale(1.15) rotate(4deg); opacity: 1; }
    100% { transform: scale(1) rotate(0deg); opacity: 1; }
}
.animate-trophy-pop {
    animation: trophy-pop 0.45s ease-out both;
}
</style>
