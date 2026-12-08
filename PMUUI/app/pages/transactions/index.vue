<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { UButton } from "#components";
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, onUnmounted, ref, computed, watch, h } from "vue";
import { usePermissions } from "~/composables/usePermissions";
import { useTablePagination } from "~/composables/useTablePagination";
import { useToast } from "#imports";
import type { SelectItem } from "@nuxt/ui";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import { receiptFeedback, unwrapTransaction, useTransactionFeedback, type TransactionResponse } from "~/composables/useTransactionFeedback";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { can } = usePermissions();
const toast = useToast();
const notifyTransactionSaved = useTransactionFeedback();
const { registerRefresh } = useRouteRefresh();

const searchQuery = ref("");
const dateFilter = ref("");
const dateFilterEnd = ref("");

const {
  page,
  pageSize,
  pageSizeNumber,
  goToPageInput,
  totalPages,
  handleGoToPage,
  data,
  totalItems,
  loading,
  refresh,
} = useTablePagination(null, 10, {
  fetchData: async (page, pageSize) => {
    const params = new URLSearchParams({
      page: page.toString(),
      per_page: pageSize.toString(),
    });
    if (searchQuery.value) params.append("or_number", searchQuery.value);
    if (dateFilter.value) params.append("date_from", dateFilter.value);
    if (dateFilterEnd.value) params.append("date_to", dateFilterEnd.value);

    const result = await apiFetch(`/v1/transactions?${params.toString()}`, {
      parseJson: true,
    });

    return { data: result.data, total: result.meta.total };
  },
});

const showModal = ref(false);
const modalMode = ref<"create" | "edit" | "view">("create");
const saving = ref(false);
const editingTransaction = ref<any>(null);
const formErrors = ref<string[]>([]);

const stakeholders = ref<any[]>([]);
const feeTypes = ref<any[]>([]);
const stakeholdersLoaded = ref(false);
const feeTypesLoaded = ref(false);
const stakeholdersLoading = ref(false);
const feeTypesLoading = ref(false);

onMounted(() => {
  registerRefresh(refresh);
});
const transactionRevenue = ref<any[]>([]);
const transactionRevenueFeatures = ref<any[]>([]);
const revenueLoading = ref(false);

const form = reactive({
  stakeholder_id: null as number | null,
  or_number: null as string | null,
  items: [
    {
      fee_type_id: null as number | null,
      historicalFeeName: undefined as string | undefined,
      quantity: 1,
      unit_price: 0,
    },
  ],
  transaction_date: "",
  status: "pending",
});

let orCheckTimeout: ReturnType<typeof setTimeout> | null = null;
const orConflict = ref<{ type: string; id: number; name: string } | null>(null);

async function checkOrAvailability(value: string) {
  if (!value || value.length !== 7) {
    orConflict.value = null;
    return;
  }
  const isEditOrView = modalMode.value === "edit" || modalMode.value === "view";
  const excludeType = isEditOrView ? "transaction" : undefined;
  const excludeId =
    isEditOrView && editingTransaction.value
      ? editingTransaction.value.id
      : undefined;
  const params = new URLSearchParams({ or_number: value });
  if (excludeType) params.set("exclude_type", excludeType);
  if (excludeId) params.set("exclude_id", String(excludeId));
  try {
    const result = await apiFetch(
      `/v1/check-or-availability?${params.toString()}`,
      { parseJson: true },
    );
    orConflict.value = result.available ? null : result.conflict;
  } catch {
    orConflict.value = null;
  }
}

watch(
  () => form.or_number,
  (val) => {
    const value = val ?? "";
    // Clear OR conflict if empty or not 7 digits
    if (!value || value.length !== 7) {
      orConflict.value = null;
    }
    // Validate 7 digits
    if (value && !/^\d{7}$/.test(value)) {
      if (!formErrors.value.includes("OR Number must be exactly 7 digits")) {
        formErrors.value.push("OR Number must be exactly 7 digits");
      }
    } else {
      // Remove the 7-digit error if valid
      formErrors.value = formErrors.value.filter(
        (e) => e !== "OR Number must be exactly 7 digits",
      );
    }
    // Debounce OR availability check
    if (value && /^\d{7}$/.test(value)) {
      if (orCheckTimeout) clearTimeout(orCheckTimeout);
      orCheckTimeout = setTimeout(() => checkOrAvailability(value), 300);
    }
  },
);

