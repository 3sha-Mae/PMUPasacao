<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, onUnmounted, ref, computed, h, reactive, watch } from "vue";
import { getPaginationRowModel } from "@tanstack/vue-table";
import { useTablePagination } from "~/composables/useTablePagination";
import { useToast } from "#imports";
import { usePermissions } from "~/composables/usePermissions";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";
import StockAllocationBudget from "~/components/inventory/StockAllocationBudget.vue";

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

const manilaPeriod = new Intl.DateTimeFormat("en-PH", {
  timeZone: "Asia/Manila",
  year: "numeric",
  month: "numeric",
}).formatToParts(new Date());
const currentYear = Number(manilaPeriod.find((part) => part.type === "year")?.value);
const selectedYear = ref(currentYear);
const selectedMonth = ref<number | null>(Number(manilaPeriod.find((part) => part.type === "month")?.value) - 1);

type RevenueComparison = {
  status: "future" | "past" | "current";
  period_start: string;
  period_end: string;
  actual_through: string | null;
  actual_revenue: number | null;
  projected_revenue: number | null;
  forecast_days: number;
  period_days: number;
  comparison_forecast: number | null;
  comparison_forecast_days: number;
  elapsed_days: number;
  variance: number | null;
  variance_percent: number | null;
};

const revenueComparison = ref<RevenueComparison | null>(null);
const revenueLoading = ref(true);
const revenueError = ref(false);
let revenueRequest = 0;
const dateFormatter = new Intl.DateTimeFormat("en-PH", {
  timeZone: "UTC", month: "short", day: "numeric", year: "numeric",
});

function dateRange(start: string, end: string | null) {
  const first = new Date(start + "T00:00:00Z");
  return end ? dateFormatter.formatRange(first, new Date(end + "T00:00:00Z")) : dateFormatter.format(first);
}

async function loadRevenueComparison() {
  const request = ++revenueRequest;
  revenueLoading.value = true;
  revenueError.value = false;
  const params = new URLSearchParams({ year: String(selectedYear.value) });
  if (selectedMonth.value !== null) params.set("month", String(selectedMonth.value + 1));
  try {
    const result = await apiFetch(`/v1/inventory/planning/revenue?${params}`, { parseJson: true });
    if (request === revenueRequest) revenueComparison.value = result as RevenueComparison;
  } catch {
    if (request === revenueRequest) revenueError.value = true;
  } finally {
    if (request === revenueRequest) revenueLoading.value = false;
  }
}

const monthNames = [
  "All Months",
  "Jan",
  "Feb",
  "Mar",
  "Apr",
  "May",
  "Jun",
  "Jul",
  "Aug",
  "Sep",
  "Oct",
  "Nov",
  "Dec",
];

const availableYears = computed(() => [...new Set<number>([
  currentYear,
  ...(planning.value?.actual_years ?? []),
  ...(planning.value?.forecasts ?? []).map((row: { forecast_date: string }) => Number(row.forecast_date.slice(0, 4))),
])].filter((year) => year >= 1900 && year <= 9998).sort((a, b) => b - a));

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
  average_daily_usage: null as number | null,
});

