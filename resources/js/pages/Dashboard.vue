<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { FolderGit2, Plus } from '@lucide/vue';
import DeploymentStatusBadge from '@/components/deployments/DeploymentStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import ServerStatusBadge from '@/components/servers/ServerStatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { show as showDeployment } from '@/routes/deployments';
import {
    create as createProject,
    show as showProject,
} from '@/routes/projects';
import { show as showServer } from '@/routes/servers';
import { formatDuration } from '@/types';
import type { Deployment, DeploymentStatus, ServerStatus } from '@/types';

defineProps<{
    projects: {
        id: number;
        name: string;
        branch: string;
        server: string;
        initialized: boolean;
        live_release: string | null;
        live_commit: string | null;
        last_deployment: {
            id: number;
            status: DeploymentStatus;
            created_at: string | null;
        } | null;
    }[];
    recentDeployments: (Deployment & {
        project: { id: number; name: string };
    })[];
    servers: {
        id: number;
        name: string;
        status: ServerStatus;
        last_checked_at: string | null;
    }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});

// DSH-2: refresh the cards and the feed whenever a deployment changes.
useEcho('projects', '.updated', () => {
    router.reload({ only: ['projects', 'recentDeployments'] });
});

function when(iso: string | null): string {
    return iso ? new Date(iso).toLocaleString() : '';
}
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-8 p-4">
        <section aria-labelledby="projects-heading" class="flex flex-col gap-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h2
                    id="projects-heading"
                    class="text-xl font-semibold tracking-tight"
                >
                    Projects
                </h2>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="createProject()"
                        ><Plus class="size-4" /> New project</Link
                    >
                </Button>
            </div>

            <div
                v-if="projects.length === 0"
                class="flex flex-col items-center gap-3 rounded-xl border border-dashed p-10 text-center"
            >
                <FolderGit2
                    class="size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="font-medium">Nothing to deploy yet</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    Add a server, then a project. Pushpilot will deploy it with
                    zero downtime.
                </p>
            </div>

            <ul
                v-else
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                data-test="dashboard-projects"
            >
                <li
                    v-for="project in projects"
                    :key="project.id"
                    class="flex flex-col gap-3 rounded-xl border p-4"
                >
                    <div class="flex items-start justify-between gap-2">
                        <Link
                            :href="showProject(project.id)"
                            class="font-medium underline-offset-4 hover:underline focus-visible:underline"
                        >
                            {{ project.name }}
                        </Link>
                        <DeploymentStatusBadge
                            v-if="project.last_deployment"
                            :status="project.last_deployment.status"
                        />
                        <Badge v-else variant="outline">{{
                            project.initialized
                                ? 'Not deployed'
                                : 'Not initialized'
                        }}</Badge>
                    </div>
                    <dl
                        class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm"
                    >
                        <dt class="text-muted-foreground">Server</dt>
                        <dd>{{ project.server }}</dd>
                        <dt class="text-muted-foreground">Branch</dt>
                        <dd class="font-mono text-xs leading-5">
                            {{ project.branch }}
                        </dd>
                        <dt class="text-muted-foreground">Live</dt>
                        <dd class="font-mono text-xs leading-5">
                            {{
                                project.live_release
                                    ? `${project.live_release} · ${project.live_commit ?? '?'}`
                                    : '–'
                            }}
                        </dd>
                        <dt class="text-muted-foreground">Last deploy</dt>
                        <dd>
                            <Link
                                v-if="project.last_deployment"
                                :href="
                                    showDeployment(project.last_deployment.id)
                                "
                                class="underline-offset-4 hover:underline"
                            >
                                {{ when(project.last_deployment.created_at) }}
                            </Link>
                            <span v-else>–</span>
                        </dd>
                    </dl>
                </li>
            </ul>
        </section>

        <div class="grid gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <section
                aria-label="Recent deployments"
                class="flex min-w-0 flex-col gap-4"
            >
                <Heading
                    variant="small"
                    title="Recent deployments"
                    description="Updates live."
                />
                <p
                    v-if="recentDeployments.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No deployments yet.
                </p>
                <ul
                    v-else
                    class="divide-y rounded-md border"
                    aria-live="polite"
                    data-test="recent-deployments"
                >
                    <li
                        v-for="deployment in recentDeployments"
                        :key="deployment.id"
                    >
                        <Link
                            :href="showDeployment(deployment.id)"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm hover:bg-muted/40 focus-visible:bg-muted/40"
                        >
                            <DeploymentStatusBadge
                                :status="deployment.status"
                            />
                            <span class="font-medium">{{
                                deployment.project.name
                            }}</span>
                            <span
                                class="min-w-0 flex-1 truncate text-muted-foreground"
                            >
                                {{
                                    deployment.type === 'rollback'
                                        ? 'Rollback'
                                        : (deployment.commit_message ??
                                          'Waiting for commit details')
                                }}
                            </span>
                            <span class="text-muted-foreground tabular-nums">{{
                                formatDuration(deployment.duration)
                            }}</span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section
                aria-label="Servers"
                class="flex min-w-0 flex-col gap-4"
            >
                <Heading
                    variant="small"
                    title="Servers"
                    description="From the last connection test or check."
                />
                <p
                    v-if="servers.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No servers yet.
                </p>
                <ul
                    v-else
                    class="divide-y rounded-md border"
                    data-test="dashboard-servers"
                >
                    <li
                        v-for="server in servers"
                        :key="server.id"
                        class="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                    >
                        <Link
                            :href="showServer(server.id)"
                            class="font-medium underline-offset-4 hover:underline"
                            >{{ server.name }}</Link
                        >
                        <ServerStatusBadge
                            :status="server.status"
                            :last-checked-at="server.last_checked_at"
                        />
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
