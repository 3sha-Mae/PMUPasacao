<script setup lang="ts">
import { apiFetch } from '~/composables/useApiFetch'

definePageMeta({
  layout: "dashboard",
});

const form = reactive({
  item_name: "",
  category: "",
  category_type: "supplies",
  quantity: 0,
  unit: "pcs",
  minimum_stock: 0,
  reorder_quantity: 0,
  average_daily_usage: 0,
});

const saveError = ref("");

async function save() {
  saveError.value = "";
  try {
    await apiFetch("/v1/inventory/items", {
      method: "POST",
      body: JSON.stringify(form),
      parseJson: true,
      throwOnError: true,
    });
    await useRouter().push("/inventory");
  } catch (error) {
    const failure = error as { body?: { message?: string } };
    saveError.value = failure.body?.message ?? "Unable to save this item.";
  }
}
</script>

<template>
  <div class="max-w-xl">
    <h1 class="text-2xl font-bold mb-8">Add Inventory Item</h1>

    <UForm :state="form" class="pmu-form" @submit="save">
      <p v-if="saveError" role="alert" class="text-sm text-error">{{ saveError }}</p>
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

      <UFormField label="Minimum Stock">
        <UInput type="number" v-model="form.minimum_stock" min="0" class="w-full" />
      </UFormField>

      <UFormField label="Restock Quantity">
        <UInput type="number" v-model="form.reorder_quantity" class="w-full" />
      </UFormField>

      <UFormField label="Average Daily Usage">
        <UInput type="number" step="0.01" v-model="form.average_daily_usage" class="w-full" />
      </UFormField>

      <div><UButton type="submit"> Save </UButton></div>
    </UForm>
  </div>
</template>
