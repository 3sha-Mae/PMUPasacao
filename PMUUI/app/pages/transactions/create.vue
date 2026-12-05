<script setup lang="ts">
import { apiFetch } from "~/composables/useApiFetch";
import { onMounted, watch, ref } from "vue";
import { useRouter } from "vue-router";
import { useToast } from "#imports";
import { unwrapTransaction, useTransactionFeedback, type TransactionResponse } from "~/composables/useTransactionFeedback";
import type { SelectItem } from "@nuxt/ui";

definePageMeta({
  layout: "dashboard",
});

const toast = useToast();
const notifyTransactionSaved = useTransactionFeedback();
const router = useRouter();

const stakeholders = ref([]);
const feeTypes = ref([]);
const saving = ref(false);
const stakeholdersLoaded = ref(false);
const feeTypesLoaded = ref(false);
const stakeholdersLoading = ref(false);
const feeTypesLoading = ref(false);

const form = reactive({
  stakeholder_id: null,
  items: [
    {
      fee_type_id: null,
      quantity: 1,
      unit_price: 0,
    },
  ],
  transaction_date: "",
  or_number: "",
  status: "pending",
});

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
  } finally {
    feeTypesLoading.value = false;
  }
}

function addItem() {
  form.items.push({
    fee_type_id: null,
    quantity: 1,
    unit_price: 0,
  });
}

function removeItem(index: number) {
  if (form.items.length > 1) {
    form.items.splice(index, 1);
  }
}

watch(
  () => form.items,
  (newItems) => {
    newItems.forEach((item) => {
      const feeType = feeTypes.value.find((f) => f.id === item.fee_type_id);
      if (feeType && item.unit_price === 0) {
        item.unit_price = feeType.base_rate;
      }
    });
  },
  { deep: true },
);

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
  if (!/^\d{7}$/.test(form.or_number)) {
    toast.add({ title: "Check the OR number", description: "Enter the 7-digit number from the official receipt.", color: "error" });
    return;
  }
  saving.value = true;
  try {
    const items = form.items.map((item) => ({
      fee_type_id: item.fee_type_id,
      quantity: item.quantity,
      unit_price: item.unit_price,
      subtotal: calculateSubtotal(item),
    }));

    const payload = {
      stakeholder_id: form.stakeholder_id,
      transaction_date: form.transaction_date,
      or_number: form.or_number,
      status: form.status,
      remarks: "",
      total_amount: calculateTotal(),
      items: items,
    };

    const response = await apiFetch<TransactionResponse>("/v1/transactions", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload),
      parseJson: true,
    });

    notifyTransactionSaved(unwrapTransaction(response as TransactionResponse), false);
    router.push("/transactions");
  } catch (e: any) {
    toast.add({
      title: "Failed to create transaction",
      description: e.message ?? "Please try again.",
      color: "error",
    });
  } finally {
    saving.value = false;
  }
}

const items = ref<SelectItem[]>([
  {
    label: "Pending",
    value: "pending",
  },
  {
    label: "Completed",
    value: "completed",
  },
  {
    label: "Cancelled",
    value: "cancelled",
  },
]);
</script>

<template>
  <div class="max-w-3xl">
    <h1 class="text-2xl font-bold mb-8">Create Transaction</h1>

    <UForm @submit="save">
      <UFormField label="Stakeholder" class="mb-4">
        <USelect
          class="w-full"
          v-model="form.stakeholder_id"
          :items="stakeholders.map((s) => ({ label: s.name, value: s.id }))"
          placeholder="Select stakeholder"
          @update:open="(isOpen: boolean) => isOpen && loadStakeholders()"
          :loading="stakeholdersLoading"
        />
      </UFormField>

      <UFormField label="Transaction Items" class="mb-4">
        <div
          v-for="(item, index) in form.items"
          :key="index"
          class="pmu-transaction-item"
        >
          <USelect
            v-model="item.fee_type_id"
            :items="feeTypes.map((f) => ({ label: f.fee_name, value: f.id }))"
            placeholder="Fee Type"
            class="min-w-0 w-full"
            @update:open="(isOpen: boolean) => isOpen && loadFeeTypes()"
            :loading="feeTypesLoading"
          />
          <UInputNumber
            v-model="item.quantity"
            :min="1"
            placeholder="Qty"
            class="min-w-0 w-full"
          />
          <UInputNumber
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
            v-if="form.items.length > 1"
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

      <UFormField label="Total Amount" class="mb-4">
        <span class="text-2xl font-bold text-success">
          {{ formatCurrency(calculateTotal()) }}
        </span>
      </UFormField>

      <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <UFormField label="OR Number" required class="min-w-0">
          <UInput v-model="form.or_number" type="text" inputmode="numeric" maxlength="7" pattern="[0-9]{7}" required class="w-full" />
        </UFormField>
        <UFormField label="Date" class="min-w-0">
          <UInput type="date" v-model="form.transaction_date" class="w-full"/>
        </UFormField>

        <UFormField label="Status" class="min-w-0">
          <USelect v-model="form.status" :items="items"  class="w-full"/>
        </UFormField>
      </div>
      <UButton type="submit" :loading="saving"> Save </UButton>
    </UForm>
  </div>
</template>
