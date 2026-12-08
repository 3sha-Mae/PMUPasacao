<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from "~/composables/useApiFetch";
import type { SelectItem } from "@nuxt/ui";
import { onMounted, ref, computed, watch, h } from "vue";
import { usePermissions } from "~/composables/usePermissions";
import { useTablePagination } from "~/composables/useTablePagination";
import { useToast } from "#imports";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { can } = usePermissions();
const toast = useToast();
const { registerRefresh } = useRouteRefresh();

const UBadge = resolveComponent("UBadge");
const UButton = resolveComponent("UButton");
const UInput = resolveComponent("UInput");

const items = ref<any[]>([]);
const searchName = ref("");
const searchStatus = ref("all");
const searchCategory = ref("all");

const qtyDraft = ref<Record<number, string>>({});
const qtySaving = ref<Record<number, boolean>>({});

const {
  page,
  pageSizeNumber,
  totalPages,
  data,
  totalItems,
  loading,
  refresh,
} = useTablePagination(null, 30, {
  fetchData: async (page, pageSize) => {
    const params = new URLSearchParams({
      page: page.toString(),
      per_page: pageSize.toString(),
    });
    if (searchName.value) params.append("name", searchName.value);
    if (searchStatus.value && searchStatus.value !== "all")
      params.append("status", searchStatus.value);
    if (searchCategory.value && searchCategory.value !== "all")
      params.append("category", searchCategory.value);

    const result = await apiFetch(`/v1/inventory/items?${params.toString()}`, {
      parseJson: true,
    });
    return { data: result.data, total: result.meta.total };
  },
});

watch([searchName, searchStatus, searchCategory], () => {
  page.value = 1;
  refresh();
});

onMounted(() => {
  registerRefresh(refresh);
});

type Inventory = {
  id: number;
  item_name: string;
  category: string;
  category_type: string;
  quantity: number;
  unit: string;
  minimum_stock: number;
  reorder_quantity: number;
  average_daily_usage: number;
  status: string;
  stock_status: string;
  days_remaining: number | null;
};

const statusColor = {
  available: "success" as const,
  low_stock: "warning" as const,
  out_of_stock: "error" as const,
};

