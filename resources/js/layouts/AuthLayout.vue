<script setup lang="ts">
import ToastContainer from '@/components/ui/ToastContainer.vue';
</script>

<template>
    <div
        class="relative min-h-screen w-full overflow-hidden bg-[#ffffff] select-none"
    >
        <!-- Brand Curved Backdrop (#47A389 + #FFFFFF + #FFC107 accent) -->
        <div
            class="pointer-events-none absolute inset-0 overflow-hidden"
            aria-hidden="true"
        >
            <svg
                class="h-full w-full"
                viewBox="0 0 1440 900"
                preserveAspectRatio="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <defs>
                    <linearGradient
                        id="auth-brand-wave"
                        x1="0%"
                        y1="0%"
                        x2="100%"
                        y2="100%"
                    >
                        <stop offset="0%" stop-color="#3c9279" />
                        <stop offset="52%" stop-color="#47a389" />
                        <stop offset="100%" stop-color="#53b096" />
                    </linearGradient>
                    <linearGradient
                        id="auth-gold-arc"
                        x1="0%"
                        y1="100%"
                        x2="100%"
                        y2="0%"
                    >
                        <stop
                            offset="0%"
                            stop-color="#ffc107"
                            stop-opacity="0"
                        />
                        <stop
                            offset="32%"
                            stop-color="#ffc107"
                            stop-opacity="0.58"
                        />
                        <stop
                            offset="72%"
                            stop-color="#ffc107"
                            stop-opacity="0.3"
                        />
                        <stop
                            offset="100%"
                            stop-color="#ffc107"
                            stop-opacity="0"
                        />
                    </linearGradient>
                </defs>

                <!-- Soft Secondary Wave Echo -->
                <path
                    d="M0,0 L1440,0 L1440,114 Q820,210 52,900 L0,900 Z"
                    fill="#47a389"
                    fill-opacity="0.1"
                />

                <!-- Primary Curved Plane (#47A389) — tuned so left copy stays fully on teal -->
                <path
                    d="M0,0 L1440,0 L1440,88 Q800,175 0,900 Z"
                    fill="url(#auth-brand-wave)"
                />

                <!-- Delicate Gold Accent Arc Along Curve Ridge (#FFC107) -->
                <path
                    d="M1440,88 Q800,175 0,900"
                    fill="none"
                    stroke="url(#auth-gold-arc)"
                    stroke-width="2.5"
                />
            </svg>

            <!-- Soft Breathing Ambient Highlight over Teal Plane -->
            <div
                class="auth-glow-teal-soft absolute -top-24 -left-24 h-[520px] w-[520px] rounded-full sm:h-[680px] sm:w-[680px]"
            />

            <!-- Subtle Architectural Grid Masked to Top-Left Area -->
            <div
                class="auth-grid-pattern absolute inset-0 [mask-image:radial-gradient(ellipse_56%_52%_at_22%_20%,#000_25%,transparent_100%)] opacity-55"
            />

            <!-- Micro-Illustration 1: Top-Left Geometric Dot Matrix & Gold Spark -->
            <svg
                class="auth-micro-float-a absolute top-5 left-5 hidden h-18 w-22 opacity-55 sm:block xl:top-7 xl:left-8"
                viewBox="0 0 96 80"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <g fill="#ffffff" fill-opacity="0.38">
                    <circle cx="8" cy="8" r="2" />
                    <circle cx="24" cy="8" r="2" />
                    <circle cx="40" cy="8" r="2" />
                    <circle cx="56" cy="8" r="2" />
                    <circle cx="8" cy="24" r="2" />
                    <circle cx="24" cy="24" r="2" />
                    <circle cx="40" cy="24" r="2" />
                    <circle cx="8" cy="40" r="2" />
                    <circle cx="24" cy="40" r="2" />
                </g>
                <path
                    d="M78 16L80.2 21.8L86 24L80.2 26.2L78 32L75.8 26.2L70 24L75.8 21.8L78 16Z"
                    fill="#ffc107"
                    fill-opacity="0.9"
                />
            </svg>

            <!-- Micro-Illustration 2: Upper-Center Mini Floating Task Check Card (Wide Screens) -->
            <svg
                class="auth-micro-float-b absolute top-6 left-[48%] hidden h-14 w-28 -translate-x-1/2 opacity-85 xl:block"
                viewBox="0 0 112 64"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <rect
                    x="2"
                    y="10"
                    width="88"
                    height="44"
                    rx="12"
                    fill="#ffffff"
                    fill-opacity="0.14"
                    stroke="#ffffff"
                    stroke-opacity="0.28"
                    stroke-width="1.2"
                />
                <circle
                    cx="22"
                    cy="32"
                    r="8"
                    fill="#ffc107"
                    fill-opacity="0.95"
                />
                <path
                    d="M18.8 32.1L21 34.3L25.4 29.8"
                    stroke="#1c3d34"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <rect
                    x="37"
                    y="25"
                    width="38"
                    height="4.5"
                    rx="2.25"
                    fill="#ffffff"
                    fill-opacity="0.75"
                />
                <rect
                    x="37"
                    y="34"
                    width="24"
                    height="4"
                    rx="2"
                    fill="#ffffff"
                    fill-opacity="0.42"
                />
                <circle
                    cx="102"
                    cy="14"
                    r="3"
                    fill="#ffc107"
                    fill-opacity="0.75"
                />
            </svg>

            <!-- Micro-Illustration 3: Top-Right Crisp Mini Ring & Gold Spark -->
            <svg
                class="auth-micro-float-a absolute top-5 right-5 hidden h-16 w-16 md:block xl:top-7 xl:right-8"
                viewBox="0 0 80 80"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <circle
                    cx="46"
                    cy="38"
                    r="19"
                    stroke="#ffffff"
                    stroke-opacity="0.28"
                    stroke-width="1.5"
                    stroke-dasharray="4 5"
                />
                <circle
                    cx="46"
                    cy="38"
                    r="8"
                    fill="#47a389"
                    fill-opacity="0.14"
                />
                <path
                    d="M22 18L23.8 22.7L28.5 24.5L23.8 26.3L22 31L20.2 26.3L15.5 24.5L20.2 22.7L22 18Z"
                    fill="#ffc107"
                />
                <circle
                    cx="62"
                    cy="58"
                    r="3.2"
                    fill="#47a389"
                    fill-opacity="0.35"
                />
            </svg>

            <!-- Micro-Illustration 4: Bottom-Left Subtle Floating Diamond & Accent Arc -->
            <svg
                class="auth-micro-float-b absolute bottom-5 left-5 hidden h-16 w-20 sm:block xl:bottom-7 xl:left-8"
                viewBox="0 0 96 80"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <path
                    d="M8 62C18 42 40 32 62 36"
                    stroke="#ffffff"
                    stroke-opacity="0.32"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-dasharray="3 6"
                />
                <rect
                    x="62"
                    y="22"
                    width="10"
                    height="10"
                    rx="2.5"
                    transform="rotate(45 62 22)"
                    fill="#ffc107"
                    fill-opacity="0.9"
                />
                <circle
                    cx="26"
                    cy="64"
                    r="4.5"
                    stroke="#ffffff"
                    stroke-opacity="0.45"
                    stroke-width="1.6"
                />
            </svg>

            <!-- Micro-Illustration 5: Bottom-Right Subtle Workspace Progress Motif -->
            <svg
                class="auth-micro-float-a absolute right-4 bottom-4 hidden h-24 w-32 md:block xl:right-8 xl:bottom-6 xl:h-28 xl:w-36"
                viewBox="0 0 160 128"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
            >
                <circle
                    cx="132"
                    cy="104"
                    r="50"
                    fill="#47a389"
                    fill-opacity="0.06"
                />
                <circle
                    cx="132"
                    cy="104"
                    r="34"
                    stroke="#47a389"
                    stroke-opacity="0.14"
                    stroke-width="1.4"
                    stroke-dasharray="5 5"
                />
                <!-- Subtle Mini Kanban Bars -->
                <rect
                    x="36"
                    y="66"
                    width="74"
                    height="44"
                    rx="12"
                    fill="#ffffff"
                    stroke="#47a389"
                    stroke-opacity="0.22"
                    stroke-width="1.2"
                />
                <rect
                    x="48"
                    y="78"
                    width="22"
                    height="5"
                    rx="2.5"
                    fill="#47a389"
                    fill-opacity="0.5"
                />
                <rect
                    x="74"
                    y="78"
                    width="14"
                    height="5"
                    rx="2.5"
                    fill="#ffc107"
                    fill-opacity="0.9"
                />
                <rect
                    x="48"
                    y="89"
                    width="50"
                    height="4.5"
                    rx="2.25"
                    fill="#47a389"
                    fill-opacity="0.18"
                />
                <rect
                    x="48"
                    y="98"
                    width="34"
                    height="4.5"
                    rx="2.25"
                    fill="#47a389"
                    fill-opacity="0.12"
                />
                <!-- Tiny Floating Gold Spark -->
                <path
                    d="M24 52L25.6 56.2L29.8 57.8L25.6 59.4L24 63.6L22.4 59.4L18.2 57.8L22.4 56.2L24 52Z"
                    fill="#ffc107"
                    fill-opacity="0.9"
                />
            </svg>
        </div>

        <!-- Main Centered Stage: Balanced Left Illustration + Right Auth Card -->
        <div
            class="relative z-10 mx-auto flex min-h-screen w-full max-w-[1080px] flex-col items-center justify-center gap-8 px-5 py-8 sm:px-8 lg:flex-row lg:items-center lg:justify-between lg:gap-12 xl:gap-16"
        >
            <!-- Left: Editorial Intro & Team Illustration (Desktop) -->
            <section
                class="auth-enter-stage hidden min-w-0 flex-1 flex-col items-start lg:flex"
                aria-hidden="true"
            >
                <div class="flex items-center gap-2.5">
                    <span class="h-0.5 w-7 rounded-full bg-[#ffc107]" />
                    <span
                        class="font-mono text-[11px] font-semibold tracking-[0.16em] text-white/95 uppercase"
                    >
                        Dijital Code Workspace
                    </span>
                </div>

                <h2
                    class="mt-3 max-w-[440px] text-2xl leading-[1.2] font-bold tracking-tight text-balance text-white drop-shadow-[0_1px_2px_rgba(0,0,0,0.1)] xl:text-[30px]"
                >
                    Kolaborasi tim lebih terarah dalam satu ruang kerja proyek.
                </h2>

                <p
                    class="mt-2.5 max-w-[410px] text-sm leading-relaxed text-white/90"
                >
                    Pantau progres tugas, kelola penugasan lintas tim, dan jaga
                    ketepatan jadwal secara real-time.
                </p>

                <!-- Transparent Team Illustration with Grounding Shadow -->
                <div
                    class="relative mt-6 w-full max-w-[490px] xl:max-w-[510px]"
                >
                    <img
                        src="/images/auth-illustration.png"
                        alt="Ilustrasi kolaborasi tim Dijital Code"
                        class="auth-float-gentle relative z-10 h-auto w-full object-contain drop-shadow-[0_18px_32px_rgba(32,90,74,0.2)]"
                    />
                    <div
                        class="pointer-events-none mx-auto -mt-3 h-5 w-3/4 rounded-full bg-[#2a6e5b]/16 blur-lg"
                    />
                </div>
            </section>

            <!-- Right (or Centered on Mobile): Auth Card Slot -->
            <div class="flex w-full max-w-[424px] shrink-0 justify-center">
                <slot />
            </div>
        </div>

        <ToastContainer />
    </div>
</template>
