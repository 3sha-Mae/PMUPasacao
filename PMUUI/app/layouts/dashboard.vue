<script setup lang="ts">
import AppFooter from '~/components/layouts/AppFooter.vue';
import AppHeader from '~/components/layouts/AppHeader.vue';
import AppSidebar from '~/components/layouts/AppSidebar.vue';

const route = useRoute();
const navigationOpen = ref(false);
watch(() => route.path, () => { navigationOpen.value = false; });

</script>

<template>
  <div class="pmu-shell flex h-dvh overflow-hidden bg-slate-100 dark:bg-slate-900">

    <AppSidebar collapsible id="desktop-sidebar" class="hidden shrink-0 lg:flex" />

    <div class="flex min-w-0 flex-1 flex-col overflow-hidden">

      <AppHeader>
        <USlideover
          v-model:open="navigationOpen"
          side="left"
          title="Navigation"
          :ui="{ content: 'max-w-72', body: 'flex min-h-0 p-0 sm:p-0' }"
        >
          <UButton
            class="size-10 justify-center lg:hidden"
            icon="i-lucide-menu"
            variant="ghost"
            color="neutral"
            aria-label="Open navigation"
          />
          <template #body>
            <AppSidebar class="w-full" />
          </template>
        </USlideover>
      </AppHeader>

      <main class="min-h-0 flex-1 overflow-y-auto">
        <div class="pmu-content-width py-4 sm:py-6">
          <slot />
        </div>
      </main>

      <AppFooter />

    </div>

  </div>
</template>
