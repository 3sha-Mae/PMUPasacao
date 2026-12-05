<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import {
  allocationCategories,
  allocationCategory,
  defaultAllocation,
  estimateAllocation,
  needsAllocation,
  type Allocation,
  type AllocationAction,
  type AllocationStock,
} from "~/utils/stockAllocation";

const props = defineProps<{ stock: AllocationStock[]; canEdit: boolean }>();
const monthFormat = new Intl.DateTimeFormat("sv-SE", {
  timeZone: "Asia/Manila", year: "numeric", month: "2-digit",
});
const currentMonth = monthFormat.format(new Date());
const month = ref(currentMonth);
const category = ref<keyof typeof allocationCategories>("all");
const entries = ref<Allocation[]>([]);
const loading = ref(false);
const error = ref(false);
const money = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });
let requestId = 0;

function formatMoney(amount: number) {
  return money.format(amount);
}

const itemPool = computed(() => props.stock.filter((item) =>
  category.value === "all" || allocationCategory(item) === category.value,
));
const savedByItem = computed(() => new Map(entries.value.map((entry) => [entry.item_id, entry])));
const rows = computed(() => itemPool.value
  .filter((item) => savedByItem.value.has(item.item_id) || (month.value === currentMonth && needsAllocation(item)))
  .map((item) => estimateAllocation(item, savedByItem.value.get(item.item_id) ?? defaultAllocation(item), month.value === currentMonth))
  .sort((first, second) => Number(second.allocation.urgent) - Number(first.allocation.urgent)
    || Number(second.item.stock_status === "out_of_stock") - Number(first.item.stock_status === "out_of_stock")
    || first.item.item_name.localeCompare(second.item.item_name)));
const totals = computed(() => rows.value.reduce((totals, row) => {
  totals[row.allocation.urgent ? "urgent" : "planned"] += Math.round((row.cost ?? 0) * 100);
  if (row.quoteNeeded) totals.quotes++;
  if (row.quantity === null) totals.quantities++;
  return totals;
}, { urgent: 0, planned: 0, quotes: 0, quantities: 0 }));
const actionLabels: Record<AllocationAction, string> = {
  restock: "Restock supplies",
  purchase: "Buy equipment",
  replace: "Replace equipment",
  repair: "Repair equipment",
};

async function loadAllocations() {
  const id = ++requestId;
  loading.value = Boolean(month.value);
  entries.value = [];
  error.value = false;
  if (!month.value) return;
  try {
    const query = new URLSearchParams({ month: month.value });
    const result = await apiFetch(`/v1/inventory/planning/allocations?${query}`, { parseJson: true }) as Allocation[];
    if (id === requestId) entries.value = result;
  } catch {
    if (id === requestId) error.value = true;
  } finally {
    if (id === requestId) loading.value = false;
  }
}
watch(month, loadAllocations, { immediate: true });

type Draft = Omit<Allocation, "quantity" | "unit_cost" | "incoming_quantity" | "reason"> & {
  quantity: number | "";
  unit_cost: number | "";
  incoming_quantity: number | "";
  reason: string;
};

const dialogOpen = ref(false);
const editingMonth = ref("");
const draft = ref<Draft | null>(null);
const adding = ref(false);
const saving = ref(false);
const saveError = ref("");
const selectedItem = computed(() => props.stock.find((item) => item.item_id === draft.value?.item_id));
const actionsFor = (item?: AllocationStock): AllocationAction[] =>
  item && allocationCategory(item) === "equipment" ? ["purchase", "replace", "repair"] : ["restock"];
const actionOptions = computed(() => actionsFor(selectedItem.value));

type BulkRow = { item: AllocationStock; entry: Draft; included: boolean };
const bulkOpen = ref(false);
const bulkMonth = ref("");
const bulkCategory = ref<keyof typeof allocationCategories>("all");
const bulkRows = ref<BulkRow[]>([]);
const bulkSaving = ref(false);
const bulkError = ref("");
const selectedBulk = computed(() => bulkRows.value.filter((row) => row.included));

