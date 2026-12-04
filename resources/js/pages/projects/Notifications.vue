<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { BellRing, Send, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import ProjectNotificationController from '@/actions/App/Http/Controllers/ProjectNotificationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProjectNav from '@/components/projects/ProjectNav.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index, show } from '@/routes/projects';
import { index as notificationsIndex } from '@/routes/projects/notifications';
import type { ProjectDetails } from '@/types';

type Option = { value: string; label: string };

const props = defineProps<{
    project: ProjectDetails;
    channels: {
        id: number;
        type: string;
        type_label: string;
        target: string;
        events: string[];
    }[];
    channelTypes: (Option & { hint: string })[];
    events: Option[];
}>();

defineOptions({
    layout: (props: { project: ProjectDetails }) => ({
        breadcrumbs: [
            { title: 'Projects', href: index() },
            { title: props.project.name, href: show(props.project.id) },
            {
                title: 'Notifications',
                href: notificationsIndex(props.project.id),
            },
        ],
    }),
});

const form = useForm({
    type: 'discord',
    target: '',
    events: ['succeeded', 'failed', 'rolled_back'] as string[],
});

const hint = computed(
    () =>
        props.channelTypes.find((type) => type.value === form.type)?.hint ?? '',
);

function toggleEvent(value: string, checked: boolean): void {
    form.events = checked
        ? [...form.events, value]
        : form.events.filter((event) => event !== value);
}

function addChannel(): void {
    form.submit(ProjectNotificationController.store(props.project.id), {
        preserveScroll: true,
        onSuccess: () => form.reset('target'),
    });
}

function sendTest(channelId: number): void {
    router.visit(
        ProjectNotificationController.test({
            project: props.project.id,
            channel: channelId,
        }),
        {
            preserveScroll: true,
        },
    );
}

function remove(channelId: number): void {
    router.visit(
        ProjectNotificationController.destroy({
            project: props.project.id,
            channel: channelId,
        }),
        {
            preserveScroll: true,
        },
    );
}

function eventLabel(value: string): string {
    return props.events.find((event) => event.value === value)?.label ?? value;
}

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head :title="`${project.name} notifications`" />

    <div class="flex max-w-4xl flex-col gap-6 p-4">
        <Heading
            :title="project.name"
            :description="`${project.repository_url} @ ${project.branch}`"
        />

        <ProjectNav :project-id="project.id" current="notifications" />

        <Card>
            <CardHeader>
                <CardTitle>Channels</CardTitle>
                <CardDescription>
                    Where Pushpilot reports this project's deployments. Webhook
                    URLs are stored encrypted and only shown masked.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <p
                    v-if="channels.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    No channels yet.
                </p>
                <ul
                    v-else
                    class="divide-y rounded-md border"
                    data-test="channels"
                >
                    <li
                        v-for="channel in channels"
                        :key="channel.id"
                        class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm"
                    >
                        <BellRing
                            class="size-4 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{
                            channel.type_label
                        }}</span>
                        <code
                            class="min-w-0 flex-1 truncate font-mono text-xs text-muted-foreground"
                            >{{ channel.target }}</code
                        >
                        <span class="text-muted-foreground">{{
                            channel.events.map(eventLabel).join(', ')
                        }}</span>
                        <span class="flex gap-1">
                            <Button
                                variant="outline"
                                size="sm"
                                :data-test="`test-channel-${channel.id}`"
                                @click="sendTest(channel.id)"
                            >
                                <Send class="size-4" /> Send test
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="`Remove ${channel.type_label} channel`"
                                @click="remove(channel.id)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>Add a channel</CardTitle>
            </CardHeader>
            <CardContent>
                <form class="grid gap-4" @submit.prevent="addChannel">
                    <div class="grid gap-4 sm:grid-cols-[10rem_minmax(0,1fr)]">
                        <div class="grid gap-2">
                            <Label for="channel-type">Type</Label>
                            <select
                                id="channel-type"
                                v-model="form.type"
                                :class="selectClass"
                            >
                                <option
                                    v-for="type in channelTypes"
                                    :key="type.value"
                                    :value="type.value"
                                >
                                    {{ type.label }}
                                </option>
                            </select>
                        </div>
                        <div class="grid gap-2">
                            <Label for="channel-target">{{
                                form.type === 'mail'
                                    ? 'Email address'
                                    : 'Webhook URL'
                            }}</Label>
                            <Input
                                id="channel-target"
                                v-model="form.target"
                                :type="form.type === 'mail' ? 'email' : 'url'"
                                autocomplete="off"
                                spellcheck="false"
                                required
                                aria-describedby="channel-target-hint"
                            />
                            <p
                                id="channel-target-hint"
                                class="text-sm text-muted-foreground"
                            >
                                {{ hint }}
                            </p>
                            <InputError :message="form.errors.target" />
                        </div>
                    </div>

                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-medium">
                            Notify me when
                        </legend>
                        <div class="flex flex-wrap gap-x-6 gap-y-2">
                            <label
                                v-for="event in events"
                                :key="event.value"
                                class="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    :model-value="
                                        form.events.includes(event.value)
                                    "
                                    @update:model-value="
                                        toggleEvent(
                                            event.value,
                                            $event === true,
                                        )
                                    "
                                />
                                {{ event.label }}
                            </label>
                        </div>
                        <InputError :message="form.errors.events" />
                    </fieldset>

                    <div>
                        <Button
                            type="submit"
                            :disabled="form.processing"
                            data-test="add-channel"
                        >
                            <Spinner v-if="form.processing" />
                            Add channel
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
