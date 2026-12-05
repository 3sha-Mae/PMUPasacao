<script setup lang="ts">
type Period = { start: string; through: string };
type DailyRevenue = { date: string; source: string; amount: number };

const props = defineProps<{
  unit: "day" | "week" | "month";
  first: Period;
  second: Period;
  firstLabel: string;
  secondLabel: string;
  matchedDays: number | null;
  daily: { first: DailyRevenue[]; second: DailyRevenue[] };
  sources: string[];
}>();

const source = ref<string | null>(null);
const currency = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });
const axisCurrency = new Intl.NumberFormat("en-PH", {
  style: "currency", currency: "PHP", maximumFractionDigits: 2, minimumFractionDigits: 0,
  notation: "compact",
});
const groupByWeek = computed(() => props.unit === "month" && props.matchedDays === null);
const dayCount = (period: Period) =>
  (Date.parse(period.through) - Date.parse(period.start)) / 86_400_000 + 1;
const bucketIndex = (day: number) => groupByWeek.value ? Math.min(Math.floor(day / 7), 3) : day;
const buckets = computed(() => {
  const days = Math.max(dayCount(props.first), dayCount(props.second));
  const labels = groupByWeek.value
    ? ["1–7", "8–14", "15–21", "22–end"]
    : Array.from({ length: days }, (_, index) => String(index + 1));
  const series = (rows: DailyRevenue[], period: Period) => {
    const cents = Array.from({ length: bucketIndex(dayCount(period) - 1) + 1 }, () => 0);
    for (const row of rows) {
      if (source.value !== null && source.value !== row.source) continue;
      const day = (Date.parse(row.date) - Date.parse(period.start)) / 86_400_000;
      const index = bucketIndex(day);
      cents[index] = (cents[index] ?? 0) + Math.round(row.amount * 100);
    }
    return cents.map((amount) => amount / 100);
  };
  const first = series(props.daily.first, props.first);
  const second = series(props.daily.second, props.second);
  return labels.map((label, index) => ({ label, first: first[index], second: second[index] }));
});

const plot = { left: 80, right: 776, top: 16, bottom: 192 };
const chart = computed(() => {
  const values = buckets.value.flatMap(({ first, second }) => [first ?? 0, second ?? 0]);
  const min = Math.min(0, ...values);
  const max = Math.max(0, ...values);
  const rawStep = Math.max((max - min) / 4, 0.01);
  const magnitude = 10 ** Math.floor(Math.log10(rawStep));
  const step = ([1, 2, 2.5, 5, 10].find((factor) => factor * magnitude >= rawStep) ?? 10) * magnitude;
  const low = Math.floor(min / step);
  const high = Math.max(Math.ceil(max / step), low + 1);
  const y = (amount: number) => plot.bottom - ((amount / step - low) / (high - low)) * (plot.bottom - plot.top);
  const last = buckets.value.length - 1;
  const x = (index: number) => last ? plot.left + index / last * (plot.right - plot.left) : (plot.left + plot.right) / 2;
  const points = (key: "first" | "second") => buckets.value.flatMap((bucket, index) => {
    const amount = bucket[key];
    if (amount === undefined) return [];
    const offset = last === 0 ? (key === "first" ? -8 : 8) : 0;
    return [{ x: x(index) + offset, y: y(amount), label: bucket.label, amount }];
  });
  return {
    ticks: Array.from({ length: high - low + 1 }, (_, index) => {
      const amount = (low + index) * step;
      return { amount, y: y(amount) };
    }),
    labels: buckets.value.flatMap(({ label }, index) =>
      index === last || index % Math.ceil(buckets.value.length / 8) === 0 ? [{ label, x: x(index) }] : [],
    ),
    first: points("first"),
    second: points("second"),
  };
});
</script>