onUnmounted(() => {
  if (orCheckTimeout) clearTimeout(orCheckTimeout);
});

// Watch orConflict to show availability errors in banner
watch(
  () => orConflict.value,
  (conflict) => {
    if (conflict) {
      const msg = `OR Number already used by ${conflict.type === "stakeholder" ? "Stakeholder" : "Transaction"}: ${conflict.name}`;
      if (!formErrors.value.includes(msg)) {
        formErrors.value.push(msg);
      }
    } else {
      // Remove any OR conflict messages
      formErrors.value = formErrors.value.filter(
        (e) => !e.startsWith("OR Number already used by"),
      );
    }
  },
);

const statusOptions: SelectItem[] = [
  { label: "Pending", value: "pending" },
  { label: "Completed", value: "completed" },
  { label: "Cancelled", value: "cancelled" },
];

async function loadStakeholders() {
  if (stakeholdersLoaded.value || stakeholdersLoading.value) return;
  stakeholdersLoading.value = true;
  try {
    stakeholders.value = (
      (await apiFetch("/v1/dropdowns/stakeholders", { parseJson: true })) as any
    ).data;
    stakeholdersLoaded.value = true;
  } finally {
    stakeholdersLoading.value = false;
  }
}

async function loadFeeTypes() {
  if (feeTypesLoaded.value || feeTypesLoading.value) return;
  feeTypesLoading.value = true;
  try {
    feeTypes.value = (
      (await apiFetch("/v1/dropdowns/fee-types", { parseJson: true })) as any
    ).data;
    feeTypesLoaded.value = true;
    form.items.forEach((item) => {
      const feeType = feeTypes.value.find((f) => f.id === item.fee_type_id);
      if (feeType) {
        item.unit_price = feeType.base_rate;
      }
    });
  } finally {
    feeTypesLoading.value = false;
  }
}

async function loadTransactionRevenue() {
  revenueLoading.value = true;
  try {
    transactionRevenue.value = (await apiFetch(
      "/v1/transaction-revenue?per_page=100",
      { parseJson: true },
    )) as any[];
  } catch {
    // silent
  } finally {
    revenueLoading.value = false;
  }
}

async function loadTransactionRevenueFeatures() {
  try {
    transactionRevenueFeatures.value = (await apiFetch(
      "/v1/transaction-revenue-features?per_page=100",
      { parseJson: true },
    )) as any[];
  } catch {
    // silent
  }
}

async function openCreate() {
  modalMode.value = "create";
  editingTransaction.value = null;
  await loadFeeTypes();
  form.stakeholder_id = null;
  form.or_number = null;
  form.items = [
    {
      fee_type_id: null,
      historicalFeeName: undefined as string | undefined,
      quantity: 1,
      unit_price: 0,
    },
  ];
  form.transaction_date = new Date().toISOString().slice(0, 10);
  form.status = "completed";
  orConflict.value = null;
  formErrors.value = [];
  showModal.value = true;
}

function openView(row: any) {
  modalMode.value = "view";
  editingTransaction.value = row;
  form.stakeholder_id = row.stakeholder_id;
  form.or_number = row.or_number;
  form.transaction_date = (row.transaction_date ?? "").toString().slice(0, 10);
  form.status = row.status;
  orConflict.value = null;
  formErrors.value = [];
  showModal.value = true;
}

async function openEdit(row: any) {
  modalMode.value = "edit";
  editingTransaction.value = row;
  await loadFeeTypes();
  form.stakeholder_id = row.stakeholder_id;
  form.or_number = row.or_number;
  form.items = (row.items ?? []).map((item: any) => ({
    fee_type_id: item.fee_type_id,
    historicalFeeName: item.fee_type?.recordable === false ? item.fee_type.fee_name : undefined,
    quantity: item.quantity,
    unit_price: item.unit_price,
  }));
  form.transaction_date = (row.transaction_date ?? "").toString().slice(0, 10);
  form.status = row.status;
  orConflict.value = null;
  formErrors.value = [];
  showModal.value = true;
}

function addItem() {
  form.items.push({
    fee_type_id: null,
    historicalFeeName: undefined as string | undefined,
    quantity: 1,
    unit_price: 0,
  });
}

function removeItem(index: number) {
  if (form.items.length > 1) {
    form.items.splice(index, 1);
  }
}