function draftFor(item?: AllocationStock): Draft {
  const saved = item ? savedByItem.value.get(item.item_id) ?? defaultAllocation(item) : null;
  return {
    item_id: item?.item_id ?? 0,
    action: saved?.action ?? "restock",
    urgent: saved?.urgent ?? false,
    quantity: saved?.quantity ?? "",
    incoming_quantity: saved?.incoming_quantity ?? "",
    unit_cost: saved?.unit_cost ?? "",
    reason: saved?.reason ?? "",
  };
}

function openAllocation(item?: AllocationStock) {
  editingMonth.value = month.value;
  adding.value = !item;
  draft.value = draftFor(item);
  saveError.value = "";
  dialogOpen.value = true;
}

function changeItem(event: Event) {
  const id = Number((event.target as HTMLSelectElement).value);
  draft.value = draftFor(props.stock.find((item) => item.item_id === id));
}

function allocationPayload(entry: Draft): Omit<Allocation, "item_id"> {
  return {
    action: entry.action,
    urgent: entry.urgent,
    quantity: entry.quantity === "" ? null : entry.quantity,
    incoming_quantity: entry.incoming_quantity === "" ? 0 : entry.incoming_quantity,
    unit_cost: entry.unit_cost === "" ? null : entry.unit_cost,
    reason: entry.reason.trim() || null,
  };
}

function openBulkAllocations() {
  bulkMonth.value = month.value;
  bulkCategory.value = category.value;
  bulkRows.value = itemPool.value.map((item) => ({ item, entry: draftFor(item), included: false }));
  bulkError.value = "";
  bulkOpen.value = true;
}

function selectBulkRows(included: boolean) {
  for (const row of bulkRows.value) row.included = included;
}

async function saveBulkAllocations() {
  if (!selectedBulk.value.length || bulkSaving.value) return;
  const period = bulkMonth.value;
  bulkSaving.value = true;
  bulkError.value = "";
  try {
    await apiFetch("/v1/inventory/planning/allocations", {
      method: "PUT",
      body: JSON.stringify({
        month: period,
        entries: selectedBulk.value.map(({ entry }) => ({ item_id: entry.item_id, ...allocationPayload(entry) })),
      }),
      throwOnError: true,
    });
    bulkOpen.value = false;
    if (period === month.value) await loadAllocations();
  } catch (error) {
    const failure = error as { body?: { message?: string } };
    bulkError.value = failure.body?.message ?? "Unable to save these estimates. Try again.";
  } finally {
    bulkSaving.value = false;
  }
}

