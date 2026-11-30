<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const motivationalPhrases = [
    'La excelencia se construye con decisiones consistentes, no con esfuerzos aislados.',
    'Un equipo alineado convierte los retos en resultados.',
    'El detalle bien resuelto sostiene el resultado final.',
    'La precisión de hoy es la confianza de mañana.',
    'Avanzamos más cuando cada persona aporta su mejor trabajo.',
];

const motivation = motivationalPhrases[Math.floor(Math.random() * motivationalPhrases.length)];
const isReady = ref(false);
const idInput = ref(null);
let introTimer;

const form = useForm({
    id: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

onMounted(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        isReady.value = true;
        nextTick(() => idInput.value?.focus());
        return;
    }

    introTimer = window.setTimeout(() => {
        isReady.value = true;
        nextTick(() => idInput.value?.focus());
    }, 2000);
});

onBeforeUnmount(() => {
    if (introTimer) {
        window.clearTimeout(introTimer);
    }
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Iniciar sesión" />

    <main class="login-shell">
        <section class="login-panel" :class="{ 'login-panel--ready': isReady }">
            <Transition name="form-reveal">
                <div v-if="isReady" class="panel-content">
                    <div class="form-wrap">
                        <div class="form-heading">
                            <p class="eyebrow">Acceso al sistema</p>
                            <h1>Bienvenido.</h1>
                            <p class="subtitle">Ingresa tus credenciales para continuar.</p>
                        </div>

                        <div class="motivation">
                            <span class="motivation-mark" aria-hidden="true">“</span>
                            <p>{{ motivation }}</p>
                        </div>

                        <div v-if="status" class="status-message" role="status">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                            </svg>
                            <span>{{ status }}</span>
                        </div>

                        <form @submit.prevent="submit" class="login-form">
                            <div class="field-group" :class="{ 'has-error': form.errors.id }">
                                <label for="id">ID de usuario</label>

                                <input
                                    id="id"
                                    ref="idInput"
                                    v-model="form.id"
                                    type="text"
                                    name="id"
                                    required
                                    autocomplete="username"
                                    placeholder="Tu ID de acceso"
                                    :aria-invalid="!!form.errors.id"
                                    :aria-describedby="form.errors.id ? 'id-error' : undefined"
                                />

                                <p v-if="form.errors.id" id="id-error" class="field-error">
                                    {{ form.errors.id }}
                                </p>
                            </div>

                            <div class="field-group" :class="{ 'has-error': form.errors.password }">
                                <div class="label-row">
                                    <label for="password">Contraseña</label>
                                    <Link
                                        v-if="canResetPassword"
                                        :href="route('password.request')"
                                        class="inline-link"
                                    >
                                        ¿Olvidaste tu contraseña?
                                    </Link>
                                </div>

                                <div class="password-field">
                                    <input
                                        id="password"
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        name="password"
                                        required
                                        autocomplete="current-password"
                                        placeholder="Tu contraseña"
                                        :aria-invalid="!!form.errors.password"
                                        :aria-describedby="form.errors.password ? 'password-error' : undefined"
                                    />

                                    <button
                                        type="button"
                                        class="password-toggle"
                                        :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        @click="showPassword = !showPassword"
                                    >
                                        <svg v-if="!showPassword" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                        </svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.584 10.587a2.25 2.25 0 0 0 3.182 3.182M9.879 5.12A10.477 10.477 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228A10.451 10.451 0 0 0 1.935 12c1.292 4.336 5.309 7.498 10.065 7.498 1.05 0 2.06-.154 3.02-.44" />
                                        </svg>
                                    </button>
                                </div>

                                <p v-if="form.errors.password" id="password-error" class="field-error">
                                    {{ form.errors.password }}
                                </p>
                            </div>

                            <div class="form-options">
                                <label class="remember">
                                    <input
                                        v-model="form.remember"
                                        type="checkbox"
                                        name="remember"
                                        class="peer sr-only"
                                    />
                                    <span class="checkbox-visual" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="3" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </span>
                                    <span>Mantener sesión</span>
                                </label>
                            </div>

                            <button type="submit" class="submit-btn" :disabled="form.processing">
                                <span>{{ form.processing ? 'Verificando...' : 'Iniciar sesión' }}</span>

                                <span class="submit-icon" aria-hidden="true">
                                    <svg v-if="form.processing" class="spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="spinner-track" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="spinner-head" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4Zm2 5.291A7.962 7.962 0 0 1 4 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647Z"></path>
                                    </svg>
                                    <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12h15m0 0-6-6m6 6-6 6" />
                                    </svg>
                                </span>
                            </button>
                        </form>

                        <p class="support-note">
                            ¿Necesitas ayuda? Contacta al administrador del sistema.
                        </p>
                    </div>

                    <footer class="panel-footer">
                        <span>© 2026 Emblems 3D USA</span>
                        <span class="secure-line">
                            <span class="secure-dot"></span>
                            Conexión segura
                        </span>
                    </footer>
                </div>
            </Transition>
        </section>

        <section class="brand-panel" :class="{ 'brand-panel--ready': isReady }" aria-hidden="true">
            <div class="brand-halo"></div>
            <div class="brand-ring"></div>
            <p class="brand-caption">Precisión · Control · Innovación</p>
        </section>

        <div class="logo-mover" :class="{ 'logo-mover--ready': isReady }">
            <div class="logo-intro">
                <div class="logo-shine-wrap">
                    <img src="/images/logo.png" alt="Emblems 3D USA" class="logo-img" />
                    <span class="logo-shine"></span>
                </div>

                <div v-if="!isReady" class="intro-progress" aria-hidden="true">
                    <span></span>
                </div>
            </div>
        </div>
    </main>
</template>

<style scoped>
:global(body) {
    margin: 0;
    background: #f2f2ef;
}

.login-shell {
    position: relative;
    display: grid;
    grid-template-columns: 56% 44%;
    min-height: 100vh;
    overflow: hidden;
    background: #f2f2ef;
    color: #111111;
    font-family: 'DM Sans', sans-serif;
}

.login-panel {
    position: relative;
    display: flex;
    flex-direction: column;
    padding: 32px clamp(28px, 5vw, 72px) 24px;
    border-right: 1px solid transparent;
    background: transparent;
    transition:
        background-color 0.9s ease,
        border-color 0.9s ease;
}

.login-panel--ready {
    border-color: #e1e1dc;
    background: #fbfbfa;
}

.panel-content {
    display: flex;
    flex: 1;
    flex-direction: column;
}

.form-wrap {
    display: flex;
    flex: 1;
    flex-direction: column;
    justify-content: center;
    width: 100%;
    max-width: 420px;
    margin: 0 auto;
    padding: 40px 0;
}

.eyebrow {
    margin: 0 0 16px;
    color: #8a8a84;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.22em;
    text-transform: uppercase;
}

.form-heading h1 {
    margin: 0;
    color: #111111;
    font-size: clamp(2.6rem, 4vw, 3.8rem);
    font-weight: 600;
    line-height: 0.98;
    letter-spacing: -0.055em;
}

.subtitle {
    margin: 16px 0 0;
    color: #6f6f6b;
    font-size: 14px;
    line-height: 1.7;
}

.motivation {
    display: flex;
    gap: 10px;
    margin: 24px 0 0;
    padding: 14px 16px;
    border-left: 2px solid #111111;
    background: #f3f3f0;
    color: #5f5f5a;
    font-size: 13px;
    line-height: 1.65;
}

.motivation-mark {
    flex-shrink: 0;
    color: #111111;
    font-size: 24px;
    line-height: 1;
}

.motivation p {
    margin: 0;
}

.status-message {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-top: 20px;
    padding: 12px 14px;
    border: 1px solid #d7d7d1;
    border-radius: 8px;
    background: #ffffff;
    color: #3f3f3b;
    font-size: 13px;
    line-height: 1.5;
}

.status-message svg {
    flex-shrink: 0;
    width: 16px;
    height: 16px;
    margin-top: 2px;
    color: #111111;
}

.login-form {
    display: flex;
    flex-direction: column;
    gap: 18px;
    margin-top: 28px;
}

.field-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.field-group label {
    color: #6f6f6b;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.inline-link {
    color: #6f6f6b;
    font-size: 12px;
    text-decoration: none;
    transition: color 0.2s ease;
}

.inline-link:hover {
    color: #111111;
}

.field-group input {
    width: 100%;
    height: 52px;
    padding: 0 14px;
    border: 1px solid #d7d7d1;
    border-radius: 8px;
    outline: none;
    background: #ffffff;
    color: #111111;
    font-family: inherit;
    font-size: 15px;
    transition:
        border-color 0.2s ease,
        box-shadow 0.2s ease;
}

.field-group input::placeholder {
    color: #a3a39d;
}

.field-group input:focus {
    border-color: #111111;
    box-shadow: 0 0 0 3px rgba(17, 17, 17, 0.06);
}

.password-field {
    position: relative;
}

.password-field input {
    padding-right: 46px;
}

.password-toggle {
    position: absolute;
    top: 50%;
    right: 8px;
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #8a8a84;
    cursor: pointer;
    transform: translateY(-50%);
    transition:
        color 0.2s ease,
        background 0.2s ease;
}

.password-toggle:hover {
    color: #111111;
    background: #f0f0ed;
}

.password-toggle svg {
    width: 18px;
    height: 18px;
}

.field-error {
    margin: 0;
    color: #b33a3a;
    font-size: 12px;
    line-height: 1.4;
}

.has-error input {
    border-color: #b33a3a;
}

.form-options {
    display: flex;
    align-items: center;
    margin-top: -2px;
}

.remember {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: #6f6f6b;
    font-size: 13px;
    cursor: pointer;
    user-select: none;
}

.checkbox-visual {
    display: grid;
    place-items: center;
    width: 18px;
    height: 18px;
    border: 1px solid #b8b8b2;
    border-radius: 3px;
    background: #ffffff;
    transition:
        background 0.2s ease,
        border-color 0.2s ease;
}

.checkbox-visual svg {
    width: 12px;
    height: 12px;
    color: #ffffff;
    opacity: 0;
    transform: scale(0.6);
    transition:
        opacity 0.2s ease,
        transform 0.2s ease;
}

.remember input:checked + .checkbox-visual {
    border-color: #111111;
    background: #111111;
}

.remember input:checked + .checkbox-visual svg {
    opacity: 1;
    transform: scale(1);
}

.remember input:focus-visible + .checkbox-visual {
    outline: 2px solid #111111;
    outline-offset: 2px;
}

.submit-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    height: 52px;
    border: 0;
    border-radius: 8px;
    background: #111111;
    color: #ffffff;
    font-family: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition:
        background 0.2s ease,
        opacity 0.2s ease;
}

.submit-btn:hover:not(:disabled) {
    background: #2a2a2a;
}

.submit-btn:focus-visible {
    outline: 2px solid #111111;
    outline-offset: 2px;
}

.submit-btn:disabled {
    opacity: 0.55;
    cursor: wait;
}

.submit-icon {
    display: grid;
    place-items: center;
}

.submit-icon svg {
    width: 17px;
    height: 17px;
}

.spinner {
    animation: spin 0.8s linear infinite;
}

.spinner-track {
    opacity: 0.2;
}

.support-note {
    margin: 22px 0 0;
    color: #8a8a84;
    font-size: 12px;
    line-height: 1.6;
    text-align: center;
}

.panel-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding-top: 18px;
    border-top: 1px solid #e1e1dc;
    color: #8a8a84;
    font-size: 10px;
    letter-spacing: 0.08em;
}

