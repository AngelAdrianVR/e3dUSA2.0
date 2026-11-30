<template>
    <Head title="Bienvenido" />

    <main class="intro-shell" role="status" aria-live="polite" aria-label="Cargando sistema">
        <div class="brand-halo"></div>
        <div class="brand-ring"></div>

        <div class="logo-intro">
            <div class="logo-shine-wrap">
                <img src="/images/logo.png" alt="Emblems 3D USA" class="logo-img" />
                <span class="logo-shine"></span>
            </div>

            <div class="intro-progress" aria-hidden="true">
                <span></span>
            </div>

            <p class="intro-caption">Precisión · Control · Innovación</p>
        </div>
    </main>
</template>

<script setup>
import { onMounted } from 'vue';
import { router, Head } from '@inertiajs/vue3';

onMounted(() => {
  setTimeout(() => {
    router.visit(route('login'));
  }, 2000); // Aumentado ligeramente para apreciar la animación
});
</script>

<style scoped>
:global(body) {
    margin: 0;
    background: #f2f2ef;
}

/* Intro de carga con el mismo lenguaje visual del login */
.intro-shell {
    position: relative;
    display: grid;
    place-items: center;
    min-height: 100vh;
    overflow: hidden;
    background: #f2f2ef;
}

.brand-halo {
    position: absolute;
    top: 50%;
    left: 50%;
    width: min(70vw, 620px);
    aspect-ratio: 1;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.95), rgba(255, 255, 255, 0) 68%);
    transform: translate(-50%, -50%);
}

.brand-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    width: min(56vw, 520px);
    aspect-ratio: 1;
    border: 1px solid rgba(17, 17, 17, 0.07);
    border-radius: 50%;
    transform: translate(-50%, -50%);
}

.logo-intro {
    position: relative;
    z-index: 10;
    width: clamp(260px, 32vw, 380px);
    animation: logo-in 0.9s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.logo-shine-wrap {
    position: relative;
    width: 100%;
    line-height: 0;
    filter:
        drop-shadow(0 18px 20px rgba(17, 17, 17, 0.16))
        drop-shadow(0 1px 0 rgba(255, 255, 255, 0.9));
}

.logo-img {
    display: block;
    width: 100%;
    height: auto;
}

.logo-shine {
    position: absolute;
    inset: 0;
    background: linear-gradient(105deg, transparent 35%, rgba(255, 255, 255, 0.95) 50%, transparent 65%);
    background-position: 150% 0;
    background-size: 250% 100%;
    -webkit-mask-image: url('/images/logo.png');
    mask-image: url('/images/logo.png');
    -webkit-mask-repeat: no-repeat;
    mask-repeat: no-repeat;
    -webkit-mask-size: 100% 100%;
    mask-size: 100% 100%;
    opacity: 0;
    animation: logo-shine 4.6s ease-in-out infinite;
    pointer-events: none;
}

.intro-progress {
    width: 100%;
    height: 2px;
    margin-top: 22px;
    overflow: hidden;
    border-radius: 999px;
    background: #e2e2dd;
}

.intro-progress span {
    display: block;
    width: 100%;
    height: 100%;
    background: #111111;
    transform-origin: left;
    animation: intro-progress 2s linear forwards;
}

.intro-caption {
    margin: 18px 0 0;
    color: #8a8a84;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.24em;
    text-align: center;
    text-transform: uppercase;
}

@keyframes logo-in {
    from {
        opacity: 0;
        transform: scale(0.92);
        filter: blur(6px);
    }
    to {
        opacity: 1;
        transform: scale(1);
        filter: blur(0);
    }
}

@keyframes logo-shine {
    0%,
    55% {
        background-position: 150% 0;
        opacity: 0;
    }
    62% {
        opacity: 0.9;
    }
    100% {
        background-position: -50% 0;
        opacity: 0;
    }
}

@keyframes intro-progress {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}

@media (max-width: 640px) {
    .logo-intro {
        width: min(280px, 72vw);
    }

    .brand-ring {
        width: min(80vw, 420px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .logo-intro,
    .logo-shine,
    .intro-progress span {
        animation: none;
    }
}
</style>
