<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { ApiError, apiFetch, NetworkError, readXsrfToken, type ProblemDetails } from '@shared/api';
import { translated } from '@shared/money';
import FormField from '../../components/FormField.vue';
import OptionGroupsEditor from '../../components/OptionGroupsEditor.vue';
import { useEstablishment } from '../../composables/useEstablishment';
import { useSubmit } from '../../composables/useSubmit';
import type {
    Area,
    AvailabilityWindow,
    Category,
    EditableGroup,
    MoneyAmount,
    PreparationStation,
    ProductDetail,
    TaxRule,
} from '../../types';

/** Création et modification d'un produit (cahier §6.1, §6.2, §6.4 ; R46 à R54). */
const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const { establishment } = useEstablishment();
const loader = useSubmit();
const saving = useSubmit();
const uploading = useSubmit();

const base = computed(() => `/establishments/${establishment.value?.id}`);
const productId = computed(() => (route.params.productId === 'nouveau' ? null : String(route.params.productId)));
const estLocale = computed(() => establishment.value?.locale ?? 'fr');

const categories = ref<Category[]>([]);
const stations = ref<PreparationStation[]>([]);
const taxes = ref<TaxRule[]>([]);
const areas = ref<Area[]>([]);
const product = ref<ProductDetail | null>(null);
const saved = ref(false);

const form = ref({
    name_fr: '',
    name_en: '',
    description_fr: '',
    description_en: '',
    category_id: typeof route.query.category === 'string' ? route.query.category : '',
    base_price: '',
    preparation_station_id: '',
    tax_rule_id: '',
    preparation_time_minutes: '' as string | number,
    max_quantity_per_order: '' as string | number,
    sku: '',
    allergens: '',
    tags: '',
});
const groups = ref<EditableGroup[]>([]);
const windows = ref<AvailabilityWindow[]>([]);
const areaIds = ref<string[]>([]);

const decimal = (v: MoneyAmount | string) => (typeof v === 'string' ? v : v.decimal);
const list = (s: string) =>
    s
        .split(',')
        .map((x) => x.trim())
        .filter((x) => x !== '');

function fill(p: ProductDetail): void {
    product.value = p;
    form.value = {
        name_fr: p.name.fr ?? '',
        name_en: p.name.en ?? '',
        description_fr: p.description?.fr ?? '',
        description_en: p.description?.en ?? '',
        category_id: p.category_id,
        base_price: p.price.decimal,
        preparation_station_id: p.preparation_station_id ?? '',
        tax_rule_id: p.tax_rule_id ?? '',
        preparation_time_minutes: p.preparation_time_minutes ?? '',
        max_quantity_per_order: p.max_quantity_per_order ?? '',
        sku: p.sku ?? '',
        allergens: p.allergens.join(', '),
        tags: p.tags.join(', '),
    };
    groups.value = p.option_groups.map((g) => ({
        name: translated(g.name, estLocale.value),
        selection_type: g.selection_type,
        is_required: g.is_required,
        min_selections: g.min_selections,
        max_selections: g.max_selections,
        options: g.options.map((o) => ({
            name: translated(o.name, estLocale.value),
            price_delta: decimal(o.price_delta),
            availability_status: o.availability_status,
        })),
    }));
    windows.value = p.availability_windows.map((w) => ({ ...w }));
    areaIds.value = [...p.area_ids];
}

async function load(): Promise<void> {
    await loader.run(async () => {
        const [c, s, tx, a] = await Promise.all([
            apiFetch<{ data: Category[] }>(`${base.value}/categories`),
            apiFetch<{ data: PreparationStation[] }>(`${base.value}/preparation-stations`),
            apiFetch<{ data: TaxRule[] }>(`${base.value}/tax-rules`),
            apiFetch<{ data: Area[] }>(`${base.value}/areas`),
        ]);
        categories.value = c.data;
        stations.value = s.data.filter((x) => x.status === 'active');
        taxes.value = tx.data.filter((x) => x.status === 'active');
        areas.value = a.data;
        if (productId.value)
            fill((await apiFetch<{ data: ProductDetail }>(`${base.value}/products/${productId.value}`)).data);
        else if (!form.value.category_id) form.value.category_id = c.data[0]?.id ?? '';
    });
}

