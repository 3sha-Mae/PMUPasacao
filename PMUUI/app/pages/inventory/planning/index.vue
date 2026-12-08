<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, onUnmounted, ref, computed, reactive, watch } from "vue";
import { useToast } from "#imports";
import { usePermissions } from "~/composables/usePermissions";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";
import StockAllocationBudget from "~/components/inventory/StockAllocationBudget.vue";
import { allocationCategories, allocationCategory } from "~/utils/stockAllocation";

definePageMeta({
  layout: "dashboard",
});

const { can } = usePermissions();
const toast = useToast();
const { registerRefresh } = useRouteRefresh();

const planning = ref<any>(null);
const loading = ref(true);
const planningError = ref(false);
let planningRequest = 0;

const currency = (v: number) =>
  new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(v);

const normalizeCategoryType = (type: string): string => {
  return type.toLowerCase().replace(/\s+/g, "_");
};

const getCategoryColor = (type: string): string => {
  const normalized = normalizeCategoryType(type);
  const categoryTypeColors: Record<string, string> = {
    equipment: "primary",
    materials: "success",
    supplies: "warning",
  };
  return categoryTypeColors[normalized] || "neutral";
};

const showEditModal = ref(false);
const editingItem = ref<any>(null);
const saving = ref(false);

const editForm = reactive({
  id: 0,
  item_name: "",
  recommended_min: 0,
  restock_target: null as number | null,
});

function openEdit(row: StockRecommendation) {
  editingItem.value = row;
  editForm.id = row.item_id;
  editForm.item_name = row.item_name;
  editForm.recommended_min = row.recommended_min;
  editForm.restock_target = row.restock_target;
  showEditModal.value = true;
}