function calculateSubtotal(item: any) {
  return Number(item.quantity || 0) * Number(item.unit_price || 0);
}

watch(
  () => form.items,
  (newItems) => {
    newItems.forEach((item) => {
      if (item.fee_type_id) {
        const feeType = feeTypes.value.find((f) => f.id === item.fee_type_id);
        if (feeType) {
          item.unit_price = feeType.base_rate;
        }
      }
    });
  },
  { deep: true },
);

function formatCurrency(value: number) {
  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "PHP",
  }).format(value);
}

function calculateTotal() {
  return form.items.reduce((sum, item) => sum + calculateSubtotal(item), 0);
}

function resetPageAndRefresh() {
  if (page.value !== 1) {
    page.value = 1;
    return;
  }

  goToPageInput.value = 1;
  refresh();
}

function clearFilters() {
  searchQuery.value = "";
  dateFilter.value = "";
  dateFilterEnd.value = "";
  resetPageAndRefresh();
}

function validateForm(): boolean {
  formErrors.value = [];
  let isValid = true;

  if (!form.stakeholder_id) {
    formErrors.value.push("Stakeholder is required");
    isValid = false;
  }
  if (!form.or_number || !/^\d{7}$/.test(form.or_number)) {
    formErrors.value.push("OR Number must be exactly 7 digits");
    isValid = false;
  }
  if (!form.transaction_date) {
    formErrors.value.push("Transaction date is required");
    isValid = false;
  }
  if (form.items.length === 0) {
    formErrors.value.push("At least one transaction item is required");
    isValid = false;
  }
  for (const item of form.items) {
    if (!item.fee_type_id) {
      formErrors.value.push("All items must have a fee type selected");
      isValid = false;
      break;
    }
    if (!item.quantity || item.quantity < 1) {
      formErrors.value.push("Quantity must be at least 1 for all items");
      isValid = false;
      break;
    }
  }
  return isValid;
}

async function save() {
  if (saving.value || !validateForm()) return;

  const editing = modalMode.value === "edit" && Boolean(editingTransaction.value);
  saving.value = true;
  try {
    const items = form.items.map((item) => ({
      fee_type_id: item.fee_type_id,
      quantity: item.quantity,
    }));

    const payload = {
      stakeholder_id: form.stakeholder_id,
      or_number: form.or_number ? String(form.or_number) : null,
      transaction_date: form.transaction_date,
      status: form.status,
      remarks: "",
      items: items,
    };

    const path = editing ? `/v1/transactions/${editingTransaction.value.id}` : "/v1/transactions";
    const response = await apiFetch<TransactionResponse<SavedTransaction>>(path, {
      method: editing ? "PUT" : "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
      parseJson: true,
      throwOnError: true,
    });
    const transaction = unwrapTransaction(response as TransactionResponse<SavedTransaction>);

    showModal.value = false;
    notifyTransactionSaved(transaction, editing, can("view transactions") ? () => openView(transaction) : undefined);
    refresh();
    loadTransactionRevenue();
    loadTransactionRevenueFeatures();
  } catch (failure) {
    const errors = (failure as { body?: { errors?: Record<string, string[]> } }).body?.errors;
    formErrors.value = Object.values(errors ?? {}).flat();
    toast.add({
      title: editing ? "Failed to update transaction" : "Failed to create transaction",
      description: errors?.or_number?.[0] ?? "Please review the transaction and try again.",
      color: "error",
    });
  } finally {
    saving.value = false;
  }
}

async function remove(row: any) {
  if (!confirm("Delete this transaction?")) return;
  try {
    await apiFetch(`/v1/transactions/${row.id}`, { method: "DELETE", throwOnError: true });
  } catch {
    toast.add({ title: "Failed to delete transaction", description: "Please try again.", color: "error" });
    return;
  }
  data.value = data.value.filter((t: any) => t.id !== row.id);
  totalItems.value = Math.max(0, totalItems.value - 1);
  toast.add({ title: "Transaction deleted", color: "success" });
}

type Transaction = {
  id: number;
  or_number?: string | null;
  stakeholder?: { name: string } | null;
  total_amount?: number | string | null;
  transaction_date?: string | null;
  status?: string | null;
  items?: { fee_type?: { fee_name: string } | null }[];
};
type SavedTransaction = Transaction & { or_number: string | null };

