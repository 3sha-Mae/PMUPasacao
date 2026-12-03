<template>
  <UApp>
    <GlobalProgress />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </UApp>
</template>

<script setup lang="ts">
import GlobalProgress from "~/components/GlobalProgress.vue";
</script>