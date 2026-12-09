<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, onUnmounted, ref } from "vue";

type RecentTransaction = {
  id: number;
  stakeholder: { id: number; name: string } | null;
  stakeholder_id: number | null;
  total_amount: number | string;
  transaction_date: string;
  or_number: string | null;
  status: string;
};

const transactions = ref<RecentTransaction[]>([]);
const loading = ref(true);
const error = ref(false);
let requestId = 0;

async function refresh() {
  const id = ++requestId;
  try {
    const result = await apiFetch<{ data: RecentTransaction[] }>(
      "/v1/transactions?page=1&per_page=5",
      { parseJson: true, cache: "no-store" },
    ) as { data: RecentTransaction[] };
    if (id !== requestId) return;
    transactions.value = result.data;
    error.value = false;
  } catch {
    if (id === requestId) error.value = true;
  } finally {
    if (id === requestId) loading.value = false;
  }
}

onMounted(() => {
  void refresh();
  window.addEventListener("focus", refresh);
});

onUnmounted(() => {
  requestId++;
  window.removeEventListener("focus", refresh);
});

const currency = (v: number) =>
  new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(v);
</script>

<template>
  <UCard>
    <template #header>Recent Transactions</template>
    <div v-if="loading" class="space-y-4">
      <div v-for="i in 5" :key="i" class="h-12 bg-gray-200 rounded animate-pulse" />
    </div>
    <p v-else-if="error" class="text-sm text-muted">Unable to load recent transactions.</p>
    <div v-else-if="transactions.length" class="divide-y">
      <NuxtLink
        v-for="tx in transactions.slice(0, 5)"
        :key="tx.id"
        :to="`/transactions/${tx.id}`"
        class="flex items-center justify-between py-4 hover:bg-elevated transition"
      >
        <div>
          <p class="text-sm font-medium">
            {{ tx.stakeholder?.name ? tx.stakeholder.name : (tx.stakeholder_id ? `#${tx.stakeholder_id}` : 'Unknown Stakeholder') }}
          </p>
          <p class="text-xs text-muted">
            {{ new Date(tx.transaction_date).toLocaleDateString("en-US", { month: "short", day: "numeric" }) }}
            <span v-if="tx.or_number"> · OR #{{ tx.or_number }}</span>
          </p>
        </div>
        <div class="text-right">
          <p class="text-sm font-semibold">{{ currency(Number(tx.total_amount)) }}</p>
          <p class="text-xs" :class="tx.status === 'completed' ? 'text-green-600 dark:text-success' : tx.status === 'pending' ? 'text-yellow-600 dark:text-warning' : 'text-red-600 dark:text-error'">
            {{ tx.status }}
          </p>
        </div>
      </NuxtLink>
    </div>
    <p v-else class="text-sm text-muted">No transactions yet.</p>
  </UCard>
</template>
