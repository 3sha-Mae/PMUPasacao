<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, ref, watch, computed } from "vue";
import { getPaginationRowModel } from "@tanstack/vue-table";
import { useTablePagination } from "~/composables/useTablePagination";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { registerRefresh } = useRouteRefresh();

const currency = (value: number) =>
  new Intl.NumberFormat("en-US", { style: "currency", currency: "PHP" }).format(
    value,
  );

type RevenueSource = {
  source: string;
  amount: number | string;
  count: number;
};

const revenue = ref<RevenueSource[]>([]);
const actualRevenue = ref<number | null>(null);
const loading = ref(true);
const error = ref("");
let requestId = 0;
const {
  page,
  pageSize,
  pageSizeNumber,
  goToPageInput,
  tablePagination,
  totalPages,
  handleGoToPage,
} = useTablePagination(() => revenue.value.length, 20);
const selectedYear = ref<number | null>(null);
const selectedMonth = ref<number | null>(null);
const years = [
  { label: "All", value: null },
  { label: "2026", value: 2026 },
  { label: "2025", value: 2025 },
  { label: "2024", value: 2024 },
  { label: "2023", value: 2023 },
  { label: "2022", value: 2022 },
  { label: "2021", value: 2021 },
  { label: "2020", value: 2020 },
];
const months = [
  { label: "All", value: null },
  { label: "January", value: 1 },
  { label: "February", value: 2 },
  { label: "March", value: 3 },
  { label: "April", value: 4 },
  { label: "May", value: 5 },
  { label: "June", value: 6 },
  { label: "July", value: 7 },
  { label: "August", value: 8 },
  { label: "September", value: 9 },
  { label: "October", value: 10 },
  { label: "November", value: 11 },
  { label: "December", value: 12 },
];

const periodLabel = computed(() => {
  const month = months.find((item) => item.value === selectedMonth.value && item.value !== null);
  if (month) return selectedYear.value ? `${month.label} ${selectedYear.value}` : `${month.label} across all years`;
  return selectedYear.value ? String(selectedYear.value) : "All dates";
});

const totalRevenue = computed(() =>
  revenue.value.reduce((total, source) => total + Number(source.amount), 0),
);
const totalRevenueLabel = computed(() => currency(totalRevenue.value));
const totalFeeItems = computed(() =>
  revenue.value.reduce((total, source) => total + Number(source.count), 0),
);
const chartColors = [
  "#173d63", "#2475b7", "#64a5dc", "#167970", "#60b7a5", "#6752a2",
  "#a082d0", "#a95c26", "#dfab57", "#a04666", "#db83a4", "#697b96",
];
const rankedRevenue = computed(() => [...revenue.value]
  .sort((a, b) => Number(b.amount) - Number(a.amount) || a.source.localeCompare(b.source))
  .map((row, index) => ({
    ...row,
    share: totalRevenue.value > 0 ? Number(row.amount) / totalRevenue.value : null,
    color: chartColors[index % chartColors.length],
  })),
);
const revenueSlices = computed(() => {
  if (totalRevenue.value <= 0 || rankedRevenue.value.some((row) => Number(row.amount) < 0)) return [];
  let end = 0;
  return rankedRevenue.value.filter((row) => Number(row.amount) > 0).map((row) => {
    const start = end;
    const share = row.share ?? 0;
    const length = share * 100;
    end += length;
    return { source: row.source, color: row.color, start, length, share };
  });
});
const hoveredSource = ref<string | null>(null);
const focusedSource = ref<string | null>(null);
const selectedSource = ref<string | null>(null);
const activeSlice = computed(() => {
  const source = hoveredSource.value ?? focusedSource.value ?? selectedSource.value;
  return revenueSlices.value.find((slice) => slice.source === source);
});
const percentage = new Intl.NumberFormat("en-PH", { style: "percent", maximumFractionDigits: 1 });
function formatShare(share: number | null) {
  if (share === null) return "—";
  return share > 0 && share < 0.001 ? `<${percentage.format(0.001)}` : percentage.format(share);
}
const countFormat = new Intl.NumberFormat("en-PH");

