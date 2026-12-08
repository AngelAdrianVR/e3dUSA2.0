<template>
    <AppLayout title="Sala de mejores empleados">
        <div class="relative min-h-[80vh] overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-900 p-6 sm:p-10 text-white shadow-2xl">
            <!-- Destellos de fondo -->
            <div class="pointer-events-none absolute -top-24 -left-24 h-72 w-72 rounded-full bg-fuchsia-500/20 blur-3xl"></div>
            <div class="pointer-events-none absolute top-1/3 -right-24 h-80 w-80 rounded-full bg-cyan-400/20 blur-3xl"></div>
            <div class="pointer-events-none absolute bottom-0 left-1/3 h-64 w-64 rounded-full bg-amber-400/20 blur-3xl"></div>

            <!-- Confeti -->
            <div v-if="hasWinners" class="pointer-events-none absolute inset-0 overflow-hidden">
                <span
                    v-for="piece in confetti"
                    :key="piece.id"
                    class="confetti-piece"
                    :style="piece.style"
                ></span>
            </div>

            <div class="relative z-10">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.35em] text-amber-300">Reconocimiento mensual</p>
                        <h1 class="mt-2 text-3xl font-black sm:text-4xl">
                            <i class="fa-solid fa-trophy text-amber-300 mr-2"></i>
                            Sala de mejores empleados
                        </h1>
                        <p class="mt-2 text-sm text-indigo-200">
                            Los tres primeros lugares por categoría · {{ periodLabel }}
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <el-select
                            v-model="monthFilter"
                            placeholder="Filtrar por mes"
                            size="large"
                            class="!w-56"
                            @change="changeMonth"
                        >
                            <el-option
                                v-for="month in months"
                                :key="month.value"
                                :label="month.label"
                                :value="month.value"
                            />
                        </el-select>
                        <Link
                            :href="route('dashboard')"
                            class="rounded-xl border border-white/20 bg-white/10 px-4 py-2 text-sm font-semibold backdrop-blur transition hover:bg-white/20"
                        >
                            <i class="fa-solid fa-arrow-left mr-1"></i> Dashboard
                        </Link>
                    </div>
                </div>

                <div class="mt-10 grid gap-8 lg:grid-cols-3">
                    <div
                        v-for="(category, key) in categories"
                        :key="key"
                        class="rounded-3xl border border-white/10 bg-white/5 p-6 backdrop-blur-md shadow-xl"
                    >
                        <div class="flex items-center justify-center gap-2 border-b border-white/10 pb-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">
                                <i :class="categoryIcon(key)" class="text-sm"></i>
                            </span>
                            <h2 class="text-lg font-bold tracking-wide">{{ category.label }}</h2>
                        </div>

                        <div v-if="category.winners.length" class="mt-6 flex items-end justify-center gap-3">
                            <div
                                v-for="winner in podiumOrder(category.winners)"
                                :key="winner.id"
                                class="flex flex-1 flex-col items-center text-center"
                                :class="podiumShift(winner.position)"
                            >
                                <span
                                    class="mb-2 inline-flex items-center gap-1 rounded-full px-3 py-1 text-[10px] font-black uppercase tracking-wider shadow-lg"
                                    :class="medalChipClass(winner.medal)"
                                >
                                    <span class="text-sm">{{ medalEmoji(winner.medal) }}</span>
                                    {{ medalLabel(winner.medal) }}
                                </span>

                                <UserAvatar
                                    :user="winner"
                                    :halo="{ medal: winner.medal, category: key, position: winner.position }"
                                    :size="winner.position === 1 ? 112 : 84"
                                />

                                <p class="mt-3 text-sm font-bold leading-tight">
                                    {{ winner.name }}
                                </p>
                                <p class="text-[11px] text-indigo-200">
                                    {{ formatPoints(winner.points) }} pts
                                </p>
                                <el-tag
                                    v-if="!winner.is_active"
                                    size="small"
                                    type="info"
                                    effect="dark"
                                    class="mt-1"
                                >
                                    Inactivo
                                </el-tag>

                                <div class="mt-3 h-2 w-full rounded-full" :class="medalBarClass(winner.medal)"></div>
                            </div>
                        </div>

                        <div v-else class="mt-8 rounded-2xl border border-dashed border-white/15 p-6 text-center text-sm text-indigo-200">
                            Sin ganadores registrados en este mes.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script>
