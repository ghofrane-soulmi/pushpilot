<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { activity } from '@/routes';
import { show as showProject } from '@/routes/projects';

type Entry = {
    id: number;
    action: string;
    description: string;
    user: string | null;
    project: { id: number; name: string } | null;
    created_at: string | null;
};

const props = defineProps<{
    activities: {
        data: Entry[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
    filters: { project: number | null; user: number | null };
    projects: { id: number; name: string }[];
    users: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Activity', href: activity() }],
    },
});

function filter(key: 'project' | 'user', value: string): void {
    const query: Record<string, string> = {};
    const next = {
        ...props.filters,
        [key]: value === '' ? null : Number(value),
    };

    if (next.project !== null) {
        query.project = String(next.project);
    }

    if (next.user !== null) {
        query.user = String(next.user);
    }

    router.get(
        activity.url({ query }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head title="Activity" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            title="Activity"
            description="Who did what, and when. Secret values are never recorded."
        />

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="filter-project">Project</Label>
                <select
                    id="filter-project"
                    :class="selectClass"
                    :value="filters.project ?? ''"
                    @change="
                        filter(
                            'project',
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                >
                    <option value="">All projects</option>
                    <option
                        v-for="project in projects"
                        :key="project.id"
                        :value="project.id"
                    >
                        {{ project.name }}
                    </option>
                </select>
            </div>
            <div class="grid gap-2">
                <Label for="filter-user">User</Label>
                <select
                    id="filter-user"
                    :class="selectClass"
                    :value="filters.user ?? ''"
                    @change="
                        filter(
                            'user',
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                >
                    <option value="">Everyone</option>
                    <option
                        v-for="user in users"
                        :key="user.id"
                        :value="user.id"
                    >
                        {{ user.name }}
                    </option>
                </select>
            </div>
        </div>

        <p
            v-if="activities.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            Nothing recorded yet.
        </p>

        <ol v-else class="divide-y rounded-md border" data-test="activity">
            <li
                v-for="entry in activities.data"
                :key="entry.id"
                class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3 text-sm"
            >
                <span class="min-w-0 flex-1">{{ entry.description }}</span>
                <span class="text-muted-foreground">{{
                    entry.user ?? 'GitHub'
                }}</span>
                <Link
                    v-if="entry.project"
                    :href="showProject(entry.project.id)"
                    class="text-muted-foreground underline-offset-4 hover:underline"
                >
                    {{ entry.project.name }}
                </Link>
                <time
                    v-if="entry.created_at"
                    :datetime="entry.created_at"
                    class="text-muted-foreground tabular-nums"
                >
                    {{ new Date(entry.created_at).toLocaleString() }}
                </time>
            </li>
        </ol>

        <nav
            v-if="activities.prev_page_url || activities.next_page_url"
            class="flex gap-2"
            aria-label="Activity pages"
        >
            <Button
                v-if="activities.prev_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="activities.prev_page_url" preserve-scroll
                    >Newer</Link
                >
            </Button>
            <Button
                v-if="activities.next_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="activities.next_page_url" preserve-scroll
                    >Older</Link
                >
            </Button>
        </nav>
    </div>
</template>
