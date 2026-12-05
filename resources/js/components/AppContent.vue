<script setup lang="ts">
import { computed } from 'vue';
import { SidebarInset } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    variant?: AppVariant;
    class?: string;
};

const props = withDefaults(defineProps<Props>(), {
    variant: 'sidebar',
});
const className = computed(() => props.class);
</script>

<template>
    <!-- id + tabindex: target of the "Skip to content" link (WCAG 2.4.1). -->
    <SidebarInset
        v-if="props.variant === 'sidebar'"
        id="main-content"
        tabindex="-1"
        :class="className"
        class="focus-visible:outline-none"
    >
        <slot />
    </SidebarInset>
    <main
        v-else
        id="main-content"
        tabindex="-1"
        class="mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-4 rounded-xl focus-visible:outline-none"
        :class="className"
    >
        <slot />
    </main>
</template>