async function saveEdit() {
  if (!editingItem.value) return;
  saving.value = true;
  try {
    await apiFetch(`/v1/inventory/planning/items/${editForm.id}/minimum-stock`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        id: editForm.id,
        minimum_stock: editForm.recommended_min,
        restock_target: editForm.restock_target,
      }),
      parseJson: true, throwOnError: true,
    });
    toast.add({ title: "Stock levels updated", color: "success" });
    showEditModal.value = false;
    await loadPlanningData();
  } catch (e: any) {
    toast.add({
      title: "Failed to update stock levels",
      description: e.body?.message ?? e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    saving.value = false;
  }
}

async function loadPlanningData(silent = false) {
  const request = ++planningRequest;
  if (!silent) {
    loading.value = true;
    planningError.value = false;
  }
  try {
    const overview = await apiFetch("/v1/inventory/planning", { parseJson: true, throwOnError: true });
    if (request !== planningRequest) return;
    planning.value = overview;
    planningError.value = false;
  } catch {
    if (request === planningRequest && (!silent || !planning.value)) planningError.value = true;
  } finally {
    if (request === planningRequest) loading.value = false;
  }
}

const refreshStockOnFocus = () => { void loadPlanningData(true); };
onMounted(() => {
  registerRefresh(() => loadPlanningData());
  void loadPlanningData();
  window.addEventListener("focus", refreshStockOnFocus);
});
onUnmounted(() => window.removeEventListener("focus", refreshStockOnFocus));

const totalItems = computed(() => planning.value?.inventory_summary?.total_items ?? 0);
const totalQuantity = computed(
  () => planning.value?.inventory_summary?.total_quantity ?? 0
);

const categoryTypes = computed(() => {
  const byCategory = planning.value?.inventory_summary?.by_category_type ?? {};
  return Object.entries(byCategory).map(([type, data]: [string, any]) => ({
    type,
    totalItems: data.total_items ?? 0,
    totalQuantity: data.total_quantity ?? 0,
    lowStockCount: data.low_stock_count ?? 0,
  }));
});

const statusColor: Record<string, string> = {
  available: "success",
  low_stock: "warning",
  damaged: "error",
  inactive: "neutral",
  out_of_stock: "error",
};

const computeDaysRemaining = (item: any): number | null => {
  const usage = item.average_daily_usage ?? 0;
  if (usage > 0) return item.quantity / usage;
  return null;
};

type AlertStatus = "out_of_stock" | "low_stock";
type StockRecommendation = {
  item_id: number;
  item_name: string;
  category_type: string;
  inventory_category: string | null;
  unit: string;
  unit_cost: number | null;
  current_quantity: number;
  recommended_min: number;
  status: string;
  stock_status: AlertStatus | "available";
  restock_requested_at: string | null;
  restock_target: number | null;
  replenishment_target: number | null;
  action: string;
  reason: string;
};

const stockRows = computed<StockRecommendation[]>(() => planning.value?.recommended_stock ?? []);
const stockBudget = ref<InstanceType<typeof StockAllocationBudget> | null>(null);
const estimates = computed(() => new Map((stockBudget.value?.budgetRows ?? []).map((row) => [row.item.item_id, row])));
const stockFilter = ref<AlertStatus | "all">("all");
const stockCategory = ref<keyof typeof allocationCategories>("all");
const stockItem = ref<number | "">("");
const stockActions = ref<HTMLElement | null>(null);
const recommendationOpen = ref(false);
let recommendationTrigger: HTMLButtonElement | null = null;
const selectedStockId = ref<number | null>(null);
const recordingRequest = ref(false);
const selectedStock = computed(() => stockRows.value.find((row) => row.item_id === selectedStockId.value));
const alertLabel = { out_of_stock: "Out of Stock", low_stock: "Low Stock" };
const rank = { out_of_stock: 0, low_stock: 1, available: 2 };
const shortage = (row: StockRecommendation) => row.stock_status === "out_of_stock" || row.stock_status === "low_stock";
const alertCounts = computed(() => ({
  out_of_stock: stockRows.value.filter((row) => row.stock_status === "out_of_stock").length,
  low_stock: stockRows.value.filter((row) => row.stock_status === "low_stock").length,
}));
const replenishmentItems = computed(() => stockRows.value
  .filter((row) => stockFilter.value === "all"
    ? shortage(row) || estimates.value.has(row.item_id)
    : row.stock_status === stockFilter.value)
  .filter((row) => stockCategory.value === "all" || allocationCategory(row) === stockCategory.value)
  .sort((first, second) => rank[first.stock_status] - rank[second.stock_status]));
watch(replenishmentItems, (items) => {
  if (!items.some((item) => item.item_id === stockItem.value)) stockItem.value = "";
});
const displayedStock = computed(() => replenishmentItems.value.filter((row) =>
  stockItem.value === "" || row.item_id === stockItem.value,
));
const totalBudget = computed(() => {
  const prices = displayedStock.value.map((row) => estimates.value.get(row.item_id)?.cost ?? null);
  const known = prices.filter((price): price is number => price !== null);
  return {
    amount: known.reduce((cents, price) => cents + Math.round(price * 100), 0) / 100,
    knownCount: known.length,
    pendingCount: prices.length - known.length,
  };
});
const budgetLabel = computed(() => {
  if (stockBudget.value?.error) return "Unavailable";
  if (!stockBudget.value || stockBudget.value.loading) return "Calculating…";
  if (totalBudget.value.pendingCount && !totalBudget.value.knownCount) return "Pending estimates";
  return currency(totalBudget.value.amount);
});

function showStock(filter: AlertStatus | "all") {
  stockFilter.value = filter;
  stockCategory.value = "all";
  stockItem.value = "";
  stockActions.value?.focus({ preventScroll: true });
  stockActions.value?.scrollIntoView({ block: "start" });
}

function showRecommendation(row: StockRecommendation, event: MouseEvent) {
  recommendationTrigger = event.currentTarget as HTMLButtonElement;
  selectedStockId.value = row.item_id;
  recommendationOpen.value = true;
}

async function markRestockRequested() {
  const item = selectedStock.value;
  if (!item || recordingRequest.value || item.restock_requested_at || !shortage(item)) return;

  recordingRequest.value = true;
  try {
    const result = await apiFetch(`/v1/inventory/planning/items/${item.item_id}/restock-request`, {
      method: "POST", parseJson: true, throwOnError: true,
    }) as { restock_requested_at: string };
    const current = stockRows.value.find((row) => row.item_id === item.item_id);
    if (current && shortage(current)) current.restock_requested_at = result.restock_requested_at;
    toast.add({ title: "Restock request recorded", color: "success" });
  } catch (error) {
    const failure = error as { status?: number; body?: { message?: string } };
    toast.add({ title: failure.body?.message ?? "Could not record the restock request", color: "error" });
  } finally {
    await loadPlanningData(true);
    recordingRequest.value = false;
  }
}

const requestTime = new Intl.DateTimeFormat("en-PH", {
  timeZone: "Asia/Manila", dateStyle: "medium", timeStyle: "short",
});
function restoreRecommendationFocus() {
  recommendationTrigger?.focus();
  recommendationTrigger = null;
}

function openEstimate(row: StockRecommendation) {
  recommendationTrigger = null;
  recommendationOpen.value = false;
  stockBudget.value?.openAllocation(row);
}

function orderQuantity(row: StockRecommendation) {
  if (stockBudget.value?.error) return "Unavailable";
  const estimate = estimates.value.get(row.item_id);
  if (estimate?.allocation.action === "repair") return "Inspect or repair";
  if (estimate?.quantity != null) return estimate.quantity + " " + row.unit;
  return estimate?.needsMaximum ? "Set maximum stock" : estimate ? "Confirm quantity" : "—";
}

function estimatedCost(row: StockRecommendation) {
  if (stockBudget.value?.error) return "Unavailable";
  const estimate = estimates.value.get(row.item_id);
  if (estimate?.cost != null) return currency(estimate.cost);
  return estimate?.quoteNeeded ? "Quote needed" : "—";
}

const columns: TableColumn<StockRecommendation>[] = [
  { accessorKey: "item_name", header: "Inventory item", footer: "Total Needed Budget" },
  { accessorKey: "current_quantity", header: "Current stock" },
  {
    accessorKey: "replenishment_target", header: "Stock target",
    cell: ({ row }) => row.original.replenishment_target ?? "—",
  },
  { id: "purchase_quantity", header: "Qty to purchase", cell: ({ row }) => orderQuantity(row.original) },
  {
    id: "estimated_cost", header: "Estimated cost",
    cell: ({ row }) => estimatedCost(row.original),
    footer: () => budgetLabel.value,
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
  },
];
</script>

<template>
  <div class="pmu-page">
    <div class="flex items-center justify-between">
      <div>
        <!-- <h1 class="text-2xl font-bold">Inventory Planning</h1> -->
        <p class="text-sm text-pretty text-muted">
          Inventory and resource planning based on current stock.
        </p>
      </div>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <UAlert v-else-if="planningError" color="error" title="Unable to load inventory planning." />
    <template v-else-if="planning">
      <UCard>
        <template #header><h2 class="font-semibold text-highlighted">Stock notifications</h2></template>
        <div class="flex flex-wrap gap-4">
          <UButton
            v-for="status in (['out_of_stock', 'low_stock'] as const)"
            :key="status"
            :color="status === 'out_of_stock' ? 'error' : 'warning'"
            :variant="stockFilter === status ? 'solid' : 'soft'"
            :aria-pressed="stockFilter === status"
            @click="showStock(status)"
          >
            {{ alertLabel[status] }} <span class="font-bold tabular-nums">{{ alertCounts[status] }}</span>
          </UButton>
        </div>
      </UCard>

      <!-- Inventory Summary -->
      <UCard>
        <template #header>Inventory Summary</template>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <p class="text-sm text-muted">Total Items</p>
            <p class="text-xl font-bold">{{ totalItems }}</p>
          </div>
          <div>
            <p class="text-sm text-muted">Total Quantity</p>
            <p class="text-xl font-bold">{{ totalQuantity }}</p>
          </div>
        </div>
      </UCard>

      <ServiceRevenueRecommendations
        endpoint="/v1/inventory/planning/service-recommendations"
        show-month-picker
      />

      <section ref="stockActions" tabindex="-1" aria-labelledby="recommended-stock-actions">
        <UCard>
          <template #header>
            <div class="pmu-toolbar">
              <h2 id="recommended-stock-actions" class="font-semibold text-highlighted">Items for Replenishment</h2>
              <div class="flex flex-wrap gap-4">
                <div class="grid gap-2 text-sm">
                  <label for="replenishment-category">Category</label>
                  <select id="replenishment-category" v-model="stockCategory" class="pmu-field">
                    <option v-for="(label, value) in allocationCategories" :key="value" :value="value">{{ label }}</option>
                  </select>
                </div>
                <div class="grid min-w-0 gap-2 text-sm">
                  <label for="replenishment-item">Item</label>
                  <select id="replenishment-item" v-model="stockItem" class="pmu-field max-w-full">
                    <option value="">All items</option>
                    <option v-for="item in replenishmentItems" :key="item.item_id" :value="item.item_id">{{ item.item_name }}</option>
                  </select>
                </div>
              </div>
            </div>
          </template>

          <div class="mb-4 space-y-2 text-sm">
            <p v-if="stockFilter !== 'all'" class="flex flex-wrap items-center gap-2 text-muted">
              Showing {{ alertLabel[stockFilter].toLowerCase() }} items.
              <UButton size="xs" variant="outline" color="neutral" @click="showStock('all')">Clear stock filter</UButton>
            </p>
            <p>
              <strong>Finding</strong>
              <span class="ml-2 text-muted">
                {{ displayedStock.length === 1 ? "1 item needs review." : displayedStock.length
                  ? displayedStock.length + " items need review."
                  : "No items need replenishment in this selection." }}
              </span>
            </p>
            <p>
              <strong>Recommended Action</strong>
              <span class="ml-2 text-muted">
                {{ displayedStock.length
                  ? "Prioritize out-of-stock and low-stock items. Replenish stock to its target and confirm any missing prices."
                  : "Continue monitoring stock levels." }}
              </span>
            </p>
          </div>

          <UTable
            class="pmu-data-table focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
            tabindex="0"
            role="region"
            aria-label="Replenishment table"
            :data="displayedStock"
            caption="Replenishment quantities and estimated costs"
            :ui="{ caption: 'sr-only', th: 'px-3 py-3', td: 'px-3 py-2', tfoot: 'bg-elevated font-semibold text-highlighted' }"
            :columns="columns"
            :loading="loading || stockBudget?.loading"
            empty="No items for this selection."
          >
            <template #item_name-cell="{ row }">
              <button
                type="button"
                class="min-h-6 rounded-sm text-left font-medium text-primary underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                @click="showRecommendation(row.original, $event)"
              >{{ row.original.item_name }}</button>
            </template>
            <template #current_quantity-cell="{ row }">
              <div class="flex flex-wrap items-center gap-2">
                <span class="whitespace-nowrap tabular-nums">{{ row.original.current_quantity }} {{ row.original.unit }}</span>
                <UBadge v-if="shortage(row.original)" :color="row.original.stock_status === 'out_of_stock' ? 'error' : 'warning'" variant="subtle">
                  {{ row.original.stock_status === 'out_of_stock' ? 'Out of Stock' : 'Low Stock' }}
                </UBadge>
                <span v-if="row.original.restock_requested_at" class="text-sm text-muted">Restock requested</span>
              </div>
            </template>
            <template #estimated_cost-footer>
              <span class="block text-right tabular-nums" aria-live="polite">{{ budgetLabel }}</span>
            </template>
          </UTable>
          <p v-if="!stockBudget?.error && !stockBudget?.loading && totalBudget.pendingCount" class="mt-4 text-sm text-muted">
            {{ totalBudget.knownCount ? "Partial estimate. " : "" }}
            {{ totalBudget.pendingCount }} {{ totalBudget.pendingCount === 1 ? "item needs" : "items need" }} a quantity or price.
          </p>
          <UAlert v-if="stockBudget?.error" class="mt-4" color="error" title="Could not load the stock estimates." />
        </UCard>
      </section>

      <StockAllocationBudget ref="stockBudget" :stock="stockRows" :can-edit="can('edit inventory')" />

      <!-- Inventory by Category Type -->
      <UCard v-if="categoryTypes.length">
        <template #header>Inventory by Category Type</template>
        <div class="grid gap-4 sm:grid-cols-3">
          <div
            v-for="category in categoryTypes"
            :key="category.type"
            class="rounded-lg border p-4"
            :style="{
              borderLeftColor: getCategoryColor(category.type)
                ? `var(--color-${getCategoryColor(category.type)})`
                : 'var(--color-neutral)',
              borderLeftStyle: 'solid',
              borderLeftWidth: '4px',
            }"
          >
            <p class="text-sm font-semibold capitalize">
              {{ category.type.replace(/_/g, " ") }}
            </p>
            <p class="text-2xl font-bold">{{ category.totalItems }} items</p>
            <p class="text-sm text-muted">{{ category.totalQuantity }} total qty</p>
            <p class="text-sm text-warning">{{ category.lowStockCount }} low stock</p>
          </div>
        </div>
      </UCard>

    </template>

    <UModal
      v-model:open="recommendationOpen"
      :title="selectedStock?.item_name ?? 'Stock recommendation'"
      @after:leave="restoreRecommendationFocus"
    >
      <template #body>
        <div v-if="selectedStock" class="space-y-4">
          <p class="font-semibold text-highlighted">{{ selectedStock.action }}</p>
          <p class="text-sm text-muted">{{ selectedStock.reason }}</p>
          <dl class="grid grid-cols-2 gap-4 text-sm">
            <div><dt class="text-muted">On hand</dt><dd>{{ selectedStock.current_quantity }}</dd></div>
            <div><dt class="text-muted">Minimum stock</dt><dd>{{ selectedStock.recommended_min }}</dd></div>
            <div><dt class="text-muted">Replenishment target</dt><dd>{{ selectedStock.replenishment_target ?? 'Not set' }}</dd></div>
            <div><dt class="text-muted">Quantity to purchase</dt><dd>{{ orderQuantity(selectedStock) }}</dd></div>
            <div><dt class="text-muted">Estimated cost</dt><dd>{{ estimatedCost(selectedStock) }}</dd></div>
          </dl>
          <p v-if="selectedStock.restock_requested_at" class="text-sm font-medium">
            Restock requested · {{ requestTime.format(new Date(selectedStock.restock_requested_at)) }} Philippine time
          </p>
          <p v-else-if="shortage(selectedStock)" class="text-sm text-muted">
            Mark the item as requested after staff ask for a refill or purchase.
          </p>
        </div>
      </template>
      <template #footer>
        <UButton variant="ghost" @click="recommendationOpen = false">Close</UButton>
        <UButton
          v-if="selectedStock && can('edit inventory')"
          variant="outline"
          @click="recommendationTrigger = null; recommendationOpen = false; openEdit(selectedStock)"
        >Edit stock levels</UButton>
        <UButton
          v-if="selectedStock && can('edit inventory')"
          variant="outline"
          :disabled="stockBudget?.error || stockBudget?.loading"
          @click="openEstimate(selectedStock)"
        >Edit estimate</UButton>
        <UButton
          v-if="selectedStock && shortage(selectedStock) && !selectedStock.restock_requested_at && can('edit inventory')"
          :loading="recordingRequest"
          @click="markRestockRequested"
        >Mark as restock requested</UButton>
      </template>
    </UModal>

    <UModal v-model:open="showEditModal" title="Edit stock levels">
      <template #body>
        <div class="pmu-form">
          <p class="text-sm text-(--pmu-color-muted)">
            Item: <span class="font-medium">{{ editForm.item_name }}</span>
          </p>
          <UFormField label="Minimum Stock">
            <UInput
              type="number"
              v-model="editForm.recommended_min"
              class="w-full"
              min="0"
            />
          </UFormField>
          <UFormField label="Maximum stock" help="The budget includes each unit below this level.">
            <UInput v-model="editForm.restock_target" type="number" min="1" max="1000000" class="w-full" />
          </UFormField>

        </div>
      </template>
      <template #footer>
        <div class="flex justify-end gap-2">
          <UButton variant="ghost" @click="showEditModal = false">Close</UButton>
          <UButton @click="saveEdit" :loading="saving"> Save </UButton>
        </div>
      </template>
    </UModal>
  </div>
</template>
