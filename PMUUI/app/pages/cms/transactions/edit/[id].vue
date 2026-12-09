<script setup lang="ts">
import { apiFetch } from '~/composables/useApiFetch'
import { onMounted, reactive, watch, ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useToast } from '#imports'
import { unwrapTransaction, useTransactionFeedback, type TransactionResponse } from "~/composables/useTransactionFeedback";

definePageMeta({
  layout: "dashboard",
});

const toast = useToast();
const notifyTransactionSaved = useTransactionFeedback();
const router = useRouter();
const route = useRoute();
const id = route.params.id;

const form = reactive({
  id: Number(id),
  stakeholder_id: null as number | null,
  transaction_date: "",
  status: "",
  remarks: "",
  items: [] as {
    fee_type_id: number | null;
    historicalFeeName?: string;
    quantity: number;
    unit_price: number;
  }[],
});

const stakeholders = ref<{ id: number; name: string }[]>([]);
const feeTypes = ref<{ id: number; fee_name: string; base_rate: number | string }[]>([]);
const saving = ref(false);
const stakeholdersLoaded = ref(false);
const feeTypesLoaded = ref(false);
const stakeholdersLoading = ref(false);
const feeTypesLoading = ref(false);

onMounted(async () => {
  const t = unwrapTransaction(await apiFetch('/v1/transactions/' + id, { parseJson: true }) as any) as any;

  if (t.stakeholder) {
    stakeholders.value = [{ id: t.stakeholder.id, name: t.stakeholder.name }];
  }

  form.items = (t.items ?? []).map((item: any) => ({
    fee_type_id: item.fee_type_id,
    historicalFeeName: item.fee_type?.recordable === false ? item.fee_type.fee_name : undefined,
    quantity: item.quantity,
    unit_price: Number(item.unit_price),
  }));

  if (t.items) {
    t.items.forEach((item: any) => {
      if (item.fee_type && item.fee_type.recordable !== false && !feeTypes.value.find(f => f.id === item.fee_type.id)) {
        feeTypes.value.push({
          id: item.fee_type.id,
          fee_name: item.fee_type.fee_name,
          base_rate: item.unit_price,
        });
      }
    });
  }

  if (form.items.length === 0) {
    form.items.push({
      fee_type_id: null,
      historicalFeeName: undefined as string | undefined,
      quantity: 1,
      unit_price: 0,
    });
  }

  Object.assign(form, {
    id: t.id,
    stakeholder_id: t.stakeholder_id,
    transaction_date: (t.transaction_date ?? "").toString().slice(0, 10),
    status: t.status,
    remarks: t.remarks ?? "",
  });
});

async function loadStakeholders() {
  if (stakeholdersLoaded.value || stakeholdersLoading.value) return;
  stakeholdersLoading.value = true;
  try {
    stakeholders.value = ((await apiFetch('/v1/dropdowns/stakeholders', { parseJson: true })) as any).data;
    stakeholdersLoaded.value = true;
  } finally {
    stakeholdersLoading.value = false;
  }
}

async function loadFeeTypes() {
  if (feeTypesLoaded.value || feeTypesLoading.value) return;
  feeTypesLoading.value = true;
  try {
    feeTypes.value = ((await apiFetch('/v1/dropdowns/fee-types', { parseJson: true })) as any).data;
    feeTypesLoaded.value = true;
  } finally {
    feeTypesLoading.value = false;
  }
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

watch(() => form.items, (newItems) => {
  newItems.forEach((item) => {
    const feeType = feeTypes.value.find((f: any) => f.id === item.fee_type_id);
    if (feeType && item.unit_price === 0) {
      item.unit_price = Number(feeType.base_rate);
    }
  });
}, { deep: true });

function calculateSubtotal(item: any) {
  return Number(item.quantity || 0) * Number(item.unit_price || 0);
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat("en-US", {
    style: "currency",
    currency: "PHP",
  }).format(value);
}

function calculateTotal() {
  return form.items.reduce((sum, item) => sum + calculateSubtotal(item), 0);
}

async function save() {
  if (saving.value) return;
  saving.value = true;
  try {
    const items = form.items.map(item => ({
      fee_type_id: item.fee_type_id,
      quantity: item.quantity,
      unit_price: item.unit_price,
      subtotal: calculateSubtotal(item),
    }));

    const payload = {
      stakeholder_id: form.stakeholder_id,
      transaction_date: form.transaction_date,
      status: form.status,
      remarks: form.remarks,
      total_amount: calculateTotal(),
      items: items,
    };

    const response = await apiFetch<TransactionResponse>('/v1/transactions/' + id, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      parseJson: true, throwOnError: true
    });

    notifyTransactionSaved(unwrapTransaction(response as TransactionResponse), true);
    router.push('/cms/transactions');
  } catch (e: any) {
    toast.add({ title: 'Failed to update transaction', description: e.message ?? 'Please try again.', color: 'error' });
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <div class="max-w-3xl">
    <h1 class="text-2xl font-bold mb-8">Edit Transaction #{{ form.id }}</h1>

    <UForm @submit="save">
      <UFormField label="Stakeholder">
        <USelect
          v-model="form.stakeholder_id"
          :items="stakeholders.map((s: any) => ({ label: s.name, value: s.id }))"
          placeholder="Select stakeholder"
          @update:open="(isOpen: boolean) => isOpen && loadStakeholders()"
          :loading="stakeholdersLoading"
        />
      </UFormField>

<UFormField label="Transaction Items" class="mb-4">
        <div v-for="(item, index) in form.items" :key="index" class="pmu-transaction-item">
          <div v-if="item.historicalFeeName" class="min-w-0 w-full text-sm">
            {{ item.historicalFeeName }}
            <p class="text-xs text-muted">Saved fee</p>
          </div>
          <USelect
            v-else
            v-model="item.fee_type_id"
            :items="feeTypes.map((f: any) => ({ label: f.fee_name, value: f.id }))"
            placeholder="Fee Type"
            class="min-w-0 w-full"
            @update:open="(isOpen: boolean) => isOpen && loadFeeTypes()"
            :loading="feeTypesLoading"
          />
          <UInputNumber
            :disabled="!!item.historicalFeeName"
            v-model="item.quantity"
            :min="1"
            placeholder="Qty"
            class="min-w-0 w-full"
          />
          <UInputNumber
            :disabled="!!item.historicalFeeName"
            v-model="item.unit_price"
            :step="0.01"
            :min="0"
            placeholder="Unit Price"
            class="min-w-0 w-full"
          />
          <span class="min-w-0 font-mono text-right text-primary">
            {{ formatCurrency(calculateSubtotal(item)) }}
          </span>
          <UButton
            v-if="!item.historicalFeeName && form.items.length > 1"
            size="xs"
            color="error"
            variant="outline"
            icon="i-lucide-trash-2"
            @click="removeItem(index)"
          />
        </div>
        <UButton
          type="button"
          variant="outline"
          icon="i-lucide-plus"
          class="w-fit"
          @click="addItem"
        >
          Add Item
        </UButton>
      </UFormField>

      <UFormField label="Total Amount">
        <span class="text-2xl font-bold text-success">
          {{ formatCurrency(calculateTotal()) }}
        </span>
      </UFormField>

      <UFormField label="Date">
        <UInput type="date" v-model="form.transaction_date" />
      </UFormField>

      <UFormField label="Status">
        <USelect v-model="form.status" :items="['pending', 'completed', 'cancelled']" />
      </UFormField>

      <UButton type="submit" :loading="saving"> Save </UButton>
    </UForm>
  </div>
</template>
