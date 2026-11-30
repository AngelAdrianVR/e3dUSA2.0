<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);

const input = ref('');
const typing = ref(false);
const messagesEl = ref(null);
const inputEl = ref(null);
let replyTimeout = null;
let idSeed = 1;

const advantages = [
    {
        title: 'Consultas en lenguaje natural',
        text: 'Ventas, inventario o clientes sin armar reportes manuales.',
        path: 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
    },
    {
        title: 'Detección de anomalías',
        text: 'Pagos pendientes, caídas de ventas o inventario inconsistente.',
        path: 'M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z',
    },
    {
        title: 'Predicción de demanda',
        text: 'Reposición de stock y alertas antes de que falte producto.',
        path: 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
    },
    {
        title: 'Reportes y guía paso a paso',
        text: 'Resúmenes ejecutivos y apoyo dentro de cada módulo.',
        path: 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
    },
];

const suggestions = [
    '¿Qué puedes hacer?',
    '¿Qué ventajas tiene?',
    '¿Estás conectado a una IA real?',
];

const messages = ref([
    { id: 0, role: 'assistant', variant: 'intro' },
]);

const canSend = computed(() => input.value.trim().length > 0 && !typing.value);

const scrollToBottom = async () => {
    await nextTick();
    if (messagesEl.value) {
        messagesEl.value.scrollTop = messagesEl.value.scrollHeight;
    }
};

const replyFor = (text) => {
    const normalized = text.toLowerCase();

    if (/(conectad|real|modelo|simulaci|verdad)/.test(normalized)) {
        return 'Aún no estoy conectado a una IA real: soy una demostración de la interfaz y mis respuestas están simuladas. La idea es que, al integrar un modelo entrenado con los datos del ERP, pueda responder con información real y asistirte en tareas concretas.';
    }

    if (/(ventaja|beneficio|ayuda|puedes|hacer|erp|funci)/.test(normalized)) {
        return 'Esto es una simulación, pero un asistente entrenado con tu ERP podría consultar ventas e inventario en lenguaje natural, detectar anomalías, anticipar la reposición de stock, generar reportes y guiarte paso a paso en cada módulo. Cuando esté conectado a una IA real, esas respuestas usarían tus datos en tiempo real.';
    }

    if (/(hola|buen[oa]s|hey)/.test(normalized)) {
        return '¡Hola! 👋 Sigo en modo demostración: todavía no estoy conectado a una IA real, pero puedo mostrarte cómo se sentiría un asistente entrenado con tu ERP. Pregúntame por sus ventajas o por lo que podría automatizar.';
    }

    return 'Sigo en modo demostración, así que aún no puedo consultar datos reales. Un asistente IA entrenado en el ERP podría ayudarte con ventas, inventario, reportes, alertas y guiarte dentro de los módulos. Prueba preguntando “¿Qué ventajas tiene?”.';
};

const send = (preset) => {
    if (typing.value) {
        return;
    }

    const text = (typeof preset === 'string' ? preset : input.value).trim();
    if (!text) {
        return;
    }

    messages.value.push({ id: idSeed++, role: 'user', text });
    input.value = '';
    typing.value = true;
    scrollToBottom();

    clearTimeout(replyTimeout);
    replyTimeout = setTimeout(() => {
        typing.value = false;
        messages.value.push({ id: idSeed++, role: 'assistant', text: replyFor(text) });
        scrollToBottom();
    }, 1150);
};

const onKeydown = (event) => {
    if (props.show && event.key === 'Escape') {
        emit('close');
    }
};

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
});

onUnmounted(() => {
    document.removeEventListener('keydown', onKeydown);
    clearTimeout(replyTimeout);
});

watch(
    () => props.show,
    async (open) => {
        if (!open) {
            return;
        }

        await nextTick();
        inputEl.value?.focus();
        scrollToBottom();
    }
);
</script>

