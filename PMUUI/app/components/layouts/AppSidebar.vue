<script setup lang="ts">
const route = useRoute();
const { can } = usePermissions();
const { logout } = useAuth();

const inventoryOpen = ref(route.path.startsWith('/inventory'));

const menus = [
  {
    title: "Dashboard",
    icon: "i-lucide-layout-dashboard",
    to: "/dashboard",
    permission: null,
  },
  {
    title: "Transactions",
    icon: "i-lucide-receipt",
    to: "/transactions",
    permission: "view transactions",
  },
  {
    title: "Stakeholders",
    icon: "i-lucide-users",
    to: "/stakeholders",
    permission: "view stakeholders",
  },
  {
    title: "Inventory",
    icon: "i-lucide-package",
    permission: null,
    children: [
      {
        title: "Inventory",
        icon: "i-lucide-boxes",
        to: "/inventory/inventory-list",
        permission: "view inventory",
      },
      {
        title: "Planning",
        icon: "i-lucide-calendar-check",
        to: "/inventory/planning",
        permission: "view inventory planning",
      },
    ],
  },
  {
    title: "Revenue",
    icon: "i-lucide-philippine-peso",
    to: "/revenue",
    permission: "view reports",
  },
  {
    title: "Forecasting",
    icon: "i-lucide-chart-line",
    to: "/forecast/sarima",
    permission: "view reports",
  },
  {
    title: "Reports",
    icon: "i-lucide-file-bar-chart",
    to: "/reports",
    permission: "view reports",
  },
  {
    title: "CMS",
    icon: "i-lucide-layout-grid",
    to: "/cms",
    permission: "view settings",
  },
  {
    title: "Audit Logs",
    icon: "i-lucide-scroll-text",
    to: "/audit-logs",
    permission: "view audit logs",
  },
];
</script>

<template>
  <aside class="flex w-64 flex-col bg-[#17395C] text-white dark:bg-slate-950">
    <!-- Logo -->
    <div class="flex h-20 shrink-0 items-center gap-4 border-b border-white/20 px-4">
      <img src="/assets/images/pmu-logo.png" alt="" class="size-16 shrink-0 object-contain" />
      <div>
        <h2 class="font-bold text-lg">PMU PASACAO</h2>
        <p class="text-xs text-slate-300">Fish Port Operations</p>
      </div>
    </div>

    <!-- Menu -->
    <nav aria-label="Main navigation" class="sidebar-menu flex min-h-0 flex-1 flex-col gap-1 overflow-x-hidden overflow-y-auto px-3 py-4">
      <template
        v-for="menu in menus.filter((m) => !m.permission || can(m.permission))"
        :key="menu.title"
      >
        <template v-if="menu.children">
          <button
            type="button"
            :aria-expanded="inventoryOpen"
            @click="inventoryOpen = !inventoryOpen"
            class="flex min-h-11 w-full shrink-0 items-center justify-between gap-3 rounded-xl px-4 py-2 transition lg:min-h-10"
            :class="route.path.startsWith('/inventory') ? 'bg-white text-[#17395C] font-semibold' : 'hover:bg-white/10'"
          >
            <span class="flex items-center gap-3">
              <UIcon :name="menu.icon" class="size-5 shrink-0" />
              <span>{{ menu.title }}</span>
            </span>
            <UIcon
              name="i-lucide-chevron-down"
              class="size-4 transition-transform duration-200"
              :class="inventoryOpen ? 'rotate-180' : ''"
            />
          </button>

          <div v-if="inventoryOpen" class="ml-4 shrink-0 space-y-1 border-l border-white/20 pl-2">
            <NuxtLink
              v-for="child in menu.children.filter((c) => !c.permission || can(c.permission))"
              :key="child.title"
              :to="child.to"
              class="flex items-center gap-3 rounded-lg px-4 py-2 text-sm transition"
              :class="route.path.startsWith(child.to) ? 'bg-white text-[#17395C] font-semibold' : 'hover:bg-white/10'"
            >
              <UIcon :name="child.icon" class="size-4 shrink-0" />
              <span>{{ child.title }}</span>
            </NuxtLink>
          </div>
        </template>

        <NuxtLink
          v-else
          :to="menu.to"
          class="flex min-h-11 shrink-0 items-center gap-3 rounded-xl px-4 py-2 transition lg:min-h-10"
          :class="route.path.startsWith(menu.to) ? 'bg-white text-[#17395C] font-semibold' : 'hover:bg-white/10'"
        >
          <UIcon :name="menu.icon" class="size-5 shrink-0" />
          <span>{{ menu.title }}</span>
        </NuxtLink>
      </template>
    </nav>

    <!-- Logout -->
    <div class="shrink-0 border-t border-white/20 p-3">
      <UButton block icon="i-lucide-log-out" color="neutral" variant="soft" @click="logout()">
        Logout
      </UButton>
    </div>
  </aside>
</template>

<style scoped>
.sidebar-menu {
  scrollbar-width: thin;
  scrollbar-color: rgb(255 255 255 / 45%) transparent;
}

@media (min-height: 48rem) {
  .sidebar-menu {
    gap: var(--pmu-space-8);
  }
}
@media (min-width: 64rem) and (min-height: 48rem) {
  .sidebar-menu > :is(a, button) {
    flex-grow: 1;
  }
}
</style>