.secure-line {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-transform: uppercase;
}

.secure-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: #111111;
}

.brand-panel {
    position: relative;
    min-height: 100vh;
    overflow: hidden;
    opacity: 0;
    background: linear-gradient(145deg, #efefec 0%, #e3e3df 100%);
    transition: opacity 1s ease 0.15s;
}

.brand-panel--ready {
    opacity: 1;
}

.brand-halo {
    position: absolute;
    top: 50%;
    left: 50%;
    width: min(58vw, 560px);
    aspect-ratio: 1;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.95), rgba(255, 255, 255, 0) 68%);
    transform: translate(-50%, -50%);
}

.brand-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    width: min(48vw, 460px);
    aspect-ratio: 1;
    border: 1px solid rgba(17, 17, 17, 0.07);
    border-radius: 50%;
    transform: translate(-50%, -50%);
}

.brand-caption {
    position: absolute;
    right: 0;
    bottom: 40px;
    left: 0;
    margin: 0;
    color: #8a8a84;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.24em;
    text-align: center;
    text-transform: uppercase;
}

.logo-mover {
    position: fixed;
    top: 50%;
    left: 50%;
    z-index: 20;
    width: clamp(260px, 32vw, 380px);
    transform: translate(-50%, -50%) scale(1.04);
    transition:
        top 1.15s cubic-bezier(0.16, 1, 0.3, 1),
        left 1.15s cubic-bezier(0.16, 1, 0.3, 1),
        width 1.15s cubic-bezier(0.16, 1, 0.3, 1),
        transform 1.15s cubic-bezier(0.16, 1, 0.3, 1);
    pointer-events: none;
}

