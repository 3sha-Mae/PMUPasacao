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

const UBadge = resolveComponent("UBadge");

const { registerRefresh } = useRouteRefresh();

const currency = (value: number) =>
  new Intl.NumberFormat("en-US", { style: "currency", currency: "PHP" }).format(
    value,
  );

const revenue = ref<any[]>([]);
const loading = ref(false);
const {
  page,
  pageSize,
  pageSizeNumber,
  goToPageInput,
  tablePagination,
  totalPages,
  handleGoToPage,
} = useTablePagination(() => revenue.value.length);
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

const fetchRevenue = async (year: number | null, month: number | null) => {
  loading.value = true;
  const params = new URLSearchParams();
  if (year) params.set("year", String(year));
  if (month) params.set("month", String(month));
  const qs = params.toString();
  const url = qs
    ? `/v1/dashboard/revenue-breakdown?${qs}`
    : "/v1/dashboard/revenue-breakdown";
  revenue.value = (await apiFetch(url, { parseJson: true })) as any[];
  loading.value = false;
};

onMounted(() => {
  fetchRevenue(selectedYear.value, selectedMonth.value);
  registerRefresh(() => fetchRevenue(selectedYear.value, selectedMonth.value));
});

watch([selectedYear, selectedMonth], ([year, month]) => {
  fetchRevenue(year, month);
});

type Revenue = {
  source: string;
  amount: number;
  count: number;
};

const total = computed(() =>
  revenue.value.reduce((sum, r) => sum + Number(r.amount ?? 0), 0),
);
const totalCount = computed(() =>
  revenue.value.reduce((sum, r) => sum + Number(r.count ?? 0), 0),
);
const sources = computed(() => revenue.value.length);

const columns: TableColumn<Revenue>[] = [
  {
    accessorKey: "source",
    header: "Revenue Source",
  },
  {
    accessorKey: "amount",
    header: "Amount",
    meta: { class: { th: "text-right", td: "text-right font-mono" } },
    cell: ({ row }) => currency(Number(row.getValue("amount"))),
  },
  {
    accessorKey: "count",
    header: "Transactions",
    meta: { class: { th: "text-right", td: "text-right font-mono" } },
    cell: ({ row }) => row.getValue("count"),
  },
];
</script>

<template>
  <div class="p-6 space-y-6">
    <div class="flex items-end justify-between">
      <div>
        <p class="text-slate-500">Breakdown of income by port operation fee.</p>
      </div>

      <div class="flex items-end gap-4">
        <UFormField label="Year" orientation="horizontal">
          <USelect
            v-model="selectedYear"
            :items="years"
            placeholder="Select year"
            class="w-40"
          />
        </UFormField>

        <UFormField label="Month" orientation="horizontal">
          <USelect
            v-model="selectedMonth"
            :items="months"
            placeholder="Select month"
            class="w-40"
          />
        </UFormField>
      </div>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-20">
      <Loading size="48" color="#3b82f6" />
    </div>

    <div v-else>
      <div class="grid gap-4 sm:grid-cols-3">
        <UCard>
          <template #header> Total Revenue </template>
          <p class="text-2xl font-bold text-success">{{ currency(total) }}</p>
        </UCard>
        <UCard>
          <template #header> Total Transactions </template>
          <p class="text-2xl font-bold">{{ totalCount }}</p>
        </UCard>
        <UCard>
          <template #header> Revenue Sources </template>
          <p class="text-2xl font-bold text-success">{{ sources }}</p>
        </UCard>
      </div>

      <UTable
        :data="revenue"
        :columns="columns"
        :pagination-options="{ getPaginationRowModel: getPaginationRowModel() }"
        v-model:pagination="tablePagination"
        :loading="loading"
      />

      <div class="flex items-center justify-between mt-4">
        <div class="flex items-center gap-2">
          <span class="text-sm text-slate-500">Rows per page:</span>
          <USelect
            v-model="pageSize"
            :items="[5, 10, 20, 30, 50]"
            class="w-20"
          />
        </div>
        <div class="flex items-center gap-2">
          <span class="text-sm text-slate-500">Go to page:</span>
          <UInput
            v-model="goToPageInput"
            type="number"
            :min="1"
            :max="totalPages"
            class="w-16"
            @keyup.enter="handleGoToPage"
          />
          <UButton size="sm" @click="handleGoToPage">Go</UButton>
        </div>
        <UPagination
          :total="revenue.length"
          v-model:page="page"
          :items-per-page="pageSizeNumber"
        />
      </div>
    </div>
  </div>
</template>
