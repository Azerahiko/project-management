<script setup lang="ts">
import {
    computed,
    onMounted,
    onUnmounted,
    ref,
    watch,
    type Component,
} from 'vue';
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

type HeaderBanner = 'workspace' | 'analytics' | 'announce';

interface BannerSlide {
    key: HeaderBanner;
    src: string;
    objectPos: string;
    mobilePos: string;
}

const SLIDE_DURATION = 6500;

const props = withDefaults(
    defineProps<{
        title?: string;
        eyebrow?: string;
        description?: string;
        icon?: Component;
        tone?: 'teal' | 'gold' | 'neutral';
        banner?: HeaderBanner;
        backHref?: string;
        backLabel?: string;
    }>(),
    {
        tone: 'teal',
        banner: 'workspace',
        backLabel: 'Kembali',
    },
);

const allSlides: BannerSlide[] = [
    {
        key: 'analytics',
        src: '/images/headers/header-analytics.jpg',
        objectPos: 'object-[52%_38%]',
        mobilePos: 'object-[52%_40%]',
    },
    {
        key: 'workspace',
        src: '/images/headers/header-workspace.jpg',
        objectPos: 'object-[50%_22%]',
        mobilePos: 'object-[50%_24%]',
    },
    {
        key: 'announce',
        src: '/images/headers/header-announce.jpg',
        objectPos: 'object-[52%_20%]',
        mobilePos: 'object-[52%_22%]',
    },
];

// Start immediately on each page's matching thematic illustration
const orderedSlides = computed<BannerSlide[]>(() => {
    const startIdx = allSlides.findIndex((s) => s.key === props.banner);
    if (startIdx <= 0) return allSlides;
    return [...allSlides.slice(startIdx), ...allSlides.slice(0, startIdx)];
});

const activeIndex = ref(0);
const reducedMotion = ref(false);
let intervalId: ReturnType<typeof setInterval> | null = null;

function stopAutoplay(): void {
    if (intervalId !== null) {
        clearInterval(intervalId);
        intervalId = null;
    }
}

function startAutoplay(): void {
    stopAutoplay();
    if (reducedMotion.value || document.hidden) return;
    intervalId = setInterval(() => {
        activeIndex.value =
            (activeIndex.value + 1) % orderedSlides.value.length;
    }, SLIDE_DURATION);
}

function handleVisibilityChange(): void {
    if (document.hidden) {
        stopAutoplay();
    } else {
        startAutoplay();
    }
}

watch(
    () => props.banner,
    () => {
        activeIndex.value = 0;
        startAutoplay();
    },
);

onMounted(() => {
    reducedMotion.value = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    document.addEventListener('visibilitychange', handleVisibilityChange);
    startAutoplay();
});

