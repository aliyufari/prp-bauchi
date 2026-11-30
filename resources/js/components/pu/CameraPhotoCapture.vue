<script setup lang="ts">
import { Camera, RotateCcw } from 'lucide-vue-next';
import { nextTick, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{ disabled?: boolean; maxMb: number }>();
const emit = defineEmits<{ captured: [file: File]; error: [message: string] }>();

// Keep the video element mounted and visible before attaching the stream.
// Firefox can fail to paint a MediaStream when the target element is display:none.
const video = ref<HTMLVideoElement | null>(null);
const stream = ref<MediaStream | null>(null);
const active = ref(false);
const busy = ref(false);
const frameReady = ref(false);

function closeCamera() {
    stream.value?.getTracks().forEach((track) => track.stop());
    stream.value = null;
    if (video.value) {
        video.value.pause();
        video.value.srcObject = null;
    }
    active.value = false;
    frameReady.value = false;
}

function waitForVideoFrame(element: HTMLVideoElement) {
    return new Promise<void>((resolve, reject) => {
        let settled = false;
        let timeout = 0;
        let animationFrame = 0;

        const cleanup = () => {
            window.clearTimeout(timeout);
            if (animationFrame) window.cancelAnimationFrame(animationFrame);
            element.removeEventListener('loadedmetadata', check);
            element.removeEventListener('loadeddata', check);
            element.removeEventListener('canplay', check);
            element.removeEventListener('playing', check);
            element.removeEventListener('error', fail);
        };
        const finish = () => {
            if (settled) return;
            settled = true;
            cleanup();
            resolve();
        };
        const fail = () => {
            if (settled) return;
            settled = true;
            cleanup();
            reject(new Error('The camera preview could not start. Please close other camera apps and try again.'));
        };
        const check = () => {
            if (element.videoWidth > 0 && element.videoHeight > 0 && element.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) {
                finish();
                return;
            }
            animationFrame = window.requestAnimationFrame(check);
        };

        timeout = window.setTimeout(() => {
            if (settled) return;
            settled = true;
            cleanup();
            reject(new Error('The camera did not produce a live frame. Please try again or upload a photo.'));
        }, 15000);
        element.addEventListener('loadedmetadata', check);
        element.addEventListener('loadeddata', check);
        element.addEventListener('canplay', check);
        element.addEventListener('playing', check);
        element.addEventListener('error', fail, { once: true });
        check();
    });
}

async function openCamera() {
    if (props.disabled || busy.value || active.value) return;
    busy.value = true;

    // Reveal the video element synchronously before requesting/attaching media.
    active.value = true;
    frameReady.value = false;

    try {
        await nextTick();
        const element = video.value;
        if (!element) throw new Error('The camera preview could not be initialized. Please try again.');

        element.playsInline = true;
        element.muted = true;
        element.autoplay = true;

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            throw new Error('Camera access requires HTTPS (or localhost) and a supported browser. You can upload a photo instead.');
        }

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
        } catch (cause) {
            const errorName = cause instanceof DOMException ? cause.name : '';
            // Retry with browser defaults only when the requested constraints
            // are unsupported; do not re-prompt after permission/device errors.
            if (errorName !== 'OverconstrainedError' && errorName !== 'ConstraintNotSatisfiedError') throw cause;
            media = await navigator.mediaDevices.getUserMedia({ audio: false, video: true });
        }

        stream.value = media;
        element.srcObject = media;
        await element.play();
        await waitForVideoFrame(element);
        frameReady.value = true;
    } catch (cause) {
        closeCamera();
        const error = cause as DOMException;
        const message = cause instanceof Error ? cause.message : '';
        if (error?.name === 'NotAllowedError' || message.includes('Permission')) {
            emit('error', 'Camera permission was denied. Allow camera access for this site in Firefox, then try again.');
        } else if (error?.name === 'NotFoundError') {
            emit('error', 'No camera was found on this device. You can upload a photo instead.');
        } else if (error?.name === 'NotReadableError' || error?.name === 'AbortError') {
            emit('error', 'The camera is busy or was interrupted by the browser. Close other apps using the camera and try again.');
        } else {
            emit('error', message || 'Unable to open the camera. Check browser permission or upload a photo.');
        }
    } finally {
        busy.value = false;
    }
}

async function capture() {
    const element = video.value;
    if (!element || props.disabled || !active.value || !frameReady.value) return;

    const width = element.videoWidth;
    const height = element.videoHeight;
    if (!width || !height || element.readyState < HTMLMediaElement.HAVE_CURRENT_DATA) {
        emit('error', 'The camera preview is not ready yet. Please wait a moment and try again.');
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) {
        emit('error', 'Could not capture the photo. Please try again or upload it.');
        return;
    }

    context.drawImage(element, 0, 0, width, height);
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
    if (!blob) {
        emit('error', 'Could not create the photo. Please try again.');
        return;
    }
    if (blob.size > props.maxMb * 1024 * 1024) {
        emit('error', `Photo exceeds ${props.maxMb} MB. Move closer and retake the photo.`);
        return;
    }

    emit('captured', new File([blob], `result-sheet-${Date.now()}.jpg`, { type: 'image/jpeg' }));
    closeCamera();
}

onBeforeUnmount(closeCamera);
</script>

<template>
    <section class="space-y-3">
        <video
            ref="video"
            :style="{ position: active ? 'static' : 'absolute', width: active ? '100%' : '1px', height: active ? 'auto' : '1px', opacity: active ? '1' : '0', pointerEvents: active ? 'auto' : 'none' }"
            autoplay
            muted
            playsinline
            class="aspect-[4/3] w-full rounded-xl bg-black object-contain"
        />
        <div class="flex gap-2">
            <button
                v-if="!active"
                type="button"
                :disabled="disabled || busy"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-neutral-900 px-4 text-sm font-bold text-white disabled:opacity-50"
                @click="openCamera"
            >
                <Camera class="h-4 w-4" /> {{ busy ? 'Opening camera…' : 'Open camera' }}
            </button>
            <template v-else>
                <button
                    type="button"
                    :disabled="disabled || busy || !frameReady"
                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl bg-red-600 px-4 text-sm font-bold text-white disabled:opacity-50"
                    @click="capture"
                >
                    <Camera class="h-4 w-4" /> {{ frameReady ? 'Snap photo' : 'Preparing camera…' }}
                </button>
                <button
                    type="button"
                    :disabled="busy"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-neutral-300 px-4 text-sm font-bold disabled:opacity-50"
                    @click="closeCamera"
                >
                    <RotateCcw class="h-4 w-4" /> Close
                </button>
            </template>
        </div>
    </section>
</template>
