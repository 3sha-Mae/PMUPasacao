<script setup lang="ts">
import { apiFetch } from '~/composables/useApiFetch'
import { onMounted, ref, computed, watch, h } from 'vue'
import { usePermissions } from '~/composables/usePermissions'
import { getPaginationRowModel } from '@tanstack/vue-table'
import { useTablePagination } from '~/composables/useTablePagination'
import Loading from '~/components/Loading.vue'

definePageMeta({
  layout: "dashboard",
});

const route = useRoute()
const id = route.params.id
const { can } = usePermissions()

const UBadge = resolveComponent('UBadge')

const item = ref<any>(null)
const itemLogs = ref<any[]>([])
const { page, pageSize, pageSizeNumber, goToPageInput, tablePagination, totalPages, handleGoToPage } = useTablePagination(() => itemLogs.value.length)
const loading = ref(true)
const showAddStock = ref(false)
const showDeductStock = ref(false)
const stockQty = ref(1)
const deductionReason = ref('')

onMounted(async () => {
  loading.value = true
  item.value = (await apiFetch(`/v1/inventory/items/${id}`, { parseJson: true })).data
  itemLogs.value = (await apiFetch(`/v1/inventory/items/${id}/logs`, { parseJson: true })) as any[]
  loading.value = false
})

async function remove() {
  if (!confirm('Delete this inventory item?')) return
  await apiFetch(`/v1/inventory/items/${id}`, { method: 'DELETE' })
  useRouter().push('/inventory/inventory-list')
}

async function submitAddStock() {
  await apiFetch(`/v1/inventory/items/${id}/add-stock`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ quantity: stockQty.value }),
    parseJson: true,
    throwOnError: true,
  })
  showAddStock.value = false
  stockQty.value = 1
  item.value = (await apiFetch(`/v1/inventory/items/${id}`, { parseJson: true })).data
  itemLogs.value = (await apiFetch(`/v1/inventory/items/${id}/logs`, { parseJson: true })) as any[]
}

async function submitDeductStock() {
  if (!deductionReason.value) return
  await apiFetch(`/v1/inventory/items/${id}/deduct-stock`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ quantity: stockQty.value, deduction_reason: deductionReason.value }),
    parseJson: true,
    throwOnError: true,
  })
  showDeductStock.value = false
  stockQty.value = 1
  deductionReason.value = ''
  item.value = (await apiFetch(`/v1/inventory/items/${id}`, { parseJson: true })).data
  itemLogs.value = (await apiFetch(`/v1/inventory/items/${id}/logs`, { parseJson: true })) as any[]
}
</script>