.logo-mover--ready {
    top: 50%;
    left: 78%;
    width: clamp(220px, 22vw, 320px);
    transform: translate(-50%, -50%) scale(1);
}

.logo-intro {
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

.form-reveal-enter-active {
    transition:
        opacity 0.8s 0.35s ease,
        transform 0.8s 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}

.form-reveal-leave-active {
    transition: opacity 0.2s ease;
}

.form-reveal-enter-from {
    opacity: 0;
    transform: translateY(18px);
}

.form-reveal-leave-to {
    opacity: 0;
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

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

@media (max-width: 1023px) {
    .login-shell {
        grid-template-columns: 1fr;
    }

    .brand-panel {
        display: none;
    }

    .login-panel {
        padding: 150px 24px 28px;
    }

    .logo-mover {
        width: min(280px, 72vw);
    }

    .logo-mover--ready {
        top: 84px;
        left: 50%;
        width: min(220px, 62vw);
        transform: translate(-50%, -50%) scale(1);
    }

    .form-wrap {
        padding: 0 0 32px;
    }

    .panel-footer {
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .logo-mover,
    .logo-intro,
    .logo-shine,
    .intro-progress span,
    .spinner,
    .form-reveal-enter-active,
    .form-reveal-leave-active {
        animation: none;
        transition: none;
    }
}
</style>