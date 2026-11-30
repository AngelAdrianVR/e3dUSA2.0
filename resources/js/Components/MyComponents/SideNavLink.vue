<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: String,
    active: Boolean,
    dropdown: Boolean,
    label: String, // Se añade label para el tooltip
    align: {
        type: String,
        default: 'right',
    },
    width: {
        type: String,
        default: '56', // Ancho del dropdown (w-56)
    },
    contentClasses: {
        type: Array,
        default: () => ['bg-white', 'dark:bg-zinc-800'],
    },
});

let open = ref(false);
const triggerEl = ref(null);
const panelEl = ref(null);
const panelStyle = ref({});

const closeOnEscape = (e) => {
    if (open.value && e.key === 'Escape') {
        open.value = false;
    }
};

// El panel se posiciona de forma fija y se ajusta al espacio disponible para que
// nunca se corten las últimas opciones; si no cabe, aparece scroll interno.
const positionPanel = async () => {
    if (!open.value) return;

    await nextTick();

    const trigger = triggerEl.value?.getBoundingClientRect();
    if (!trigger || !panelEl.value) return;

    const margin = 12;
    const viewportHeight = window.innerHeight;
    const maxHeight = viewportHeight - margin * 2;
    const naturalHeight = panelEl.value.scrollHeight;
    const height = Math.min(naturalHeight, maxHeight);

    const top = Math.min(
        Math.max(margin, trigger.top),
        Math.max(margin, viewportHeight - margin - height)
    );

    panelStyle.value = {
        position: 'fixed',
        left: `${trigger.right + margin}px`,
        top: `${top}px`,
        maxHeight: `${height}px`,
    };
};

const toggle = async () => {
    open.value = !open.value;

    if (open.value) {
        await positionPanel();
    }
};

const onViewportChange = () => {
    if (open.value) positionPanel();
};

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);
});
onUnmounted(() => {
    document.removeEventListener('keydown', closeOnEscape);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});

const widthClass = computed(() => {
    return {
        '56': 'w-56',
        '48': 'w-48',
    }[props.width.toString()];
});

// Clases para el contenedor del link/botón
const classes = computed(() => {
    const baseClasses = 'relative flex items-center justify-center size-12 rounded-2xl transition-all duration-200 ease-out';

    if (props.active) {
        return `${baseClasses} bg-gradient-to-br from-white to-primary/5 text-primary shadow-[0_8px_18px_-12px_rgba(3,85,181,0.6)] ring-1 ring-primary/10 dark:from-zinc-700 dark:to-zinc-700/60 dark:text-white dark:ring-white/10`;
    }

    return `${baseClasses} text-gray-500 hover:bg-gray-900/5 hover:text-gray-700 active:scale-95 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200`;
});
</script>

<template>
    <div class="relative group">
        <div v-if="props.dropdown">
            <div>
                <div ref="triggerEl" @click="toggle" :class="classes" class="cursor-pointer">
                    <slot name="trigger" />
                </div>

                <div v-show="open" class="fixed inset-0 z-40" @click="open = false" />

                <transition enter-active-class="transition ease-out duration-200"
                    enter-from-class="transform opacity-0 scale-95" enter-to-class="transform opacity-100 scale-100"
                    leave-active-class="transition ease-in duration-75" leave-from-class="transform opacity-100 scale-100"
                    leave-to-class="transform opacity-0 scale-95">

                    <div v-show="open"
                         ref="panelEl"
                         class="z-50 rounded-[1.5rem] shadow-xl ring-1 ring-gray-900/5 dark:ring-white/10 overflow-y-auto"
                         :class="[widthClass]"
                         :style="panelStyle"
                         @click="open = false">
                        <div class="rounded-[1.5rem]" :class="contentClasses">
                            <slot name="content" />
                        </div>
                    </div>
                </transition>
            </div>
        </div>

        <Link v-else :href="href" :class="classes">
            <slot name="trigger" />
        </Link>

        <div v-if="!open"
             class="absolute left-full top-2 ml-3 px-3.5 py-2 bg-slate-900/95 dark:bg-slate-800/95 text-white text-xs rounded-xl shadow-xl ring-1 ring-white/10 whitespace-nowrap
                    invisible opacity-0 group-hover:visible group-hover:opacity-100 transition-opacity duration-200 z-50">
            <span>{{ props.label }}</span>
            <!-- Información extra dentro del mismo tooltip (ej. tarea en proceso) -->
            <slot name="tooltip" />
        </div>
    </div>
</template>