import AppLayout from '@/Layouts/AppLayout.vue';
import UserAvatar from '@/Components/MyComponents/UserAvatar.vue';
import { Link, router } from '@inertiajs/vue3';

export default {
    name: 'PerformanceHallOfFame',
    components: { AppLayout, UserAvatar, Link },
    props: {
        months: { type: Array, default: () => [] },
        selectedMonth: { type: String, default: '' },
        periodLabel: { type: String, default: '' },
        currentMonth: { type: String, default: '' },
        categories: { type: Object, default: () => ({}) },
    },
    data() {
        return {
            monthFilter: this.selectedMonth,
            confetti: [],
        };
    },
    computed: {
        hasWinners() {
            return Object.values(this.categories || {}).some(
                (category) => (category?.winners?.length ?? 0) > 0
            );
        },
    },
    mounted() {
        if (this.hasWinners) {
            this.confetti = this.buildConfetti();
        }
    },
    methods: {
        changeMonth(value) {
            router.get(route('performance.hall-of-fame'), { month: value }, {
                preserveState: true,
                preserveScroll: true,
            });
        },
        buildConfetti() {
            const colors = ['#fbbf24', '#f472b6', '#38bdf8', '#a78bfa', '#34d399', '#f87171', '#facc15'];

            // 25% menos piezas que la versión anterior para reducir la carga visual.
            return Array.from({ length: 68 }, (_, index) => {
                const left = Math.random() * 100;
                const duration = 4 + Math.random() * 4;
                const delay = Math.random() * 5;
                const size = 6 + Math.random() * 8;
                const color = colors[index % colors.length];

                return {
                    id: index,
                    style: {
                        left: `${left}%`,
                        width: `${size}px`,
                        height: `${size * 1.6}px`,
                        backgroundColor: color,
                        animationDuration: `${duration}s`,
                        animationDelay: `${delay}s`,
                        opacity: 0.8,
                    },
                };
            });
        },
        podiumOrder(winners) {
            const byPosition = (position) => winners.find((winner) => winner.position === position);

            return [byPosition(2), byPosition(1), byPosition(3)].filter(Boolean);
        },
        podiumShift(position) {
            if (position === 1) return 'scale-105';
            return 'opacity-95';
        },
        categoryIcon(category) {
            return {
                production: 'fa-solid fa-industry',
                sales: 'fa-solid fa-handshake',
                design: 'fa-solid fa-pen-ruler',
            }[category] || 'fa-solid fa-star';
        },
        medalEmoji(medal) {
            return { gold: '🥇', silver: '🥈', bronze: '🥉' }[medal] || '🏅';
        },
        medalLabel(medal) {
            return { gold: 'Oro', silver: 'Plata', bronze: 'Bronce' }[medal] || 'Medalla';
        },
        medalChipClass(medal) {
            return {
                gold: 'bg-gradient-to-r from-amber-300 to-yellow-500 text-amber-950',
                silver: 'bg-gradient-to-r from-slate-200 to-slate-400 text-slate-800',
                bronze: 'bg-gradient-to-r from-orange-300 to-amber-700 text-orange-950',
            }[medal] || 'bg-white/20';
        },
        medalBarClass(medal) {
            return {
                gold: 'bg-gradient-to-r from-amber-300 to-yellow-500',
                silver: 'bg-gradient-to-r from-slate-200 to-slate-400',
                bronze: 'bg-gradient-to-r from-orange-300 to-amber-700',
            }[medal] || 'bg-white/20';
        },
        formatPoints(points) {
            return Number(points || 0).toLocaleString('es-MX');
        },
    },
};
</script>

<style scoped>
.confetti-piece {
    position: absolute;
    top: -10%;
    border-radius: 2px;
    animation-name: confetti-fall;
    animation-timing-function: linear;
    animation-iteration-count: infinite;
}

@keyframes confetti-fall {
    0% {
        transform: translateY(-10vh) rotate(0deg);
        opacity: 0;
    }
    10% {
        opacity: 0.9;
    }
    100% {
        transform: translateY(110vh) rotate(720deg);
        opacity: 0;
    }
}
</style>