<template>
  <div class="pmu-page">
    <UButton icon="i-lucide-arrow-left" variant="ghost" to="/inventory/inventory-list"> Back </UButton>

    <div v-if="item" class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-2xl font-bold">{{ item.item_name }}</h1>
          <p class="text-slate-500">Inventory Item #{{ item.id }}</p>
        </div>
        <div class="flex gap-2">
          <UButton v-if="can('edit inventory')" :to="`/inventory/inventory-list/edit/${item.id}`"  icon="i-lucide-edit" > Edit </UButton>
          <UButton v-if="can('delete inventory')" color="error" variant="ghost"  @click="remove" icon="i-lucide-trash" > Delete </UButton>
        </div>
      </div>

      <div class="grid gap-4 sm:grid-cols-4">
        <UCard>
          <template #header> Category Type </template>
          <UBadge :color="item.category_type === 'equipment' ? 'primary' : item.category_type === 'materials' ? 'success' : 'warning'" variant="subtle" class="capitalize">
            {{ item.category_type }}
          </UBadge>
        </UCard>
        <UCard>
          <template #header> Category </template>
          <p class="text-xl font-semibold">{{ item.category }}</p>
        </UCard>
        <UCard>
          <template #header> Quantity </template>
          <p class="text-xl font-semibold">{{ item.quantity }} {{ item.unit }}</p>
        </UCard>
        <UCard>
          <template #header> Stock Status </template>
          <UBadge :color="item.stock_status === 'available' ? 'success' : item.stock_status === 'low_stock' ? 'warning' : 'error'" variant="subtle" class="capitalize">
            {{ item.stock_status?.replace(/_/g, ' ') }}
          </UBadge>
        </UCard>
      </div>

      <UCard>
        <template #header>Recommended action</template>
        <p class="font-semibold text-highlighted">{{ item.recommended_action }}</p>
        <p class="mt-1 text-sm text-muted">
          {{ item.quantity }} {{ item.unit }} on hand · Minimum stock {{ item.minimum_stock }} {{ item.unit }}.
        </p>
      </UCard>

      <div class="grid gap-4 sm:grid-cols-3">
        <UCard>
          <template #header> Minimum Stock </template>
          <p class="text-xl font-semibold">{{ item.minimum_stock }}</p>
        </UCard>
        <UCard>
          <template #header> Restock Quantity </template>
          <p class="text-xl font-semibold">{{ item.reorder_quantity }}</p>
        </UCard>
        <UCard>
          <template #header> Avg Daily Usage </template>
          <p class="text-xl font-semibold">{{ item.average_daily_usage }}</p>
        </UCard>
      </div>

      <div v-if="item.days_remaining !== null && item.days_remaining !== undefined" class="grid gap-4 sm:grid-cols-1">
        <UCard class="border-info">
          <template #header> Estimated Days Remaining </template>
          <p class="text-xl font-semibold text-info">{{ item.days_remaining.toFixed(1) }} days</p>
        </UCard>
      </div>

      <div v-if="can('edit inventory')" class="flex gap-2">
        <UButton v-if="!showAddStock" icon="i-lucide-plus" @click="showAddStock = true"> Add Stock </UButton>
        <UButton v-if="!showDeductStock" color="error" variant="outline" icon="i-lucide-minus" @click="showDeductStock = true"> Deduct Stock </UButton>
      </div>

      <UCard v-if="showAddStock">
        <template #header> Add Stock </template>
        <UForm class="pmu-form" @submit="submitAddStock">
          <UFormField label="Quantity" required>
            <UInput type="number" v-model="stockQty" :min="1" class="w-full" />
          </UFormField>
          <div class="flex flex-wrap gap-2">
            <UButton type="submit"> Confirm </UButton>
            <UButton variant="ghost" @click="showAddStock = false"> Cancel </UButton>
          </div>
        </UForm>
      </UCard>

      <UCard v-if="showDeductStock">
        <template #header> Deduct Stock </template>
        <UForm class="pmu-form" @submit="submitDeductStock">
          <UFormField label="Quantity" required>
            <UInput type="number" v-model="stockQty" :min="1" class="w-full" />
          </UFormField>
          <div class="grid gap-2 text-sm">
            <label for="deduction-reason">Reason</label>
            <select id="deduction-reason" v-model="deductionReason" required class="pmu-field">
              <option disabled value="">Choose a reason</option>
              <option value="operations">Issued for operations</option>
              <option value="damage">Damaged or discarded</option>
              <option value="adjustment">Stock count adjustment</option>
            </select>
          </div>
          <div class="flex flex-wrap gap-2">
            <UButton type="submit" color="error"> Confirm </UButton>
            <UButton variant="ghost" @click="showDeductStock = false"> Cancel </UButton>
          </div>
        </UForm>
      </UCard>

      <UCard>
        <template #header> Stock Movement Logs </template>
        <UTable :data="itemLogs" :columns="[
          { accessorKey: 'id', header: '#', cell: ({ row }) => `#${row.getValue('id')}` },
          { accessorKey: 'action', header: 'Action', cell: ({ row }) => {
            const action = row.getValue('action')
            const color = action === 'add' ? 'success' : action === 'deduct' ? 'error' : 'warning'
            return h(UBadge, { color, variant: 'subtle' }, () => action)
          }},
          { accessorKey: 'quantity_changed', header: 'Qty Changed', meta: { class: { th: 'text-right', td: 'text-right font-mono' } } },
          { accessorKey: 'deduction_reason', header: 'Reason', cell: ({ row }) => row.original.deduction_reason ?? '—' },
          { accessorKey: 'user', header: 'User', cell: ({ row }) => row.original.user?.name ?? '-' },
          { accessorKey: 'created_at', header: 'Date', cell: ({ row }) => new Date(row.original.created_at).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) },
        ]" :pagination-options="{ getPaginationRowModel: getPaginationRowModel() }" :pagination="tablePagination">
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
          <UPagination :total="itemLogs.length" v-model:page="page" :items-per-page="pageSizeNumber" />
        </div>
      </UCard>
    </div>

    <div v-else class="flex items-center justify-center py-12">
      <Loading size="48" color="#3b82f6" />
    </div>
  </div>
</template>
