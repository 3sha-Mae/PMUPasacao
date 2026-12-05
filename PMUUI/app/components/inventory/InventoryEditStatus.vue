<script setup lang="ts">
defineProps<{ currentStatus?: string | null }>();
const status = defineModel<string>({ required: true });

const choices = [
  { label: "Keep current status", value: "keep" },
  { label: "Available", value: "available" },
  { label: "Low Stock", value: "low_stock" },
  { label: "Out of Stock", value: "out_of_stock" },
];
</script>

<template>
  <UFormField label="Status">
    <USelect v-model="status" :items="choices" aria-label="Status" class="w-full" />
    <p v-if="currentStatus" class="mt-1 text-sm text-muted">
      Current status: <span class="capitalize">{{ currentStatus.replaceAll("_", " ") }}</span>
    </p>
  </UFormField>
</template>
