<template>
  <UCard>
    <div class="flex items-center justify-between">
      <div>
        <p class="text-sm text-gray-500" :class="{ 'animate-pulse': loading }">{{ label }}</p>
        <h2 class="text-3xl font-bold mt-1">
          <span v-if="loading" class="h-8 w-32 bg-gray-200 animate-pulse rounded inline-block" />
          <span v-else>{{ value }}</span>
        </h2>
      </div>
    </div>
  </UCard>
</template>

<script setup lang="ts">
defineProps({
  icon: { type: String, required: true },
  label: { type: String, required: true },
  value: { type: String, required: true },
  color: { type: String, default: "text-slate-700" },
  loading: { type: Boolean, default: false },
});
</script>