const columns: TableColumn<Inventory>[] = [
  {
    accessorKey: "id",
    header: "#",
    cell: ({ row }) => `#${(page.value - 1) * pageSizeNumber.value + row.index + 1}`,
  },
  {
    accessorKey: "item_name",
    header: "Name",
    meta: { class: { td: "whitespace-normal font-medium" } },
  },
  {
    accessorKey: "category",
    header: "Category",
    meta: { class: { td: "whitespace-normal" } },
  },
  {
    accessorKey: "quantity",
    header: "Quantity",
    cell: ({ row }) => {
      const item = row.original as Inventory;
      const hasPermission = can("edit inventory");

      if (!hasPermission) {
        return h(
          "span",
          { class: "whitespace-nowrap tabular-nums" },
          `${item.quantity ?? 0} ${item.unit}`,
        );
      }

      const id = item.id;
      const draft = qtyDraft.value[id];
      const display = draft !== undefined ? draft : String(item.quantity ?? 0);
      const saving = !!qtySaving.value[id];

      return h("div", { class: "flex items-center gap-1" }, [
        h(
          UButton,
          {
            size: "xs",
            variant: "ghost",
            class: "size-8 shrink-0 justify-center p-0 transition-none",
            "aria-label": `Decrease stock for ${item.item_name}`,
            icon: "i-lucide-minus",
            disabled: (item.quantity ?? 0) <= 0 || saving,
            onClick: () => adjustQuantity(item, -1),
          },
        ),
        h(UInput, {
          type: "number",
          min: 0,
          size: "xs",
          class: "w-16 shrink-0",
          "aria-label": `Quantity for ${item.item_name}`,
          modelValue: display,
          disabled: saving,
          "onUpdate:modelValue": (v: string | number) => {
            qtyDraft.value[id] = String(v ?? "");
          },
          onKeydown: (e: KeyboardEvent) => {
            if (e.key === "Enter") {
              e.preventDefault();
              commitQuantity(item);
            } else if (e.key === "Escape") {
              e.preventDefault();
              delete qtyDraft.value[id];
            }
          },
        }),
        h(
          UButton,
          {
            size: "xs",
            variant: "ghost",
            class: "size-8 shrink-0 justify-center p-0 transition-none",
            "aria-label": `Increase stock for ${item.item_name}`,
            icon: "i-lucide-plus",
            disabled: saving,
            onClick: () => adjustQuantity(item, 1),
          },
        ),
        h("span", { class: "text-sm text-muted" }, item.unit),
      ]);
    },
  },
  {
    accessorKey: "minimum_stock",
    header: "Min Stock",
    meta: { class: { th: "whitespace-nowrap", td: "tabular-nums" } },
  },
  // {
  //   accessorKey: "average_daily_usage",
  //   header: "Avg Daily Usage",
  // },
  {
    accessorKey: "stock_status",
    header: "Stock Status",
    meta: { class: { th: "whitespace-nowrap" } },
    cell: ({ row }) => {
      const value = row.getValue("stock_status") as string;
      const color = statusColor[value as keyof typeof statusColor] ?? "neutral";
      const label = value.replace(/_/g, " ");
      return h(UBadge, { class: "whitespace-nowrap capitalize", color, variant: "subtle" }, () => label);
    },
  },
  // {
  //   accessorKey: "days_remaining",
  //   header: "Days Remaining",
  //   cell: ({ row }) => {
  //     const value = row.getValue("days_remaining") as number | null;
  //     return value !== null && value !== undefined ? value.toFixed(1) : "N/A";
  //   },
  // },
  { accessorKey: "action", header: "Actions" },
];

const categoryOptions: SelectItem[] = [
  { label: "Equipment", value: "Equipment" },
  { label: "Materials", value: "Materials" },
  { label: "Office Supplies", value: "Office Supplies" },
];

const showModal = ref(false);
const modalMode = ref<"create" | "edit" | "view">("create");
const saving = ref(false);
const editingItem = ref<any>(null);

const showDeleteModal = ref(false);
const deletingItem = ref<any>(null);
const deleting = ref(false);

const form = reactive({
  item_name: "",
  category: "",
  quantity: 0,
  unit: "pcs",
  minimum_stock: 0,
});

function openCreate() {
  modalMode.value = "create";
  editingItem.value = null;
  form.item_name = "";
  form.category = "";
  form.quantity = 0;
  form.unit = "pcs";
  form.minimum_stock = 0;
  showModal.value = true;
}

function openView(row: any) {
  modalMode.value = "view";
  editingItem.value = row;
  form.item_name = row.item_name;
  form.category = row.category;
  form.quantity = row.quantity;
  form.unit = row.unit ?? "pcs";
  form.minimum_stock = row.minimum_stock ?? 0;
  showModal.value = true;
}

function openEdit(row: any) {
  modalMode.value = "edit";
  editingItem.value = row;
  form.item_name = row.item_name;
  form.category = row.category;
  form.quantity = row.quantity;
  form.unit = row.unit ?? "pcs";
  form.minimum_stock = row.minimum_stock ?? 0;
  showModal.value = true;
}