<template>
  <section class="rounded-lg border border-default p-4" aria-labelledby="revenue-trend-heading">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <h2 id="revenue-trend-heading" class="font-semibold text-highlighted">Revenue Trend</h2>
        <p v-if="groupByWeek" class="text-sm text-muted">Grouped by days of the month. The last group runs through each month’s end.</p>
      </div>
      <div class="grid gap-2 text-sm">
        <label for="revenue-trend-source">Revenue source</label>
        <select id="revenue-trend-source" v-model="source" class="rounded-md border border-default bg-default px-4 py-2">
          <option :value="null">All Revenue Sources</option>
          <option v-for="name in sources" :key="name" :value="name">{{ name }}</option>
        </select>
      </div>
    </div>
    <p v-if="!sources.length" class="mt-4 text-sm text-muted">No recorded fees in either period.</p>
    <template v-else>
      <div class="mt-4 overflow-x-auto">
        <svg viewBox="0 0 800 224" class="w-full min-w-[480px] text-muted" role="img"
          :aria-label="`Recorded revenue for ${source ?? 'all revenue sources'} from ${firstLabel} compared with ${secondLabel}`">
          <g v-for="tick in chart.ticks" :key="tick.amount">
            <line :x1="plot.left" :x2="plot.right" :y1="tick.y" :y2="tick.y" stroke="currentColor" opacity="0.25" />
            <text :x="plot.left - 8" :y="tick.y" dominant-baseline="middle" text-anchor="end" fill="currentColor" font-size="13">{{ axisCurrency.format(tick.amount) }}</text>
          </g>
          <text v-for="tick in chart.labels" :key="tick.label" :x="tick.x" :y="plot.bottom + 20" text-anchor="middle" fill="currentColor" font-size="13">{{ tick.label }}</text>
          <polyline :points="chart.first.map((p) => `${p.x},${p.y}`).join(' ')" fill="none" stroke="currentColor" stroke-width="2.5" class="text-blue-900 dark:text-blue-200" />
          <polyline :points="chart.second.map((p) => `${p.x},${p.y}`).join(' ')" fill="none" stroke="currentColor" stroke-width="2.5" stroke-dasharray="6 4" class="text-blue-500 dark:text-blue-400" />
          <circle v-for="point in chart.first" :key="point.label" :cx="point.x" :cy="point.y" r="5" fill="currentColor" class="text-blue-900 dark:text-blue-200">
            <title>{{ firstLabel }} · {{ point.label }} · {{ currency.format(point.amount) }}</title>
          </circle>
          <rect v-for="point in chart.second" :key="point.label" :x="point.x - 3" :y="point.y - 3" width="6" height="6" fill="currentColor" class="text-blue-500 dark:text-blue-400">
            <title>{{ secondLabel }} · {{ point.label }} · {{ currency.format(point.amount) }}</title>
          </rect>
        </svg>
      </div>
      <p class="text-center text-xs text-muted">{{ groupByWeek ? "Days of month" : "Day of period" }}</p>
      <div class="mt-2 flex flex-wrap justify-center gap-x-4 gap-y-2 text-sm text-highlighted">
        <span><span aria-hidden="true" class="text-blue-900 dark:text-blue-200">●</span> {{ firstLabel }}</span>
        <span><span aria-hidden="true" class="text-blue-500 dark:text-blue-400">■</span> {{ secondLabel }}</span>
      </div>
      <details class="mt-4 text-sm">
        <summary class="cursor-pointer text-highlighted">View trend values</summary>
        <div class="pmu-data-table mt-2 overflow-x-auto">
          <table class="w-full text-left">
            <thead>
              <tr>
                <th scope="col" class="p-2">{{ groupByWeek ? "Days of month" : "Day of period" }}</th>
                <th scope="col" class="p-2">{{ firstLabel }}</th>
                <th scope="col" class="p-2">{{ secondLabel }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="bucket in buckets" :key="bucket.label" class="border-t border-default">
                <th scope="row" class="p-2 font-medium">{{ bucket.label }}</th>
                <td class="p-2 tabular-nums">{{ bucket.first === undefined ? "—" : currency.format(bucket.first) }}</td>
                <td class="p-2 tabular-nums">{{ bucket.second === undefined ? "—" : currency.format(bucket.second) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </details>
    </template>
  </section>
</template>
