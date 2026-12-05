<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from "~/composables/useApiFetch";
import RevenueComparisonTrend from "~/components/RevenueComparisonTrend.vue";

type PeriodUnit = "day" | "week" | "month";
type PeriodTotal = {
  start: string;
  through: string;
  period_end: string;
  to_date: boolean;
  amount: number;
  fee_items: number;
};
type SourceComparison = {
  source: string;
  first: number;
  second: number;
  change: number;
};
type Comparison = {
  first: PeriodTotal;
  second: PeriodTotal;
  matched_days: number | null;
  change: number;
  percent_change: number | null;
  sources: SourceComparison[];
  daily: Record<"first" | "second", { date: string; source: string; amount: number }[]>;
};

const unit = ref<PeriodUnit>("month");
const choices = { day: "Day", week: "Week", month: "Month" };
const manilaDay = new Intl.DateTimeFormat("sv-SE", {
  timeZone: "Asia/Manila",
  year: "numeric", month: "2-digit", day: "2-digit",
});
const dateDisplay = new Intl.DateTimeFormat("en-PH", {
  timeZone: "UTC", month: "short", day: "numeric", year: "numeric",
});
const currency = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });
const signedCurrency = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", signDisplay: "exceptZero" });
const percent = new Intl.NumberFormat("en-PH", { style: "percent", maximumFractionDigits: 2, signDisplay: "exceptZero" });
const today = ref(manilaDay.format(new Date()));
const first = ref("");
const second = ref("");
const comparison = ref<Comparison | null>(null);
const loading = ref(false);
const error = ref("");
let requestId = 0;

function startWithPreviousPeriod() {
  today.value = manilaDay.format(new Date());
  const previous = new Date(today.value + "T00:00:00Z");
  if (unit.value === "month") {
    previous.setUTCDate(1);
    previous.setUTCMonth(previous.getUTCMonth() - 1);
    first.value = previous.toISOString().slice(0, 7);
    second.value = today.value.slice(0, 7);
  } else {
    previous.setUTCDate(previous.getUTCDate() - (unit.value === "week" ? 7 : 1));
    first.value = previous.toISOString().slice(0, 10);
    second.value = today.value;
  }
}

watch(unit, startWithPreviousPeriod, { immediate: true });
watch([unit, first, second], () => {
  requestId++;
  comparison.value = null;
  loading.value = false;
  error.value = "";
});

function periodRange(period: PeriodTotal) {
  return dateDisplay.formatRange(
    new Date(period.start + "T00:00:00Z"),
    new Date(period.through + "T00:00:00Z"),
  );
}

async function compare() {
  const id = ++requestId;
  comparison.value = null;
  loading.value = true;
  error.value = "";
  const suffix = unit.value === "month" ? "-01" : "";
  const query = new URLSearchParams({ unit: unit.value, first: first.value + suffix, second: second.value + suffix });
  try {
    const result = await apiFetch<Comparison>(`/v1/dashboard/revenue-comparison?${query}`, {
      parseJson: true, throwOnError: true,
    });
    if (id === requestId) comparison.value = result as Comparison;
  } catch (failure) {
    if (id !== requestId) return;
    const apiError = failure as { status?: number; body?: { errors?: Record<string, string[]> } };
    const validation = apiError.status === 422 ? Object.values(apiError.body?.errors ?? {}).flat()[0] : null;
    error.value = validation ?? "Unable to compare revenue for those periods. Try again.";
  } finally {
    if (id === requestId) loading.value = false;
  }
}

const numericColumn = { class: { th: "text-right whitespace-nowrap", td: "text-right whitespace-nowrap tabular-nums" } };
const columns: TableColumn<SourceComparison>[] = [
  { accessorKey: "source", header: "Revenue source" },
  { accessorKey: "first", header: "First period", meta: numericColumn, cell: ({ row }) => currency.format(row.original.first) },
  { accessorKey: "second", header: "Second period", meta: numericColumn, cell: ({ row }) => currency.format(row.original.second) },
  { accessorKey: "change", header: "Change", meta: numericColumn, cell: ({ row }) => signedCurrency.format(row.original.change) },
];
</script>

