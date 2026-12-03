<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, ref, computed, watch } from "vue";
import { useTablePagination } from "~/composables/useTablePagination";
import { useRouteRefresh } from "~/composables/useRouteRefresh";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { registerRefresh } = useRouteRefresh();

const entityType = ref("revenue_histories");
const file = ref<File | null>(null);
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
    const result = await apiFetch(
      `/v1/imports?page=${page}&per_page=${pageSize}`,
      { parseJson: true },
    );
    return { data: result.data, total: result.meta.total };
  },
});
const uploading = ref(false);

const entityOptions = [
  { label: "Revenue Histories", value: "revenue_histories" },
  { label: "Weather Data", value: "weather_data" },
  { label: "Stakeholders", value: "stakeholders" },
];

function onFileChange(e: Event) {
  const target = e.target as HTMLInputElement;
  file.value = target.files?.[0] ?? null;
}

async function submit() {
  if (!file.value) return;

  uploading.value = true;

  const form = new FormData();
  form.append("entity_type", entityType.value);
  form.append("file", file.value);

  try {
    await apiFetch("/v1/imports", {
      method: "POST",
      body: form,
      parseJson: true,
    });
    file.value = null;
    await load();
  } finally {
    uploading.value = false;
  }
}

async function load() {
  const result = await apiFetch("/v1/imports", { parseJson: true });
  data.value = result.data;
  totalItems.value = result.total;
}

onMounted(() => {
  registerRefresh(load);
});
</script>

<template>
  <div class="p-6 space-y-6">
    <div>
      <!-- <h1 class="text-2xl font-bold">Historical Data Import</h1> -->
      <p class="text-slate-500">
        Import CSV or Excel (.xlsx) logbooks into the system.
      </p>
    </div>

    <UCard>
      <template #header> Upload File </template>
      <UForm @submit="submit">
        <div class="grid gap-4 sm:grid-cols-2">
          <UFormField label="Entity Type" required>
            <USelect v-model="entityType" :options="entityOptions" />
          </UFormField>
          <UFormField label="File (CSV or XLSX)" required>
            <UInput
              type="file"
              accept=".csv,.txt,.xlsx"
              @change="onFileChange"
            />
          </UFormField>
        </div>
        <div class="mt-4">
          <UButton type="submit" :loading="uploading" :disabled="!file">
            Import
          </UButton>
        </div>
      </UForm>
    </UCard>

    <UCard>
      <template #header> Import History </template>

      <div v-if="loading" class="flex items-center justify-center py-20">
        <Loading size="48" color="#3b82f6" />
      </div>

      <div v-else>
        <UTable
          :data="data"
          :columns="[
            {
              accessorKey: 'id',
              header: '#',
              cell: ({ row }) => `#${row.getValue('id')}`,
            },
            { accessorKey: 'entity_type', header: 'Entity' },
            { accessorKey: 'filename', header: 'File' },
            { accessorKey: 'total_rows', header: 'Total Rows' },
            { accessorKey: 'imported_rows', header: 'Imported' },
            { accessorKey: 'skipped_rows', header: 'Skipped' },
            { accessorKey: 'status', header: 'Status' },
          ]"
          :loading="loading"
        >
          <template #status-data="{ row }">
            <UBadge
              :color="
                row.original.status === 'completed'
                  ? 'success'
                  : row.original.status === 'partial'
                    ? 'warning'
                    : 'error'
              "
              variant="subtle"
            >
              {{ row.original.status }}
            </UBadge>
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
    </UCard>
  </div>
</template>
