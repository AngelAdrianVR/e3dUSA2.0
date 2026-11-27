<template>
    <div
        role="button"
        tabindex="0"
        class="w-full rounded-md border-2 border-dashed px-3 py-2 text-center transition-colors select-none"
        :class="[
            dragging
                ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/20'
                : 'border-gray-300 dark:border-slate-600 bg-white/60 dark:bg-slate-900/40',
            disabled
                ? 'opacity-50 cursor-not-allowed'
                : 'cursor-pointer hover:border-blue-400 hover:bg-blue-50/60 dark:hover:bg-blue-900/10',
        ]"
        @click="open"
        @keydown.enter.prevent="open"
        @keydown.space.prevent="open"
        @dragover.prevent="onDragOver"
        @dragleave.prevent="dragging = false"
        @drop.prevent="onDrop"
    >
        <input
            ref="input"
            type="file"
            class="hidden"
            :accept="accept"
            :multiple="multiple"
            :disabled="disabled"
            @click.stop
            @change="onChange"
        />

        <div class="flex items-center justify-center gap-1.5">
            <i v-if="busy" class="fa-solid fa-spinner fa-spin text-xs text-blue-500"></i>
            <i v-else class="fa-solid text-xs" :class="[dragging ? 'fa-solid fa-file-arrow-down text-blue-500' : 'fa-solid fa-cloud-arrow-up text-gray-400']"></i>
            <span class="text-[11px] font-semibold text-gray-600 dark:text-gray-300">
                {{ busy ? 'Subiendo...' : label }}
            </span>
        </div>
        <p v-if="hint && !busy" class="text-[10px] text-gray-400 dark:text-gray-500 mt-0.5">
            {{ hint }}
        </p>
    </div>
</template>

<script>
export default {
    name: 'FileDropzone',
    props: {
        accept: {
            type: String,
            default: '',
        },
        multiple: {
            type: Boolean,
            default: true,
        },
        disabled: {
            type: Boolean,
            default: false,
        },
        busy: {
            type: Boolean,
            default: false,
        },
        label: {
            type: String,
            default: 'Arrastra o selecciona archivos',
        },
        hint: {
            type: String,
            default: 'Arrastra aquí o haz clic para seleccionar',
        },
    },
    emits: ['files'],
    data() {
        return {
            dragging: false,
        };
    },
    methods: {
        open() {
            if (this.disabled || this.busy) return;

            this.$refs.input?.click();
        },
        onDragOver() {
            if (this.disabled || this.busy) return;

            this.dragging = true;
        },
        onDrop(event) {
            this.dragging = false;

            if (this.disabled || this.busy) return;

            this.emitFiles(event.dataTransfer?.files);
        },
        onChange(event) {
            this.emitFiles(event.target?.files);
            event.target.value = '';
        },
        emitFiles(fileList) {
            const files = Array.from(fileList || []);

            if (!files.length) return;

            this.$emit('files', this.multiple ? files : files.slice(0, 1));
        },
    },
};
</script>