const fetchRevenue = async (year: number | null, month: number | null) => {
  const id = ++requestId;
  loading.value = true;
  error.value = "";
  hoveredSource.value = null;
  focusedSource.value = null;
  selectedSource.value = null;
  const params = new URLSearchParams();
  if (year) params.set("year", String(year));
  if (month) params.set("month", String(month));
  const query = params.size ? `?${params}` : "";
  const [breakdown, summary] = await Promise.allSettled([
    apiFetch<RevenueSource[]>(`/v1/dashboard/revenue-breakdown${query}`, { parseJson: true }),
    apiFetch<{ total_revenue: number }>(`/v1/revenue/summary${query}`, { parseJson: true }),
  ]);
  if (id !== requestId) return;
  if (breakdown.status === "fulfilled") {
    revenue.value = breakdown.value as RevenueSource[];
  } else {
    error.value = "Unable to load the fee breakdown for the selected period.";
  }
  actualRevenue.value = summary.status === "fulfilled"
    ? (summary.value as { total_revenue: number }).total_revenue
    : null;
  loading.value = false;
};

onMounted(() => {
  const refresh = () => fetchRevenue(selectedYear.value, selectedMonth.value);
  refresh();
  registerRefresh(refresh);
});

watch([selectedYear, selectedMonth], ([year, month]) => {
  page.value = 1;
  fetchRevenue(year, month);
});

