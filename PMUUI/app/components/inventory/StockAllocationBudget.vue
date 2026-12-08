<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import {
  allocationCategory, budgetAllocation, defaultAllocation,
  type Allocation, type AllocationAction, type AllocationStock,
} from "~/utils/stockAllocation";

const props = defineProps<{ stock: AllocationStock[]; canEdit: boolean }>();
const { isPortManager } = usePermissions();
const now = new Date();
const month = new Intl.DateTimeFormat("sv-SE", {
  timeZone: "Asia/Manila", year: "numeric", month: "2-digit",
}).format(now);
const currency = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });
const entries = ref<Allocation[]>([]);
const loading = ref(true);
const error = ref(false);
const savedByItem = computed(() => new Map(entries.value.map((entry) => [entry.item_id, entry])));
const budgetRows = computed(() => props.stock
  .flatMap((item) => {
    const row = budgetAllocation(item, savedByItem.value.get(item.item_id));
    return row ? [row] : [];
  })
  .sort((first, second) => Number(second.item.stock_status === "out_of_stock") - Number(first.item.stock_status === "out_of_stock")
    || first.item.item_name.localeCompare(second.item.item_name)));
async function loadAllocations() {
  loading.value = true;
  error.value = false;
  try {
    entries.value = await apiFetch<Allocation[]>(`/v1/inventory/planning/allocations?month=${month}`, {
      parseJson: true, throwOnError: true,
    }) as Allocation[];
  } catch {
    error.value = true;
  } finally {
    loading.value = false;
  }
}
onMounted(loadAllocations);

const actionLabels: Record<AllocationAction, string> = {
  restock: "Restock supplies", purchase: "Buy equipment", replace: "Replace equipment", repair: "Repair equipment",
};
const dialogOpen = ref(false);
const saving = ref(false);
const saveError = ref("");
const selectedItem = ref<AllocationStock>();
const draft = reactive({
  action: "restock" as AllocationAction,
  quantity: "" as number | "",
  incoming_quantity: "" as number | "",
  unit_cost: "" as number | "",
  reason: "",
});
const actionOptions = computed<AllocationAction[]>(() =>
  selectedItem.value && allocationCategory(selectedItem.value) === "equipment"
    ? ["purchase", "replace", "repair"] : ["restock"],
);
const usesTarget = computed(() => draft.action !== "repair" && selectedItem.value?.status !== "damaged"
  && selectedItem.value?.replenishment_target != null);

function openAllocation(item: AllocationStock) {
  if (!props.canEdit || loading.value || error.value) return;
  selectedItem.value = item;
  const saved = savedByItem.value.get(item.item_id) ?? defaultAllocation(item);
  draft.action = saved.action;
  draft.quantity = saved.quantity ?? "";
  draft.incoming_quantity = saved.incoming_quantity;
  draft.unit_cost = saved.unit_cost ?? "";
  draft.reason = saved.reason ?? "";
  saveError.value = "";
  dialogOpen.value = true;
}

async function saveAllocation() {
  const item = selectedItem.value;
  if (!item || saving.value) return;
  saving.value = true;
  saveError.value = "";
  const saved = savedByItem.value.get(item.item_id);
  const legacyQuantity = item.replenishment_target == null && saved?.action === draft.action ? saved.quantity : null;
  const entry: Allocation = {
    item_id: item.item_id,
    action: draft.action,
    urgent: saved?.urgent ?? false,
    quantity: draft.action === "repair"
      ? (draft.quantity === "" ? null : draft.quantity)
      : legacyQuantity,
    incoming_quantity: draft.action === "repair" ? 0 : draft.incoming_quantity || 0,
    unit_cost: isPortManager() && !usesTarget.value ? (draft.unit_cost === "" ? null : draft.unit_cost) : saved?.unit_cost ?? null,
    reason: draft.reason.trim() || null,
  };
  const { item_id, unit_cost, ...fields } = entry;
  try {
    await apiFetch(`/v1/inventory/planning/items/${item_id}/allocation`, {
      method: "PUT",
      body: JSON.stringify({ month, ...fields, ...(isPortManager() ? { unit_cost } : {}) }),
      throwOnError: true,
    });
    entries.value = [...entries.value.filter((saved) => saved.item_id !== item_id), entry];
    dialogOpen.value = false;
  } catch (error) {
    const failure = error as { body?: { message?: string } };
    saveError.value = failure.body?.message ?? "Unable to save this estimate. Try again.";
  } finally {
    saving.value = false;
  }
}

defineExpose({ budgetRows, loading, error, openAllocation });
</script>

<template>
  <UModal v-model:open="dialogOpen" :title="`Edit estimate · ${selectedItem?.item_name ?? ''}`">
    <template #body>
      <form id="stock-allocation-form" class="pmu-form" @submit.prevent="saveAllocation">
        <label v-if="actionOptions.length > 1" class="grid gap-2 text-sm">
          Action
          <select v-model="draft.action" class="pmu-field" @change="draft.unit_cost = ''">
            <option v-for="action in actionOptions" :key="action" :value="action">{{ actionLabels[action] }}</option>
          </select>
        </label>
        <div class="grid items-start gap-4 sm:grid-cols-2">
          <label v-if="draft.action === 'repair'" class="grid gap-2 text-sm">
            Units to repair
            <input v-model.number="draft.quantity" type="number" min="0" max="1000000" class="pmu-field" />
          </label>
          <label v-if="isPortManager() && !usesTarget" class="grid gap-2 text-sm">
            {{ draft.action === "repair" ? "Total repair quote (₱)" : "Unit cost or quote (₱)" }}
            <input v-model.number="draft.unit_cost" type="number" min="0" max="9999999999.99" step="0.01" class="pmu-field" />
            <span v-if="draft.action !== 'repair' && selectedItem?.unit_cost != null" class="text-muted">
              Recorded unit cost {{ currency.format(selectedItem.unit_cost) }}
            </span>
          </label>
        </div>
        <label v-if="draft.action !== 'repair' && !usesTarget" class="grid gap-2 text-sm">
          Confirmed incoming units
          <input v-model.number="draft.incoming_quantity" type="number" min="0" max="1000000" class="pmu-field" />
        </label>
        <label class="grid gap-2 text-sm">
          Reason for this estimate
          <input v-model="draft.reason" maxlength="255" class="pmu-field" />
        </label>
        <p v-if="saveError" role="alert" class="text-sm text-error">{{ saveError }}</p>
      </form>
    </template>
    <template #footer>
      <UButton color="neutral" variant="outline" @click="dialogOpen = false">Close</UButton>
      <UButton type="submit" form="stock-allocation-form" :loading="saving">Save estimate</UButton>
    </template>
  </UModal>
</template>