<template>
    <Teleport to="body">
        <div v-if="props.show" class="fixed inset-0 z-[80]">
            <div class="absolute inset-0 bg-slate-950/40" @click="emit('close')"></div>

            <Transition
                appear
                enter-active-class="transition-transform duration-300 ease-out"
                enter-from-class="translate-y-6 scale-95"
                enter-to-class="translate-y-0 scale-100"
                leave-active-class="transition-transform duration-200 ease-in"
                leave-from-class="translate-y-0 scale-100"
                leave-to-class="translate-y-4 scale-95"
            >
                <div
                    v-if="props.show"
                    class="ai-panel absolute bottom-3 right-3 h-[min(42rem,calc(100vh_-_1.5rem))] w-[min(28rem,calc(100vw_-_1.5rem))] overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-sky-200/70 via-gray-200/60 to-rose-200/70 p-px shadow-[0_30px_80px_-20px_rgba(2,6,23,0.55)] dark:from-sky-900/50 dark:via-zinc-700/50 dark:to-rose-900/50 sm:bottom-6 sm:right-6"
                >
                    <span class="ai-border-light" aria-hidden="true"></span>

                    <section class="relative z-10 flex h-full w-full flex-col overflow-hidden rounded-[calc(1.75rem_-_1px)] bg-white dark:bg-zinc-900">
                        <div class="h-1 w-full shrink-0 bg-gradient-to-r from-primary via-sky-400 to-secondary"></div>

                    <header class="relative flex items-start gap-3 px-5 pb-3 pt-4">
                        <div class="relative shrink-0">
                                <span class="ai-orb-glow" aria-hidden="true"></span>
                                <div class="ai-orb relative z-10 flex size-11 items-center justify-center overflow-hidden rounded-2xl text-white">
                                    <span class="absolute inset-1 rounded-xl bg-white/90 dark:bg-zinc-900/80"></span>
                                    <span class="ai-orb-sheen" aria-hidden="true"></span>
                                    <img src="/images/isoLogoEmblems.png" alt="Emblems AI" class="relative z-10 size-7 rounded-full object-contain">
                                    <svg class="ai-spark ai-spark-1" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2.2l1.7 5.1 5.1 1.7-5.1 1.7-1.7 5.1-1.7-5.1L5.2 9l5.1-1.7L12 2.2z"/>
                                    </svg>
                                    <svg class="ai-spark ai-spark-2" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2.2l1.7 5.1 5.1 1.7-5.1 1.7-1.7 5.1-1.7-5.1L5.2 9l5.1-1.7L12 2.2z"/>
                                    </svg>
                                </div>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <h2 class="text-sm font-bold tracking-tight text-gray-900 dark:text-white">Emblems AI</h2>
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-amber-700 ring-1 ring-amber-200/70 dark:bg-amber-900/40 dark:text-amber-300 dark:ring-amber-700/40">
                                        Simulación
                                    </span>
                                </div>
                                <p class="mt-0.5 flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                                    <span class="size-1.5 shrink-0 rounded-full bg-primary"></span>
                                    Asistente demo · sin IA conectada
                                </p>
                            </div>

                            <button
                                type="button"
                                class="flex size-8 shrink-0 items-center justify-center rounded-full text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-zinc-800 dark:hover:text-gray-200"
                                aria-label="Cerrar asistente"
                                @click="emit('close')"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </header>

                        <div ref="messagesEl" class="flex-1 space-y-3 overflow-y-auto px-4 pb-2">
                            <template v-for="message in messages" :key="message.id">
                                <div v-if="message.role === 'assistant'" class="ai-msg-in flex gap-2.5">
                                    <div class="ai-mini-orb relative mt-0.5 flex size-7 shrink-0 items-center justify-center overflow-hidden rounded-xl text-white">
                                        <img src="/images/isoLogoEmblems.png" alt="" class="size-4 object-contain">
                                    </div>

                                    <div class="max-w-[85%] rounded-2xl rounded-tl-md bg-gray-100/90 px-4 py-3 ring-1 ring-gray-900/5 dark:bg-zinc-800/90 dark:ring-white/5">
                                        <template v-if="message.variant === 'intro'">
                                            <p class="text-sm leading-relaxed text-gray-700 dark:text-gray-200">
                                                ¡Hola! Soy <strong class="font-bold text-gray-900 dark:text-white">Emblems AI</strong>, el asistente de tu ERP.
                                                Ahora mismo soy una <strong class="font-bold text-gray-900 dark:text-white">simulación</strong>:
                                                aún no estoy conectado a un modelo de IA real.
                                            </p>
                                            <p class="mt-2 text-sm leading-relaxed text-gray-700 dark:text-gray-200">
                                                Cuando se integre, estaré entrenado con la información de tu operación y podría ayudarte con:
                                            </p>

                                            <div class="mt-3 space-y-2">
                                                <div v-for="advantage in advantages" :key="advantage.title" class="flex gap-2.5">
                                                    <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary dark:bg-primary/20 dark:text-blue-300">
                                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" class="size-3.5">
                                                            <path stroke-linecap="round" stroke-linejoin="round" :d="advantage.path" />
                                                        </svg>
                                                    </span>
                                                    <div class="min-w-0">
                                                        <p class="text-xs font-semibold text-gray-800 dark:text-gray-100">{{ advantage.title }}</p>
                                                        <p class="text-[11px] leading-snug text-gray-500 dark:text-gray-400">{{ advantage.text }}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <p class="mt-3 text-[11px] italic leading-snug text-gray-500 dark:text-gray-400">
                                                Por ahora puedes probar la interfaz: escribe una pregunta y verás una respuesta simulada.
                                            </p>
                                        </template>

                                        <p v-else class="whitespace-pre-line text-sm leading-relaxed text-gray-700 dark:text-gray-200">
                                            {{ message.text }}
                                        </p>
                                    </div>
                                </div>

                                <div v-else class="flex justify-end">
                                    <div class="ai-msg-in max-w-[80%] rounded-2xl rounded-br-md bg-gradient-to-br from-primary to-primary/80 px-4 py-2.5 text-sm leading-relaxed text-white shadow-sm">
                                        {{ message.text }}
                                    </div>
                                </div>
                            </template>

                            <div v-if="typing" class="ai-msg-in flex gap-2.5">
                                <div class="ai-mini-orb relative mt-0.5 flex size-7 shrink-0 items-center justify-center overflow-hidden rounded-xl text-white">
                                    <img src="/images/isoLogoEmblems.png" alt="" class="size-4 object-contain">
                                </div>
                                <div class="rounded-2xl rounded-tl-md bg-gray-100/90 px-4 py-3 ring-1 ring-gray-900/5 dark:bg-zinc-800/90 dark:ring-white/5">
                                    <span class="ai-typing flex items-center gap-1 text-gray-400">
                                        <span></span><span></span><span></span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div v-if="messages.length <= 1 && !typing" class="flex flex-wrap gap-1.5 px-4 pb-2">
                            <button
                                v-for="suggestion in suggestions"
                                :key="suggestion"
                                type="button"
                                class="rounded-full border border-gray-200 bg-white/80 px-2.5 py-1 text-[11px] font-semibold text-gray-600 transition-colors hover:border-primary/30 hover:bg-primary/5 hover:text-primary dark:border-zinc-700 dark:bg-zinc-800/80 dark:text-gray-300 dark:hover:border-primary/40 dark:hover:text-blue-300"
                                @click="send(suggestion)"
                            >
                                {{ suggestion }}
                            </button>
                        </div>

                        <form class="p-3 pt-2" @submit.prevent="send()">
                            <div class="flex items-end gap-2 rounded-2xl border border-gray-200 bg-gray-50 p-1.5 transition-all focus-within:border-primary/40 focus-within:bg-white focus-within:ring-2 focus-within:ring-primary/15 dark:border-zinc-700 dark:bg-zinc-800/70 dark:focus-within:bg-zinc-800">
                                <input
                                    ref="inputEl"
                                    v-model="input"
                                    type="text"
                                    :disabled="typing"
                                    placeholder="Escribe tu pregunta…"
                                    class="h-9 w-full border-0 bg-transparent px-2 text-sm text-gray-800 placeholder:text-gray-400 focus:outline-none focus:ring-0 disabled:opacity-60 dark:text-gray-100 dark:placeholder:text-gray-500"
                                />
                                <button
                                    type="submit"
                                    :disabled="!canSend"
                                    class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-primary to-primary/80 text-white shadow-sm transition-all hover:brightness-110 active:scale-95 disabled:cursor-not-allowed disabled:opacity-40"
                                    aria-label="Enviar mensaje"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" />
                                    </svg>
                                </button>
                            </div>
                            <p class="mt-2 text-center text-[10px] text-gray-400 dark:text-gray-500">
                                Respuestas simuladas · No conectado a una IA real
                            </p>
                        </form>
                    </section>
                </div>
                </Transition>
        </div>
    </Teleport>
