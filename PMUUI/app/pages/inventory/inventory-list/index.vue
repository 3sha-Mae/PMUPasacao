<script setup lang="ts">
import InventoryEditStatus from "~/components/inventory/InventoryEditStatus.vue";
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
  recommended_action: string;
  days_remaining: number | null;
};

const statusColor = {
  available: "success" as const,
  low_stock: "warning" as const,
  damaged: "error" as const,
  out_of_stock: "error" as const,
};

const columns: TableColumn<Inventory>[] = [
  {
    accessorKey: "id",
    header: "#",
    cell: ({ row }) => `#${row.index + 1}`,
  },
  {
    accessorKey: "item_name",
    header: "Name",
  },
  {
    accessorKey: "category",
    header: "Category",
  },
  {
    accessorKey: "quantity",
    header: "Quantity",
    cell: ({ row }) => {
      const item = row.original as Inventory;
      const hasPermission = can("adjust inventory adjustments");

      if (!hasPermission) {
        return h(
          "span",
          { class: "flex items-center gap-1" },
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
            class: "p-0 w-6 h-6 flex items-center justify-center",
            disabled: (item.quantity ?? 0) <= 0 || saving,
            onClick: () => adjustQuantity(item, -1),
          },
          () => h("span", { class: "text-lg leading-none" }, "−"),
        ),
        h(UInput, {
          type: "number",
          min: 0,
          size: "xs",
          class: "w-16",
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
            class: "p-0 w-6 h-6 flex items-center justify-center",
            disabled: saving,
            onClick: () => adjustQuantity(item, 1),
          },
          () => h("span", { class: "text-lg leading-none" }, "+"),
        ),
      ]);
    },
  },
  {
    accessorKey: "unit",
    header: "Unit",
  },
  {
    accessorKey: "minimum_stock",
    header: "Min Stock",
  },
  // {
  //   accessorKey: "average_daily_usage",
  //   header: "Avg Daily Usage",
  // },
  {
    accessorKey: "stock_status",
    header: "Stock Status",
    cell: ({ row }) => {
      const value = row.getValue("stock_status") as string;
      const color = statusColor[value as keyof typeof statusColor] ?? "neutral";
      const label = value.replace(/_/g, " ");
      return h(UBadge, { class: "capitalize", color }, () => label);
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
  {
    accessorKey: "recommended_action",
    header: "Recommended action",
    cell: ({ row }) => h("span", { class: "block min-w-32" }, row.original.recommended_action),
  },
  { accessorKey: "action", header: "Actions" },
];

const categoryOptions: SelectItem[] = [
  { label: "Equipment", value: "Equipment" },
  { label: "Materials", value: "Materials" },
  { label: "Office Supplies", value: "Office Supplies" },
];

const createStatusOptions: SelectItem[] = [
  { label: "Available", value: "available" },
  { label: "Inactive", value: "inactive" },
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
  status: "available",
  minimum_stock: 0,
});

function openCreate() {
  modalMode.value = "create";
  editingItem.value = null;
  form.item_name = "";
  form.category = "";
  form.quantity = 0;
  form.unit = "pcs";
  form.status = "available";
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
  form.status = row.status;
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
  form.status = "keep";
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
      status: form.status === "keep" ? undefined : form.status,
      category_type,
    };

    if (modalMode.value === "edit" && editingItem.value) {
      await apiFetch(`/v1/inventory/items/${editingItem.value.id}/update`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
        parseJson: true,
      });
      toast.add({ title: "Inventory item updated", color: "success" });
    } else {
      await apiFetch("/v1/inventory/items", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
        parseJson: true,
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
      description: e.message ?? "Please try again.",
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

async function adjustQuantity(row: any, delta: number) {
  delete qtyDraft.value[row.id];
  const newQuantity = row.quantity + delta;
  if (newQuantity < 0) return;

  const endpoint = delta > 0 ? "add-stock" : "deduct-stock";
  const quantity = Math.abs(delta);

  qtySaving.value[row.id] = true;
  try {
    await apiFetch(`/v1/inventory/items/${row.id}/${endpoint}`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ quantity }),
      parseJson: true,
    });
    toast.add({
      title: `Quantity ${delta > 0 ? "increased" : "decreased"}`,
      color: "success",
    });
    await refresh();
  } catch (e: any) {
    toast.add({
      title: `Failed to ${delta > 0 ? "add" : "deduct"} stock`,
      description: e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    qtySaving.value[row.id] = false;
  }
}

async function commitQuantity(row: any) {
  const id = row.id;
  const draft = qtyDraft.value[id];
  if (draft === undefined) return;

  const parsed = Number(draft);
  if (!Number.isFinite(parsed) || parsed < 0 || !Number.isInteger(parsed)) {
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

  const delta = newQty - current;
  const endpoint = delta > 0 ? "add-stock" : "deduct-stock";
  const quantity = Math.abs(delta);

  qtySaving.value[id] = true;
  try {
    await apiFetch(`/v1/inventory/items/${id}/${endpoint}`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ quantity }),
      parseJson: true,
    });
    delete qtyDraft.value[id];
    toast.add({ title: "Quantity updated", color: "success" });
    await refresh();
  } catch (e: any) {
    toast.add({
      title: "Failed to update quantity",
      description: e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    qtySaving.value[id] = false;
  }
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
            { label: 'Inactive', value: 'inactive' },
            { label: 'Damaged', value: 'damaged' },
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
      <UTable class="pmu-data-table" :data="data" :columns="columns" :loading="loading">
        <template #action-cell="{ row }">
          <UButton
            class="me-2"
            v-if="can('view inventory')"
            size="xs"
            color="info"
            variant="ghost"
            @click="openView(row.original)"
            icon="i-lucide-eye"
          ></UButton>
          <UButton
            class="me-2"
            v-if="can('edit inventory')"
            size="xs"
            color="info"
            @click="openEdit(row.original)"
            icon="i-lucide-edit"
            aria-label="Edit inventory item"
          ></UButton>
          <UButton
            v-if="can('delete inventory')"
            size="xs"
            color="error"
            @click="confirmDelete(row.original)"
            icon="i-lucide-trash"
          ></UButton>
        </template>
      </UTable>

      <div class="pmu-pagination mt-4">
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

          <UFormField label="Minimum Stock" help="Consumables are flagged for restocking at or below this quantity.">
            <UInput
              type="number"
              v-model="form.minimum_stock"
              :disabled="modalMode === 'view'"
              class="w-full"
            />
          </UFormField>

          <InventoryEditStatus
            v-if="modalMode === 'edit'"
            v-model="form.status"
            :current-status="editingItem?.status"
          />
          <UFormField v-else-if="modalMode === 'create'" label="Status">
            <USelect
              v-model="form.status"
              :items="createStatusOptions"
              class="w-full"
            />
          </UFormField>
          <UFormField v-else label="Status">
            <UInput :model-value="form.status?.replaceAll('_', ' ')" class="w-full capitalize" disabled />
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
