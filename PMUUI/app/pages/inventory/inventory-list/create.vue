<script setup lang="ts">
import { apiFetch } from '~/composables/useApiFetch'
import { computed, watch } from 'vue'

definePageMeta({
  layout: "dashboard",
});

const LEAD_TIME_DAYS = 7;
const SAFETY_STOCK = 5;

function computeMinStock(usage: number): number {
  if (!usage || usage <= 0) return 0;
  return Math.ceil(usage * LEAD_TIME_DAYS) + SAFETY_STOCK;
}

const form = reactive({
  item_name: "",
  category: "",
  category_type: "supplies",
  quantity: 0,
  unit: "pcs",
  status: "available",
  minimum_stock: 0,
  reorder_quantity: 0,
  average_daily_usage: 0,
});

const autoMinStock = computed(() => computeMinStock(form.average_daily_usage));

watch(() => form.average_daily_usage, () => {
  form.minimum_stock = autoMinStock.value;
});

function save() {
  form.minimum_stock = autoMinStock.value;
  apiFetch('/v1/inventory/items', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(form),
    parseJson: true,
    throwOnError: true,
  }).then(() => useRouter().push('/inventory'))
}
</script>

<template>
  <div class="max-w-xl">
    <h1 class="text-2xl font-bold mb-8">Add Inventory Item</h1>

    <UForm :state="form" class="pmu-form" @submit="save">
      <UFormField label="Item Name">
        <UInput v-model="form.item_name" class="w-full" />
      </UFormField>

      <UFormField label="Category">
        <UInput v-model="form.category" class="w-full" />
      </UFormField>

      <UFormField label="Category Type">
        <USelect
          v-model="form.category_type"
          :items="['equipment', 'materials', 'supplies']"
          class="w-full"
        />
      </UFormField>

      <UFormField label="Quantity">
        <UInput type="number" v-model="form.quantity" class="w-full" />
      </UFormField>

      <UFormField label="Unit">
        <UInput v-model="form.unit" class="w-full" />
      </UFormField>

      <UFormField label="Minimum Stock (Auto-Calculated)">
        <UInput type="number" v-model="form.minimum_stock" :disabled="true" class="w-full" />
        <p class="mt-1 text-xs text-(--pmu-color-muted)">Min Stock = ceil(Avg Daily Usage × 7 days) + 5 safety stock</p>
      </UFormField>

      <UFormField label="Restock Quantity">
        <UInput type="number" v-model="form.reorder_quantity" class="w-full" />
      </UFormField>

      <UFormField label="Average Daily Usage">
        <UInput type="number" step="0.01" v-model="form.average_daily_usage" class="w-full" />
      </UFormField>

      <UFormField label="Status">
        <USelect
          v-model="form.status"
          :items="['available', 'inactive', 'damaged']"
          class="w-full"
        />
      </UFormField>

      <div><UButton type="submit"> Save </UButton></div>
    </UForm>
  </div>
</template>
