<script lang="ts">
let instanceSeq = 0;
</script>

<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        variant?: 'files' | 'archive';
        toneIndex?: number;
        minHeightClass?: string;
    }>(),
    {
        variant: 'files',
        toneIndex: 0,
        minHeightClass: 'min-h-[252px]',
    },
);

const uid = `ffc-${++instanceSeq}`;
const backClipId = `${uid}-back`;
const frontClipId = `${uid}-front`;
const waveGradA = `${uid}-ga`;
const waveGradB = `${uid}-gb`;
const waveGradC = `${uid}-gc`;

// Brand-harmonized fluid silk wave palettes (#47A389 Teal, #1C4439 Deep Teal, #FFC107 Gold)
const palettes = [
    {
        baseStart: '#0D2620',
        baseEnd: '#1E5445',
        wave1Start: '#47A389',
        wave1End: '#7AD4BA',
        wave2Start: '#FFC107',
        wave2End: '#FFE082',
        wave3: '#0F2E26',
    },
    {
        baseStart: '#142C2A',
        baseEnd: '#2B6E5C',
        wave1Start: '#FFC107',
        wave1End: '#F5C842',
        wave2Start: '#47A389',
        wave2End: '#9BE0CB',
        wave3: '#102421',
    },
    {
        baseStart: '#111C22',
        baseEnd: '#1D493E',
        wave1Start: '#58B499',
        wave1End: '#D6F0E7',
        wave2Start: '#E5A800',
        wave2End: '#FFD54F',
        wave3: '#0B161A',
    },
];

const palette = computed(
    () => palettes[Math.abs(props.toneIndex) % palettes.length],
);
</script>

