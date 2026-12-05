<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import { useWeatherForecast } from "~/composables/useWeatherForecast";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import { computed, onMounted, onUnmounted, ref } from "vue";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const stats = ref({
  today_revenue: 0,
  monthly_revenue: 0,
  yearly_revenue: 0,
  revenue_as_of: "",
  transactions_today: 0,
  active_stakeholders: 0,
  low_stock_items: 0,
  latest_weather: null as any,
});

const statsUnavailable = ref(false);
let refreshingStats = false;
let statsTimer: number | undefined;
const manila = { timeZone: "Asia/Manila" };
const formatMonth = new Intl.DateTimeFormat("en-PH", { ...manila, month: "long", year: "numeric" });
const formatYear = new Intl.DateTimeFormat("en-PH", { ...manila, year: "numeric" });
const formatUpdated = new Intl.DateTimeFormat("en-PH", { ...manila, dateStyle: "medium", timeStyle: "short" });
const revenueDate = computed(() => stats.value.revenue_as_of ? new Date(stats.value.revenue_as_of) : null);
const monthRevenueLabel = computed(() =>
  revenueDate.value ? `This Month’s Revenue (${formatMonth.format(revenueDate.value)})` : "This Month’s Revenue",
);
const yearRevenueLabel = computed(() =>
  revenueDate.value ? `This Year’s Revenue (${formatYear.format(revenueDate.value)})` : "This Year’s Revenue",
);

const {
  daily: weatherDaily,
  loading: weatherLoading,
  error: weatherError,
} = useWeatherForecast();

const forecastData = ref<any[]>([]);
const loading = ref(true);

const { registerRefresh } = useRouteRefresh();

// Year and month selection
const selectedYear = ref(new Date().getFullYear());
const selectedMonth = ref(new Date().getMonth()); // 0-11 (Jan-Dec)

// Available years from forecast data
const availableYears = computed(() => {
  const years = new Set<number>();
  if (forecastData.value && Array.isArray(forecastData.value)) {
    forecastData.value.forEach((f) => {
      if (f && f.forecast_date) {
        const date = new Date(f.forecast_date);
        if (!isNaN(date.getTime())) {
          years.add(date.getFullYear());
        }
      }
    });
  }
  return Array.from(years).sort();
});

// Forecasts for selected year and month
const selectedMonthForecasts = computed(() => {
  const year = selectedYear.value;
  const month = selectedMonth.value; // 0-11

  const periodStart = new Date(year, month, 1);
  const periodEnd = new Date(year, month + 1, 0);
  periodEnd.setHours(23, 59, 59, 999);

  if (!forecastData.value || !Array.isArray(forecastData.value)) {
    return [];
  }

  return forecastData.value.filter((f: any) => {
    if (!f || !f.forecast_date) return false;
    const forecastDate = new Date(f.forecast_date);
    if (isNaN(forecastDate.getTime())) return false;
    return forecastDate >= periodStart && forecastDate <= periodEnd;
  });
});

// Max forecast for selected month (for Y-axis scaling)
const maxForecast = computed(() => {
  if (
    !selectedMonthForecasts.value ||
    !Array.isArray(selectedMonthForecasts.value)
  ) {
    return 1;
  }
  const vals = selectedMonthForecasts.value.map(
    (f) => Number(f.predicted_revenue) || 0,
  );
  return Math.max(...vals, 1);
});

// Month names for display
const monthNames = [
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

// Current month name for display
const currentMonthName = computed(() => {
  if (selectedMonth.value === null || selectedMonth.value === undefined) {
    return "";
  }
  return monthNames[selectedMonth.value] || "";
});

async function refreshStats() {
  if (refreshingStats) return;
  refreshingStats = true;
  try {
    stats.value = (await apiFetch("/v1/dashboard", { parseJson: true })) as typeof stats.value;
    statsUnavailable.value = false;
  } catch {
    statsUnavailable.value = true;
  } finally {
    refreshingStats = false;
  }
}

async function loadDashboardData() {
  loading.value = true;
  try {
    await refreshStats();
    forecastData.value = (await apiFetch("/v1/forecasts/chart", {
      parseJson: true,
    })) as any[];
  } catch {
    // silent
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  registerRefresh(loadDashboardData);
  void loadDashboardData();
  window.addEventListener("focus", refreshStats);
  statsTimer = window.setInterval(refreshStats, 60_000);
});

onUnmounted(() => {
  window.removeEventListener("focus", refreshStats);
  window.clearInterval(statsTimer);
});

const currency = (v: number) =>
  new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" }).format(
    v,
  );

