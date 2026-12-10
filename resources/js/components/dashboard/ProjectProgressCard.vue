<script setup lang="ts">
import { computed } from 'vue';
import { getIcon } from '@/components/sidebar/icons';
import EmptyState from '@/components/ui/EmptyState.vue';
import { router } from '@inertiajs/vue3';
import projects from '@/routes/projects';
import type { ProjectProgress } from '@/types';

interface Props {
    project_progress: ProjectProgress[];
}

const props = defineProps<Props>();

function navigateToProject(projectId: number): void {
    router.visit(projects.show.url(projectId));
}

function getProgressColor(percent: number): string {
    if (percent >= 80) return 'bg-[#2A6A58] dark:bg-[#47A389]';
    if (percent >= 50) return 'bg-[#47A389]';
    if (percent >= 25) return 'bg-[#FFC107]';
    return 'bg-[#E5A800]';
}

function getProgressBgColor(percent: number): string {
    if (percent >= 80)
        return 'border-[#2A6A58]/30 bg-[#EAF6F2] text-[#1D5E4C] dark:border-[#47A389]/35 dark:bg-[#47A389]/16 dark:text-[#86D9C0]';
    if (percent >= 50)
        return 'border-[#47A389]/30 bg-[#F2FAF7] text-[#1D5E4C] dark:border-[#47A389]/30 dark:bg-[#47A389]/14 dark:text-[#7AD4BA]';
    if (percent >= 25)
        return 'border-[#FFC107]/45 bg-[#FFFDF2] text-[#8A5D00] dark:border-[#FFC107]/30 dark:bg-[#FFC107]/12 dark:text-[#FFD54F]';
    return 'border-dashed border-[#FFC107]/60 bg-[#FFFDF2] text-[#7A5200] dark:border-[#FFC107]/40 dark:bg-[#FFC107]/14 dark:text-[#FFE082]';
}
</script>

<template>
    <section class="card" v-if="project_progress.length > 0">
        <div class="border-b border-surface-200 pb-4 dark:border-surface-800">
            <h2
                class="text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Progres Proyek
            </h2>
        </div>
        <div class="mt-4 space-y-3">
            <div
                v-for="project in project_progress"
                :key="project.id"
                class="card card-hover cursor-pointer p-4"
                @click="navigateToProject(project.id)"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <h3
                                class="truncate font-medium text-surface-900 dark:text-surface-100"
                            >
                                {{ project.name }}
                            </h3>
                            <span
                                class="ml-2 flex-shrink-0 rounded-md border px-2 py-0.5 font-mono text-xs font-semibold tabular-nums"
                                :class="
                                    getProgressBgColor(project.progress_percent)
                                "
                            >
                                {{ project.progress_percent }}%
                            </span>
                        </div>
                        <p
                            v-if="project.description"
                            class="mt-1 truncate text-sm text-surface-500 dark:text-surface-400"
                        >
                            {{ project.description }}
                        </p>
                        <div
                            class="mt-3 h-2 w-full overflow-hidden rounded-full bg-surface-100 dark:bg-surface-800"
                        >
                            <div
                                class="h-full transition-all duration-500 ease-out"
                                :class="
                                    getProgressColor(project.progress_percent)
                                "
                                :style="{
                                    width: `${project.progress_percent}%`,
                                }"
                            />
                        </div>
                        <div
                            class="mt-2 flex items-center justify-between text-xs text-surface-500 dark:text-surface-400"
                        >
                            <span
                                >{{ project.tasks_count || 0 }} tugas
                                total</span
                            >
                            <span
                                >{{
                                    project.completed_tasks_count || 0
                                }}
                                selesai</span
                            >
                        </div>
                    </div>
                    <component
                        :is="getIcon('FolderKanban')"
                        class="h-10 w-10 flex-shrink-0 text-surface-300 dark:text-surface-600"
                    />
                </div>
            </div>
        </div>
    </section>

    <section v-else class="card">
        <div
            class="mb-4 border-b border-surface-200 pb-4 dark:border-surface-800"
        >
            <h2
                class="text-lg font-semibold text-surface-900 dark:text-surface-100"
            >
                Progres Proyek
            </h2>
        </div>
        <EmptyState
            icon="FolderKanban"
            title="Belum ada proyek aktif"
            description="Buat proyek baru untuk mulai melacak progres."
        />
    </section>
</template>
