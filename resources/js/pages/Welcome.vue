<script setup lang="ts">
import banner from '@/assets/elections.jpg';
import aspirantImage from '@/assets/images/governor-aspirant.jpeg';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CheckCircle2, Flag, Quote, Target, Users } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ coverage?: { lgas: number; wards: number; pus: number; voters: number } }>();
const page = usePage();
const signedIn = computed(() => Boolean((page.props as any).auth?.user));

// Real counts from the location register (falls back to the state's 20 LGAs before it is loaded).
const metrics = computed(() => [
    { value: (props.coverage?.lgas || 20).toLocaleString(), label: 'LGAs Covered' },
    { value: props.coverage?.wards ? props.coverage.wards.toLocaleString() : '—', label: 'Wards Connected' },
    { value: props.coverage?.pus ? props.coverage.pus.toLocaleString() : '24/7', label: props.coverage?.pus ? 'Polling Units' : 'Live Monitoring' },
]);

const explore = [
    { href: '/aspirants', icon: Users, title: 'Our Aspirants', desc: 'Meet the PRP candidates for governor, the National Assembly and the State House of Assembly.' },
    { href: '/about', icon: Flag, title: 'About PRP', desc: 'Who we are, what we stand for and how the party is organised across Bauchi State.' },
    { href: '/priorities', icon: Target, title: 'Our Priorities', desc: 'How we coordinate members, field teams and verified election reporting.' },
];
</script>