function formatFeeTypes(items: Transaction["items"]) {
  return items?.map((item) => item.fee_type?.fee_name).filter(Boolean).join(", ") || "—";
}

function formatTransactionAmount(amount: Transaction["total_amount"]) {
  return amount == null || !Number.isFinite(Number(amount))
    ? "—"
    : formatCurrency(Number(amount));
}

function formatTransactionDate(date: Transaction["transaction_date"]) {
  if (!date) return "—";
  const parsed = new Date(date.slice(0, 10));
  if (Number.isNaN(parsed.getTime())) return "—";
  return parsed.toLocaleDateString("en-US", {
    day: "numeric", month: "short", year: "numeric", timeZone: "UTC",
  });
}

const revenueStatuses = {
  completed: { label: "Revenue Active", class: "text-emerald-800 dark:text-emerald-300" },
  cancelled: { label: "Revenue Reversed", class: "text-red-800 dark:text-red-300" },
  pending: { label: "Pending", class: "text-amber-800 dark:text-amber-300" },
};

const RevenueImpact = ({ status }: { status: Transaction["status"] }) => {
  const impact = revenueStatuses[status as keyof typeof revenueStatuses];
  return h("span", { class: ["font-semibold", impact?.class] }, impact?.label ?? "—");
};

const rowActions = [
  { permission: "view transactions", label: "View transaction", icon: "i-lucide-eye", color: "neutral", run: openView },
  { permission: "edit transactions", label: "Edit transaction", icon: "i-lucide-pencil", color: "neutral", run: openEdit },
  { permission: "delete transactions", label: "Delete transaction", icon: "i-lucide-trash", color: "error", run: remove },
] as const;

const availableRowActions = computed(() => rowActions.filter((action) => can(action.permission)));

const TransactionActions = ({ transaction }: { transaction: Transaction }) => h(
  "div",
  { class: "flex flex-wrap justify-end gap-1" },
  availableRowActions.value.map((action) => h(UButton, {
    key: action.permission,
    "aria-label": action.label,
    title: action.label,
    icon: action.icon,
    color: action.color,
    variant: "ghost",
    size: "xs",
    onClick: () => action.run(transaction),
  })),
);

const columns = computed<TableColumn<Transaction>[]>(() => [
  {
    accessorKey: "or_number",
    header: "OR #",
    meta: { class: { th: "w-22 whitespace-nowrap", td: "whitespace-nowrap" } },
    cell: ({ row }) => row.original.or_number ?? "—",
  },
  {
    accessorKey: "stakeholder",
    header: "Stakeholder",
    meta: { class: { th: "w-[16%]", td: "wrap-anywhere" } },
    cell: ({ row }) => row.original.stakeholder?.name ?? "—",
  },
  {
    id: "type",
    header: "Type(s)",
    cell: ({ row }) => {
      const fees = formatFeeTypes(row.original.items);
      return h("span", { class: "block truncate", title: fees }, fees);
    },
  },
  {
    accessorKey: "total_amount",
    header: "Amount",
    meta: {
      class: {
        th: "w-31 text-right",
        td: "text-right whitespace-nowrap font-mono font-semibold text-slate-900 dark:text-slate-100",
      },
    },
    cell: ({ row }) => formatTransactionAmount(row.original.total_amount),
  },
  {
    id: "revenue_impact",
    header: "Revenue Impact",
    meta: { class: { th: "w-39", td: "whitespace-normal" } },
    cell: ({ row }) => h(RevenueImpact, { status: row.original.status }),
  },
  {
    accessorKey: "transaction_date",
    header: "Date",
    meta: { class: { th: "w-31", td: "whitespace-nowrap" } },
    cell: ({ row }) => formatTransactionDate(row.original.transaction_date),
  },
  ...(availableRowActions.value.length ? [{
    id: "actions",
    header: "Action",
    meta: { class: { th: availableRowActions.value.length === 1 ? "w-20 text-right" : "w-34 text-right" } },
  }] : []),
]);

onMounted(() => {
  loadStakeholders();
  loadFeeTypes();
  loadTransactionRevenue();
  loadTransactionRevenueFeatures();
});
</script>