async function saveAllocation() {
  const entry = draft.value;
  if (!entry?.item_id || saving.value) return;
  const period = editingMonth.value;
  saving.value = true;
  saveError.value = "";
  try {
    await apiFetch(`/v1/inventory/planning/items/${entry.item_id}/allocation`, {
      method: "PUT",
      body: JSON.stringify({ month: period, ...allocationPayload(entry) }),
      throwOnError: true,
    });
    dialogOpen.value = false;
    if (period === month.value) await loadAllocations();
  } catch (error) {
    const failure = error as { body?: { message?: string } };
    saveError.value = failure.body?.message ?? "Unable to save this estimate. Try again.";
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <UCard class="@container/allocation">
    <template #header>
      <div class="pmu-toolbar">
        <h2 class="text-balance font-semibold text-highlighted">Stock Allocation &amp; Budget</h2>
        <div class="flex flex-wrap items-end gap-4">
          <div class="grid gap-2 text-sm">
            <label for="allocation-month">Budget month</label>
            <input id="allocation-month" v-model="month" type="month" class="rounded-md border border-default bg-default p-2" />
          </div>
          <div class="grid gap-2 text-sm">
            <label for="allocation-category">Category</label>
            <select id="allocation-category" v-model="category" class="rounded-md border border-default bg-default p-2">
              <option v-for="(label, value) in allocationCategories" :key="value" :value="value">{{ label }}</option>
            </select>
          </div>
          <UButton v-if="canEdit" :disabled="!month || loading || error || !itemPool.length" @click="openAllocation()">
            Add estimate
          </UButton>
          <UButton v-if="canEdit" variant="outline" :disabled="!month || loading || error || !itemPool.length" @click="openBulkAllocations">
            {{ category === "all" ? "Add estimates for all items" : "Add estimates for this category" }}
          </UButton>
        </div>
      </div>
    </template>

    <p v-if="!month" class="text-sm text-muted">Choose a budget month.</p>
    <p v-else-if="loading" class="text-sm text-muted">Loading allocation estimates…</p>
    <UAlert v-else-if="error" color="error" title="Unable to load allocation estimates." />
    <div v-else class="space-y-4">
      <dl class="grid gap-4 @xl/allocation:grid-cols-3">
        <div>
          <dt class="text-sm text-muted">Known estimated total</dt>
          <dd class="break-words text-2xl font-semibold tabular-nums">{{ formatMoney((totals.urgent + totals.planned) / 100) }}</dd>
        </div>
        <div>
          <dt class="text-sm text-muted">Urgent needs</dt>
          <dd class="text-lg font-semibold tabular-nums">{{ formatMoney(totals.urgent / 100) }}</dd>
        </div>
        <div>
          <dt class="text-sm text-muted">Planned purchases and repairs</dt>
          <dd class="text-lg font-semibold tabular-nums">{{ formatMoney(totals.planned / 100) }}</dd>
        </div>
      </dl>
      <ul v-if="totals.quotes || totals.quantities" class="flex flex-wrap gap-x-4 gap-y-2 text-sm text-muted" aria-label="Incomplete estimates">
        <li v-if="totals.quotes">Quotes needed: {{ totals.quotes }}</li>
        <li v-if="totals.quantities">Quantities to confirm: {{ totals.quantities }}</li>
      </ul>
      <p v-if="!rows.length" class="text-sm text-muted">No allocations for this category and month.</p>
      <ul v-else class="divide-y divide-default">
        <li v-for="row in rows" :key="row.item.item_id" class="pmu-hover-row grid grid-cols-2 items-start gap-x-4 gap-y-2 py-4 @2xl/allocation:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
          <div class="col-span-2 min-w-0 @2xl/allocation:col-span-1">
            <p class="font-semibold text-highlighted">{{ row.item.item_name }}</p>
            <p class="text-sm text-muted">{{ row.item.category_type }} · {{ actionLabels[row.allocation.action] }}</p>
          </div>
          <div class="text-sm">
            <UBadge :color="row.item.stock_status === 'out_of_stock' ? 'error' : row.item.stock_status === 'low_stock' ? 'warning' : 'neutral'" variant="subtle">
              {{ row.item.current_quantity }} {{ month === currentMonth ? "left" : "on hand now" }}
            </UBadge>
            <p class="mt-1">Needed: {{ row.quantity === null ? "To confirm" : `${row.quantity} ${row.item.unit ?? ""}` }}</p>
          </div>
          <div class="text-sm">
            <UBadge :color="row.allocation.urgent ? 'warning' : 'neutral'" variant="subtle">{{ row.allocation.urgent ? "Urgent" : "Planned" }}</UBadge>
            <p class="mt-1 font-semibold tabular-nums">{{ row.cost === null ? (row.quoteNeeded ? "Quote needed" : "Quantity needed") : formatMoney(row.cost) }}</p>
          </div>
          <UButton v-if="canEdit" variant="ghost" size="sm" class="col-span-2 min-h-10 justify-self-start @2xl/allocation:col-span-1" :aria-label="`Edit estimate for ${row.item.item_name}`" @click="openAllocation(row.item)">
            Edit estimate
          </UButton>
        </li>
      </ul>
    </div>
  </UCard>

  <UModal v-model:open="dialogOpen" :title="adding ? 'Add stock estimate' : 'Edit stock estimate'">
    <template #body>
      <form v-if="draft" id="stock-allocation-form" class="pmu-form" @submit.prevent="saveAllocation">
        <div v-if="adding" class="grid gap-2 text-sm">
          <label for="allocation-item">Inventory item</label>
          <select id="allocation-item" :value="draft.item_id || ''" required class="pmu-field" @change="changeItem">
            <option value="" disabled>Choose an item</option>
            <option v-for="item in itemPool" :key="item.item_id" :value="item.item_id">{{ item.item_name }}</option>
          </select>
        </div>
        <p v-else class="text-sm font-medium">{{ selectedItem?.item_name }} · {{ editingMonth }}</p>
        <template v-if="selectedItem">
          <div class="grid gap-4 sm:grid-cols-2">
            <div class="grid gap-2 text-sm">
              <label for="allocation-action">Action</label>
              <select id="allocation-action" v-model="draft.action" class="pmu-field" @change="draft.unit_cost = ''">
                <option v-for="action in actionOptions" :key="action" :value="action">{{ actionLabels[action] }}</option>
              </select>
            </div>
            <div class="grid gap-2 text-sm">
              <label for="allocation-priority">Priority</label>
              <select id="allocation-priority" v-model="draft.urgent" class="pmu-field">
                <option :value="true">Urgent</option>
                <option :value="false">Planned</option>
              </select>
            </div>
          </div>
          <div class="grid items-start gap-4 sm:grid-cols-2">
            <div class="grid gap-2 text-sm">
              <label for="allocation-quantity">{{ draft.action === "repair" ? "Units to repair" : "Units still needed" }}</label>
              <input id="allocation-quantity" v-model.number="draft.quantity" type="number" min="0" max="1000000" class="pmu-field" />
              <p v-if="draft.action === 'restock' && editingMonth === currentMonth" class="text-(--pmu-color-muted)">Leave blank to use the stock recommendation after confirmed deliveries.</p>
            </div>
            <div class="grid gap-2 text-sm">
              <label for="allocation-cost">{{ draft.action === "repair" ? "Total repair quote (₱)" : "Unit cost or quote (₱)" }}</label>
              <input id="allocation-cost" v-model.number="draft.unit_cost" type="number" min="0" max="9999999999.99" step="0.01" class="pmu-field" />
              <p v-if="draft.action !== 'repair' && selectedItem.unit_cost !== null" class="text-(--pmu-color-muted)">Recorded unit cost: {{ formatMoney(selectedItem.unit_cost) }}</p>
            </div>
          </div>
          <div v-if="draft.action === 'restock' && editingMonth === currentMonth && draft.quantity === ''" class="grid gap-2 text-sm">
            <label for="allocation-incoming">Confirmed incoming units</label>
            <input id="allocation-incoming" v-model.number="draft.incoming_quantity" type="number" min="0" max="1000000" class="pmu-field" />
          </div>
          <div class="grid gap-2 text-sm">
            <label for="allocation-reason">Reason for this estimate</label>
            <input id="allocation-reason" v-model="draft.reason" maxlength="255" class="pmu-field" />
          </div>
        </template>
        <p v-if="saveError" role="alert" class="text-sm text-error">{{ saveError }}</p>
      </form>
    </template>
    <template #footer>
      <UButton color="neutral" variant="outline" @click="dialogOpen = false">Close</UButton>
      <UButton type="submit" form="stock-allocation-form" :disabled="!selectedItem" :loading="saving">Save estimate</UButton>
    </template>
  </UModal>

  <UModal
    v-model:open="bulkOpen"
    title="Add multiple stock estimates"
    :ui="{
      content: 'rounded-(--pmu-nested-dialog-radius) sm:max-w-5xl',
    }"
  >
    <template #body>
      <form id="bulk-stock-allocation-form" class="pmu-form" @submit.prevent="saveBulkAllocations">
        <div class="pmu-toolbar">
          <div class="text-sm">
            <p class="font-medium">{{ allocationCategories[bulkCategory] }} · {{ bulkMonth }}</p>
            <p class="text-(--pmu-color-muted)">Select the items to include. Existing estimates are prefilled.</p>
          </div>
          <UButton size="sm" variant="outline" type="button" @click="selectBulkRows(selectedBulk.length !== bulkRows.length)">
            {{ selectedBulk.length === bulkRows.length ? "Clear selection" : "Select all" }}
          </UButton>
        </div>
        <fieldset
          v-for="row in bulkRows"
          :key="row.item.item_id"
          class="min-w-0 rounded-(--pmu-compact-card-radius) border border-default bg-(--pmu-color-surface) p-(--pmu-compact-card-inset) shadow-sm"
        >
          <legend class="sr-only">{{ row.item.item_name }}</legend>
          <label class="flex cursor-pointer items-start gap-4">
            <input v-model="row.included" type="checkbox" class="mt-1 size-4 shrink-0 accent-(--pmu-color-primary)" />
            <span>
              <span class="block font-medium">{{ row.item.item_name }}</span>
              <span class="block text-sm text-(--pmu-color-muted)">{{ row.item.category_type }} · {{ row.item.current_quantity }} left</span>
            </span>
          </label>
          <div v-if="row.included" class="mt-4 space-y-4 text-sm leading-5">
            <div class="bulk-estimate-fields grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <label>
                Action
                <select v-model="row.entry.action" class="pmu-field" @change="row.entry.unit_cost = ''">
                  <option v-for="action in actionsFor(row.item)" :key="action" :value="action">{{ actionLabels[action] }}</option>
                </select>
              </label>
              <label>
                Priority
                <select v-model="row.entry.urgent" class="pmu-field">
                  <option :value="true">Urgent</option>
                  <option :value="false">Planned</option>
                </select>
              </label>
              <label>
                {{ row.entry.action === "repair" ? "Units to repair" : "Units still needed" }}
                <input v-model.number="row.entry.quantity" type="number" min="0" max="1000000" class="pmu-field" />
              </label>
              <label>
                {{ row.entry.action === "repair" ? "Total repair quote (₱)" : "Unit cost or quote (₱)" }}
                <input v-model.number="row.entry.unit_cost" type="number" min="0" max="9999999999.99" step="0.01" class="pmu-field" />
              </label>
            </div>
            <div class="bulk-estimate-fields grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <label class="lg:col-span-3">
                Reason for this estimate
                <input v-model="row.entry.reason" maxlength="255" class="pmu-field" />
              </label>
              <label v-if="row.entry.action === 'restock' && bulkMonth === currentMonth && row.entry.quantity === ''">
                Confirmed incoming units
                <input v-model.number="row.entry.incoming_quantity" type="number" min="0" max="1000000" class="pmu-field" />
              </label>
            </div>
          </div>
        </fieldset>
        <p v-if="bulkError" role="alert" class="text-sm text-error">{{ bulkError }}</p>
      </form>
    </template>
    <template #footer>
      <UButton color="neutral" variant="outline" :disabled="bulkSaving" @click="bulkOpen = false">Close</UButton>
      <UButton type="submit" form="bulk-stock-allocation-form" :disabled="!selectedBulk.length" :loading="bulkSaving">
        Save {{ selectedBulk.length }} {{ selectedBulk.length === 1 ? "estimate" : "estimates" }}
      </UButton>
    </template>
  </UModal>
</template>

<style scoped>
.bulk-estimate-fields > label {
  display: flex;
  min-width: 0;
  flex-direction: column;
  justify-content: space-between;
  gap: var(--pmu-space-8);
}

</style>