<template>
    <div
        class="group/folder relative flex flex-col transition-transform duration-300 ease-out hover:-translate-y-1"
        :class="minHeightClass"
    >
        <!-- Scoped responsive objectBoundingBox clip paths -->
        <svg
            width="0"
            height="0"
            class="pointer-events-none absolute"
            aria-hidden="true"
        >
            <defs>
                <!-- Back shell silhouette: right-hand raised folder tab -->
                <clipPath :id="backClipId" clipPathUnits="objectBoundingBox">
                    <path
                        v-if="variant === 'files'"
                        d="M 0,0.16 Q 0,0.08 0.06,0.08 L 0.52,0.08 C 0.58,0.08 0.61,0 0.67,0 L 0.94,0 Q 1,0 1,0.08 L 1,0.91 Q 1,1 0.94,1 L 0.06,1 Q 0,1 0,0.91 Z"
                    />
                    <path
                        v-else
                        d="M 0,0.14 Q 0,0.06 0.06,0.06 L 0.94,0.06 Q 1,0.06 1,0.14 L 1,0.91 Q 1,1 0.94,1 L 0.06,1 Q 0,1 0,0.91 Z"
                    />
                </clipPath>

                <!-- Front frosted pocket silhouette: curved left folder tab -->
                <clipPath :id="frontClipId" clipPathUnits="objectBoundingBox">
                    <path
                        d="M 0,0.10 Q 0,0 0.06,0 L 0.35,0 C 0.42,0 0.45,0.12 0.52,0.12 L 0.94,0.12 Q 1,0.12 1,0.22 L 1,0.90 Q 1,1 0.94,1 L 0.06,1 Q 0,1 0,0.90 Z"
                    />
                </clipPath>
            </defs>
        </svg>

        <!-- Ambient grounded shadow (lifts gently on hover) -->
        <div
            class="pointer-events-none absolute inset-x-3 top-14 bottom-0 rounded-2xl bg-[#0F2922]/12 blur-lg transition-all duration-300 group-hover/folder:bg-[#0F2922]/18 group-hover/folder:blur-xl dark:bg-black/45 dark:group-hover/folder:bg-black/60"
            aria-hidden="true"
        />

        <!-- 1. BACK FOLDER LAYER + FLUID BRAND WAVE ARTWORK -->
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden"
            :style="{ clipPath: `url(#${backClipId})` }"
            aria-hidden="true"
        >
            <svg
                viewBox="0 0 400 260"
                preserveAspectRatio="xMidYMid slice"
                class="h-full w-full transition-transform duration-500 ease-out group-hover/folder:scale-105"
            >
                <defs>
                    <linearGradient
                        :id="waveGradA"
                        x1="0%"
                        y1="0%"
                        x2="100%"
                        y2="100%"
                    >
                        <stop offset="0%" :stop-color="palette.baseStart" />
                        <stop offset="100%" :stop-color="palette.baseEnd" />
                    </linearGradient>
                    <linearGradient
                        :id="waveGradB"
                        x1="0%"
                        y1="100%"
                        x2="100%"
                        y2="0%"
                    >
                        <stop offset="0%" :stop-color="palette.wave1Start" />
                        <stop offset="100%" :stop-color="palette.wave1End" />
                    </linearGradient>
                    <linearGradient
                        :id="waveGradC"
                        x1="0%"
                        y1="0%"
                        x2="100%"
                        y2="80%"
                    >
                        <stop offset="0%" :stop-color="palette.wave2Start" />
                        <stop offset="100%" :stop-color="palette.wave2End" />
                    </linearGradient>
                </defs>

                <!-- Deep rich base -->
                <rect width="400" height="260" :fill="`url(#${waveGradA})`" />

                <!-- Silky organic fluid ribbons echoing the reference artwork -->
                <path
                    d="M -20 150 C 70 40, 175 185, 290 55 C 335 5, 385 15, 425 -10 L 425 270 L -20 270 Z"
                    :fill="`url(#${waveGradB})`"
                    fill-opacity="0.72"
                />
                <path
                    d="M -30 85 C 60 15, 130 135, 235 45 C 310 -18, 365 60, 430 20 L 430 155 C 345 190, 260 105, 165 160 C 90 205, 25 140, -30 175 Z"
                    :fill="`url(#${waveGradC})`"
                    fill-opacity="0.78"
                />
                <path
                    d="M -10 195 C 95 100, 195 215, 315 110 C 355 75, 390 85, 420 65 L 420 270 L -10 270 Z"
                    :fill="palette.wave3"
                    fill-opacity="0.55"
                />
                <path
                    d="M 10 38 C 90 12, 165 78, 255 30 C 315 -2, 360 18, 415 0"
                    fill="none"
                    stroke="#FFFFFF"
                    stroke-opacity="0.28"
                    stroke-width="2"
                />
            </svg>
        </div>

        <!-- 2. TUCKED DOCUMENT SHEET (Archive variant peeks proudly; Files variant rises gently on hover) -->
        <div
            class="pointer-events-none absolute inset-x-4 z-10 overflow-hidden rounded-t-xl border border-surface-200/90 bg-white shadow-md transition-all duration-300 ease-out dark:border-surface-700/80 dark:bg-[#19222C]"
            :class="
                variant === 'archive'
                    ? 'top-1.5 h-32 group-hover/folder:-translate-y-2.5'
                    : 'top-9 h-24 opacity-95 group-hover/folder:-translate-y-3'
            "
        >
            <div class="px-3.5 pt-2.5">
                <slot name="sheet">
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="h-1.5 w-14 rounded-full bg-surface-200 dark:bg-surface-700"
                        />
                        <span
                            class="h-1.5 w-8 rounded-full bg-[#47A389]/40"
                        />
                    </div>
                    <div class="mt-2 space-y-1.5">
                        <span
                            class="block h-1.5 w-4/5 rounded-full bg-surface-100 dark:bg-surface-800"
                        />
                        <span
                            class="block h-1.5 w-3/5 rounded-full bg-surface-100 dark:bg-surface-800"
                        />
                    </div>
                </slot>
            </div>
        </div>

        <!-- 3. FRONT FROSTED GLASS POCKET (Separated visual layer so dropdowns NEVER clip) -->
        <div
            class="relative z-20 mt-10 flex flex-1 flex-col justify-between"
        >
            <!-- Clipped Frosted Acrylic Backdrop + Specular Rim -->
            <div
                class="pointer-events-none absolute inset-0"
                :style="{ clipPath: `url(#${frontClipId})` }"
                aria-hidden="true"
            >
                <!-- Light frosted white / Dark smoked obsidian glass -->
                <div
                    class="h-full w-full bg-gradient-to-b from-white/64 via-white/84 to-white/96 backdrop-blur-xl transition-colors duration-200 dark:from-[#10171F]/70 dark:via-[#0E141B]/88 dark:to-[#0B1016]/96"
                />

                <!-- Subtle inner highlight wash -->
                <div
                    class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/25 to-white/45 dark:via-white/[0.02] dark:to-white/[0.06]"
                />
            </div>

            <!-- Specular curved glass border stroke (pixel-crisp at any card width) -->
            <svg
                viewBox="0 0 100 100"
                preserveAspectRatio="none"
                class="pointer-events-none absolute inset-0 z-10 h-full w-full"
                aria-hidden="true"
            >
                <path
                    d="M 0,10 Q 0,0 6,0 L 35,0 C 42,0 45,12 52,12 L 94,12 Q 100,12 100,22 L 100,90 Q 100,100 94,100 L 6,100 Q 0,100 0,90 Z"
                    fill="none"
                    vector-effect="non-scaling-stroke"
                    stroke-width="1.6"
                    class="stroke-surface-900/12 dark:stroke-white/16"
                />
                <path
                    d="M 0.4,10.3 Q 0.4,0.6 6,0.6 L 34.8,0.6 C 41.6,0.6 44.8,12.5 52,12.5 L 94,12.5 Q 99.6,12.5 99.6,22"
                    fill="none"
                    vector-effect="non-scaling-stroke"
                    stroke-width="1.1"
                    class="stroke-white/90 dark:stroke-white/12"
                />
            </svg>

            <!-- Unclipped Interactive Content Layer -->
            <div class="relative z-20 flex flex-1 flex-col justify-between px-4.5 pt-2.5 pb-4">
                <!-- Left Folder Tab Header + Right Top Slot -->
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 max-w-[42%] pt-0.5">
                        <slot name="tab" />
                    </div>
                    <div class="pt-5">
                        <slot name="top-right" />
                    </div>
                </div>

                <!-- Main Pocket Body -->
                <div class="mt-2 flex-1">
                    <slot />
                </div>

                <!-- Bottom Row: Metadata Left + Sculpted Action Tile Right -->
                <div
                    class="mt-3.5 flex items-center justify-between gap-2 border-t border-surface-900/[0.07] pt-3 dark:border-white/[0.08]"
                >
                    <div class="min-w-0 flex-1">
                        <slot name="footer-left" />
                    </div>
                    <div class="shrink-0">
                        <slot name="footer-right" />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
