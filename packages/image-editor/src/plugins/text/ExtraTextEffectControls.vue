<script setup lang="ts">
import EffectSlider from '../../components/EffectSlider.vue';
import type { TextEffects } from './text-data';
defineProps<{ effect: keyof TextEffects; effects: TextEffects }>();
const emit = defineEmits<{
    change: [changes: Partial<TextEffects>];
    start: [];
    end: [];
}>();
</script>
<template>
    <template v-if="effect === 'hollowEnabled'">
        <label class="flex items-center justify-between text-xs">
            Цвет контура<input
                type="color"
                aria-label="Цвет контура"
                :value="effects.hollowColor"
                @input="emit('change', { hollowColor: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Толщина контура"
            :model-value="effects.hollowWidth"
            :min="1"
            :max="30"
            @update:model-value="emit('change', { hollowWidth: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
    <template v-if="effect === 'glowEnabled'">
        <label class="flex items-center justify-between text-xs">
            Цвет подсветки<input
                type="color"
                aria-label="Цвет подсветки"
                :value="effects.glowColor"
                @input="emit('change', { glowColor: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Радиус подсветки"
            :model-value="effects.glowBlur"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { glowBlur: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Непрозрачность подсветки, %"
            :model-value="Math.round(effects.glowOpacity * 100)"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { glowOpacity: $event / 100 })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
    <template v-if="effect === 'echoEnabled'">
        <label class="flex items-center justify-between text-xs">
            Цвет эха<input
                type="color"
                aria-label="Цвет эха"
                :value="effects.echoColor"
                @input="emit('change', { echoColor: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Количество копий"
            :model-value="effects.echoCount"
            :min="1"
            :max="8"
            @update:model-value="emit('change', { echoCount: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Шаг эха"
            :model-value="effects.echoDistance"
            :min="0"
            :max="60"
            @update:model-value="emit('change', { echoDistance: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Направление эха, °"
            :model-value="effects.echoAngle"
            :min="-180"
            :max="180"
            @update:model-value="emit('change', { echoAngle: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Непрозрачность эха, %"
            :model-value="Math.round(effects.echoOpacity * 100)"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { echoOpacity: $event / 100 })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
    <template v-if="effect === 'spliceEnabled'">
        <label class="flex items-center justify-between text-xs">
            Цвет смещённой заливки<input
                type="color"
                aria-label="Цвет смещённой заливки"
                :value="effects.spliceColor"
                @input="emit('change', { spliceColor: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Толщина контура совмещения"
            :model-value="effects.spliceWidth"
            :min="1"
            :max="30"
            @update:model-value="emit('change', { spliceWidth: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Смещение заливки"
            :model-value="effects.spliceDistance"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { spliceDistance: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Направление совмещения, °"
            :model-value="effects.spliceAngle"
            :min="-180"
            :max="180"
            @update:model-value="emit('change', { spliceAngle: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
    <template v-if="effect === 'neonEnabled'">
        <label class="flex items-center justify-between text-xs">
            Цвет неона<input
                type="color"
                aria-label="Цвет неона"
                :value="effects.neonColor"
                @input="emit('change', { neonColor: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Радиус свечения неона"
            :model-value="effects.neonBlur"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { neonBlur: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Интенсивность неона, %"
            :model-value="Math.round(effects.neonIntensity * 100)"
            :min="0"
            :max="100"
            @update:model-value="emit('change', { neonIntensity: $event / 100 })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
    <template v-if="effect === 'glitchEnabled'">
        <label class="flex items-center justify-between text-xs">
            Первый цвет искажения<input
                type="color"
                aria-label="Первый цвет искажения"
                :value="effects.glitchColorA"
                @input="emit('change', { glitchColorA: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <label class="flex items-center justify-between text-xs">
            Второй цвет искажения<input
                type="color"
                aria-label="Второй цвет искажения"
                :value="effects.glitchColorB"
                @input="emit('change', { glitchColorB: ($event.target as HTMLInputElement).value })"
            />
        </label>
        <EffectSlider
            label="Смещение цветных каналов"
            :model-value="effects.glitchDistance"
            :min="0"
            :max="60"
            @update:model-value="emit('change', { glitchDistance: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
        <EffectSlider
            label="Направление искажения, °"
            :model-value="effects.glitchAngle"
            :min="-180"
            :max="180"
            @update:model-value="emit('change', { glitchAngle: $event })"
            @start="emit('start')"
            @end="emit('end')"
        />
    </template>
</template>
