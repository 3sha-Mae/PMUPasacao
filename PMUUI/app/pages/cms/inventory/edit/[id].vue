<script setup lang="ts">
import InventoryEditStatus from '~/components/inventory/InventoryEditStatus.vue'
import { apiFetch } from '~/composables/useApiFetch'

definePageMeta({
  layout: "dashboard",
});

const route = useRoute()
const id = route.params.id
const currentStatus = ref<string | null>(null)
const itemLoaded = ref(false)

const form = reactive({
  item_name: "",
  category: "",
  category_type: "supplies",
  quantity: 0,
  unit: "pcs",
  status: "keep",
  minimum_stock: 0,
  reorder_quantity: 0,
  average_daily_usage: 0,
})

onMounted(async () => {
  const item = ((await apiFetch(`/v1/inventory/items/${id}`, { parseJson: true })) as any).data
  currentStatus.value = item.status
  Object.assign(form, {
    item_name: item.item_name,
    category: item.category,
    category_type: item.category_type ?? "supplies",
    quantity: item.quantity,
    unit: item.unit ?? "pcs",
    minimum_stock: item.minimum_stock ?? 0,
    reorder_quantity: item.reorder_quantity ?? 0,
    average_daily_usage: item.average_daily_usage ?? 0,
  })
  itemLoaded.value = true
})

function save() {
  if (!itemLoaded.value) return
  apiFetch(`/v1/inventory/items/${id}/update`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ...form, status: form.status === "keep" ? undefined : form.status }),
    parseJson: true,
    throwOnError: true,
  }).then(() => useRouter().push('/cms/inventory'))
}
</script>

<template>
  <div class="max-w-xl">
    <h1 class="text-2xl font-bold mb-8">Edit Inventory Item #{{ id }}</h1>

    <UForm :state="form" @submit="save">
      <UFormField label="Item Name">
        <UInput v-model="form.item_name" />
      </UFormField>

      <UFormField label="Category">
        <UInput v-model="form.category" />
      </UFormField>

      <UFormField label="Category Type">
        <USelect
          v-model="form.category_type"
          :items="['equipment', 'materials', 'supplies']"
        />
      </UFormField>

      <UFormField label="Quantity">
        <UInput type="number" v-model="form.quantity" />
      </UFormField>

      <UFormField label="Unit">
        <UInput v-model="form.unit" />
      </UFormField>

      <UFormField label="Minimum Stock">
        <UInput type="number" v-model="form.minimum_stock" />
      </UFormField>

      <UFormField label="Restock Quantity">
        <UInput type="number" v-model="form.reorder_quantity" />
      </UFormField>

      <UFormField label="Average Daily Usage">
        <UInput type="number" step="0.01" v-model="form.average_daily_usage" />
      </UFormField>

      <InventoryEditStatus v-model="form.status" :current-status="currentStatus" />

      <div class="flex gap-2 mt-4">
        <UButton type="submit" :disabled="!itemLoaded"> Save </UButton>
        <UButton variant="ghost" to="/cms/inventory"> Cancel </UButton>
      </div>
    </UForm>
  </div>
</template>
