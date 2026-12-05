<template>
  <UCard class="h-full" :ui="{ body: 'p-4 sm:p-6' }">
    <div class="flex min-w-0 flex-col gap-1">
      <p class="text-sm leading-5 text-pretty text-muted sm:min-h-10" :class="{ 'animate-pulse': loading }">{{ label }}</p>
      <h2 class="break-words text-2xl font-bold leading-tight tabular-nums text-highlighted sm:text-3xl">
        <span v-if="loading" class="inline-block h-8 w-32 max-w-full animate-pulse rounded bg-elevated" />
        <span v-else>{{ value }}</span>
      </h2>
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