onMounted(load);

function payload(): Record<string, unknown> {
    const text = (fr: string, en: string) => ({ ...(fr ? { fr } : {}), ...(en ? { en } : {}) });
    const nullable = (v: string | number) => (v === '' ? null : Number(v));
    return {
        category_id: form.value.category_id,
        name: text(form.value.name_fr, form.value.name_en),
        description:
            form.value.description_fr || form.value.description_en
                ? text(form.value.description_fr, form.value.description_en)
                : null,
        base_price: form.value.base_price,
        preparation_station_id: form.value.preparation_station_id || null,
        tax_rule_id: form.value.tax_rule_id || null,
        preparation_time_minutes: nullable(form.value.preparation_time_minutes),
        max_quantity_per_order: nullable(form.value.max_quantity_per_order),
        sku: form.value.sku || null,
        allergens: list(form.value.allergens),
        tags: list(form.value.tags),
        option_groups: groups.value.map((g) => ({
            name: { [estLocale.value]: g.name },
            selection_type: g.selection_type,
            is_required: g.is_required,
            min_selections: g.min_selections,
            max_selections: g.max_selections,
            options: g.options.map((o) => ({
                name: { [estLocale.value]: o.name },
                price_delta: o.price_delta || '0',
                availability_status: o.availability_status,
            })),
        })),
        availability_windows: windows.value,
        area_ids: areaIds.value,
    };
}

async function save(): Promise<void> {
    saved.value = false;
    const result = await saving.run(() =>
        apiFetch<{ data: ProductDetail }>(
            productId.value ? `${base.value}/products/${productId.value}` : `${base.value}/products`,
            {
                method: productId.value ? 'PATCH' : 'POST',
                body: payload(),
            },
        ),
    );
    if (!result) return;
    saved.value = true;
    if (!productId.value) {
        await router.replace({ name: 'establishment.menu.product', params: { productId: result.data.id } });
    }
    fill(result.data);
}

async function remove(): Promise<void> {
    if (!productId.value || !window.confirm(t('pro.menu.editor.confirmDelete'))) return;
    const result = await saving.run(() =>
        apiFetch(`${base.value}/products/${productId.value}`, { method: 'DELETE' }).then(() => true),
    );
    if (result) await router.replace({ name: 'establishment.menu' });
}

/** Envoi de la photo (multipart) : le jeton CSRF est joint comme pour toute écriture. */
async function upload(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file || !productId.value) return;
    const body = new FormData();
    body.append('image', file);
    await uploading.run(async () => {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const response = await fetch(`/api/v1${base.value}/products/${productId.value}/image`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': readXsrfToken() ?? '' },
            body,
        });
        if (!response.ok) {
            const problem = (await response.json().catch(() => null)) as ProblemDetails | null;
            if (problem?.code) throw new ApiError(problem);
            throw new NetworkError(response.statusText);
        }
    });
    (event.target as HTMLInputElement).value = '';
    await reloadProduct();
}

async function removeImage(): Promise<void> {
    await uploading.run(() => apiFetch(`${base.value}/products/${productId.value}/image`, { method: 'DELETE' }));
    await reloadProduct();
}