<template>
  <details class="rounded-lg border border-default bg-default p-4">
    <summary class="cursor-pointer font-semibold text-highlighted">Compare Periods</summary>
    <form class="mt-4 flex flex-wrap items-end gap-4" @submit.prevent="compare">
      <div class="grid gap-2 text-sm">
        <label for="comparison-unit">Compare by</label>
        <select id="comparison-unit" v-model="unit" class="rounded-md border border-default bg-default px-4 py-2">
          <option v-for="(label, value) in choices" :key="value" :value="value">{{ label }}</option>
        </select>
      </div>
      <div class="grid gap-2 text-sm">
        <label for="comparison-first">First {{ unit }}</label>
        <input
          :key="`first-${unit}`"
          id="comparison-first"
          v-model="first"
          :type="unit === 'month' ? 'month' : 'date'"
          :min="unit === 'month' ? '1900-01' : '1900-01-01'"
          :max="unit === 'month' ? today.slice(0, 7) : today"
          required
          class="min-w-0 rounded-md border border-default bg-default px-4 py-2"
        />
      </div>
      <div class="grid gap-2 text-sm">
        <label for="comparison-second">Second {{ unit }}</label>
        <input
          :key="`second-${unit}`"
          id="comparison-second"
          v-model="second"
          :type="unit === 'month' ? 'month' : 'date'"
          :min="unit === 'month' ? '1900-01' : '1900-01-01'"
          :max="unit === 'month' ? today.slice(0, 7) : today"
          required
          class="min-w-0 rounded-md border border-default bg-default px-4 py-2"
        />
      </div>
      <UButton type="submit" :loading="loading">Compare</UButton>
    </form>
    <p v-if="unit === 'week'" class="mt-2 text-sm text-muted">Choose any date in each Monday–Sunday week.</p>
    <p v-if="error" role="alert" class="mt-4 text-sm text-error">{{ error }}</p>

    <div v-if="comparison" class="mt-4 space-y-4" aria-live="polite">
      <p class="text-sm text-muted">
        Based on recorded port fee amounts.
        <span v-if="comparison.matched_days !== null">
          One period is still in progress, so both totals cover the first {{ comparison.matched_days }}
          {{ comparison.matched_days === 1 ? "day" : "days" }}.
        </span>
      </p>
      <dl class="grid gap-4 md:grid-cols-3">
        <div v-for="(period, index) in [comparison.first, comparison.second]" :key="period.start" class="rounded-lg border border-default p-4">
          <dt class="text-sm text-muted">{{ index === 0 ? "First period" : "Second period" }}</dt>
          <dd class="text-xl font-semibold tabular-nums text-highlighted">{{ currency.format(period.amount) }}</dd>
          <dd class="text-sm text-muted">
            {{ periodRange(period) }}
            <span v-if="period.to_date"> · {{ choices[unit] }} to date</span>
            <span v-else-if="period.through !== period.period_end"> · Matched dates</span>
          </dd>
          <dd class="text-sm text-muted">{{ period.fee_items.toLocaleString("en-PH") }} fee items</dd>
        </div>
        <div class="rounded-lg border border-default p-4">
          <dt class="text-sm text-muted">Change from first to second</dt>
          <dd class="text-xl font-semibold tabular-nums text-highlighted">{{ signedCurrency.format(comparison.change) }}</dd>
          <dd class="text-sm text-muted">
            <span v-if="comparison.percent_change === null">Percent change unavailable because the first total is zero or negative.</span>
            <span v-else>{{ percent.format(comparison.percent_change / 100) }}</span>
          </dd>
        </div>
      </dl>
      <RevenueComparisonTrend
        :unit="unit"
        :first="comparison.first"
        :second="comparison.second"
        :first-label="periodRange(comparison.first)"
        :second-label="periodRange(comparison.second)"
        :matched-days="comparison.matched_days"
        :daily="comparison.daily"
        :sources="comparison.sources.map(({ source }) => source).sort((a, b) => a.localeCompare(b))"
      />
      <UTable
        class="pmu-data-table"
        caption="Revenue changes by fee source"
        :data="comparison.sources"
        :columns="columns"
        :ui="{ caption: 'sr-only' }"
        empty="No recorded fees in either period."
      />
    </div>
  </details>
</template>
