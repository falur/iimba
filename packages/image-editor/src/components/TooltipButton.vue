<script setup lang="ts">
import { Button } from './ui/button';
import type { ButtonVariants } from './ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from './ui/tooltip';
import { useEditorSession } from '../composables/use-editor-session';

defineOptions({ inheritAttrs: false });
withDefaults(
    defineProps<{
        title: string;
        disabled?: boolean;
        variant?: ButtonVariants['variant'];
        size?: ButtonVariants['size'];
    }>(),
    { variant: 'ghost', size: 'icon-sm' },
);

const session = useEditorSession();
</script>

<template>
    <Tooltip>
        <TooltipTrigger as-child>
            <span v-if="disabled" class="inline-flex shrink-0" tabindex="0" :aria-label="title">
                <Button
                    v-bind="$attrs"
                    class="min-h-11 min-w-11 md:min-h-0 md:min-w-0"
                    :variant="variant"
                    :size="size"
                    :disabled="disabled"
                    :aria-label="title"
                >
                    <slot />
                </Button>
            </span>
            <Button
                v-else
                v-bind="$attrs"
                class="min-h-11 min-w-11 md:min-h-0 md:min-w-0"
                :variant="variant"
                :size="size"
                :aria-label="title"
            >
                <slot />
            </Button>
        </TooltipTrigger>
        <TooltipContent :portal-target="session.fullscreenTarget.value">{{ title }}</TooltipContent>
    </Tooltip>
</template>