const isToday = (date: string) => {
  const d = new Date(date);
  const t = new Date();
  return (
    d.getFullYear() === t.getFullYear() &&
    d.getMonth() === t.getMonth() &&
    d.getDate() === t.getDate()
  );
};
</script>

<template>
  <div class="space-y-4 w-full">
    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <div v-else>
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <!-- Today's Revenue -->
        <DashboardStatCard
          icon="i-lucide-philippine-peso"
          label="Today's Revenue"
          :value="revenueDate ? currency(stats.today_revenue) : 'Unavailable'"
          color="text-success"
        />
        <DashboardStatCard
          icon="i-lucide-philippine-peso"
          :label="monthRevenueLabel"
          :value="revenueDate ? currency(stats.monthly_revenue) : 'Unavailable'"
          color="text-success"
        />
        <DashboardStatCard
          icon="i-lucide-philippine-peso"
          :label="yearRevenueLabel"
          :value="revenueDate ? currency(stats.yearly_revenue) : 'Unavailable'"
          color="text-info"
        />
        <!-- Transactions Today -->
        <DashboardStatCard
          icon="i-lucide-receipt"
          label="Transactions Today"
          :value="String(stats.transactions_today)"
          color="text-primary"
        />
      </div>
      <p class="mt-2 text-sm tabular-nums text-muted">
        <span v-if="revenueDate">Last updated {{ formatUpdated.format(revenueDate) }} Philippine time.</span>
        <span v-if="statsUnavailable"> Revenue totals could not be refreshed.</span>
      </p>

      <!-- Revenue Forecast + Weather -->
      <div class="mt-8 grid gap-4 xl:grid-cols-3">
        <UCard class="min-w-0 xl:col-span-2">
          <template #header>
            <div
              class="pmu-toolbar"
            >
              <!-- Title -->
              <div class="flex items-center gap-2">
                <span class="font-semibold">Revenue Forecast</span>
                <span class="text-xs text-gray-500">
                  ({{ currentMonthName }})
                </span>
              </div>

              <!-- Filters -->
              <div class="flex flex-wrap items-center gap-4">
                <!-- Year -->
                <div class="flex items-center gap-2">
                  <label for="dashboard-forecast-year" class="text-xs text-muted">Year:</label>

                  <select
                    id="dashboard-forecast-year"
                    v-model="selectedYear"
                    class="min-h-9 w-24 rounded-md border border-default bg-default px-2 text-sm"
                    :disabled="loading"
                  >
                    <option
                      v-for="year in availableYears"
                      :key="year"
                      :value="year"
                    >
                      {{ year }}
                    </option>
                  </select>
                </div>

                <!-- Month -->
                <div class="flex items-center gap-2">
                  <label for="dashboard-forecast-month" class="text-xs text-muted">Month:</label>

                  <select
                    id="dashboard-forecast-month"
                    v-model="selectedMonth"
                    class="min-h-9 w-24 rounded-md border border-default bg-default px-2 text-sm sm:w-28"
                    :disabled="loading"
                  >
                    <option
                      v-for="(month, index) in monthNames"
                      :key="index"
                      :value="index"
                    >
                      {{ month }}
                    </option>
                  </select>
                </div>
              </div>
            </div>
          </template>
          <div class="flex gap-2">
            <!-- Y-axis labels -->
            <div
              class="flex h-40 w-20 shrink-0 flex-col justify-between border-r border-default pr-2"
            >
              <span
                v-for="i in 5"
                :key="i"
                class="select-none text-right text-xs tabular-nums text-muted"
              >
                {{ currency(Math.round((maxForecast * (5 - i)) / 4)) }}
              </span>
            </div>
            <!-- Chart bars -->
            <div
              v-if="loading"
              class="relative flex min-w-0 flex-1 items-end gap-1 overflow-x-auto border-b border-default pb-1"
            >
              <div
                v-for="i in 30"
                :key="i"
                class="flex-shrink-0 flex flex-col items-center w-11"
              >
                <div
                  class="bg-gray-200 animate-pulse rounded-t w-full"
                  style="height: 40px"
                />
                <div class="flex-col items-center text-center space-y-1 mt-1">
                  <span class="text-xs text-gray-500 mb-0">—</span>
                  <span class="text-xs text-gray-500 mb-0">—</span>
                </div>
              </div>
            </div>
            <div
              v-else
              role="region"
              aria-label="Daily revenue forecast chart"
              tabindex="0"
              class="relative flex min-w-0 flex-1 items-end gap-1 overflow-x-auto border-b border-default pb-1 focus-visible:outline-2 focus-visible:outline-primary"
            >
              <div
                v-for="(item, i) in selectedMonthForecasts"
                :key="i"
                class="flex-shrink-0 flex flex-col items-center w-11"
              >
                <div
                  class="bg-success/70 hover:bg-success rounded-t w-full cursor-pointer"
                  :style="{
                    height: `${Math.max(((Number(item.predicted_revenue) || 0) / maxForecast) * 160, 2)}px`,
                  }"
                  :title="`${new Date(item.forecast_date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: '2-digit' })}\nForecasted Revenue: ₱${Number(item.predicted_revenue).toLocaleString()}`"
                />
                <div class="flex-col items-center text-center space-y-1 mt-1">
                  <span class="text-xs text-gray-500 mb-0"
                    >{{
                      new Date(item.forecast_date).toLocaleDateString("en-US", {
                        month: "short",
                      })
                    }}&nbsp;</span
                  >
                  <span class="text-xs text-gray-500 mb-0">{{
                    new Date(item.forecast_date).toLocaleDateString("en-US", {
                      day: "numeric",
                    })
                  }}</span>
                </div>
              </div>
            </div>
          </div>
        </UCard>

        <UCard>
          <template #header>This Week Weather</template>
          <div v-if="weatherLoading" class="space-y-2">
            <div
              v-for="i in 4"
              :key="i"
              class="h-8 bg-gray-200 rounded animate-pulse"
            />
          </div>
          <div v-else-if="weatherError" class="text-sm text-red-500">
            {{ weatherError }}
          </div>
          <div v-else-if="weatherDaily.length" class="space-y-2">
            <div
              v-for="d in weatherDaily"
              :key="d.date"
              :class="[
                'flex items-center justify-between py-1 border-b border-gray-100 last:border-0',
                isToday(d.date) ? 'font-bold' : '',
              ]"
            >
              <span class="text-xs text-slate-500">{{
                new Date(d.date).toLocaleDateString("en-US", {
                  weekday: "short",
                  month: "short",
                  day: "numeric",
                })
              }}</span>
              <span class="text-xs font-medium">{{
                d.tempMax !== null ? `🌡 ${d.tempMax}°C` : "—"
              }}</span>
              <span class="text-xs text-slate-400">{{
                d.precipitation !== null && d.precipitation > 0
                  ? `🌧
              ${d.precipitation}mm`
                  : d.windSpeed !== null
                    ? `💨 ${d.windSpeed}km/h`
                    : "☀"
              }}</span>
            </div>
          </div>
          <p v-else class="text-sm text-gray-400">No forecast available.</p>
        </UCard>
      </div>

      <!-- Bottom -->
      <div class="mt-8 grid gap-4 xl:grid-cols-2">
        <DashboardRecentTransactions />
        <DashboardInventoryAlert />
      </div>
    </div>
  </div>
</template>
