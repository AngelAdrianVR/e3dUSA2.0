<script setup>
import { Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

defineProps({
    href: String,
    as: String,
    notifications: Boolean,
    active: Boolean,
});

const hovering = ref(false);

const iconClass = computed(() => {
  return 'fa-solid fa-circle fa-pulse text-' + (hovering.value ? 'white' : 'primary') + ' text-[9px]';
});

</script>

<template>
    <div>
        <Link
            @mouseenter="hovering = true"
            @mouseleave="hovering = false"
            :href="href"
            class="w-full px-3 py-1.5 text-sm leading-5 rounded-lg text-gray-700 dark:text-gray-200
                hover:bg-primary hover:text-white dark:hover:bg-primary
                focus:outline-none focus:bg-primary focus:text-white
                transition-colors duration-150 flex justify-between items-center"
            :class="{
                'bg-primary text-white': active
            }"
        >
            <slot />
            <i v-if="notifications" :class="iconClass"></i>
        </Link>
    </div>
</template>