</template>

<style scoped>
.ai-panel {
    transform-origin: bottom right;
}

/* Luz fina roja/azul que recorre el contorno del panel */
.ai-border-light {
    position: absolute;
    left: 50%;
    top: 50%;
    width: 200%;
    aspect-ratio: 1;
    pointer-events: none;
    transform: translate(-50%, -50%);
    background: conic-gradient(from 0deg,
        transparent 0deg 250deg,
        rgba(56, 189, 248, 0.85) 285deg,
        rgba(3, 85, 181, 1) 315deg,
        rgba(217, 5, 55, 1) 340deg,
        transparent 360deg);
    animation: ai-border-spin 4.5s linear infinite;
    will-change: transform;
}

@keyframes ai-border-spin {
    to {
        transform: translate(-50%, -50%) rotate(360deg);
    }
}

.ai-orb {
    background: conic-gradient(from 140deg, #0355B5, #38bdf8, #D90537, #0355B5);
    box-shadow: 0 8px 20px -8px rgba(3, 85, 181, 0.8);
}

.ai-orb-sheen {
    position: absolute;
    inset: -40%;
    z-index: 5;
    background: linear-gradient(115deg, transparent 35%, rgba(255, 255, 255, 0.55) 50%, transparent 65%);
    transform: translateX(-130%) rotate(8deg);
    animation: ai-orb-sheen 3.6s ease-in-out infinite;
    pointer-events: none;
}

@keyframes ai-orb-sheen {
    0%,
    45% {
        transform: translateX(-130%) rotate(8deg);
    }
    75%,
    100% {
        transform: translateX(130%) rotate(8deg);
    }
}

.ai-spark {
    position: absolute;
    z-index: 20;
    color: #fff;
    filter: drop-shadow(0 0 4px rgba(56, 189, 248, 0.95));
    animation: ai-twinkle 2.4s ease-in-out infinite;
    pointer-events: none;
}

.ai-spark-1 {
    top: 1px;
    right: 1px;
    width: 10px;
    height: 10px;
}

.ai-spark-2 {
    bottom: 1px;
    left: 1px;
    width: 7px;
    height: 7px;
    animation-delay: 1.1s;
}

@keyframes ai-twinkle {
    0%,
    100% {
        opacity: 0.35;
        transform: scale(0.8);
    }
    50% {
        opacity: 1;
        transform: scale(1.15);
    }
}

.ai-orb-glow {
    position: absolute;
    inset: -5px;
    border-radius: 1rem;
    background: radial-gradient(circle at 30% 30%,
        rgba(56, 189, 248, 0.55),
        rgba(3, 85, 181, 0.35) 45%,
        rgba(217, 5, 55, 0.25) 70%,
        transparent 76%);
}

.ai-mini-orb {
    background: linear-gradient(135deg, #0355B5, #0ea5e9);
    box-shadow: 0 4px 10px -4px rgba(3, 85, 181, 0.7);
}

.ai-msg-in {
    animation: ai-msg-in 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}

@keyframes ai-msg-in {
    from {
        transform: translateY(4px);
    }
    to {
        transform: translateY(0);
    }
}

.ai-typing span {
    width: 6px;
    height: 6px;
    border-radius: 9999px;
    background: currentColor;
    animation: ai-typing-bounce 1.2s infinite ease-in-out;
}

.ai-typing span:nth-child(2) {
    animation-delay: 0.15s;
}

.ai-typing span:nth-child(3) {
    animation-delay: 0.3s;
}

@keyframes ai-typing-bounce {
    0%, 80%, 100% {
        transform: translateY(0);
        opacity: 0.45;
    }
    40% {
        transform: translateY(-3px);
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .ai-border-light,
    .ai-orb-sheen,
    .ai-spark,
    .ai-msg-in,
    .ai-typing span {
        animation: none;
    }
}
</style>
