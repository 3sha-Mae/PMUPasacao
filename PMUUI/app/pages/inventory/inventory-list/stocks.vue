<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import { apiFetch } from '~/composables/useApiFetch'
import { onMounted, ref, computed, watch, h } from 'vue'
import { useTablePagination } from '~/composables/useTablePagination'
import Loading from '~/components/Loading.vue'

definePageMeta({
  layout: "dashboard",
});

const UBadge = resolveComponent('UBadge')

const statusColor = {
  available: 'success' as const,
  low_stock: 'error' as const,
  damaged: 'error' as const,
}

const stocks = ref<any[]>([])
const { page, pageSize, pageSizeNumber, goToPageInput, totalPages, handleGoToPage, data, totalItems, loading } = useTablePagination(null, 10, {
  fetchData: async (page, pageSize) => {
    const result = await apiFetch(`/v1/inventory/items?page=${page}&per_page=${pageSize}`, { parseJson: true })
    return { data: result.data, total: result.meta.total }
  },
})


type Stock = {
  id: number
  item_name: string
  category: string
  category_type: string
  quantity: number
  unit: string
  minimum_stock: number
  reorder_quantity: number
  average_daily_usage: number
  status: keyof typeof statusColor
  stock_status: string
  days_remaining: number | null
}

const columns: TableColumn<Stock>[] = [
  {
    accessorKey: 'id',
    header: '#',
    cell: ({ row }) => `#${row.getValue('id')}`,
  },
  { accessorKey: 'item_name', header: 'Item' },
  { accessorKey: 'category_type', header: 'Type', cell: ({ row }) => {
    const type = row.getValue('category_type')
    const color = type === 'equipment' ? 'primary' : type === 'materials' ? 'success' : 'warning'
    return h(UBadge, { class: 'capitalize', variant: 'subtle', color }, () => type)
  }},
  { accessorKey: 'category', header: 'Category' },
  {
    accessorKey: 'quantity',
    header: 'Quantity',
    meta: { class: { th: "text-right", td: "text-right font-mono" } },
  },
  { accessorKey: 'unit', header: 'Unit' },
  { accessorKey: 'minimum_stock', header: 'Min Stock', meta: { class: { th: "text-right", td: "text-right font-mono" } } },
  { accessorKey: 'reorder_quantity', header: 'Restock Qty', meta: { class: { th: "text-right", td: "text-right font-mono" } } },
  { accessorKey: 'average_daily_usage', header: 'Avg Daily Usage', meta: { class: { th: "text-right", td: "text-right font-mono" } } },
  {
    accessorKey: 'stock_status',
    header: 'Stock Status',
    cell: ({ row }) => {
      const status = row.getValue('stock_status') as keyof typeof statusColor
      return h(UBadge, { class: "capitalize", variant: "subtle", color: statusColor[status] }, () => status)
    },
  },
  {
    accessorKey: 'days_remaining',
    header: 'Days Remaining',
    cell: ({ row }) => {
      const value = row.getValue('days_remaining') as number | null
      return value !== null && value !== undefined ? value.toFixed(1) : 'N/A'
    },
    meta: { class: { th: "text-right", td: "text-right font-mono" } },
  },
  { accessorKey: 'action', header: 'Action' },
]

async function remove(row: any) {
  if (!confirm('Delete this item?')) return
  await apiFetch(`/v1/inventory/items/${row.original.id}`, { method: 'DELETE' })
  data.value = data.value.filter(i => i.id !== row.original.id)
}
</script>

<template>
  <div class="p-6 space-y-5">
    <div class="flex justify-between">
      <h1 class="text-2xl font-bold">Stocks</h1>
      <UButton to="/inventory/inventory-list/create" icon="i-lucide-plus"> Add Item </UButton>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-20">
      <Loading size="48" color="#3b82f6" />
    </div>

    <UTable :data="data" :columns="columns" :loading="loading">
      <template #action-cell="{ row }">
        <UButton size="xs" :to="`/inventory/inventory-list/${row.original.id}`" icon="i-lucide-eye" ></UButton>
        <UButton v-if="can('edit inventory')" size="xs" :to="`/inventory/inventory-list/edit/${row.original.id}`" icon="i-lucide-edit" ></UButton>
        <UButton v-if="can('delete inventory')" size="xs" color="error" variant="ghost" @click="remove(row)" icon="i-lucide-trash" ></UButton>
      </template>
    </UTable>

    <div class="flex items-center justify-between mt-4">
      <div class="flex items-center gap-2">
        <span class="text-sm text-slate-500">Rows per page:</span>
        <USelect v-model="pageSize" :items="[5, 10, 20, 30, 50]" class="w-20" />
      </div>
      <div class="flex items-center gap-2">
        <span class="text-sm text-slate-500">Go to page:</span>
        <UInput v-model="goToPageInput" type="number" :min="1" :max="totalPages" class="w-16" @keyup.enter="handleGoToPage" />
        <UButton size="sm" @click="handleGoToPage">Go</UButton>
      </div>
      <UPagination :total="totalItems" v-model:page="page" :items-per-page="pageSizeNumber" />
    </div>
  </div>
</template>
