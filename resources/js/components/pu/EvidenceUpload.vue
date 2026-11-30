<script setup lang="ts">
import { ImagePlus, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue: File[];
        kind: 'video' | 'image';
        multiple?: boolean;
        maxMb: number;
        maxFiles?: number;
        error?: string | null;
        disabled?: boolean;
    }>(),
    { multiple: false, maxFiles: 1, error: null, disabled: false },
);
const emit = defineEmits<{ 'update:modelValue': [files: File[]]; reject: [message: string] }>();
const input = ref<HTMLInputElement | null>(null);
const accept = computed(() => (props.kind === 'video' ? 'video/*' : 'image/*'));
const previews = ref<{ file: File; url: string }[]>([]);
watch(
    () => props.modelValue,
    (files) => {
        previews.value.forEach((p) => URL.revokeObjectURL(p.url));
        previews.value = files.map((file) => ({ file, url: URL.createObjectURL(file) }));
    },
    { immediate: true },
);
onBeforeUnmount(() => previews.value.forEach((p) => URL.revokeObjectURL(p.url)));
function add(event: Event) {
    const picker = event.target as HTMLInputElement;
    const picked = Array.from(picker.files ?? []);
    picker.value = '';
    const accepted: File[] = [];
    for (const file of picked) {
        if (file.size > props.maxMb * 1024 * 1024) emit('reject', `${file.name} is larger than ${props.maxMb} MB.`);
        else accepted.push(file);
    }
    const next = props.multiple ? [...props.modelValue, ...accepted] : accepted.slice(0, 1);
    if (next.length > props.maxFiles) emit('reject', `You can add at most ${props.maxFiles} files.`);
    emit('update:modelValue', next.slice(0, props.maxFiles));
}
function remove(index: number) {
    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== index),
    );
}
</script>

<template>
    <div class="space-y-2">
        <button
            type="button"
            :disabled="disabled"
            class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-neutral-300 bg-white px-4 text-sm font-bold text-neutral-900 hover:bg-neutral-50 disabled:opacity-50"
            @click="input?.click()"
        >
            <ImagePlus class="h-4 w-4 text-red-600" /> {{ kind === 'video' ? 'Upload video' : 'Upload photo' }}
        </button>
        <input ref="input" type="file" class="sr-only" tabindex="-1" :accept="accept" :multiple="multiple" @change="add" />
        <ul v-if="previews.length" class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <li
                v-for="(preview, index) in previews"
                :key="preview.url"
                class="relative overflow-hidden rounded-xl border border-neutral-200 bg-neutral-50"
            >
                <video
                    v-if="kind === 'video'"
                    :src="preview.url"
                    controls
                    playsinline
                    preload="metadata"
                    class="aspect-video w-full bg-black object-contain"
                />
                <img v-else :src="preview.url" :alt="preview.file.name" class="aspect-[3/4] w-full object-cover" />
                <button
                    type="button"
                    aria-label="Remove file"
                    :disabled="disabled"
                    class="absolute top-1.5 right-1.5 rounded-full bg-neutral-900/80 p-1 text-white hover:bg-red-600"
                    @click="remove(index)"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </li>
        </ul>
        <p v-if="error" class="text-xs font-medium text-red-600" role="alert">{{ error }}</p>
    </div>
</template>
