<script setup lang="ts">
import { computed } from 'vue';
import { usePage, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import {
    Users,
    UsersRound,
    FolderKanban,
    ArrowUpRight,
    UserCheck,
} from '@lucide/vue';
import projectsRoute from '@/routes/projects';

defineOptions({
    layout: AppLayout,
});

interface ProjectMember {
    id: number;
    name: string;
    avatar: string | null;
    role: string;
}

interface TeamProject {
    id: number;
    name: string;
    members: ProjectMember[];
}

const page = usePage();
const projects = (page.props.projects as TeamProject[]) ?? [];

function initials(name: string): string {
    return name
        .split(/\s+/)
        .map((word) => word[0] ?? '')
        .slice(0, 2)
        .join('')
        .toUpperCase();
}

const roleColors: Record<string, string> = {
    owner: 'border border-[#47A389]/35 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/18 dark:text-[#86D9C0]',
    manager:
        'border border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#1E1A0E] dark:text-[#FFD54F]',
    developer:
        'border border-surface-200/90 bg-surface-50 text-surface-700 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-200',
    viewer: 'border border-surface-200/80 bg-surface-100/80 text-surface-600 dark:border-surface-700/80 dark:bg-surface-800/70 dark:text-surface-400',
};

const roleLabels: Record<string, string> = {
    owner: 'Project Manager',
    manager: 'Manajer',
    frontend: 'Frontend',
    viewer: 'Peninja',
};

const totalMembersAllocated = computed(() => {
    const uniqueIds = new Set<number>();
    projects.forEach((p) => p.members?.forEach((m) => uniqueIds.add(m.id)));
    return uniqueIds.size;
});
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-6">
        <!-- Header -->
        <PageHeader
            eyebrow="STRUKTUR TIM"
            title="Tim & Alokasi Proyek"
            description="Distribusi anggota tim, struktur kepemilikan, dan peran kolaborator di setiap proyek."
            :icon="UsersRound"
            tone="teal"
        >
            <template #actions>
                <Link
                    :href="projectsRoute.index.url()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-surface-200/90 bg-white px-3 text-xs font-medium text-surface-700 shadow-2xs transition hover:bg-surface-50 dark:border-surface-800 dark:bg-[#11161C] dark:text-surface-200 dark:hover:bg-surface-800"
                >
                    <FolderKanban class="h-3.5 w-3.5 text-surface-400" />
                    <span>Daftar Proyek</span>
                </Link>
            </template>
        </PageHeader>

        <!-- Telemetry Strip -->
        <div
            class="grid grid-cols-1 divide-y divide-surface-200/80 overflow-hidden rounded-xl border border-surface-200/90 bg-white shadow-card sm:grid-cols-3 sm:divide-x sm:divide-y-0 dark:divide-surface-800/80 dark:border-surface-800 dark:bg-[#11161C]"
        >
            <div class="p-4">
                <div
                    class="flex items-center justify-between text-surface-500 dark:text-surface-400"
                >
                    <span
                        class="font-mono text-[11px] font-semibold tracking-wider uppercase"
                        >Total Proyek Tim</span
                    >
                    <FolderKanban
                        class="h-3.5 w-3.5 text-[#35836C] dark:text-[#7AD4BA]"
                    />
                </div>
                <div
                    class="mt-2 font-mono text-2xl font-bold text-surface-900 tabular-nums dark:text-surface-50"
                >
                    {{ projects.length }}
                </div>
                <p
                    class="mt-1 text-[11px] text-surface-500 dark:text-surface-400"
                >
                    Proyek terdaftar dalam workspace
                </p>
            </div>

            <div class="p-4">
                <div
                    class="flex items-center justify-between text-surface-500 dark:text-surface-400"
                >
                    <span
                        class="font-mono text-[11px] font-semibold tracking-wider uppercase"
                        >Kolaborator Unik</span
                    >
                    <Users
                        class="h-3.5 w-3.5 text-[#47A389] dark:text-[#7AD4BA]"
                    />
                </div>
                <div
                    class="mt-2 font-mono text-2xl font-bold text-[#2A6A58] tabular-nums dark:text-[#7AD4BA]"
                >
                    {{ totalMembersAllocated }}
                </div>
                <p
                    class="mt-1 text-[11px] text-surface-500 dark:text-surface-400"
                >
                    Anggota aktif teralokasi
                </p>
            </div>

            <div class="p-4">
                <div
                    class="flex items-center justify-between text-surface-500 dark:text-surface-400"
                >
                    <span
                        class="font-mono text-[11px] font-semibold tracking-wider uppercase"
                        >Rata-rata Tim</span
                    >
                    <UserCheck
                        class="h-3.5 w-3.5 text-[#C98E00] dark:text-[#FFD54F]"
                    />
                </div>
                <div
                    class="mt-2 font-mono text-2xl font-bold text-surface-900 tabular-nums dark:text-surface-50"
                >
                    {{
                        projects.length
                            ? (
                                  projects.reduce(
                                      (acc, p) => acc + p.members.length,
                                      0,
                                  ) / projects.length
                              ).toFixed(1)
                            : 0
                    }}
                </div>
                <p
                    class="mt-1 text-[11px] text-surface-500 dark:text-surface-400"
                >
                    Anggota per proyek
                </p>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-if="projects.length === 0"
            class="rounded-xl border border-dashed border-surface-300 bg-white px-6 py-16 text-center shadow-card dark:border-surface-700 dark:bg-[#11161C]"
        >
            <span
                class="mx-auto grid h-11 w-11 place-items-center rounded-lg border border-surface-200/80 bg-surface-50 text-surface-500 dark:border-surface-700 dark:bg-surface-800 dark:text-surface-400"
            >
                <Users class="h-5 w-5" />
            </span>
            <h2
                class="mt-3 text-base font-bold text-surface-900 dark:text-surface-100"
            >
                Belum ada proyek aktif
            </h2>
            <p
                class="mx-auto mt-1 max-w-sm text-xs text-surface-500 dark:text-surface-400"
            >
                Buat proyek terlebih dahulu di halaman Proyek untuk mulai
                menyusun tim kerja.
            </p>
        </div>

        <!-- Project Teams Grid -->
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="project in projects"
                :key="project.id"
                class="group flex flex-col justify-between rounded-xl border border-surface-200/90 bg-white p-5 shadow-card transition-all duration-180 hover:-translate-y-0.5 hover:border-surface-300 hover:shadow-panel dark:border-surface-800 dark:bg-[#11161C] dark:hover:border-surface-700"
            >
                <div>
                    <!-- Card Top -->
                    <div class="mb-3 flex items-start justify-between gap-2">
                        <Link
                            :href="
                                projectsRoute.show.url({ project: project.id })
                            "
                            class="line-clamp-1 text-sm font-bold text-surface-900 transition-colors hover:text-[#2A6A58] dark:text-surface-100 dark:hover:text-[#7AD4BA]"
                        >
                            {{ project.name }}
                        </Link>
                        <span
                            class="inline-flex shrink-0 items-center rounded-md border border-surface-200/90 bg-surface-50 px-2 py-0.5 font-mono text-[10px] font-semibold text-surface-600 tabular-nums dark:border-surface-700 dark:bg-surface-800 dark:text-surface-300"
                        >
                            {{ project.members.length }} anggota
                        </span>
                    </div>

                    <!-- Developers List -->
                    <div
                        v-if="project.members.length > 0"
                        class="divide-y divide-surface-100 dark:divide-surface-800/60"
                    >
                        <div
                            v-for="developer in project.members"
                            :key="developer.id"
                            class="flex items-center justify-between py-2 first:pt-0 last:pb-0"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <Avatar
                                    :initials="initials(developer.name)"
                                    :src="developer.avatar"
                                    :alt="developer.name"
                                    size="sm"
                                />
                                <span
                                    class="truncate text-xs font-medium text-surface-800 dark:text-surface-200"
                                >
                                    {{ developer.name }}
                                </span>
                            </div>

                            <span
                                class="shrink-0 rounded-md px-2 py-0.5 text-[10px] font-semibold"
                                :class="
                                    roleColors[developer.role] ||
                                    roleColors.developer
                                "
                            >
                                {{
                                    roleLabels[developer.role] ?? developer.role
                                }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-else
                        class="py-4 text-center text-xs text-surface-500 italic dark:text-surface-400"
                    >
                        Belum ada anggota yang ditugaskan.
                    </div>
                </div>

                <!-- Card Footer Link -->
                <div
                    class="mt-4 flex justify-end border-t border-surface-100 pt-3 dark:border-surface-800/60"
                >
                    <Link
                        :href="projectsRoute.show.url({ project: project.id })"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-[#2A6A58] transition hover:text-[#1D5E4C] dark:text-[#7AD4BA] dark:hover:text-[#86D9C0]"
                    >
                        <span>Kelola Anggota</span>
                        <ArrowUpRight class="h-3.5 w-3.5" />
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