onUnmounted(() => {
    stopAutoplay();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

const accentRailClass: Record<'teal' | 'gold' | 'neutral', string> = {
    teal: 'bg-[#47A389]',
    gold: 'bg-[#FFC107]',
    neutral: 'bg-surface-400 dark:bg-surface-600',
};

const iconTileClass: Record<'teal' | 'gold' | 'neutral', string> = {
    teal: 'border-[#47A389]/25 bg-[#F2FAF7] text-[#2A6A58] dark:border-[#47A389]/35 dark:bg-[#47A389]/15 dark:text-[#7AD4BA]',
    gold: 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/35 dark:bg-[#FFC107]/14 dark:text-[#FFD54F]',
    neutral:
        'border-surface-200 bg-surface-50 text-surface-600 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300',
};

const eyebrowClass: Record<'teal' | 'gold' | 'neutral', string> = {
    teal: 'text-[#35836C] dark:text-[#58B499]',
    gold: 'text-[#8A5D00] dark:text-[#FFD54F]',
    neutral: 'text-surface-500 dark:text-surface-400',
};
</script>

<template>
    <header
        class="relative rounded-xl border border-surface-200/90 bg-white shadow-card dark:border-surface-800 dark:bg-[#11161C]"
    >
        <!-- Mobile Top Banner Strip (Seamless Auto-Crossfade, Zero Overlay Controls) -->
        <div
            class="relative h-28 w-full overflow-hidden rounded-t-xl border-b border-surface-100 md:hidden dark:border-surface-800"
            aria-hidden="true"
        >
            <div
                v-for="(slide, idx) in orderedSlides"
                :key="`mobile-${slide.key}`"
                class="absolute inset-0 transition-opacity duration-[1400ms] ease-in-out"
                :class="idx === activeIndex ? 'opacity-100' : 'opacity-0'"
            >
                <img
                    :src="slide.src"
                    alt=""
                    loading="eager"
                    decoding="async"
                    class="h-full w-full object-cover will-change-transform dark:brightness-[0.88] dark:contrast-[1.06]"
                    :class="[
                        slide.mobilePos,
                        !reducedMotion && idx === activeIndex
                            ? 'header-ken-burns'
                            : '',
                    ]"
                />
            </div>
            <div
                class="pointer-events-none absolute inset-0 bg-gradient-to-t from-white/55 via-transparent to-transparent dark:from-[#11161C]/75 dark:via-[#11161C]/15 dark:to-transparent"
            />
        </div>

        <!-- Desktop Clipped Seamless Backdrop Layer (keeps #actions dropdowns unclipped) -->
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden rounded-xl"
            aria-hidden="true"
        >
            <!-- Precision Left Architectural Accent Rail -->
            <span
                class="absolute inset-y-0 left-0 z-20 w-[3px]"
                :class="accentRailClass[tone]"
            />

            <!-- Right-Anchored Seamless Feathered Banner Showcase (Zero Buttons/Sliders) -->
            <div
                class="absolute inset-y-0 right-0 hidden w-[46%] md:block lg:w-[46%] xl:w-[45%]"
                style="
                    mask-image: linear-gradient(
                        to right,
                        transparent 0%,
                        rgba(0, 0, 0, 0.35) 10%,
                        black 25%,
                        black 100%
                    );
                    -webkit-mask-image: linear-gradient(
                        to right,
                        transparent 0%,
                        rgba(0, 0, 0, 0.35) 10%,
                        black 25%,
                        black 100%
                    );
                "
            >
                <div
                    v-for="(slide, idx) in orderedSlides"
                    :key="`desktop-${slide.key}`"
                    class="absolute inset-0 transition-opacity duration-[1400ms] ease-in-out"
                    :class="idx === activeIndex ? 'opacity-100' : 'opacity-0'"
                >
                    <img
                        :src="slide.src"
                        alt=""
                        loading="eager"
                        decoding="async"
                        class="h-full w-full object-cover will-change-transform dark:opacity-88 dark:brightness-[0.86] dark:contrast-[1.08]"
                        :class="[
                            slide.objectPos,
                            !reducedMotion && idx === activeIndex
                                ? 'header-ken-burns'
                                : '',
                        ]"
                    />
                </div>

                <!-- Subtle theme-harmonizing atmospheric glaze -->
                <div
                    class="absolute inset-0 bg-gradient-to-r from-white/75 via-white/10 to-transparent dark:from-[#11161C]/90 dark:via-[#11161C]/28 dark:to-[#11161C]/12"
                />
            </div>
        </div>

        <!-- Left Editorial Stack (Clean Single Left Axis, Unclipped Dropdowns) -->
        <div
            class="relative z-10 flex flex-col justify-between px-5 py-5 sm:px-6 md:min-h-[154px] md:max-w-[58%] lg:min-h-[162px] lg:max-w-[57%]"
        >
            <div>
                <!-- Row 1: Back Button + Compact Framed Icon + Hairline Divider + Eyebrow -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <Link
                        v-if="backHref"
                        :href="backHref"
                        :aria-label="backLabel"
                        :title="backLabel"
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-surface-200/90 bg-surface-50/80 text-surface-600 transition hover:border-[#47A389]/50 hover:bg-white hover:text-[#1D5E4C] dark:border-surface-800 dark:bg-[#0D1117] dark:text-surface-300 dark:hover:border-[#47A389]/50 dark:hover:text-[#7AD4BA]"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                    </Link>

                    <span
                        v-if="icon"
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-lg border shadow-2xs"
                        :class="iconTileClass[tone]"
                        aria-hidden="true"
                    >
                        <component :is="icon" class="h-4 w-4" />
                    </span>

                    <span
                        v-if="icon && (eyebrow || $slots.eyebrow)"
                        class="h-3.5 w-px bg-surface-200 dark:bg-surface-700"
                        aria-hidden="true"
                    />

                    <p
                        v-if="eyebrow || $slots.eyebrow"
                        class="font-mono text-[10.5px] font-bold tracking-[0.14em] uppercase"
                        :class="eyebrowClass[tone]"
                    >
                        <slot name="eyebrow">{{ eyebrow }}</slot>
                    </p>
                </div>

                <!-- Row 2: Title + Inline Badges + Description -->
                <div class="mt-3 flex flex-wrap items-center gap-2.5">
                    <h1
                        class="text-xl leading-snug font-bold tracking-tight text-surface-950 sm:text-[22px] dark:text-white"
                    >
                        <slot name="title">{{ title }}</slot>
                    </h1>
                    <slot name="title-extra" />
                </div>

                <div
                    v-if="description || $slots.description"
                    class="mt-1.5 max-w-2xl text-xs leading-relaxed text-surface-500 sm:text-[13px] dark:text-surface-400"
                >
                    <slot name="description">{{ description }}</slot>
                </div>
            </div>

            <!-- Row 3: Cleanly Separated Action Row -->
            <div
                v-if="$slots.actions"
                class="mt-4 flex flex-wrap items-center gap-2 border-t border-surface-100 pt-3.5 dark:border-surface-800/90"
            >
                <slot name="actions" />
            </div>

            <!-- Optional Bottom Meta Slot -->
            <div
                v-if="$slots.footer"
                class="mt-3.5 border-t border-surface-100 pt-3 dark:border-surface-800/90"
            >
                <slot name="footer" />
            </div>
        </div>
    </header>
</template>

<style scoped>
@keyframes headerKenBurns {
    from {
        transform: scale(1);
    }
    to {
        transform: scale(1.045);
    }
}

.header-ken-burns {
    animation: headerKenBurns 7.5s ease-out forwards;
}

@media (prefers-reduced-motion: reduce) {
    .header-ken-burns {
        animation: none;
        transform: scale(1);
    }
}
</style>
