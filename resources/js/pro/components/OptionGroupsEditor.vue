<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { EditableGroup } from '../types';

/**
 * Éditeur des groupes d'options (cahier §6.2 ; R52, R53). Le serveur revalide
 * tout : ces contrôles ne servent qu'à guider la saisie.
 */
const groups = defineModel<EditableGroup[]>({ required: true });
const { t } = useI18n();

function addGroup(): void {
    groups.value.push({
        name: '',
        selection_type: 'single',
        is_required: false,
        min_selections: 0,
        max_selections: 1,
        options: [{ name: '', price_delta: '0', availability_status: 'available' }],
    });
}

function onSelectionChange(group: EditableGroup): void {
    if (group.selection_type === 'single') group.max_selections = 1;
    else group.max_selections = Math.max(1, group.options.length);
}

function onRequiredChange(group: EditableGroup): void {
    if (group.is_required && group.min_selections < 1) group.min_selections = 1;
    if (!group.is_required) group.min_selections = 0;
}
</script>

<template>
    <div class="space-y-4">
        <fieldset
            v-for="(group, g) in groups"
            :key="g"
            class="space-y-3 rounded-lg border border-stone-200 p-4"
            :data-testid="`option-group-${g}`"
        >
            <legend class="sr-only">{{ t('pro.menu.editor.groupName') }} {{ g + 1 }}</legend>
            <div class="grid gap-3 sm:grid-cols-[1fr_auto]">
                <label>
                    <span class="label">{{ t('pro.menu.editor.groupName') }}</span>
                    <input v-model="group.name" class="input" required />
                </label>
                <button type="button" class="btn-danger self-end" @click="groups.splice(g, 1)">
                    {{ t('pro.menu.editor.remove') }}
                </button>
            </div>
            <div class="flex flex-wrap items-end gap-4">
                <label>
                    <span class="label">&nbsp;</span>
                    <select v-model="group.selection_type" class="input w-auto" @change="onSelectionChange(group)">
                        <option value="single">{{ t('pro.menu.editor.single') }}</option>
                        <option value="multiple">{{ t('pro.menu.editor.multiple') }}</option>
                    </select>
                </label>
                <label class="flex min-h-11 items-center gap-2">
                    <input
                        v-model="group.is_required"
                        type="checkbox"
                        class="size-5"
                        @change="onRequiredChange(group)"
                    />
                    {{ t('pro.menu.editor.required') }}
                </label>
                <template v-if="group.selection_type === 'multiple'">
                    <label class="w-24">
                        <span class="label">{{ t('pro.menu.editor.min') }}</span>
                        <input
                            v-model.number="group.min_selections"
                            type="number"
                            min="0"
                            class="input"
                            inputmode="numeric"
                        />
                    </label>
                    <label class="w-24">
                        <span class="label">{{ t('pro.menu.editor.max') }}</span>
                        <input
                            v-model.number="group.max_selections"
                            type="number"
                            min="1"
                            class="input"
                            inputmode="numeric"
                        />
                    </label>
                </template>
            </div>

            <ul class="space-y-2">
                <li
                    v-for="(option, o) in group.options"
                    :key="o"
                    class="grid grid-cols-[1fr_8rem_auto] items-end gap-2"
                >
                    <label>
                        <span class="label">{{ t('pro.menu.editor.optionName') }}</span>
                        <input v-model="option.name" class="input" required />
                    </label>
                    <label>
                        <span class="label">{{ t('pro.menu.editor.priceDelta') }}</span>
                        <input v-model="option.price_delta" class="input" inputmode="decimal" />
                    </label>
                    <button
                        type="button"
                        class="btn-secondary"
                        :disabled="group.options.length === 1"
                        @click="group.options.splice(o, 1)"
                    >
                        {{ t('pro.menu.editor.remove') }}
                    </button>
                </li>
            </ul>
            <button
                type="button"
                class="text-sm font-semibold text-teal-800 underline"
                @click="group.options.push({ name: '', price_delta: '0', availability_status: 'available' })"
            >
                + {{ t('pro.menu.editor.addOption') }}
            </button>
        </fieldset>

        <button type="button" class="btn-secondary" @click="addGroup">+ {{ t('pro.menu.editor.addGroup') }}</button>
    </div>
</template>
