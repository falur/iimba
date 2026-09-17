<script setup lang="ts">
import { Type } from '@lucide/vue';
import { Button } from '../../components/ui/button';

// Надпись на холсте. Правится она прямо на холсте по двойному щелчку,
// поэтому в панели остаётся одно действие — добавить.
const props = defineProps<{ onAdd: () => void }>();
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <Button size="sm" @click="props.onAdd()">
            <Type />
            Добавить надпись
        </Button>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Двойной щелчок по надписи на холсте открывает её правку. Шрифт, размер, цвет, начертание
            и выравнивание — в тулбаре над холстом.
        </p>
    </div>
</template>