const paginationOptions = { getPaginationRowModel: getPaginationRowModel() };
const columns: TableColumn<(typeof rankedRevenue.value)[number]>[] = [
  {
    accessorKey: "source",
    header: "Revenue Source",
    meta: { class: { th: "w-[35%]", td: "whitespace-normal" } },
  },
  {
    accessorKey: "amount",
    header: "Amount",
    meta: { class: { th: "w-1/4 text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => currency(Number(row.getValue("amount"))),
  },
  {
    accessorKey: "share",
    header: "Share",
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => formatShare(row.original.share),
  },
  {
    accessorKey: "count",
    header: "Fee items",
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => countFormat.format(row.original.count),
  },
];
</script>

<template>
  <div class="pmu-page">
    <div class="pmu-toolbar">
      <div>
        <p class="text-sm text-muted">Breakdown of income by port operation fee.</p>
      </div>

      <div class="flex flex-wrap items-end gap-4">
        <div class="flex items-center gap-2 text-sm font-medium">
          <label for="revenue-year">Year</label>
          <select
            id="revenue-year"
            v-model="selectedYear"
            class="min-w-28 rounded-md border border-default bg-default px-4 py-2 text-highlighted"
          >
            <option v-for="year in years" :key="year.label" :value="year.value">{{ year.label }}</option>
          </select>
        </div>

        <div class="flex items-center gap-2 text-sm font-medium">
          <label for="revenue-month">Month</label>
          <select
            id="revenue-month"
            v-model="selectedMonth"
            class="min-w-28 rounded-md border border-default bg-default px-4 py-2 text-highlighted"
          >
            <option v-for="month in months" :key="month.label" :value="month.value">{{ month.label }}</option>
          </select>
        </div>
      </div>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <div v-else class="pmu-page">
      <UAlert v-if="error" color="error" :title="error" />
      <div class="grid gap-4 sm:grid-cols-3">
        <UCard>
          <template #header>Actual Revenue</template>
          <p class="text-2xl font-bold text-highlighted">
            {{ actualRevenue === null ? 'Unavailable' : currency(actualRevenue) }}
          </p>
          <p class="text-sm text-muted">{{ periodLabel }}</p>
        </UCard>
        <UCard v-if="!error">
          <template #header>Total Fee Items</template>
          <p class="text-2xl font-bold text-highlighted">{{ totalFeeItems.toLocaleString("en-PH") }}</p>
        </UCard>
        <UCard v-if="!error">
          <template #header>Revenue Sources</template>
          <p class="text-2xl font-bold text-highlighted">{{ revenue.length }}</p>
        </UCard>
      </div>

      <UCard v-if="!error" class="@container/revenue">
        <template #header><h2 class="font-semibold text-highlighted">Revenue by Port Service</h2></template>
        <div class="grid items-start gap-x-6 gap-y-4 @min-[56rem]/revenue:grid-cols-[minmax(0,11fr)_minmax(0,9fr)]">
          <UTable
            class="pmu-data-table min-w-0 @min-[56rem]/revenue:col-start-1 @min-[56rem]/revenue:row-start-1"
            caption="Revenue by fee source, ranked by amount"
            :data="rankedRevenue"
            :columns="columns"
            :pagination-options="paginationOptions"
            :pagination="tablePagination"
            :ui="{ caption: 'sr-only', th: 'px-4 py-3', td: 'px-4 py-2' }"
            :empty="`No recorded fees for ${periodLabel === 'All dates' ? 'any date' : periodLabel}.`"
            @hover="(_, row) => hoveredSource = row?.original.source ?? null"
          >
            <template #source-cell="{ row }">
              <button
                v-if="revenueSlices.length && Number(row.original.amount) > 0"
                type="button"
                class="flex items-center gap-2 rounded-sm text-left focus-visible:outline-2 focus-visible:outline-primary"
                :aria-pressed="selectedSource === row.original.source"
                @focus="focusedSource = row.original.source"
                @blur="focusedSource = null"
                @click="selectedSource = selectedSource === row.original.source ? null : row.original.source"
              >
                <span class="size-3 shrink-0 rounded-sm" :style="{ backgroundColor: row.original.color }" aria-hidden="true" />
                {{ row.original.source }}
              </button>
              <span v-else>{{ row.original.source }}</span>
            </template>
          </UTable>

          <div v-if="revenue.length" class="pmu-pagination @min-[56rem]/revenue:col-start-1 @min-[56rem]/revenue:row-start-2">
            <div class="flex items-center gap-2">
              <span class="text-sm text-muted">Rows per page:</span>
              <USelect
                v-model="pageSize"
                :items="[5, 10, 20, 30, 50]"
                aria-label="Rows per page"
                class="w-20"
              />
            </div>
            <div class="flex items-center gap-2">
              <span class="text-sm text-muted">Go to page:</span>
              <UInput
                v-model="goToPageInput"
                aria-label="Go to page"
                type="number"
                :min="1"
                :max="totalPages"
                class="w-16"
                @keyup.enter="handleGoToPage"
              />
              <UButton size="sm" @click="handleGoToPage">Go</UButton>
            </div>
            <UPagination
              v-if="totalPages > 1"
              :total="revenue.length"
              v-model:page="page"
              :items-per-page="pageSizeNumber"
            />
          </div>
          <div v-if="revenueSlices.length" class="revenue-donut relative mx-auto grid aspect-square w-full max-w-72 place-items-center @min-[56rem]/revenue:col-start-2 @min-[56rem]/revenue:row-start-1 @min-[56rem]/revenue:max-w-96 @min-[56rem]/revenue:self-center" aria-hidden="true">
            <svg viewBox="0 0 100 100" class="absolute inset-0 size-full" focusable="false">
              <circle
                v-for="slice in revenueSlices"
                :key="slice.source"
                cx="50"
                cy="50"
                r="38"
                pathLength="100"
                fill="none"
                :stroke="slice.color"
                :stroke-width="activeSlice?.source === slice.source ? 17 : 13"
                :stroke-dasharray="`${slice.length} 100`"
                :stroke-dashoffset="-slice.start"
                transform="rotate(-90 50 50)"
                class="transition-[stroke-width] duration-150 motion-reduce:transition-none"
                @pointerenter="hoveredSource = slice.source"
                @pointerleave="hoveredSource = null"
              />
            </svg>
            <div class="pointer-events-none relative flex w-[58%] flex-col items-center gap-1 bg-default text-center">
              <template v-if="activeSlice">
                <p class="revenue-donut-share whitespace-nowrap font-semibold leading-tight tabular-nums text-highlighted">
                  {{ formatShare(activeSlice.share) }}
                </p>
                <div class="flex max-w-full items-center justify-center gap-1">
                  <span class="size-2 shrink-0 rounded-sm border border-default" :style="{ backgroundColor: activeSlice.color }" />
                  <p class="revenue-donut-caption line-clamp-2 leading-tight text-muted">{{ activeSlice.source }}</p>
                </div>
              </template>
              <template v-else>
                <p
                  class="revenue-donut-total whitespace-nowrap font-semibold leading-tight tabular-nums text-highlighted"
                  :style="{ '--revenue-label-length': totalRevenueLabel.length }"
                >{{ totalRevenueLabel }}</p>
                <p class="revenue-donut-caption whitespace-nowrap text-muted">Displayed Fee Revenue</p>
              </template>
            </div>
          </div>
          <p v-else-if="revenue.length" class="text-sm text-muted @min-[56rem]/revenue:col-start-2 @min-[56rem]/revenue:row-start-1">The chart requires a positive total and nonnegative source amounts.</p>
        </div>
        <UButton
          v-if="!revenue.length && selectedYear !== null && selectedMonth !== null"
          class="mt-4"
          color="neutral"
          variant="outline"
          @click="selectedMonth = null"
        >Show all months in {{ selectedYear }}</UButton>
      </UCard>

    </div>
  </div>
</template>

<style scoped>
.revenue-donut {
  container-type: inline-size;
}

.revenue-donut-total {
  font-size: min(1.125rem, calc(88cqw / var(--revenue-label-length)));
}

.revenue-donut-share {
  font-size: min(1.25rem, 8cqw);
}

.revenue-donut-caption {
  font-size: min(0.875rem, 5.5cqw);
}
</style>
