<script setup>
import { computed } from 'vue';

const props = defineProps({
    size: {
        type: String,
        default: 'md', // 'md' | 'sm'
    },
    loading: {
        type: Boolean,
        default: false,
    },
    enabled: {
        type: Boolean,
        default: true,
    },
});

defineEmits(['click']);

const isSmall = computed(() => props.size === 'sm');
</script>

<template>
    <button
        type="button"
        :class="[
            'logo-shell group relative block rounded-2xl border-0 bg-transparent p-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40',
            isSmall ? 'size-12' : 'size-16',
        ]"
        :title="enabled ? 'Abrir Emblems AI' : 'Asistente IA desactivado'"
        :aria-label="enabled ? 'Abrir asistente Emblems AI' : 'Asistente IA desactivado'"
        @click="$emit('click', $event)"
    >
        <span class="logo-aurora" aria-hidden="true"></span>

        <figure
            :class="[
                'logo-plate relative z-10 size-full rounded-2xl bg-white/90 ring-1 ring-gray-900/5 backdrop-blur dark:bg-zinc-800/90 dark:ring-white/10',
                isSmall ? 'p-1.5' : 'p-2',
            ]"
        >
            <img
                class="h-full w-full rounded-full object-contain"
                src="/images/isoLogoEmblems.png"
                alt="Logo de la Empresa"
            />
            <div
                v-if="loading"
                class="absolute inset-0 animate-spin rounded-2xl border-2 border-blue-500 border-t-red-500"
            ></div>
        </figure>

        <span
            v-if="enabled"
            :class="[
                'absolute z-20 flex items-center justify-center rounded-full bg-gradient-to-br from-primary to-secondary text-white shadow-[0_4px_12px_-2px_rgba(3,85,181,0.7)] ring-2 ring-gray-100 transition-transform duration-300 group-hover:scale-110 dark:ring-zinc-800',
                isSmall ? '-bottom-0.5 -right-0.5 size-4' : '-bottom-1 -right-1 size-5',
            ]"
        >
            <svg
                xmlns="http://www.w3.org/2000/svg"
                fill="none"
                viewBox="0 0 24 24"
                stroke-width="1.8"
                stroke="currentColor"
                :class="isSmall ? 'size-2.5' : 'size-3'"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09Z"
                />
            </svg>
        </span>
    </button>
</template>

<style scoped>
.logo-shell {
    transition: transform 0.35s cubic-bezier(0.22, 1, 0.36, 1);
}

.logo-shell:hover {
    transform: translateY(-2px);
}

.logo-shell:active {
    transform: scale(0.96);
}

/* Placa del logo con resplandor tipo "botón inteligente" */
.logo-plate {
    box-shadow:
        0 0 0 1px rgba(3, 85, 181, 0.22),
        0 6px 18px -6px rgba(3, 85, 181, 0.55),
        0 0 18px -2px rgba(56, 189, 248, 0.35);
    transition: box-shadow 0.35s ease;
}

.logo-shell:hover .logo-plate {
    box-shadow:
        0 0 0 1px rgba(3, 85, 181, 0.4),
        0 8px 26px -6px rgba(3, 85, 181, 0.85),
        0 0 26px 0 rgba(56, 189, 248, 0.5),
        0 0 34px 2px rgba(217, 5, 55, 0.2);
}

.logo-aurora {
    position: absolute;
    inset: -7px;
    border-radius: 9999px;
    background: conic-gradient(from 0deg,
        rgba(3, 85, 181, 0.95),
        rgba(217, 5, 55, 0.7),
        rgba(56, 189, 248, 0.9),
        rgba(3, 85, 181, 0.95));
    filter: blur(10px);
    opacity: 0.75;
    pointer-events: none;
    will-change: transform;
    animation: logo-aurora-spin 6.5s linear infinite;
    transition: opacity 0.3s ease;
}

.logo-shell:hover .logo-aurora {
    opacity: 1;
}

@keyframes logo-aurora-spin {
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .logo-aurora {
        animation: none;
    }

    .logo-shell {
        transition: none;
    }
}
</style>
