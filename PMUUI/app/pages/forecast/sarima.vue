<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { getPaginationRowModel } from "@tanstack/vue-table";
import { useForecast } from "~/composables/useForecast";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import { useTablePagination } from "~/composables/useTablePagination";
import { computed, onMounted, ref, watch } from "vue";
import { summarizeMonthlyForecasts } from "~/utils/monthlyRevenueRecommendations";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const {
  forecasts,
  loading,
  showForm,
  modelLoading,
  modelError,
  showProgressModal,
  progressSteps,
  progressError,
  form,
  modalMode,
  saving,
  viewing,
  submit,
  remove,
  openView,
  openEdit,
  currency,
  columns,
  can,
  load,
} = useForecast(
  "/v1/forecasts/model/sarima",
  "/v1/forecasts/train/sarima",
  "sarima",
);

const { registerRefresh } = useRouteRefresh();

onMounted(() => {
  registerRefresh(load);
});

const modelLabel = "SARIMA";
const manilaDate = new Intl.DateTimeFormat("en-PH", {
  timeZone: "Asia/Manila",
  year: "numeric",
  month: "numeric",
}).formatToParts(new Date());
const currentYear = Number(manilaDate.find((part) => part.type === "year")?.value);
const currentMonth = Number(manilaDate.find((part) => part.type === "month")?.value) - 1;
const selectedYear = ref(currentYear);
const selectedMonth = ref<number | "all">(currentMonth);
const monthFormatter = new Intl.DateTimeFormat("en-PH", { month: "long", timeZone: "UTC" });
const monthNames = Array.from({ length: 12 }, (_, index) =>
  monthFormatter.format(new Date(Date.UTC(2000, index, 1))),
);

const availableYears = computed(() =>
  [...new Set([
    currentYear,
    currentYear + 1,
    ...forecasts.value.map((forecast) => Number(forecast.forecast_date?.slice(0, 4)))
      .filter((year) => Number.isInteger(year) && year >= 1900 && year <= 9999),
  ])].sort((a, b) => a - b),
);

const yearForecasts = computed(() =>
  forecasts.value.filter((forecast) => forecast.forecast_date?.startsWith(`${selectedYear.value}-`)),
);
const selectedForecasts = computed(() =>
  selectedMonth.value === "all"
    ? yearForecasts.value
    : yearForecasts.value.filter((forecast) =>
      Number(forecast.forecast_date.slice(5, 7)) === Number(selectedMonth.value) + 1),
);
const monthlyForecasts = computed(() =>
  summarizeMonthlyForecasts(selectedYear.value, yearForecasts.value),
);
const selectedMonthlyForecast = computed(() =>
  selectedMonth.value === "all" ? null : monthlyForecasts.value[selectedMonth.value] ?? null,
);
const monthsWithData = computed(() => monthlyForecasts.value.filter((month) => month.count > 0));
const projectedRevenue = computed(() => {
  if (selectedMonth.value !== "all") {
    return selectedMonthlyForecast.value?.totalRevenue ?? null;
  }
  if (!monthsWithData.value.length) return null;
  return monthsWithData.value.reduce((total, month) => total + (month.totalRevenue ?? 0), 0);
});
const monthlyColumns: TableColumn<(typeof monthsWithData.value)[number]>[] = [
  { header: "Month", accessorKey: "month", cell: ({ row }) => monthNames[row.original.month] },
  {
    header: "Total Revenue",
    accessorKey: "totalRevenue",
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => currency(row.original.totalRevenue ?? 0),
  },
  { header: "Days with Data", accessorKey: "count" },
];
const { page, pageSize, pageSizeNumber, tablePagination, goToPageInput, totalPages, handleGoToPage }
  = useTablePagination(() => selectedForecasts.value.length);
const paginationOptions = { getPaginationRowModel: getPaginationRowModel() };
watch([selectedYear, selectedMonth], () => { page.value = 1; });
</script>