async function openEdit(row: any) {
  editingItem.value = row;
  editForm.id = row.item_id ?? row.id;
  editForm.item_name = row.item_name;
  editForm.recommended_min = row.recommended_min ?? row.minimum_stock ?? 0;
  editForm.average_daily_usage = row.average_daily_usage ?? null;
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
      }),
      parseJson: true,
    });
    toast.add({ title: "Minimum stock updated", color: "success" });
    showEditModal.value = false;
    await loadPlanningData();
  } catch (e: any) {
    toast.add({
      title: "Failed to update minimum stock",
      description: e.message ?? "Please try again.",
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
    const [overview, view] = await Promise.all([
      apiFetch("/v1/inventory/planning", { parseJson: true }),
      apiFetch("/v1/inventory/planning/view", { parseJson: true }),
    ]);
    if (request !== planningRequest) return;
    planning.value = {
      ...overview,
      forecasts: view.forecasts ?? [],
      actual_years: view.actual_years ?? [],
    };
    planningError.value = false;
  } catch {
    if (request === planningRequest && (!silent || !planning.value)) planningError.value = true;
  } finally {
    if (request === planningRequest) loading.value = false;
  }
}

const refreshStockOnFocus = () => { void loadPlanningData(true); };
onMounted(() => {
  const refresh = () => Promise.all([loadPlanningData(), loadRevenueComparison()]);
  registerRefresh(refresh);
  void refresh();
  window.addEventListener("focus", refreshStockOnFocus);
});
onUnmounted(() => window.removeEventListener("focus", refreshStockOnFocus));

watch([selectedYear, selectedMonth], loadRevenueComparison);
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
  stock_status: AlertStatus | "available" | "damaged" | "inactive";
  restock_requested_at: string | null;
  monthly_usage: Record<string, number | null>;
  average_daily_usage: number | null;
  reorder_point: number | null;
  target_stock: number | null;
  suggested_order: number | null;
  estimated_cost: number | null;
  action: string;
  reason: string;
};

const stockRows = computed<StockRecommendation[]>(() => planning.value?.recommended_stock ?? []);
const stockFilter = ref<AlertStatus | "all">("all");
const stockActions = ref<HTMLElement | null>(null);
const recommendationOpen = ref(false);
const selectedStockId = ref<number | null>(null);
const recordingRequest = ref(false);
const selectedStock = computed(() => stockRows.value.find((row) => row.item_id === selectedStockId.value));
const alertLabel = { out_of_stock: "Out of Stock", low_stock: "Low Stock" };
const rank = { out_of_stock: 0, low_stock: 1, damaged: 2, available: 3, inactive: 4 };
const shortage = (row: StockRecommendation) => row.stock_status === "out_of_stock" || row.stock_status === "low_stock";
const alertCounts = computed(() => ({
  out_of_stock: stockRows.value.filter((row) => row.stock_status === "out_of_stock").length,
  low_stock: stockRows.value.filter((row) => row.stock_status === "low_stock").length,
}));
const displayedStock = computed(() => stockRows.value
  .filter((row) => stockFilter.value === "all" || row.stock_status === stockFilter.value)
  .sort((first, second) => rank[first.stock_status] - rank[second.stock_status]));
const {
  page: overviewPage,
  pageSize: overviewPageSize,
  pageSizeNumber: overviewPageSizeNumber,
  tablePagination: overviewTablePagination,
  goToPageInput: overviewGoToPageInput,
  totalPages: overviewTotalPages,
  handleGoToPage: overviewHandleGoToPage,
} = useTablePagination(() => displayedStock.value.length);

function showStock(filter: AlertStatus | "all") {
  stockFilter.value = filter;
  overviewPage.value = 1;
  stockActions.value?.focus({ preventScroll: true });
  stockActions.value?.scrollIntoView({ block: "start" });
}