async function save() {
  saving.value = true;
  try {
    // Map category to category_type
    const categoryTypeMap: Record<string, string> = {
      Equipment: "equipment",
      Materials: "materials",
      "Office Supplies": "supplies",
    };
    const category_type = categoryTypeMap[form.category] || "supplies";

    const payload = {
      ...form,
      category_type,
    };

    if (modalMode.value === "edit" && editingItem.value) {
      await apiFetch(`/v1/inventory/items/${editingItem.value.id}/update`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
        parseJson: true, throwOnError: true,
      });
      toast.add({ title: "Inventory item updated", color: "success" });
    } else {
      await apiFetch("/v1/inventory/items", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
        parseJson: true, throwOnError: true,
      });
      toast.add({ title: "Inventory item created", color: "success" });
    }
    showModal.value = false;
  } catch (e: any) {
    toast.add({
      title:
        modalMode.value === "edit"
          ? "Failed to update item"
          : "Failed to create item",
      description: e.body?.message ?? e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    refresh();
    saving.value = false;
  }
}

async function confirmDelete(row: any) {
  deletingItem.value = row;
  showDeleteModal.value = true;
}

async function remove(row: any) {
  deleting.value = true;
  try {
    await apiFetch(`/v1/inventory/items/${row.id}`, { method: "DELETE" });
    data.value = data.value.filter((i: any) => i.id !== row.id);
    totalItems.value = Math.max(0, totalItems.value - 1);
    toast.add({ title: "Inventory item deleted", color: "success" });
  } catch (e: any) {
    toast.add({
      title: "Failed to delete item",
      description: e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    showDeleteModal.value = false;
    deletingItem.value = null;
    deleting.value = false;
  }
}

async function adjustQuantity(row: Inventory, delta: number) {
  if (qtySaving.value[row.id] || !can("edit inventory")) return;
  const newQuantity = row.quantity + delta;
  if (newQuantity < 0) return;

  const endpoint = delta > 0 ? "add-stock" : "deduct-stock";
  const quantity = Math.abs(delta);

  qtySaving.value[row.id] = true;
  try {
    const result = await apiFetch<{ data: Inventory }>(`/v1/inventory/items/${row.id}/${endpoint}`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ quantity, ...(delta < 0 ? { deduction_reason: "adjustment" } : {}) }),
      parseJson: true,
      throwOnError: true,
    }) as { data: Inventory };
    Object.assign(row, result.data);
    delete qtyDraft.value[row.id];
    toast.add({
      title: `Quantity ${delta > 0 ? "increased" : "decreased"}`,
      color: "success",
    });
    await refresh();
  } catch (e: any) {
    toast.add({
      title: `Failed to ${delta > 0 ? "add" : "deduct"} stock`,
      description: e.body?.message ?? e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    qtySaving.value[row.id] = false;
  }
}

async function commitQuantity(row: Inventory) {
  const id = row.id;
  const draft = qtyDraft.value[id];
  if (draft === undefined) return;

  const parsed = Number(draft);
  if (!draft.trim() || parsed < 0 || !Number.isSafeInteger(parsed)) {
    delete qtyDraft.value[id];
    toast.add({
      title: "Quantity must be a whole number (0 or more)",
      color: "warning",
    });
    return;
  }

  const newQty = parsed;
  const current = Number(row.quantity ?? 0);
  if (newQty === current) {
    delete qtyDraft.value[id];
    return;
  }

  await adjustQuantity(row, newQty - current);
}
</script>

<template>
  <div class="pmu-page">
    <div v-if="can('create inventory')" class="flex justify-start">
      <!-- <h1 class="text-2xl font-bold">Inventory</h1> -->

      <UButton
        icon="i-lucide-plus"
        @click="openCreate"
      >
        Add Item
      </UButton>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(14rem,1.4fr)_1fr_1fr]">
      <UFormField label="Search by Name" class="min-w-0">
        <UInput
          v-model="searchName"
          placeholder="Item name..."
          class="w-full"
        />
      </UFormField>
      <UFormField label="Filter by Status" class="min-w-0">
        <USelect
          v-model="searchStatus"
          :items="[
            { label: 'All', value: 'all' },
            { label: 'Available', value: 'available' },
            { label: 'Low Stock', value: 'low_stock' },
            { label: 'Out of Stock', value: 'out_of_stock' },
          ]"
          placeholder="Status"
          class="w-full"
        />
      </UFormField>
      <UFormField label="Filter by Category" class="min-w-0">
        <USelect
          v-model="searchCategory"
          :items="[
            { label: 'All', value: 'all' },
            { label: 'Equipment', value: 'Equipment' },
            { label: 'Materials', value: 'Materials' },
            { label: 'Office Supplies', value: 'Office Supplies' },
          ]"
          placeholder="Category"
          class="w-full"
        />
      </UFormField>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <div v-else>
      <UTable
        class="pmu-data-table"
        caption="Inventory items"
        :data="data"
        :columns="columns"
        :loading="loading"
        :ui="{ caption: 'sr-only', th: 'px-3 py-3', td: 'px-3 py-2' }"
      >
        <template #action-cell="{ row }">
          <div class="flex items-center gap-1">
            <UButton
              v-if="can('view inventory')"
              size="xs"
              color="neutral"
              variant="outline"
              icon="i-lucide-eye"
              :aria-label="`View ${row.original.item_name}`"
              title="View"
              @click="openView(row.original)"
            />
            <UButton
              v-if="can('edit inventory')"
              size="xs"
              variant="soft"
              icon="i-lucide-square-pen"
              :aria-label="`Edit ${row.original.item_name}`"
              title="Edit"
              @click="openEdit(row.original)"
            />
            <UButton
              v-if="can('delete inventory')"
              size="xs"
              color="error"
              variant="ghost"
              icon="i-lucide-trash-2"
              :aria-label="`Delete ${row.original.item_name}`"
              title="Delete"
              @click="confirmDelete(row.original)"
            />
          </div>
        </template>
      </UTable>

      <div class="pmu-pagination mt-4">
        <p class="text-sm text-muted">{{ pageSizeNumber }} rows per page</p>
        <p v-if="totalPages === 1" class="text-sm text-muted">Page 1 of 1</p>
        <UPagination
          v-else
          :total="totalItems"
          v-model:page="page"
          :items-per-page="pageSizeNumber"
        />
      </div>
    </div>

    <UModal
      v-model:open="showModal"
      :title="modalMode === 'view' ? 'View Inventory Item' : modalMode === 'edit' ? 'Edit Inventory Item' : 'New Inventory Item'"
    >
      <template #body>
        <div class="pmu-form">
          <UFormField label="Item Name">
            <UInput
              v-model="form.item_name"
              :disabled="modalMode === 'view'"
              class="w-full"
            />
          </UFormField>

          <UFormField label="Category">
            <USelect
              v-model="form.category"
              :items="categoryOptions"
              class="w-full"
              :disabled="modalMode === 'view'"
            />
          </UFormField>

          <div class="grid grid-cols-2 gap-4">
            <UFormField label="Quantity" class="min-w-0">
              <UInput
                type="number"
                v-model="form.quantity"
                :disabled="modalMode === 'view'"
                class="w-full"
              />
            </UFormField>

            <UFormField label="Unit" class="min-w-0">
              <UInput
                v-model="form.unit"
                :disabled="modalMode === 'view'"
                class="w-full"
              />
            </UFormField>
          </div>

          <UFormField label="Minimum Stock" help="Positive stock below this number is marked Low Stock.">
            <UInput
              type="number"
              v-model="form.minimum_stock"
              :disabled="modalMode === 'view'"
              class="w-full"
            />
          </UFormField>

          <UFormField v-if="modalMode === 'view'" label="Stock Status">
            <UInput :model-value="editingItem?.stock_status?.replaceAll('_', ' ')" class="w-full capitalize" disabled />
          </UFormField>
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

    <UModal v-model:open="showDeleteModal">
      <template #header> Confirm Delete </template>
      <template #body>
        <p class="text-center">Are you sure you want to delete this item?</p>
      </template>
      <template #footer>
        <div class="flex justify-end gap-2">
          <UButton variant="ghost" @click="showDeleteModal = false"
            >Cancel</UButton
          >
          <UButton
            color="error"
            @click="remove(deletingItem)"
            :loading="deleting"
          >
            Delete
          </UButton>
        </div>
      </template>
    </UModal>
  </div>
</template>
