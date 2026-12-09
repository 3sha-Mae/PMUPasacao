<script setup lang="ts">
import ThemeToggle from '~/components/layouts/ThemeToggle.vue'
import UserDropdown from '~/components/layouts/UserDropdown.vue'

const route = useRoute()
const today = new Date()

const pageTitleLabels: Record<string, string> = {
  dashboard: "Dashboard",
  transactions: "Transactions",
  stakeholders: "Stakeholders",
  inventory: "Inventory",
  revenue: "Revenue",
  forecast: "Forecasting",
  reports: "Reports",
  cms: "CMS",
  "audit-logs": "Audit Logs",
  settings: "Settings",
  profile: "Profile",
}

const pageTitle = computed(() => {
  const segment = route.path.split("/").filter(Boolean)[0] ?? ""
  return pageTitleLabels[segment] ?? "Dashboard"
})

const formatted = computed(() =>
  today.toLocaleDateString("en-PH", {
    weekday: "long",
    month: "long",
    day: "numeric",
    year: "numeric",
  }),
)
</script>

<template>
  <header class="shrink-0 border-b border-default bg-white dark:bg-slate-800">
    <div class="pmu-content-width flex min-h-16 items-center justify-between gap-2 py-2 sm:min-h-20 sm:gap-4">
      <div class="flex min-w-0 items-center gap-1 sm:gap-4">
        <slot />
        <div class="min-w-0">
          <h1 class="truncate text-lg font-bold leading-tight text-highlighted dark:text-slate-100 sm:text-3xl">
            {{ pageTitle }}
          </h1>
          <p class="mt-1 hidden truncate text-sm text-muted sm:block">
            {{ formatted }}
          </p>
        </div>
      </div>
      <div class="flex shrink-0 items-center gap-1 sm:gap-4">
        <ThemeToggle />
        <UserDropdown />
      </div>
    </div>
  </header>
</template>
