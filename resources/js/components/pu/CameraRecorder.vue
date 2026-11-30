<script setup lang="ts">
import { Camera, CircleStop, Video } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{ maxMb: number; disabled?: boolean }>();
const emit = defineEmits<{ recorded: [file: File] }>();

// Keep the video element mounted. Replacing it with v-if while attaching a
// MediaStream can race the browser and abort the camera request.
const preview = ref<HTMLVideoElement | null>(null);
const stream = ref<MediaStream | null>(null);
const recorder = ref<MediaRecorder | null>(null);
const chunks: BlobPart[] = [];
const opening = ref(false);
const recording = ref(false);
const error = ref('');

function stopTracks() {
    stream.value?.getTracks().forEach((track) => track.stop());
    stream.value = null;
    if (preview.value) {
        preview.value.pause();
        preview.value.srcObject = null;
    }
}

function closeCamera() {
    stopTracks();
}

async function openCamera() {
    if (props.disabled || opening.value || stream.value) return;
    opening.value = true;
    error.value = '';

    try {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            throw new Error('Camera access requires HTTPS (or localhost) and a supported browser. You can upload a saved video instead.');
        }
        if (!('MediaRecorder' in window)) {
            throw new Error('Live video recording is not supported by this browser. You can upload a saved video instead.');
        }

        // Audio is intentionally not requested: it avoids a second permission
        // prompt and is not required for recording polling-unit evidence.
        let media: MediaStream;
        try {
            media = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                },
            });
        } catch {
            media = await navigator.mediaDevices.getUserMedia({ audio: false, video: true });
        }

        stream.value = media;
        await nextTick();
        if (!preview.value) {
            stopTracks();
            throw new Error('The camera preview could not be initialized. Please try again.');
        }

        preview.value.muted = true;
        preview.value.playsInline = true;
        preview.value.srcObject = media;
        await preview.value.play();

        const videoTrack = media.getVideoTracks()[0];
        videoTrack?.addEventListener('ended', () => {
            if (!recording.value) {
                stopTracks();
                error.value = 'The camera was closed. Please open it again or upload a saved video.';
            }
        }, { once: true });
    } catch (cause) {
        stopTracks();
        const message = cause instanceof Error ? cause.message : '';
        if (message.includes('NotAllowedError') || message.includes('Permission')) {
            error.value = 'Camera permission was denied. Allow camera access for this site in your browser settings, then try again.';
        } else if (message.includes('NotFoundError')) {
            error.value = 'No camera was found on this device. You can upload a saved video instead.';
        } else if (message.includes('NotReadableError') || message.includes('AbortError')) {
            error.value = 'The camera is busy or was interrupted by the browser. Close other apps using the camera and try again.';
        } else {
            error.value = message || 'Unable to open the camera. Check browser permission or upload a video.';
        }
    } finally {
        opening.value = false;
    }
}

function startRecording() {
    if (!stream.value || recording.value || props.disabled) return;
    try {
        const types = ['video/webm;codecs=vp8', 'video/webm', 'video/mp4'];
        const mimeType = types.find((type) => MediaRecorder.isTypeSupported?.(type));
        recorder.value = mimeType ? new MediaRecorder(stream.value, { mimeType }) : new MediaRecorder(stream.value);
        chunks.length = 0;

        const activeRecorder = recorder.value;
        activeRecorder.ondataavailable = (event) => {
            if (event.data.size) chunks.push(event.data);
        };
        activeRecorder.onerror = () => {
            error.value = 'Recording failed. Please try again or upload a saved video.';
            recording.value = false;
            closeCamera();
        };
        activeRecorder.onstop = () => {
            const type = activeRecorder.mimeType || (chunks[0] as Blob | undefined)?.type || 'video/webm';
            const blob = new Blob(chunks, { type });
            const extension = type.includes('mp4') ? 'mp4' : 'webm';
            const file = new File([blob], `counting-video-${Date.now()}.${extension}`, { type });
            if (!file.size) error.value = 'No video was captured. Please try again.';
            else if (file.size > props.maxMb * 1024 * 1024) error.value = `Video exceeds ${props.maxMb} MB. Record a shorter video.`;
            else emit('recorded', file);
            recording.value = false;
            closeCamera();
        };

        activeRecorder.start(1000);
        recording.value = true;
        error.value = '';
    } catch {
        error.value = 'Could not start recording. Please try again or upload a video.';
    }
}

function stopRecording() {
    if (recorder.value && recorder.value.state !== 'inactive') recorder.value.stop();
}

onBeforeUnmount(() => {
    if (recorder.value && recorder.value.state !== 'inactive') recorder.value.stop();
    stopTracks();
});
</script>

<template>
    <section class="space-y-3">
        <video
            ref="preview"
            v-show="stream"
            autoplay
            muted
            playsinline
            class="aspect-video w-full rounded-xl bg-black object-contain"
        />
        <div class="flex gap-2">
            <button
                v-if="!stream"
                type="button"
                :disabled="disabled || opening"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-neutral-900 px-4 text-sm font-bold text-white disabled:opacity-50"
                @click="openCamera"
            >
                <Camera class="h-4 w-4" /> {{ opening ? 'Opening camera…' : 'Open camera' }}
            </button>
            <button
                v-else-if="!recording"
                type="button"
                :disabled="disabled"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-red-600 px-4 text-sm font-bold text-white"
                @click="startRecording"
            >
                <Video class="h-4 w-4" /> Record
            </button>
            <button
                v-else
                type="button"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-neutral-900 px-4 text-sm font-bold text-white"
                @click="stopRecording"
            >
                <CircleStop class="h-4 w-4" /> Stop and use video
            </button>
        </div>
        <p v-if="recording" class="text-xs font-bold text-red-700" role="status">Recording…</p>
        <p v-if="error" class="text-xs font-semibold text-red-700" role="alert">{{ error }}</p>
    </section>
</template>
