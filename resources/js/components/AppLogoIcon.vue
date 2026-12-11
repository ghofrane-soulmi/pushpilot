<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        :class="className"
        v-bind="$attrs"
    >
        <!-- Pushpilot mark: an upward pilot arrow (push to deploy). -->
        <path fill="currentColor" d="M16 3 27 28l-11-6-11 6Z" />
    </svg>
</template>
