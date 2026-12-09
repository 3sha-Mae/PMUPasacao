<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import type { SelectItem } from "@nuxt/ui";

definePageMeta({
  layout: "dashboard",
});

const route = useRoute();
const id = route.params.id;
const itemLoaded = ref(false);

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

onMounted(async () => {
  const item = await apiFetch(`/v1/inventory/items/${id}`, { parseJson: true });
  Object.assign(form, {
    item_name: item.data.item_name,
    category: item.data.category,
    category_type: item.data.category_type ?? "supplies",
    quantity: item.data.quantity,
    unit: item.data.unit ?? "pcs",
    minimum_stock: item.data.minimum_stock ?? 0,
    reorder_quantity: item.data.reorder_quantity ?? 0,
    average_daily_usage: item.data.average_daily_usage ?? 0,
  });
  itemLoaded.value = true;
});

const saveError = ref("");

async function save() {
  if (!itemLoaded.value) return;
  saveError.value = "";
  try {
    await apiFetch(`/v1/inventory/items/${id}/update`, {
      method: "POST",
      body: JSON.stringify({ ...form, status: form.status === "keep" ? undefined : form.status }),
      parseJson: true,
      throwOnError: true,
    });
    await useRouter().push("/inventory/inventory-list");
  } catch (error) {
    const failure = error as { body?: { message?: string } };
    saveError.value = failure.body?.message ?? "Unable to save this item.";
  }
}

const categoryType = ref<SelectItem[]>([
  {
    label: "Equipment",
    value: "equipment",
  },
  {
    label: "Materials",
    value: "materials",
  },
  {
    label: "Supplies",
    value: "supplies",
  },
]);

</script>

<template>
  <div class="max-w-xl">
    <h1 class="text-2xl font-bold mb-8">Edit Inventory Item #{{ id }}</h1>

    <UForm :state="form" class="pmu-form" @submit="save">
      <p v-if="saveError" role="alert" class="text-sm text-error">{{ saveError }}</p>
      <UFormField label="Item Name">
        <UInput v-model="form.item_name" class="w-full" />
      </UFormField>

      <UFormField label="Category">
        <UInput v-model="form.category" class="capitalize w-full" />
      </UFormField>

      <UFormField label="Category Type">
        <USelect
          class="w-full"
          v-model="form.category_type"
          :items="categoryType"
        />
      </UFormField>

      <div class="grid grid-cols-2 gap-4">
        <UFormField label="Quantity" class="min-w-0">
          <UInput type="number" v-model="form.quantity" class="w-full" />
        </UFormField>

        <UFormField label="Unit" class="min-w-0">
          <UInput v-model="form.unit" class="w-full" />
        </UFormField>
      </div>

      <div class="grid gap-4 sm:grid-cols-3">
        <UFormField label="Minimum Stock" class="min-w-0">
          <UInput type="number" v-model="form.minimum_stock" min="0" class="w-full" />
        </UFormField>

        <UFormField label="Restock Quantity" class="min-w-0">
          <UInput type="number" v-model="form.reorder_quantity" class="w-full" />
        </UFormField>

        <UFormField label="Avg Daily Usage" class="min-w-0">
          <UInput type="number" step="0.01" v-model="form.average_daily_usage" class="w-full" />
        </UFormField>
      </div>

      <div class="flex flex-wrap gap-2">
        <UButton type="submit" :disabled="!itemLoaded"> Save </UButton>
        <UButton variant="ghost" to="/inventory/inventory-list">
          Cancel
        </UButton>
      </div>
    </UForm>
  </div>
</template>