async function reloadProduct(): Promise<void> {
    if (productId.value)
        fill((await apiFetch<{ data: ProductDetail }>(`${base.value}/products/${productId.value}`)).data);
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="save">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold">
                {{ productId ? t('pro.menu.editor.editTitle') : t('pro.menu.editor.newTitle') }}
            </h2>
            <RouterLink :to="{ name: 'establishment.menu' }" class="btn-secondary">{{ t('common.back') }}</RouterLink>
        </div>

        <p v-if="loader.message.value" class="alert-error" role="alert">{{ loader.message.value }}</p>
        <p v-if="saving.message.value" class="alert-error" role="alert" data-testid="product-error">
            {{ saving.message.value }}
        </p>
        <p v-if="saved" class="alert-success" role="status" data-testid="product-saved">
            {{ t('pro.menu.editor.saved') }}
        </p>
        <p v-if="!productId" class="text-sm text-stone-600">{{ t('pro.menu.editor.draftHint') }}</p>

        <section class="card grid gap-4 sm:grid-cols-2">
            <FormField
                v-slot="f"
                :label="t('pro.menu.editor.nameFr')"
                :error="saving.errorFor('name') ?? saving.errorFor('name.fr')"
            >
                <input :id="f.id" v-model="form.name_fr" class="input" required :aria-invalid="f.invalid" />
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.nameEn')" optional>
                <input :id="f.id" v-model="form.name_en" class="input" />
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.descriptionFr')" optional>
                <textarea :id="f.id" v-model="form.description_fr" class="input" rows="2"></textarea>
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.descriptionEn')" optional>
                <textarea :id="f.id" v-model="form.description_en" class="input" rows="2"></textarea>
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.category')" :error="saving.errorFor('category_id')">
                <select :id="f.id" v-model="form.category_id" class="input" :aria-invalid="f.invalid">
                    <option v-for="c in categories" :key="c.id" :value="c.id">
                        {{ c.parent_id ? '— ' : '' }}{{ translated(c.name, locale) }}
                    </option>
                </select>
            </FormField>
            <FormField
                v-slot="f"
                :label="`${t('pro.menu.editor.price')} (${establishment?.currency})`"
                :error="saving.errorFor('base_price')"
                :hint="t('pro.menu.editor.priceHint')"
            >
                <input
                    :id="f.id"
                    v-model="form.base_price"
                    class="input"
                    inputmode="decimal"
                    required
                    :aria-invalid="f.invalid"
                    :aria-describedby="f.describedBy"
                />
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.station')">
                <select :id="f.id" v-model="form.preparation_station_id" class="input">
                    <option value="">{{ t('pro.menu.editor.defaultStation') }}</option>
                    <option v-for="s in stations" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.tax')">
                <select :id="f.id" v-model="form.tax_rule_id" class="input">
                    <option value="">{{ t('pro.menu.editor.defaultTax') }}</option>
                    <option v-for="tx in taxes" :key="tx.id" :value="tx.id">{{ tx.name }} ({{ tx.rate }} %)</option>
                </select>
            </FormField>
            <FormField
                v-slot="f"
                :label="t('pro.menu.editor.prepTime')"
                :error="saving.errorFor('preparation_time_minutes')"
                optional
            >
                <input
                    :id="f.id"
                    v-model="form.preparation_time_minutes"
                    type="number"
                    min="0"
                    max="600"
                    class="input"
                    inputmode="numeric"
                />
            </FormField>
            <FormField
                v-slot="f"
                :label="t('pro.menu.editor.maxQty')"
                :error="saving.errorFor('max_quantity_per_order')"
                optional
            >
                <input
                    :id="f.id"
                    v-model="form.max_quantity_per_order"
                    type="number"
                    min="1"
                    max="999"
                    class="input"
                    inputmode="numeric"
                />
            </FormField>
            <FormField
                v-slot="f"
                :label="t('pro.menu.editor.allergens')"
                :hint="t('pro.menu.editor.listHint')"
                optional
            >
                <input :id="f.id" v-model="form.allergens" class="input" />
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.tags')" :hint="t('pro.menu.editor.listHint')" optional>
                <input :id="f.id" v-model="form.tags" class="input" />
            </FormField>
            <FormField v-slot="f" :label="t('pro.menu.editor.sku')" :error="saving.errorFor('sku')" optional>
                <input :id="f.id" v-model="form.sku" class="input" />
            </FormField>
        </section>

        <!-- Photo (R62) -->
        <section class="card space-y-3">
            <h3 class="text-lg font-semibold">{{ t('pro.menu.editor.image') }}</h3>
            <p v-if="!productId" class="text-sm text-stone-600">{{ t('pro.menu.editor.imageAfterCreate') }}</p>
            <template v-else>
                <img
                    v-if="product?.image"
                    :src="product.image.large"
                    alt=""
                    class="max-h-56 rounded-lg object-cover"
                    data-testid="product-image"
                />
                <p v-if="product?.image_status === 'processing'" class="text-sm text-stone-600">
                    {{ t('pro.menu.editor.imageProcessing') }}
                </p>
                <p v-if="product?.image_status === 'failed'" class="alert-error">
                    {{ t('pro.menu.editor.imageFailed') }}
                </p>
                <p
                    v-if="uploading.message.value || uploading.errorFor('image')"
                    class="alert-error"
                    role="alert"
                    data-testid="image-error"
                >
                    {{ uploading.errorFor('image') ?? uploading.message.value }}
                </p>
                <label class="block">
                    <span class="sr-only">{{ t('pro.menu.editor.image') }}</span>
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="text-sm"
                        data-testid="image-input"
                        @change="upload"
                    />
                </label>
                <p class="hint">{{ t('pro.menu.editor.imageHint') }}</p>
                <button v-if="product?.image" type="button" class="btn-secondary" @click="removeImage">
                    {{ t('pro.menu.editor.removeImage') }}
                </button>
            </template>
        </section>

        <!-- Options (R52 à R54) -->
        <section class="card space-y-3">
            <h3 class="text-lg font-semibold">{{ t('pro.menu.editor.options') }}</h3>
            <OptionGroupsEditor v-model="groups" />
        </section>

        <!-- Horaires (R50) -->
        <section class="card space-y-3">
            <h3 class="text-lg font-semibold">{{ t('pro.menu.editor.windows') }}</h3>
            <p class="hint">{{ t('pro.menu.editor.windowsHint') }}</p>
            <ul class="space-y-2">
                <li v-for="(w, i) in windows" :key="i" class="flex flex-wrap items-center gap-2">
                    <select v-model.number="w.weekday" class="input w-auto">
                        <option v-for="d in 7" :key="d" :value="d">{{ t(`pro.menu.weekdays.${d}`) }}</option>
                    </select>
                    <span>{{ t('pro.menu.editor.from') }}</span>
                    <input v-model="w.starts_at" type="time" class="input w-auto" />
                    <span>{{ t('pro.menu.editor.to') }}</span>
                    <input v-model="w.ends_at" type="time" class="input w-auto" />
                    <button type="button" class="btn-secondary" @click="windows.splice(i, 1)">
                        {{ t('pro.menu.editor.remove') }}
                    </button>
                </li>
            </ul>
            <button
                type="button"
                class="btn-secondary"
                @click="windows.push({ weekday: 1, starts_at: '11:00', ends_at: '15:00' })"
            >
                + {{ t('pro.menu.editor.addWindow') }}
            </button>
        </section>

        <!-- Zones (R51) -->
        <section v-if="areas.length > 0" class="card space-y-3">
            <h3 class="text-lg font-semibold">{{ t('pro.menu.editor.areas') }}</h3>
            <p class="hint">{{ t('pro.menu.editor.areasHint') }}</p>
            <div class="flex flex-wrap gap-4">
                <label v-for="a in areas" :key="a.id" class="flex min-h-11 items-center gap-2">
                    <input v-model="areaIds" type="checkbox" :value="a.id" class="size-5" />
                    {{ a.name }}
                </label>
            </div>
        </section>

        <div class="flex flex-wrap justify-between gap-3">
            <button v-if="productId" type="button" class="btn-danger" :disabled="saving.busy.value" @click="remove">
                {{ t('pro.menu.editor.delete') }}
            </button>
            <button type="submit" class="btn-primary ml-auto" :disabled="saving.busy.value">
                {{ t('pro.menu.editor.save') }}
            </button>
        </div>
    </form>
</template>
