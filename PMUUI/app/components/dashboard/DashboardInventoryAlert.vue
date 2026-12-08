<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, ref, computed } from "vue";

const items = ref<
  { id: number; item_name: string; category: string; category_type: string; quantity: number; status: string; minimum_stock: number; stock_status: string }[]
>([]);
const loading = ref(true);

onMounted(async () => {
  loading.value = true
  try {
    items.value = ((await apiFetch("/v1/inventory/items", { parseJson: true })) as any).data;
  } finally {
    loading.value = false
  }
});

const lowStock = computed(() => items.value.filter((i) => ["low_stock", "out_of_stock"].includes(i.stock_status)));
</script>

<template>
  <UCard>
    <template #header>Inventory Alerts</template>
    <div v-if="loading" class="space-y-4">
      <div v-for="i in 4" :key="i" class="h-12 bg-gray-200 rounded animate-pulse" />
    </div>
    <div v-else-if="lowStock.length" class="space-y-4">
      <NuxtLink
        v-for="item in lowStock"
        :key="item.id"
        :to="`/inventory/planning`"
        class="flex items-center justify-between py-2 hover:bg-elevated transition rounded-lg px-2"
      >
        <div>
          <p class="text-sm font-medium">{{ item.item_name }}</p>
          <p class="text-xs text-muted">{{ item.category }}</p>
        </div>
        <UBadge :color="item.quantity <= 0 ? 'error' : 'warning'" variant="subtle">
          {{ item.stock_status === 'out_of_stock' ? 'Out of Stock' : 'Low Stock' }}
        </UBadge>
      </NuxtLink>
    </div>
    <p v-else class="text-sm text-muted">All inventory levels are healthy.</p>
  </UCard>
</template>
