<script setup lang="ts">
import banner from '@/assets/elections.jpg';
import aspirantImage from '@/assets/images/governor-aspirant.jpeg';
import logoUrl from '@/assets/logo.jpg';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BarChart3, CheckCircle2, MapPin, Menu, Quote, ShieldCheck, Users, X } from 'lucide-vue-next';
import { ref } from 'vue';

const features = [
    {
        icon: Users,
        tag: '01 · Registry',
        title: 'Member Management',
        desc: 'Structured, deduplicated directory of registered party faithfuls across every ward and polling unit.',
    },
    {
        icon: MapPin,
        tag: '02 · Field Ops',
        title: '20-LGA Coverage',
        desc: 'Real-time coordinator reporting and agent deployment tracking across all 20 local government areas.',
    },
    {
        icon: BarChart3,
        tag: '03 · Audit Trail',
        title: 'Election Data Integrity',
        desc: 'Transparent result collation, timestamped submissions, and multi-tier verification workflows.',
    },
];

const mobileMenuOpen = ref(false);

const metrics = [
    { value: '20', label: 'LGAs Covered' },
    { value: '323', label: 'Wards Connected' },
    { value: '24/7', label: 'Live Monitoring' },
];
</script>

<template>
    <Head title="Welcome – PRP Bauchi State" />

    <div class="flex min-h-screen flex-col bg-white text-neutral-900 antialiased selection:bg-red-600 selection:text-white">
        <!-- Subtle PRP Tri-Colour Accent Bar (Red · White · Black) -->
        <div class="flex h-1 w-full" aria-hidden="true">
            <span class="flex-1 bg-red-600"></span>
            <span class="flex-1 bg-neutral-200"></span>
            <span class="flex-1 bg-neutral-950"></span>
        </div>

        <!-- Responsive Navigation Header -->
        <header class="sticky top-0 z-30 border-b border-neutral-200/80 bg-white/95 backdrop-blur-md">
            <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-3 px-4 py-2 sm:px-6 lg:px-8">
                <Link href="/" class="group flex min-w-0 items-center gap-2.5 focus:outline-none" @click="mobileMenuOpen = false">
                    <div
                        class="relative h-10 w-10 shrink-0 overflow-hidden rounded-full border border-neutral-200 bg-white p-0.5 shadow-xs transition group-hover:border-red-600"
                    >
                        <img v-if="logoUrl" :src="logoUrl" alt="People's Redemption Party Logo" class="h-full w-full rounded-full object-cover" />
                        <ShieldCheck v-else class="m-2 h-5 w-5 text-red-600" />
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-base font-black tracking-wider text-neutral-950">PRP</span>
                            <span class="h-3.5 w-px shrink-0 bg-neutral-300" aria-hidden="true"></span>
                            <span class="truncate text-[11px] font-bold tracking-[0.12em] text-red-600 uppercase sm:text-xs sm:tracking-[0.18em]"
                                >Bauchi State</span
                            >
                        </div>
                        <p class="hidden text-[11px] font-medium text-neutral-500 sm:block">People's Redemption Party · Digital Command</p>
                    </div>
                </Link>

                <nav class="hidden items-center gap-4 xl:flex" aria-label="Main navigation">
                    <a href="#aspirants" class="text-sm font-semibold text-neutral-700 transition hover:text-red-600">Our Aspirant</a>
                    <a href="#about" class="text-sm font-semibold text-neutral-700 transition hover:text-red-600">About PRP</a>
                    <a href="#priorities" class="text-sm font-semibold text-neutral-700 transition hover:text-red-600">Our Priorities</a>
                    <a href="#contact" class="text-sm font-semibold text-neutral-700 transition hover:text-red-600">Contact</a>
                </nav>

                <div class="hidden items-center gap-2 sm:flex">
                    <template v-if="$page.props.auth.user">
                        <Link
                            :href="route('dashboard')"
                            class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-neutral-950 px-4 py-2 text-sm font-bold text-white shadow-xs transition hover:bg-red-600"
                            >Access Dashboard <ArrowRight class="h-4 w-4"
                        /></Link>
                    </template>
                    <template v-else>
                        <Link :href="route('login')" class="rounded-lg px-3 py-2 text-sm font-bold text-neutral-700 transition hover:bg-neutral-100"
                            >Sign In</Link
                        >
                        <Link
                            :href="route('register')"
                            class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-bold text-white shadow-xs transition hover:bg-red-700"
                            >Request Access <ArrowRight class="h-4 w-4"
                        /></Link>
                    </template>
                </div>

                <button
                    type="button"
                    class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-neutral-200 text-neutral-800 transition hover:bg-neutral-100 sm:hidden"
                    :aria-expanded="mobileMenuOpen"
                    aria-controls="mobile-navigation"
                    :aria-label="mobileMenuOpen ? 'Close navigation menu' : 'Open navigation menu'"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                >
                    <X v-if="mobileMenuOpen" class="h-5 w-5" />
                    <Menu v-else class="h-5 w-5" />
                </button>
            </div>

            <div v-if="mobileMenuOpen" id="mobile-navigation" class="border-t border-neutral-200 bg-white px-4 py-3 shadow-lg sm:hidden">
                <nav class="mx-auto flex max-w-7xl flex-col gap-1" aria-label="Mobile navigation">
                    <a
                        href="#aspirants"
                        class="rounded-lg px-3 py-3 text-sm font-semibold text-neutral-800 hover:bg-red-50 hover:text-red-700"
                        @click="mobileMenuOpen = false"
                        >Our Aspirant</a
                    >
                    <a
                        href="#about"
                        class="rounded-lg px-3 py-3 text-sm font-semibold text-neutral-800 hover:bg-red-50 hover:text-red-700"
                        @click="mobileMenuOpen = false"
                        >About PRP</a
                    >
                    <a
                        href="#priorities"
                        class="rounded-lg px-3 py-3 text-sm font-semibold text-neutral-800 hover:bg-red-50 hover:text-red-700"
                        @click="mobileMenuOpen = false"
                        >Our Priorities</a
                    >
                    <a
                        href="#contact"
                        class="rounded-lg px-3 py-3 text-sm font-semibold text-neutral-800 hover:bg-red-50 hover:text-red-700"
                        @click="mobileMenuOpen = false"
                        >Contact</a
                    >
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-neutral-100 pt-3">
                        <template v-if="$page.props.auth.user">
                            <Link
                                :href="route('dashboard')"
                                class="col-span-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-neutral-950 px-4 py-2 text-sm font-bold text-white"
                                >Access Dashboard <ArrowRight class="h-4 w-4"
                            /></Link>
                        </template>
                        <template v-else>
                            <Link
                                :href="route('login')"
                                class="inline-flex min-h-11 items-center justify-center rounded-lg border border-neutral-200 px-3 py-2 text-sm font-bold text-neutral-800"
                                >Sign In</Link
                            >
                            <Link
                                :href="route('register')"
                                class="inline-flex min-h-11 items-center justify-center gap-1 rounded-lg bg-red-600 px-3 py-2 text-sm font-bold text-white"
                                >Request Access <ArrowRight class="h-4 w-4"
                            /></Link>
                        </template>
                    </div>
                </nav>
            </div>
        </header>
        <main class="flex-1">
            <!-- Hero Section: Clean Light Canvas with Disciplined Red & Black Accents -->
            <section id="aspirants" class="relative isolate scroll-mt-20 overflow-hidden border-b border-neutral-200/80 bg-neutral-50">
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
                                v-if="!$page.props.auth.user"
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

                            <a
                                href="#leadership"
                                class="inline-flex min-h-12 items-center justify-center rounded-xl border border-neutral-300 bg-white px-6 py-3.5 text-sm font-bold text-neutral-900 transition hover:border-neutral-950 hover:bg-neutral-950 hover:text-white"
                            >
                                Meet Our Aspirant
                            </a>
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

            <!-- About the party -->
            <section id="about" class="scroll-mt-20 border-b border-neutral-200 bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
                <div class="mx-auto grid max-w-7xl gap-8 md:grid-cols-2 md:items-center">
                    <div>
                        <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">About the Party</p>
                        <h2 class="mt-3 text-2xl font-black tracking-tight text-neutral-950 sm:text-3xl">
                            A people-centred movement for responsible leadership.
                        </h2>
                    </div>
                    <p class="text-base leading-relaxed text-neutral-600">
                        The People's Redemption Party is committed to democratic participation, accountable public service and stronger communities.
                        This Bauchi State portal supports coordination, engagement and transparent grassroots operations.
                    </p>
                </div>
            </section>

            <!-- Leadership Statement Section -->
            <section id="leadership" class="scroll-mt-20 bg-white px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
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

            <!-- Platform Pillars -->
            <section id="priorities" class="scroll-mt-20 border-t border-neutral-200/80 bg-neutral-50 px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
                <div class="mx-auto max-w-7xl">
                    <div class="mb-12 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <p class="text-xs font-bold tracking-[0.2em] text-red-600 uppercase">Platform Capabilities</p>
                            <h2 class="mt-2 text-2xl font-black tracking-tight text-neutral-950 sm:text-3xl">Built for Grassroots Accountability</h2>
                        </div>
                        <p class="max-w-md text-sm text-neutral-600">
                            Every ward coordinator, polling unit agent, and state stakeholder operates from one unified source of truth.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                        <article
                            v-for="feature in features"
                            :key="feature.title"
                            class="group relative rounded-2xl border border-neutral-200 bg-white p-7 shadow-2xs transition duration-200 hover:-translate-y-0.5 hover:border-neutral-300 hover:shadow-md"
                        >
                            <div class="flex items-center justify-between">
                                <div
                                    class="flex h-11 w-11 items-center justify-center rounded-xl bg-neutral-950 text-white transition-colors group-hover:bg-red-600"
                                >
                                    <component :is="feature.icon" class="h-5 w-5" />
                                </div>
                                <span class="text-[11px] font-bold tracking-widest text-neutral-400 uppercase">
                                    {{ feature.tag }}
                                </span>
                            </div>

                            <h3 class="mt-6 text-lg font-bold text-neutral-950">
                                {{ feature.title }}
                            </h3>
                            <p class="mt-2 text-sm leading-relaxed text-neutral-600">
                                {{ feature.desc }}
                            </p>
                        </article>
                    </div>
                </div>
            </section>
        </main>

        <!-- Footer -->
        <footer id="contact" class="scroll-mt-20 border-t border-neutral-800 bg-neutral-950 text-neutral-400">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-8 sm:px-6 md:flex-row lg:px-8">
                <div class="flex items-center gap-2.5 text-xs">
                    <span class="inline-block h-2 w-2 rounded-full bg-red-600"></span>
                    <p class="font-medium tracking-wide text-neutral-400">
                        © 2026 People's Redemption Party (PRP) Bauchi State ·
                        <span class="font-semibold text-neutral-200">Smart Core ICT Service</span>
                    </p>
                </div>
                <nav class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs font-semibold" aria-label="Footer navigation">
                    <a href="#aspirants" class="transition-colors hover:text-white">Our Aspirant</a>
                    <a href="#about" class="transition-colors hover:text-white">About PRP</a>
                    <a href="#priorities" class="transition-colors hover:text-white">Our Priorities</a>
                    <Link :href="route('login')" class="transition-colors hover:text-white">Portal Sign In</Link>
                </nav>
            </div>
        </footer>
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
