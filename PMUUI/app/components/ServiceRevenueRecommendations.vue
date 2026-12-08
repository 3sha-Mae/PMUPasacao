<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { computed, onMounted, ref, useId, watch } from "vue";
import { apiFetch } from "~/composables/useApiFetch";
import { useRouteRefresh } from "~/composables/useRouteRefresh";

const props = defineProps<{
  endpoint: string;
  year?: number | null;
  month?: number | null;
  showMonthPicker?: boolean;
}>();

type ServiceAction = {
  service: string;
  revenue: number | null;
  baseline: number | null;
  status: "Improve" | "Maintain" | "Insufficient history";
  action: string;
};

type Recommendations = {
  period: string;
  period_key: string;
  closed: boolean;
  through: string | null;
  history_periods: string[];
  services: ServiceAction[];
};

const inputId = useId();
const selected = ref("");
const result = ref<Recommendations | null>(null);
const loading = ref(true);
const error = ref(false);
let requestId = 0;

const query = computed(() => {
  if (props.showMonthPicker) {
    if (!selected.value) return "";
    const [year, month] = selected.value.split("-");
    return "?" + new URLSearchParams({ year: year!, month: String(Number(month)) });
  }
  if (props.year && props.month) {
    return "?" + new URLSearchParams({ year: String(props.year), month: String(props.month) });
  }
  return props.year || props.month ? null : "";
});

async function refresh() {
  const id = ++requestId;
  const nextQuery = query.value;
  loading.value = nextQuery !== null;
  error.value = false;
  if (nextQuery === null) {
    result.value = null;
    return;
  }

  try {
    const response = await apiFetch<Recommendations>(props.endpoint + nextQuery, {
      parseJson: true, throwOnError: true,
    });
    if (id === requestId) result.value = response as Recommendations;
  } catch {
    if (id === requestId) error.value = true;
  } finally {
    if (id === requestId) loading.value = false;
  }
}

const { registerRefresh } = useRouteRefresh();
onMounted(() => {
  registerRefresh(refresh);
  watch(query, refresh, { immediate: true });
});

const cutoffDate = computed(() => {
  if (!result.value?.through) return null;
  return new Intl.DateTimeFormat("en-PH", {
    timeZone: "UTC", month: "short", day: "numeric", year: "numeric",
  }).format(new Date(result.value.through + "T00:00:00Z"));
});
const pesos = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });
const columns: TableColumn<ServiceAction>[] = [
  { accessorKey: "service", header: "Port service" },
  {
    accessorKey: "revenue", header: "Actual revenue",
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => row.original.revenue === null ? "—" : pesos.format(row.original.revenue),
  },
  {
    accessorKey: "baseline", header: "Prior 2-month average",
    meta: { class: { th: "text-right", td: "text-right tabular-nums" } },
    cell: ({ row }) => row.original.baseline === null ? "—" : pesos.format(row.original.baseline),
  },
  { accessorKey: "status", header: "Recommendation" },
  {
    accessorKey: "action", header: "Action",
    meta: { class: { td: "whitespace-normal min-w-52" } },
  },
];
</script>

<template>
  <UCard>
    <template #header>
      <div class="pmu-toolbar">
        <h2 class="font-semibold text-highlighted">Recommended Actions by Port Service</h2>
        <div v-if="showMonthPicker" class="grid gap-2 text-sm">
          <label :for="inputId">Recommendation month</label>
          <input
            :id="inputId"
            type="month"
            class="pmu-field"
            :value="selected || result?.period_key || ''"
            @input="selected = ($event.target as HTMLInputElement).value"
          />
        </div>
      </div>
    </template>
    <div class="space-y-4" aria-live="polite">
      <p v-if="loading" class="text-sm text-muted">Loading recommendations…</p>
      <p v-else-if="error" class="text-sm text-error">Unable to load service recommendations.</p>
      <template v-else-if="result">
        <div>
          <p class="font-medium text-highlighted">{{ result.period }}</p>
          <p class="text-sm text-muted">
            {{ result.closed
              ? 'Compares actual collections with the average of ' + result.history_periods.join(' and ') + '.'
              : cutoffDate
                ? 'Preliminary through ' + cutoffDate + '. Compares the same days in ' + result.history_periods.join(' and ') + '.'
                : 'Recommendations will appear once this month has recorded collections.' }}
          </p>
        </div>
        <UTable
          v-if="result.services.length"
          class="pmu-data-table"
          caption="Monthly recommendations based on actual port service revenue"
          :data="result.services"
          :columns="columns"
          :ui="{ caption: 'sr-only' }"
        >
          <template #status-cell="{ row }">
            <UBadge
              variant="subtle"
              :color="row.original.status === 'Improve' ? 'warning' : row.original.status === 'Maintain' ? 'success' : 'neutral'"
            >{{ row.original.status }}</UBadge>
          </template>
        </UTable>
      </template>
      <p v-else class="text-sm text-muted">Select a year and month to see recommendations for that period.</p>
    </div>
  </UCard>
</template>