<template>
    <Head title="Welcome – PRP Bauchi State" />

    <div>
        <div>
            <!-- Hero Section: Clean Light Canvas with Disciplined Red & Black Accents -->
            <section class="relative isolate overflow-hidden border-b border-neutral-200/80 bg-neutral-50">
                <!-- Faint watermark texture + subtle radial highlight -->
                <div
                    class="pointer-events-none absolute inset-0 -z-10 bg-cover bg-center opacity-[0.035] grayscale"
                    :style="{ backgroundImage: `url(${banner})` }"
                    aria-hidden="true"
                ></div>
                <div
                    class="pointer-events-none absolute -top-40 right-0 -z-10 h-[32rem] w-[32rem] rounded-full bg-red-600/[0.06] blur-3xl"
                    aria-hidden="true"
                ></div>

                <div
                    class="mx-auto grid max-w-7xl grid-cols-1 items-center gap-12 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-12 lg:gap-12 lg:px-8 lg:py-24"
                >
                    <!-- Left Column: Copy & Actions -->
                    <div class="animate-fade-in lg:col-span-7">
                        <div class="inline-flex items-center gap-2 rounded-full border border-red-200 bg-red-50/90 px-3.5 py-1.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-red-600"></span>
                            <span class="text-[11px] font-bold tracking-[0.18em] text-red-700 uppercase"> Official State Portal · 2026 </span>
                        </div>

                        <h1 class="mt-6 text-4xl leading-[1.08] font-black tracking-tight text-neutral-950 sm:text-5xl lg:text-[3.5rem]">
                            Justice, Unity &amp;
                            <span class="block text-red-600">Progress for Bauchi.</span>
                        </h1>

                        <p class="mt-6 max-w-2xl text-base leading-relaxed text-neutral-600 sm:text-lg">
                            The centralized digital command center for the
                            <strong class="font-semibold text-neutral-900">People's Redemption Party</strong> — streamlining member registration,
                            field coordination, and verified election reporting across all 20 Local Government Areas.
                        </p>

                        <!-- Primary & Secondary CTA -->
                        <div class="mt-9 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
                            <Link
                                v-if="!signedIn"
                                :href="route('register')"
                                class="group inline-flex min-h-12 items-center justify-center gap-2.5 rounded-xl bg-red-600 px-6 py-3.5 text-sm font-bold text-white shadow-sm transition hover:bg-red-700"
                            >
                                <span>Join the Movement</span>
                                <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" />
                            </Link>

                            <Link
                                v-else
                                :href="route('dashboard')"
                                class="group inline-flex min-h-12 items-center justify-center gap-2.5 rounded-xl bg-red-600 px-6 py-3.5 text-sm font-bold text-white shadow-sm transition hover:bg-red-700"
                            >
                                <span>Go to Dashboard</span>
                                <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" />
                            </Link>

                            <Link
                                href="/aspirants"
                                class="inline-flex min-h-12 items-center justify-center rounded-xl border border-neutral-300 bg-white px-6 py-3.5 text-sm font-bold text-neutral-900 transition hover:border-neutral-950 hover:bg-neutral-950 hover:text-white"
                            >
                                Meet Our Aspirants
                            </Link>
                        </div>

                        <!-- Key Operational Metrics -->
                        <dl class="mt-12 grid max-w-lg grid-cols-3 gap-3 border-t border-neutral-200 pt-8 sm:gap-6">
                            <div v-for="stat in metrics" :key="stat.label">
                                <dt class="text-[10px] font-bold tracking-wide text-neutral-500 uppercase sm:text-[11px] sm:tracking-wider">
                                    {{ stat.label }}
                                </dt>
                                <dd class="mt-1 text-2xl font-black tracking-tight text-neutral-950 sm:text-3xl">
                                    {{ stat.value }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Right Column: Editorial Aspirant Portrait Card -->
                    <div class="animate-fade-in lg:col-span-5">
                        <div class="mx-auto max-w-md lg:max-w-none">
                            <div class="relative overflow-hidden rounded-2xl border border-neutral-200 bg-neutral-900 shadow-xl">
                                <div class="aspect-[4/5] w-full overflow-hidden">
                                    <img
                                        :src="aspirantImage"
                                        alt="PRP Governorship Aspirant – Bauchi State"
                                        class="h-full w-full object-cover object-top transition duration-700 hover:scale-[1.02]"
                                    />
                                </div>

                                <!-- Clean Dark Scrim Caption -->
                                <div
                                    class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-neutral-950 via-neutral-950/80 to-transparent p-6 pt-20"
                                >
                                    <div class="flex items-center gap-2">
                                        <span class="h-0.5 w-6 bg-red-500"></span>
                                        <span class="text-[11px] font-bold tracking-[0.2em] text-red-400 uppercase"> Governorship Aspirant </span>
                                    </div>
                                    <p class="mt-1.5 text-xl font-bold tracking-tight text-white">Leading Bauchi Forward</p>
                                    <p class="mt-1 flex items-center gap-1.5 text-xs text-neutral-300">
                                        <CheckCircle2 class="h-3.5 w-3.5 text-red-500" />
                                        <span>People's Redemption Party · Bauchi 2026</span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Leadership Statement Section -->
            <section class="bg-white px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
                <div class="mx-auto max-w-3xl text-center">
                    <div class="mx-auto mb-6 flex h-11 w-11 items-center justify-center rounded-full bg-red-50 text-red-600">
                        <Quote class="h-5 w-5" />
                    </div>
                    <blockquote class="text-xl leading-relaxed font-bold tracking-tight text-neutral-900 sm:text-2xl lg:text-[1.75rem]">
                        “Our commitment is to a Bauchi State built on justice, transparency, and grassroots progress — powered by the people, for the
                        people.”
                    </blockquote>
                    <div class="mt-6 flex items-center justify-center gap-3">
                        <span class="h-px w-8 bg-neutral-300"></span>
                        <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">PRP Governorship Aspirant · Bauchi State</p>
                        <span class="h-px w-8 bg-neutral-300"></span>
                    </div>
                </div>
            </section>

            <!-- The other pages -->
            <section class="border-t border-neutral-200/80 bg-neutral-50 px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                <div class="mx-auto grid max-w-7xl grid-cols-1 gap-6 md:grid-cols-3">
                    <Link
                        v-for="item in explore"
                        :key="item.href"
                        :href="item.href"
                        class="group rounded-2xl border border-neutral-200 bg-white p-7 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:border-neutral-300 hover:shadow-md"
                    >
                        <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-neutral-950 text-white transition-colors group-hover:bg-red-600">
                            <component :is="item.icon" class="h-5 w-5" />
                        </div>
                        <h2 class="mt-6 text-lg font-bold text-neutral-950">{{ item.title }}</h2>
                        <p class="mt-2 text-sm leading-relaxed text-neutral-600">{{ item.desc }}</p>
                        <span class="mt-5 inline-flex items-center gap-1.5 text-sm font-bold text-red-600">Open <ArrowRight class="h-4 w-4 transition-transform group-hover:translate-x-0.5" /></span>
                    </Link>
                </div>
            </section>
        </div>

    </div>
</template>

<style scoped>
@keyframes fade-in {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
.animate-fade-in {
    animation: fade-in 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
</style>