function showRecommendation(row: StockRecommendation) {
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
const monthFormatter = new Intl.DateTimeFormat("en-PH", { month: "short", timeZone: "UTC" });
const columns = computed<TableColumn<StockRecommendation>[]>(() => {
  const cols: TableColumn<StockRecommendation>[] = [
    { accessorKey: "item_name", header: "Item" },
    { accessorKey: "stock_status", header: "Stock alert" },
    { accessorKey: "current_quantity", header: "On hand" },
    {
      accessorKey: "monthly_usage",
      header: "Monthly usage",
      cell: ({ row }) => h("ul", { class: "text-sm text-muted" },
        Object.entries(row.original.monthly_usage).map(([month, units]) =>
          h("li", { key: month }, monthFormatter.format(new Date(month + "-01T00:00:00Z")) +
            ": " + (units ?? "No record")),
        ),
      ),
    },
    {
      accessorKey: "action",
      header: "Recommended action",
      cell: ({ row }) => h("div", { class: "min-w-48 space-y-1" }, [
        h("p", { class: "font-semibold text-highlighted" }, row.original.action),
        h("p", { class: "text-sm text-muted" }, row.original.reason),
      ]),
    },
    {
      accessorKey: "suggested_order",
      header: "Order quantity",
      cell: ({ row }) => row.original.suggested_order ?? "—",
    },
    {
      accessorKey: "estimated_cost",
      header: "Estimated cost",
      cell: ({ row }) => row.original.estimated_cost === null
        ? (row.original.suggested_order ? "Price unavailable" : "—")
        : currency(row.original.estimated_cost),
    },
  ];
  if (can("edit inventory")) {
    cols.push({ id: "actionEdit", header: "Edit minimum" });
  }
  return cols;
});
</script>

<template>
  <div class="pmu-page">
    <div class="flex items-center justify-between">
      <div>
        <!-- <h1 class="text-2xl font-bold">Inventory Planning</h1> -->
        <p class="text-sm text-pretty text-muted">
          Inventory and resource planning based on current stock and revenue forecasts.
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

      <UCard>
        <template #header>
          <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="font-semibold text-highlighted">Actual vs. Projected Revenue</h2>
            <div class="flex flex-wrap gap-4">
              <div class="flex items-center gap-2 text-sm">
                <label for="planning-year">Year</label>
                <select id="planning-year" v-model="selectedYear" class="rounded-md border border-default bg-default px-4 py-2">
                  <option v-for="year in availableYears" :key="year" :value="year">{{ year }}</option>
                </select>
              </div>
              <div class="flex items-center gap-2 text-sm">
                <label for="planning-month">Month</label>
                <select id="planning-month" v-model="selectedMonth" class="rounded-md border border-default bg-default px-4 py-2">
                  <option v-for="(month, index) in monthNames" :key="month" :value="index === 0 ? null : index - 1">
                    {{ month }}
                  </option>
                </select>
              </div>
            </div>
          </div>
        </template>
        <div aria-live="polite">
          <p v-if="revenueLoading" class="text-sm text-muted">Loading revenue for the selected period…</p>
          <p v-else-if="revenueError" class="text-sm text-error">Unable to load revenue for the selected period.</p>
          <template v-else-if="revenueComparison">
            <dl class="grid gap-4 sm:grid-cols-2">
              <div>
                <dt class="text-sm text-muted">Actual Revenue</dt>
                <dd class="text-xl font-bold text-highlighted">
                  {{ revenueComparison.actual_revenue === null ? "Pending" : currency(revenueComparison.actual_revenue) }}
                </dd>
                <dd class="text-sm text-muted">
                  {{ revenueComparison.actual_through
                    ? dateRange(revenueComparison.period_start, revenueComparison.actual_through)
                    : "This period has not started." }}
                </dd>
              </div>
              <div>
                <dt class="text-sm text-muted">Projected Revenue</dt>
                <dd class="text-xl font-bold text-highlighted">
                  {{ revenueComparison.projected_revenue === null ? "Unavailable" : currency(revenueComparison.projected_revenue) }}
                </dd>
                <dd class="text-sm text-muted">
                  {{ dateRange(revenueComparison.period_start, revenueComparison.period_end) }}
                  · {{ revenueComparison.forecast_days }} of {{ revenueComparison.period_days }} forecast days
                  <span v-if="revenueComparison.forecast_days > 0 && revenueComparison.forecast_days < revenueComparison.period_days"> · Partial</span>
                </dd>
              </div>
            </dl>
            <div v-if="revenueComparison.status !== 'future'" class="mt-4 border-t border-default pt-4 text-sm">
              <p class="font-semibold text-highlighted">Variance for the same dates</p>
              <template v-if="revenueComparison.variance !== null">
                <p>
                  {{ currency(revenueComparison.variance) }}
                  <span v-if="revenueComparison.variance_percent !== null">({{ revenueComparison.variance_percent }}%)</span>
                </p>
                <p class="text-muted">
                  Compared with {{ currency(revenueComparison.comparison_forecast ?? 0) }} projected for
                  {{ dateRange(revenueComparison.period_start, revenueComparison.actual_through) }}.
                </p>
              </template>
              <p v-else class="text-muted">
                Forecast saved before the period covers {{ revenueComparison.comparison_forecast_days }}
                of {{ revenueComparison.elapsed_days }} elapsed days. Variance is available when all elapsed days are covered.
              </p>
            </div>
          </template>
        </div>
      </UCard>

      <!-- Inventory Summary -->
      <UCard>
        <template #header>Inventory Summary</template>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <p class="text-sm text-slate-500">Total Items</p>
            <p class="text-xl font-bold">{{ totalItems }}</p>
          </div>
          <div>
            <p class="text-sm text-slate-500">Total Quantity</p>
            <p class="text-xl font-bold">{{ totalQuantity }}</p>
          </div>
        </div>
      </UCard>

      <section ref="stockActions" tabindex="-1" aria-labelledby="recommended-stock-actions">
        <UCard>
          <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 id="recommended-stock-actions" class="font-semibold text-highlighted">Recommended Stock Actions</h2>
              <UButton v-if="stockFilter !== 'all'" size="sm" variant="outline" color="neutral" @click="showStock('all')">
                Show all items
              </UButton>
            </div>
            <p v-if="stockFilter !== 'all'" class="text-sm text-muted">Showing {{ alertLabel[stockFilter].toLowerCase() }} items.</p>
            <p class="mt-1 text-sm text-muted">
              Current stock and operations issues recorded during
              {{ dateRange(planning.stock_planning.period_start, planning.stock_planning.period_end) }}.
            </p>
          </template>
          <details class="mb-4 text-sm text-muted">
            <summary class="cursor-pointer font-medium text-highlighted">How recommendations are calculated</summary>
            <ul class="mt-2 list-disc space-y-1 pl-6">
              <li>Daily usage is total operations issues divided by the days in the three complete months.</li>
              <li>Reorder point uses the higher of minimum stock and daily usage for {{ planning.stock_planning.lead_days }} days, rounded up, plus {{ planning.stock_planning.safety_stock }} safety units.</li>
              <li>The configured minimum still triggers a restock recommendation when usage history is incomplete.</li>
              <li>Target stock covers lead time and a {{ planning.stock_planning.review_days }}-day review cycle, plus safety stock.</li>
              <li>At or below the reorder point, order the difference between the target and stock on hand. Check outstanding orders before purchasing.</li>
              <li>Damage, count adjustments, and unclassified deductions are excluded from usage.</li>
              <li>Record operations issues using Deduct Stock in the inventory item’s details.</li>
            </ul>
          </details>
          <UTable
            class="pmu-data-table"
            :data="displayedStock"
            caption="Stock recommendations by inventory item"
            :ui="{ caption: 'sr-only' }"
            :columns="columns"
            :pagination-options="{
              getPaginationRowModel: getPaginationRowModel(),
            }"
            :pagination="overviewTablePagination"
            :loading="loading"
            :empty="stockFilter === 'all' ? 'No inventory items.' : 'No items with this stock alert.'"
          >
            <template #item_name-cell="{ row }">
              <button
                type="button"
                class="text-left font-medium text-primary underline underline-offset-2"
                @click="showRecommendation(row.original)"
              >{{ row.original.item_name }}</button>
            </template>
            <template #stock_status-cell="{ row }">
              <div v-if="shortage(row.original)" class="space-y-1">
                <UBadge :color="row.original.stock_status === 'out_of_stock' ? 'error' : 'warning'" variant="subtle">
                  {{ row.original.stock_status === 'out_of_stock' ? 'Out of Stock' : 'Low Stock' }}
                </UBadge>
                <p v-if="row.original.restock_requested_at" class="text-sm text-muted">Restock requested</p>
              </div>
              <span v-else class="text-sm capitalize text-muted">{{ row.original.stock_status }}</span>
            </template>
            <template #actionEdit-cell="{ row }">
              <UButton
                v-if="can('edit inventory')"
                size="xs"
                color="info"
                @click="openEdit(row.original)"
                icon="i-lucide-edit"
                aria-label="Edit minimum stock"
              ></UButton>
            </template>
          </UTable>

          <div v-if="displayedStock.length" class="pmu-pagination mt-4">
            <div class="flex items-center gap-2">
              <span class="text-sm text-slate-500">Rows per page:</span>
              <USelect
                v-model="overviewPageSize"
                :items="[5, 10, 20, 30, 50]"
                class="w-20"
              />
            </div>
            <div class="flex items-center gap-2">
              <span class="text-sm text-slate-500">Go to page:</span>
              <UInput
                v-model="overviewGoToPageInput"
                type="number"
                :min="1"
                :max="overviewTotalPages"
                class="w-16"
                @keyup.enter="overviewHandleGoToPage"
              />
              <UButton size="sm" @click="overviewHandleGoToPage">Go</UButton>
            </div>
            <UPagination
              v-if="overviewTotalPages > 1"
              :total="displayedStock.length"
              v-model:page="overviewPage"
              :items-per-page="overviewPageSizeNumber"
            />
          </div>
        </UCard>
      </section>

      <StockAllocationBudget :stock="stockRows" :can-edit="can('edit inventory')" />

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
            <p class="text-sm text-slate-500">{{ category.totalQuantity }} total qty</p>
            <p class="text-sm text-warning">{{ category.lowStockCount }} low stock</p>
          </div>
        </div>
      </UCard>

      <!-- Forecast Overview -->
      <!-- <UCard>
        <template #header>Forecast Overview</template>
        <div class="grid gap-4 sm:grid-cols-2">
          <UCard v-for="f in forecastOverview" :key="f.id" size="sm">
            <div class="flex items-center justify-between">
              <div>
                <p class="text-sm font-medium">{{ new Date(f.forecast_date).toLocaleDateString('en-US', { month: 'short', year: 'numeric' }) }}</p>
                <p class="text-xs text-slate-500">{{ f.season ?? '—' }}</p>
              </div>
              <span class="text-sm font-semibold text-primary">{{ currency(f.predicted_revenue) }}</span>
            </div>
          </UCard>
        </div>
      </UCard> -->
    </template>

    <UModal v-model:open="recommendationOpen" :title="selectedStock?.item_name ?? 'Stock recommendation'">
      <template #body>
        <div v-if="selectedStock" class="space-y-4">
          <p class="font-semibold text-highlighted">{{ selectedStock.action }}</p>
          <p class="text-sm text-muted">{{ selectedStock.reason }}</p>
          <dl class="grid grid-cols-2 gap-4 text-sm">
            <div><dt class="text-muted">On hand</dt><dd>{{ selectedStock.current_quantity }}</dd></div>
            <div><dt class="text-muted">Minimum stock</dt><dd>{{ selectedStock.recommended_min }}</dd></div>
            <div><dt class="text-muted">Suggested order</dt><dd>{{ selectedStock.suggested_order ?? 'Needs review' }}</dd></div>
            <div><dt class="text-muted">Estimated cost</dt><dd>{{ selectedStock.estimated_cost === null ? 'Unavailable' : currency(selectedStock.estimated_cost) }}</dd></div>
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
          v-if="selectedStock && shortage(selectedStock) && !selectedStock.restock_requested_at && can('edit inventory')"
          :loading="recordingRequest"
          @click="markRestockRequested"
        >Mark as restock requested</UButton>
      </template>
    </UModal>

    <!-- Edit Minimum Stock Modal -->
    <UModal v-model:open="showEditModal">
      <template #header> Edit Minimum Stock </template>
      <template #body>
        <div class="pmu-form">
          <p class="text-sm text-(--pmu-color-muted)">
            Item: <span class="font-medium">{{ editForm.item_name }}</span>
          </p>
          <p class="text-sm text-(--pmu-color-muted)">
            Avg Daily Usage: {{ editForm.average_daily_usage ?? "Unavailable" }}
          </p>
          <UFormField label="Minimum Stock">
            <UInput
              type="number"
              v-model="editForm.recommended_min"
              class="w-full"
              min="0"
            />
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
