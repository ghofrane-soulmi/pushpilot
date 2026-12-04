<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { History } from '@lucide/vue';
import { ref } from 'vue';
import ProjectReleaseController from '@/actions/App/Http/Controllers/ProjectReleaseController';
import Heading from '@/components/Heading.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { show as showDeployment } from '@/routes/deployments';
import { index, show } from '@/routes/projects';
import { index as releasesIndex } from '@/routes/projects/releases';
import type { ProjectDetails } from '@/types';

type Release = {
    name: string;
    live: boolean;
    created_at: string | null;
    deployment: {
        id: number;
        commit_hash: string | null;
        commit_message: string | null;
        commit_author: string | null;
    } | null;
};

const props = defineProps<{
    project: ProjectDetails;
    releases: Release[];
    error: string | null;
}>();

defineOptions({
    layout: (props: { project: ProjectDetails }) => ({
        breadcrumbs: [
            { title: 'Projects', href: index() },
            { title: props.project.name, href: show(props.project.id) },
            { title: 'Releases', href: releasesIndex(props.project.id) },
        ],
    }),
});

const target = ref<Release | null>(null);
const rollback = useForm({});

function confirmRollback(): void {
    if (target.value === null) {
        return;
    }

    rollback.submit(
        ProjectReleaseController.rollback({
            project: props.project.id,
            release: target.value.name,
        }),
    );
}
</script>

<template>
    <Head :title="`${project.name} releases`" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            :title="project.name"
            :description="`${project.repository_url} @ ${project.branch}`"
        />

        <ProjectNav :project-id="project.id" current="releases" />

        <p class="text-sm text-muted-foreground">
            Releases still on the server, newest first. Rolling back switches
            <code>current</code> to an older release in a few seconds; it
            restores code only, not the database.
        </p>

        <Alert v-if="error" variant="destructive" role="status">
            <AlertTitle>Releases unavailable</AlertTitle>
            <AlertDescription>{{ error }}</AlertDescription>
        </Alert>

        <p
            v-else-if="releases.length === 0"
            class="text-sm text-muted-foreground"
        >
            No releases yet. Deploy the project to create the first one.
        </p>

        <ul v-else class="divide-y rounded-md border" data-test="releases">
            <li
                v-for="release in releases"
                :key="release.name"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm"
            >
                <span class="font-mono text-xs">{{ release.name }}</span>
                <Badge v-if="release.live" variant="secondary">Live</Badge>
                <span class="min-w-0 flex-1 truncate">
                    <template v-if="release.deployment">
                        <span class="font-mono text-xs">{{
                            release.deployment.commit_hash?.slice(0, 7)
                        }}</span>
                        {{ release.deployment.commit_message }}
                        <span
                            v-if="release.deployment.commit_author"
                            class="text-muted-foreground"
                        >
                            · {{ release.deployment.commit_author }}
                        </span>
                    </template>
                    <span v-else class="text-muted-foreground"
                        >Unknown commit</span
                    >
                </span>
                <span class="text-muted-foreground">
                    {{
                        release.created_at
                            ? new Date(release.created_at).toLocaleString()
                            : ''
                    }}
                </span>
                <Link
                    v-if="release.deployment"
                    :href="showDeployment(release.deployment.id)"
                    class="text-sm underline underline-offset-4"
                >
                    Log
                </Link>
                <Button
                    v-if="!release.live"
                    variant="outline"
                    size="sm"
                    :data-test="`rollback-${release.name}`"
                    @click="target = release"
                >
                    <History class="size-4" /> Roll back to this
                </Button>
            </li>
        </ul>

        <Dialog
            :open="target !== null"
            @update:open="(open) => !open && (target = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Roll back to release {{ target?.name }}?</DialogTitle
                    >
                    <DialogDescription>
                        The live site switches to this release and PHP-FPM is
                        reloaded. Database changes made by newer releases are
                        not undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        :disabled="rollback.processing"
                        data-test="confirm-rollback"
                        @click="confirmRollback"
                    >
                        <Spinner v-if="rollback.processing" />
                        Roll back
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