<template>
  <div class="transactions-layout">
      <UButton
        v-if="can('create transactions')"
        class="mb-4"
        icon="i-lucide-plus"
        @click="openCreate"
      >
        Add Transaction
      </UButton>

    <div class="transaction-filters mb-4 grid items-end gap-4">
      <UFormField label="OR Number" class="min-w-0">
        <UInput
          v-model="searchQuery"
          inputmode="numeric"
          placeholder="Search by OR Number"
          class="w-full"
          :ui="{ base: 'placeholder:text-toned dark:placeholder:text-[#b8c5d4]' }"
          icon="i-lucide-search"
          @keyup.enter="resetPageAndRefresh"
        />
      </UFormField>
      <UFormField label="From Date" class="min-w-0">
        <UInput
          v-model="dateFilter"
          type="date"
          placeholder="From Date"
          class="w-full"
          @change="resetPageAndRefresh"
        />
      </UFormField>
      <UFormField label="To Date" class="min-w-0">
        <UInput
          v-model="dateFilterEnd"
          type="date"
          placeholder="To Date"
          class="w-full"
          @change="resetPageAndRefresh"
        />
      </UFormField>
      <div>
        <UButton type="button" variant="outline" color="neutral" icon="i-lucide-x" @click="clearFilters">
          Clear
        </UButton>
      </div>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <div v-else>
      <p v-if="!data.length" class="rounded-lg border border-default p-4 text-sm text-muted">
        No transactions match the current filters.
      </p>
      <UTable
        v-else
        role="region"
        aria-label="Transaction list"
        tabindex="0"
        class="pmu-data-table"
        caption="Transactions"
        :data="data"
        :columns="columns"
        :ui="{ base: 'w-full min-w-[52rem] table-fixed', th: 'px-4 py-2', td: 'px-4 py-4 text-default dark:text-slate-200', caption: 'sr-only' }"
      >
        <template #actions-cell="{ row }">
          <TransactionActions :transaction="row.original" />
        </template>
      </UTable>

      <div class="pmu-pagination mt-4">
        <div class="flex items-center gap-2">
          <span class="text-sm text-toned">Rows per page:</span>
          <USelect
            v-model="pageSize"
            :items="[5, 10, 20, 30, 50]"
            aria-label="Rows per page"
            class="w-20"
          />
        </div>
        <div class="flex items-center gap-2">
          <span class="text-sm text-toned">Go to page:</span>
          <UInput
            v-model="goToPageInput"
            type="number"
            :min="1"
            :max="totalPages"
            aria-label="Go to page"
            class="w-16"
            @keyup.enter="handleGoToPage"
          />
          <UButton size="sm" @click="handleGoToPage">Go</UButton>
        </div>
        <UPagination
          v-if="totalPages > 1"
          class="max-w-full"
          :total="totalItems"
          v-model:page="page"
          :items-per-page="pageSizeNumber"
        />
      </div>
    </div>

    <UModal
      v-model:open="showModal"
      :title="modalMode === 'view' ? 'View Transaction' : modalMode === 'edit' ? 'Edit Transaction' : 'New Transaction'"
      :close="false"
    >
      <template #body>
        <div class="space-y-4">
          <div
            v-if="formErrors.length > 0"
            class="p-4 bg-red-50 border border-red-200 rounded-lg dark:bg-error/10 dark:border-error/30"
          >
            <ul class="list-disc list-inside text-red-700 dark:text-error text-sm space-y-1">
              <li v-for="(error, i) in formErrors" :key="i">{{ error }}</li>
            </ul>
          </div>

          <UFormField label="Stakeholder" class="mb-4" required>
            <USelectMenu
              v-model="form.stakeholder_id"
              value-key="value"
              class="w-full"
              :items="stakeholders.map((s) => ({ label: s.name, value: s.id }))"
              placeholder="Select stakeholder"
              :disabled="modalMode === 'view'"
              @update:open="(isOpen: boolean) => isOpen && loadStakeholders()"
              :loading="stakeholdersLoading"
            >
              <template #empty="{ searchTerm }">
                <p v-if="searchTerm" class="text-center text-sm text-muted p-2">
                  Input the registered stakeholder.
                </p>
                <p v-else class="text-center text-sm text-muted p-2">
                  No stakeholders available.
                </p>
              </template>
            </USelectMenu>
          </UFormField>

          <UFormField
            label="OR Number"
            class="mb-4"
            :required="modalMode !== 'view'"
            :description="modalMode === 'view' ? receiptFeedback(editingTransaction?.or_number) : 'Enter the 7-digit number from the official receipt.'"
          >
            <UInput
              v-model="form.or_number"
              placeholder="7 digits"
              type="text"
              inputmode="numeric"
              maxlength="7"
              :disabled="modalMode === 'view'"
              class="w-full"
              @input="
                form.or_number = form.or_number?.replace(/\D/g, '').slice(0, 7)
              "
            />
          </UFormField>

          <section v-if="modalMode === 'view'" class="space-y-2">
            <h3 class="text-sm font-semibold text-highlighted">Transaction Items</h3>
            <ul v-if="editingTransaction?.items?.length" class="divide-y divide-default text-sm">
              <li v-for="(item, index) in editingTransaction.items" :key="item.id ?? index" class="flex flex-wrap justify-between gap-2 py-2">
                <span>{{ item.fee_type?.fee_name ?? "—" }} × {{ item.quantity }}</span>
                <span class="font-mono">{{ formatTransactionAmount(item.subtotal) }}</span>
              </li>
            </ul>
            <p v-else class="text-sm text-muted">No fee items recorded.</p>
          </section>
          <UFormField v-else label="Transaction Items" class="mb-4" required>
            <div
              v-for="(item, index) in form.items"
              :key="index"
              class="flex gap-2 mb-2 items-end"
            >
              <div v-if="item.historicalFeeName" class="w-[30%] text-sm">
                {{ item.historicalFeeName }}
                <p class="text-xs text-muted">Saved fee</p>
              </div>
              <USelect
                v-else
                v-model="item.fee_type_id"
                :items="
                  feeTypes.map((f) => ({ label: f.fee_name, value: f.id }))
                "
                placeholder="Fee Type"
                class="w-[30%]"
                :disabled="modalMode === 'view'"
                @update:open="(isOpen: boolean) => isOpen && loadFeeTypes()"
                :loading="feeTypesLoading"
              />
              <UInputNumber
                v-model="item.quantity"
                :min="1"
                placeholder="Qty"
                class="w-[30%]"
                :disabled="!!item.historicalFeeName || modalMode === 'view'"
              />
              <UInputNumber
                v-model="item.unit_price"
                :step="0.01"
                :min="0"
                placeholder="Unit Price"
                class="w-[40%]"
                :disabled="true"
                readonly
              />
              <span class="w-auto font-mono text-right text-primary">
                {{ formatCurrency(calculateSubtotal(item)) }}
              </span>
              <UButton
                v-if="!item.historicalFeeName && modalMode !== 'view' && form.items.length > 1"
                size="xs"
                color="error"
                variant="outline"
                icon="i-lucide-trash-2"
                @click="removeItem(index)"
              />
            </div>
            <UButton
              v-if="modalMode !== 'view'"
              type="button"
              variant="outline"
              icon="i-lucide-plus"
              class="w-fit"
              @click="addItem"
            >
              Add Item
            </UButton>
          </UFormField>

          <UFormField label="Total Amount" class="mb-4">
            <span class="font-mono text-2xl font-bold text-highlighted">
              {{ modalMode === "view" ? formatTransactionAmount(editingTransaction?.total_amount) : formatCurrency(calculateTotal()) }}
            </span>
          </UFormField>

          <div class="flex flex-row">
            <UFormField label="Date" class="mb-4 me-4 w-full" required>
              <UInput
                type="date"
                v-model="form.transaction_date"
                class="w-full"
                :disabled="modalMode === 'view'"
              />
            </UFormField>

            <UFormField label="Status" class="mb-4 w-full" required>
              <USelect
                v-model="form.status"
                :items="statusOptions"
                class="w-full"
                :disabled="modalMode === 'view'"
              />
            </UFormField>
          </div>
        </div>
      </template>
      <template #footer>
        <div class="flex justify-end gap-2">
          <UButton variant="ghost" @click="showModal = false">Close</UButton>
          <UButton v-if="modalMode !== 'view'" @click="save" :loading="saving">
            Save
          </UButton>
        </div>
      </template>
    </UModal>
  </div>
</template>

<style scoped>
.transactions-layout {
  container: transactions / inline-size;
}

@container transactions (min-width: 30rem) {
  .transaction-filters {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@container transactions (min-width: 45rem) {
  .transaction-filters {
    grid-template-columns: minmax(12rem, 1.4fr) repeat(2, minmax(9rem, 1fr)) auto;
  }
}
</style>
