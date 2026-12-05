<script setup lang="ts">
import type { TableColumn } from "@nuxt/ui";
import { apiFetch } from '~/composables/useApiFetch'
import { onMounted, h, ref, computed, watch } from "vue";
import { usePermissions } from "~/composables/usePermissions";
import { useTablePagination } from "~/composables/useTablePagination";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { can } = usePermissions();
const { registerRefresh } = useRouteRefresh()

const transactions = ref<any[]>([])
const loading = ref(true)

const {
  page,
  pageSize, pageSizeNumber,
  goToPageInput,
  totalPages,
  handleGoToPage,
  data,
  totalItems,
  refresh,
} = useTablePagination(null, 10, {
  fetchData: async (page, pageSize) => {
    loading.value = true;
    try {
      const result = await apiFetch(`/v1/transactions?page=${page}&per_page=${pageSize}`, { parseJson: true });
      return { data: result.data, total: result.meta.total };
    } finally {
      loading.value = false;
    }
  }
})

onMounted(() => {
  registerRefresh(refresh)
})

function formatFeeTypes(items: any[]): string {
  if (!items || items.length === 0) return "-";
  if (items.length === 1) return items[0].fee_type?.fee_name ?? "-";
  return items.map((i: any) => i.fee_type?.fee_name).filter(Boolean).join(", ");
}

type Transactions = {
  id: number;
  type: string;
  amount: number;
  date: string;
};

const columns: TableColumn<Transactions>[] = [
  {
    accessorKey: "id",
    header: "#",
    cell: ({ row }) => `#${row.getValue("id")}`,
  },
  {
    accessorKey: "type",
    header: "Type(s)",
    cell: ({ row }) => {
      const tx = data.value.find(t => t.id === row.getValue("id"));
      return formatFeeTypes(tx?.items ?? []);
    },
  },
  {
    accessorKey: "total_amount",
    header: "Amount",
    meta: {
      class: {
        th: "text-right font-bold text-primary",
        td: "text-right font-mono",
      },
    },
    cell: ({ row }) => {
      const amount = Number.parseFloat(row.getValue("total_amount"));
      const formatted = new Intl.NumberFormat("en-US", {
        style: "currency",
        currency: "PHP",
      }).format(amount);
      return h("span", { class: "font-semibold text-success" }, formatted);
    },
  },
  {
    accessorKey: "transaction_date",
    header: "Date",
    cell: ({ row }) => {
      return new Date(row.getValue('transaction_date')).toLocaleString('en-US', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
      })
    }
  },
];
</script>

<template>
  <div class="min-w-0">
    <div class="flex justify-between mb-6">
      <h1 class="text-2xl font-bold">Transactions</h1>

      <UButton v-if="can('create transactions')" to="/cms/transactions/create"> Add Transaction </UButton>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <UTable
      :data="data"
      :columns="columns"
      :loading="loading"
    >
      <template #action-cell="{ row }">
        <UButton size="xs" :to="`/transactions/${row.original.id}`" icon="i-lucide-eye" ></UButton>
      </template>
    </UTable>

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
        :total="totalItems"
        v-model:page="page"
        :items-per-page="pageSizeNumber"
      />
    </div>
  </div>
</template>