<template>
  <div class="pmu-page">
    <div class="pmu-toolbar">
      <p class="text-sm text-muted">Revenue projection using the SARIMA model.</p>
      <div class="flex flex-wrap items-end gap-4">
        <div class="grid gap-2 text-sm font-medium">
          <label for="forecast-year">Year</label>
          <select
            id="forecast-year"
            v-model="selectedYear"
            class="rounded-md border border-default bg-default px-4 py-2 text-highlighted"
          >
            <option v-for="year in availableYears" :key="year" :value="year">{{ year }}</option>
          </select>
        </div>
        <div class="grid gap-2 text-sm font-medium">
          <label for="forecast-month">Month</label>
          <select
            id="forecast-month"
            v-model="selectedMonth"
            class="rounded-md border border-default bg-default px-4 py-2 text-highlighted"
          >
            <option value="all">All Months</option>
            <option v-for="(month, index) in monthNames" :key="month" :value="index">{{ month }}</option>
          </select>
        </div>
      </div>
    </div>

    <UAlert v-if="modelError" color="error" :title="modelError" />

    <UModal v-model:open="showProgressModal" :dismissible="false">
      <template #header>
        <div class="flex items-center gap-2">
          <UIcon name="i-lucide-brain" class="w-5 h-5 text-primary" />
          <span>Training {{ modelLabel }} Model</span>
        </div>
      </template>
      <template #body>
        <div class="space-y-4">
          <div
            v-if="modelLoading"
            class="flex items-center gap-2 text-sm text-slate-500"
          >
            <div
              class="w-4 h-4 border-2 border-primary border-t-transparent rounded-full animate-spin"
            ></div>
            Processing...
          </div>
          <ul class="space-y-2">
            <li
              v-for="(step, index) in progressSteps"
              :key="index"
              class="flex items-start gap-2 text-sm"
            >
              <UIcon
                v-if="index < progressSteps.length - 1 || !modelLoading"
                name="i-lucide-check"
                class="w-4 h-4 text-green-500 mt-1"
              />
              <UIcon
                v-else
                name="i-lucide-loader"
                class="w-4 h-4 text-primary mt-1 animate-spin"
              />
              <span>{{ step }}</span>
            </li>
          </ul>
          <UAlert
            v-if="progressError"
            type="error"
            :title="progressError"
            class="mt-2"
          />
        </div>
      </template>
      <template #footer>
        <div class="flex justify-end">
          <UButton
            v-if="!modelLoading && !progressError"
            @click="showProgressModal = false"
            >Close</UButton
          >
          <UButton
            v-if="progressError"
            variant="ghost"
            @click="showProgressModal = false"
            >Dismiss</UButton
          >
        </div>
      </template>
    </UModal>

    <UModal v-model:open="showForm">
      <template #header>
        {{
          viewing
            ? "View Forecast"
            : modalMode === "edit"
              ? "Edit Forecast"
              : "New Forecast"
        }}
      </template>
      <template #body>
        <div class="space-y-4">
          <div class="grid gap-4 sm:grid-cols-2">
            <UFormField label="Forecast Date" required>
              <UInput
                type="date"
                v-model="form.forecast_date"
                :disabled="viewing"
              />
            </UFormField>
            <UFormField label="Predicted Revenue" required>
              <UInput
                type="number"
                v-model.number="form.predicted_revenue"
                :disabled="viewing"
              />
            </UFormField>
            <UFormField label="Season">
              <UInput
                v-model="form.season"
                placeholder="e.g. Rainy, Dry"
                :disabled="viewing"
              />
            </UFormField>
            <UFormField label="Model Version">
              <UInput
                v-model="form.model_version"
                placeholder="e.g. v1.0"
                :disabled="viewing"
              />
            </UFormField>
          </div>
        </div>
      </template>
      <template #footer>
        <div class="flex justify-end gap-2">
          <UButton variant="ghost" @click="showForm = false">Close</UButton>
          <UButton v-if="!viewing" @click="submit" :loading="saving"
            >Save</UButton
          >
        </div>
      </template>
    </UModal>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>
    <div v-else class="pmu-page">
      <div class="grid gap-4 sm:grid-cols-2">
        <UCard>
          <template #header>Projected Revenue</template>
          <p class="text-2xl font-semibold text-highlighted">
            {{ projectedRevenue === null ? "Unavailable" : currency(projectedRevenue) }}
          </p>
        </UCard>
        <UCard>
          <template #header>{{ selectedMonth === "all" ? "Months with Data" : "Forecast Periods" }}</template>
          <p class="text-2xl font-semibold text-highlighted">
            {{ selectedMonth === "all" ? monthsWithData.length : selectedMonthlyForecast?.count ?? 0 }}
          </p>
          <p v-if="selectedMonthlyForecast" class="text-sm text-muted">
            Of {{ selectedMonthlyForecast.daysInMonth }} days in the selected month
          </p>
        </UCard>
      </div>

      <template v-if="selectedMonth === 'all'">
        <UTable
          class="pmu-data-table"
          :data="monthsWithData"
          :columns="monthlyColumns"
          empty="No forecast data for this year."
        />
      </template>
      <template v-else>
        <h3 class="font-semibold text-highlighted">Daily forecast details</h3>

        <UTable
          class="pmu-data-table"
          :data="selectedForecasts"
          :columns="columns"
          :pagination="tablePagination"
          :pagination-options="paginationOptions"
          empty="No daily predictions for this month."
        >
          <template #action-cell="{ row }">
            <UButton
              v-if="can('view forecasts')"
              size="xs"
              color="info"
              variant="ghost"
              @click="openView(row.original)"
              icon="i-lucide-eye"
              aria-label="View forecast"
              class="me-2"
            ></UButton>
            <UButton
              v-if="can('edit forecasts')"
              size="xs"
              @click="openEdit(row.original)"
              icon="i-lucide-edit"
              aria-label="Edit forecast"
              class="me-2"
            ></UButton>
            <UButton
              v-if="can('delete forecasts')"
              size="xs"
              color="error"
              variant="ghost"
              @click="remove(row.original)"
              icon="i-lucide-trash"
              aria-label="Delete forecast"
            ></UButton>
          </template>
        </UTable>

        <div v-if="selectedForecasts.length" class="pmu-pagination">
          <label class="flex items-center gap-2 text-sm text-muted" for="forecast-page-size">
            Rows per page
            <select id="forecast-page-size" v-model="pageSize" class="rounded-md border border-default bg-default p-2 text-highlighted">
              <option v-for="size in [5, 10, 20, 30, 50]" :key="size" :value="size">{{ size }}</option>
            </select>
          </label>
          <form class="flex items-center gap-2 text-sm text-muted" @submit.prevent="handleGoToPage">
            <label for="forecast-page">Go to page</label>
            <UInput id="forecast-page" v-model="goToPageInput" type="number" :min="1" :max="totalPages" class="w-16" />
            <UButton type="submit" size="sm">Go</UButton>
          </form>
          <UPagination
            v-if="totalPages > 1"
            v-model:page="page"
            :total="selectedForecasts.length"
            :items-per-page="pageSizeNumber"
          />
        </div>
      </template>
    </div>
  </div>
</template>
