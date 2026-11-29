<script setup lang="ts">
import { useId } from 'vue';

/** Champ de formulaire accessible : libellé lié, aide et erreur annoncées. */
defineProps<{
    label: string;
    error?: string | undefined;
    hint?: string | undefined;
    optional?: boolean;
}>();

const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="label">
            {{ label }}
            <span v-if="optional" class="font-normal text-stone-500">({{ $t('common.optional') }})</span>
        </label>
        <slot :id="id" :invalid="!!error" :described-by="`${id}-help`" />
        <p v-if="hint && !error" :id="`${id}-help`" class="hint">{{ hint }}</p>
        <p v-if="error" :id="`${id}-help`" class="field-error" role="alert">{{ error }}</p>
    </div>
</template>
