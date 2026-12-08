<template>
    <div class="relative inline-flex shrink-0 items-center justify-center" :style="boxStyle">
        <!-- Halo decorativo -->
        <span
            v-if="halo"
            class="user-avatar-halo"
            :class="haloClass"
            :style="haloStyle"
            aria-hidden="true"
        ></span>

        <!-- Destellos del halo VIP -->
        <template v-if="halo?.medal === 'diamond'">
            <i class="fa-solid fa-gem absolute -top-1 -right-0.5 text-[9px] text-cyan-200 drop-shadow avatar-sparkle"></i>
            <i class="fa-solid fa-star absolute -bottom-0.5 -left-1 text-[7px] text-fuchsia-200 drop-shadow avatar-sparkle-delayed"></i>
        </template>

        <!-- Avatar -->
        <img
            :src="photo"
            :alt="user?.name || 'Usuario'"
            class="relative z-10 rounded-full object-cover bg-gray-200 dark:bg-slate-700"
            :style="photoStyle"
            :class="halo ? 'ring-2 ring-white/80 dark:ring-slate-900' : ''"
        >

        <!-- Insignia del área / VIP -->
        <span
            v-if="badgeIcon"
            class="absolute z-20 flex items-center justify-center rounded-full text-white shadow-md ring-2 ring-white dark:ring-slate-900"
            :class="badgeClass"
            :style="badgeStyle"
            :title="badgeLabel"
        >
            <i :class="badgeIcon" :style="{ fontSize: `${Math.max(6, size * 0.2)}px` }"></i>
        </span>
    </div>
</template>

<script>
export default {
    name: 'UserAvatar',
    props: {
        user: {
            type: Object,
            default: () => ({}),
        },
        // { medal: 'diamond' | 'gold' | 'silver' | 'bronze', category: 'production' | 'sales' | 'design' }
        halo: {
            type: Object,
            default: null,
        },
        // Categoría de trabajo: production | sales | design
        category: {
            type: String,
            default: null,
        },
        size: {
            type: Number,
            default: 40,
        },
        showBadge: {
            type: Boolean,
            default: true,
        },
    },
    computed: {
        photo() {
            return this.user?.profile_photo_url || null;
        },
        paddingPx() {
            // Espacio extra para que el halo respire alrededor del avatar.
            return Math.round(this.size * 0.18);
        },
        boxStyle() {
            const padding = this.paddingPx;
            return { width: `${this.size + padding * 2}px`, height: `${this.size + padding * 2}px` };
        },
        photoStyle() {
            return { width: `${this.size}px`, height: `${this.size}px` };
        },
        haloStyle() {
            const spread = Math.round(this.size * 0.16);
            const inset = this.paddingPx - spread;

            return { inset: `${inset}px` };
        },
        haloClass() {
            if (!this.halo) return '';

            if (this.halo.medal === 'diamond') return 'halo-diamond';
            if (this.halo.medal === 'gold') return 'halo-gold';
            if (this.halo.medal === 'silver') return 'halo-silver';

            return 'halo-bronze';
        },
        resolvedCategory() {
            if (this.halo?.category) return this.halo.category;
            if (this.category) return this.category;

            // Se deriva de los roles del usuario cuando no viene explícita.
            const roles = Array.isArray(this.user?.roles)
                ? this.user.roles.map((role) => role?.name ?? role)
                : [this.user?.role].filter(Boolean);

            const names = roles.map((name) => String(name).toLowerCase());

            if (names.some((name) => name.includes('asistente de director') || name.includes('marisela'))) return 'director_assistant';
            if (names.some((name) => name.includes('mercadotecnia') || name.includes('marketing'))) return 'marketing';
            if (names.some((name) => name.includes('mantenimiento'))) return 'maintenance';
            if (names.some((name) => name.includes('diseñ') || name.includes('disen'))) return 'design';
            if (names.some((name) => name.includes('vendedor') || name.includes('venta'))) return 'sales';
            if (names.some((name) => name.includes('producción') || name.includes('produccion') || name === 'samuel')) return 'production';

            return null;
        },
        badgeIcon() {
            if (!this.showBadge) return null;
            if (!this.halo && !this.resolvedCategory) return null;

            if (this.halo?.medal === 'diamond') return 'fa-solid fa-crown';

            return {
                production: 'fa-solid fa-industry',
                sales: 'fa-solid fa-handshake',
                design: 'fa-solid fa-pen-ruler',
                director_assistant: 'fa-solid fa-user-tie',
                marketing: 'fa-solid fa-bullhorn',
                maintenance: 'fa-solid fa-screwdriver-wrench',
            }[this.resolvedCategory] || null;
        },
        badgeClass() {
            if (this.halo?.medal === 'diamond') {
                return 'bg-gradient-to-br from-fuchsia-500 via-indigo-500 to-cyan-400';
            }

            return {
                production: 'bg-gradient-to-br from-amber-500 to-orange-600',
                sales: 'bg-gradient-to-br from-emerald-500 to-teal-600',
                design: 'bg-gradient-to-br from-violet-500 to-fuchsia-600',
                director_assistant: 'bg-gradient-to-br from-sky-500 to-blue-700',
                marketing: 'bg-gradient-to-br from-rose-500 to-pink-700',
                maintenance: 'bg-gradient-to-br from-slate-500 to-slate-700',
            }[this.resolvedCategory] || 'bg-slate-500';
        },
        badgeLabel() {
            if (this.halo?.medal === 'diamond') return 'Usuario VIP';

            const categoryLabel = {
                production: 'Producción',
                sales: 'Ventas',
                design: 'Diseño',
                director_assistant: 'Asistente de director',
                marketing: 'Mercadotecnia',
                maintenance: 'Mantenimiento',
            }[this.resolvedCategory] || '';

            if (!categoryLabel) return '';

            const positionLabel = {
                1: '1er Lugar',
                2: '2do Lugar',
                3: '3er Lugar',
            }[this.halo?.position];

            return positionLabel ? `${categoryLabel} - ${positionLabel}` : categoryLabel;
        },
        badgeStyle() {
            const dimension = Math.max(14, Math.round(this.size * 0.42));
            // Se acerca ligeramente hacia el centro del avatar y se eleva un
            // poco para que no quede tan separada de la foto.
            const moveIn = Math.max(1, Math.round(this.size * 0.07));
            const offset = Math.max(0, this.paddingPx - Math.round(dimension / 2) + moveIn);

            return {
                width: `${dimension}px`,
                height: `${dimension}px`,
                right: `${offset}px`,
                bottom: `${offset}px`,
            };
        },
    },
};
</script>

