<script setup lang="ts">
import type { TableColumn } from '@nuxt/ui'
import { apiFetch } from '~/composables/useApiFetch'
import { onMounted, computed, watch, ref } from 'vue'
import { getPaginationRowModel } from '@tanstack/vue-table'
import { useTablePagination } from '~/composables/useTablePagination'
import Loading from '~/components/Loading.vue'

definePageMeta({
  layout: "dashboard",
});

const currency = (value: number) =>
  new Intl.NumberFormat("en-US", { style: "currency", currency: "PHP" }).format(value)

const selectedDate = ref(new Date().toISOString().slice(0, 10))
const dateStr = computed(() => selectedDate.value)

const transactions = ref<any[]>([])
const loading = ref(false)
const { page, pageSize, pageSizeNumber, goToPageInput, tablePagination, totalPages, handleGoToPage } = useTablePagination(() => transactions.value.length)
const total = ref(0)
const collectionWorkbook = ref(false)
const count = ref(0)

function formatFeeTypes(items: any[]): string {
  if (!items || items.length === 0) return "-";
  if (items.length === 1) return items[0].fee_type?.fee_name ?? "-";
  return items.map((i: any) => i.fee_type?.fee_name).filter(Boolean).join(", ");
}

async function loadData() {
  loading.value = true
  const report = (await apiFetch('/v1/reports/daily?date=' + dateStr.value, { parseJson: true })) as any
  total.value = Number(report.total ?? 0)
  collectionWorkbook.value = Boolean(report.collection_workbook)
  count.value = Number(report.count ?? 0)
  transactions.value = (report.transactions ?? []).map((t: any) => ({
    id: t.id,
    type: formatFeeTypes(t.items ?? []),
    stakeholder: t.stakeholder?.name ?? "-",
    amount: t.total_amount,
    time: (t.transaction_date ?? "").toString().slice(11, 16) || "-",
  }))
  loading.value = false
}

onMounted(loadData)
watch(dateStr, loadData)

function exportCsv() {
  window.open('/v1/reports/daily/excel?date=' + dateStr.value, '_blank')
}

function exportPdf() {
  window.open('/v1/reports/daily/pdf?date=' + dateStr.value, '_blank')
}

function exportXlsx() {
  window.open('/v1/reports/daily/xlsx?date=' + dateStr.value, '_blank')
}

function exportDetailXlsx() {
  window.open('/v1/reports/transaction/xlsx?type=daily&date=' + dateStr.value, '_blank')
}

type Transaction = {
  id: number
  type: string
  stakeholder: string
  amount: number
  time: string
}

const columns: TableColumn<Transaction>[] = [
  {
    accessorKey: 'id',
    header: '#',
    cell: ({ row }) => `#${row.getValue('id')}`,
  },
  { accessorKey: 'type', header: 'Type(s)' },
  { accessorKey: 'stakeholder', header: 'Stakeholder' },
  { accessorKey: 'time', header: 'Time' },
  {
    accessorKey: 'amount',
    header: 'Amount',
    meta: { class: { th: "text-right", td: "text-right font-mono" } },
    cell: ({ row }) => currency(Number(row.getValue("amount"))),
  },
]
</script>

<template>
  <div class="pmu-page">
    <div class="flex items-center justify-between flex-wrap gap-2">
      <div>
        <h1 class="text-2xl font-bold">Daily Report</h1>
        <p class="text-muted">{{ new Date(dateStr.value + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) }}</p>
      </div>
      <div class="flex items-center gap-2 flex-wrap">
        <UInput v-model="selectedDate" type="date" class="w-40" />
        <UButton icon="i-lucide-download" @click="exportCsv"> Export CSV </UButton>
        <UButton icon="i-lucide-file-spreadsheet" variant="outline" @click="exportXlsx"> Export Excel </UButton>
        <UButton icon="i-lucide-file-columns" variant="outline" @click="exportDetailXlsx"> Export Excel (Detail) </UButton>
        <UButton icon="i-lucide-file-text" variant="outline" @click="exportPdf"> Export PDF </UButton>
      </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
      <UCard>
        <template #header> Transactions Today </template>
        <p class="text-2xl font-bold">{{ count }}</p>
      </UCard>
      <UCard>
        <template #header> Total Collection </template>
        <p class="text-2xl font-bold text-success">{{ currency(total) }}</p>
        <p v-if="collectionWorkbook" class="text-sm text-muted">Actual total from the collection workbook. The table lists individual receipts recorded in PMU.</p>
      </UCard>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>

    <UTable :data="transactions" :columns="columns" :pagination-options="{ getPaginationRowModel: getPaginationRowModel() }" v-model:pagination="tablePagination" :loading="loading" />

    <div class="flex items-center justify-between mt-4">
      <div class="flex items-center gap-2">
        <span class="text-sm text-muted">Rows per page:</span>
        <USelect v-model="pageSize" :items="[5, 10, 20, 30, 50]" class="w-20" />
      </div>
      <div class="flex items-center gap-2">
        <span class="text-sm text-muted">Go to page:</span>
        <UInput v-model="goToPageInput" type="number" :min="1" :max="totalPages" class="w-16" @keyup.enter="handleGoToPage" />
        <UButton size="sm" @click="handleGoToPage">Go</UButton>
      </div>
      <UPagination :total="transactions.length" v-model:page="page" :items-per-page="pageSizeNumber" />
    </div>
  </div>
</template>