<style scoped>
.user-avatar-halo {
    position: absolute;
    border-radius: 9999px;
    z-index: 0;
    background: conic-gradient(from 0deg, var(--halo-from), var(--halo-via), var(--halo-to), var(--halo-from));
    filter: blur(0.4px);
    animation: halo-spin 6s linear infinite, halo-pulse 2.6s ease-in-out infinite;
}

.halo-gold {
    --halo-from: #fde047;
    --halo-via: #f59e0b;
    --halo-to: #fbbf24;
    box-shadow: 0 0 14px 3px rgba(250, 204, 21, 0.65);
}

.halo-silver {
    --halo-from: #f8fafc;
    --halo-via: #94a3b8;
    --halo-to: #e2e8f0;
    box-shadow: 0 0 14px 3px rgba(203, 213, 225, 0.6);
}

.halo-bronze {
    --halo-from: #fdba74;
    --halo-via: #b45309;
    --halo-to: #f59e0b;
    box-shadow: 0 0 14px 3px rgba(180, 83, 9, 0.55);
}

.halo-diamond {
    --halo-from: #67e8f9;
    --halo-via: #818cf8;
    --halo-to: #f0abfc;
    box-shadow: 0 0 18px 4px rgba(129, 140, 248, 0.65);
    animation: halo-spin 4s linear infinite, halo-pulse 2s ease-in-out infinite;
}

.avatar-sparkle {
    animation: sparkle 1.8s ease-in-out infinite;
}

.avatar-sparkle-delayed {
    animation: sparkle 1.8s ease-in-out infinite;
    animation-delay: 0.9s;
}

@keyframes halo-spin {
    to {
        transform: rotate(360deg);
    }
}

@keyframes halo-pulse {
    0%, 100% {
        opacity: 0.85;
    }
    50% {
        opacity: 1;
    }
}

@keyframes sparkle {
    0%, 100% {
        opacity: 0.35;
        transform: scale(0.85);
    }
    50% {
        opacity: 1;
        transform: scale(1.15);
    }
}
</style>
