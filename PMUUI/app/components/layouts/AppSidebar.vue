<script setup lang="ts">
defineProps<{ collapsible?: boolean }>();

const route = useRoute();
const { can } = usePermissions();
const { logout } = useAuth();

const compact = ref(false);
const navId = useId();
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
  <aside class="flex flex-col bg-[#17395C] text-white dark:bg-slate-950" :class="compact ? 'w-20' : 'w-72'">
    <!-- Logo -->
    <div class="flex h-22 shrink-0 items-center border-b border-white/20" :class="compact ? 'justify-center px-2' : 'gap-4 px-6'">
      <img src="/assets/images/pmu-logo.png" alt="" :class="compact ? 'w-10' : 'w-14'" />
      <div :class="{ 'sr-only': compact }">
        <h2 class="font-bold text-lg">PMU PASACAO</h2>
        <p class="text-xs text-slate-300">Fish Port Operations</p>
      </div>
    </div>

    <div v-if="collapsible" class="flex shrink-0 justify-center px-2 pt-3 pb-1">
      <button
        type="button"
        class="inline-flex min-h-8 min-w-9 items-center justify-center gap-2 rounded-lg border border-white/40 bg-white/10 text-sm font-medium text-white hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
        :class="compact ? 'px-2' : 'px-3'"
        :aria-expanded="!compact"
        :aria-controls="navId"
        :title="compact ? 'Expand sidebar' : undefined"
        @click="compact = !compact"
      >
        <UIcon :name="compact ? 'i-lucide-panel-left-open' : 'i-lucide-panel-left-close'" class="size-4 shrink-0" />
        <span :class="{ 'sr-only': compact }">{{ compact ? "Expand sidebar" : "Collapse sidebar" }}</span>
      </button>
    </div>

    <!-- Menu -->
    <nav :id="navId" class="sidebar-menu min-h-0 flex-1 space-y-1 overflow-x-hidden overflow-y-auto py-2" :class="compact ? 'px-2' : 'px-4'">
      <template
        v-for="menu in menus.filter((m) => !m.permission || can(m.permission))"
        :key="menu.title"
      >
        <template v-if="menu.children">
          <button
            type="button"
            :aria-expanded="inventoryOpen"
            :title="compact ? menu.title : undefined"
            @click="inventoryOpen = !inventoryOpen"
            class="flex min-h-11 w-full items-center rounded-xl py-2 transition lg:min-h-10"
            :class="[
              compact ? 'justify-center px-2' : 'justify-between gap-4 px-4',
              inventoryOpen || (compact && route.path.startsWith('/inventory'))
                ? 'bg-white text-[#17395C] font-semibold'
                : 'hover:bg-white/10',
            ]"
          >
            <span class="flex items-center gap-4">
              <UIcon :name="menu.icon" class="size-5 shrink-0" />
              <span :class="{ 'sr-only': compact }">{{ menu.title }}</span>
            </span>
            <UIcon
              v-if="!compact"
              name="i-lucide-chevron-down"
              class="size-4 transition-transform duration-200"
              :class="inventoryOpen ? 'rotate-180' : ''"
            />
          </button>

          <div v-if="inventoryOpen" class="space-y-1" :class="compact ? 'ml-1 border-l border-white/30 pl-1' : 'ml-4'">
            <NuxtLink
              v-for="child in menu.children.filter((c) => !c.permission || can(c.permission))"
              :key="child.title"
              :to="child.to"
              :title="compact ? child.title : undefined"
              class="flex items-center rounded-xl text-sm transition"
              :class="[
                compact ? 'min-h-10 justify-center px-2' : 'gap-4 py-2 pl-12 pr-4',
                route.path.startsWith(child.to)
                  ? 'bg-white text-[#17395C] font-semibold'
                  : 'hover:bg-white/10',
              ]"
            >
              <UIcon :name="child.icon" class="size-4 shrink-0" />
              <span :class="{ 'sr-only': compact }">{{ child.title }}</span>
            </NuxtLink>
          </div>
        </template>

        <NuxtLink
          v-else
          :to="menu.to"
          :title="compact ? menu.title : undefined"
          class="flex min-h-11 items-center rounded-xl py-2 transition lg:min-h-10"
          :class="[
            compact ? 'justify-center px-2' : 'gap-4 px-4',
            route.path.startsWith(menu.to)
              ? 'bg-white text-[#17395C] font-semibold'
              : 'hover:bg-white/10',
          ]"
        >
          <UIcon :name="menu.icon" class="size-5 shrink-0" />
          <span :class="{ 'sr-only': compact }">{{ menu.title }}</span>
        </NuxtLink>
      </template>
    </nav>

    <!-- Logout -->
    <div class="shrink-0 border-t border-white/20" :class="compact ? 'p-2' : 'p-3'">
      <UButton block icon="i-lucide-log-out" color="neutral" variant="soft" :title="compact ? 'Logout' : undefined" @click="logout()">
        <span :class="{ 'sr-only': compact }">Logout</span>
      </UButton>
    </div>
  </aside>
</template>

<style scoped>
.sidebar-menu {
  scrollbar-width: thin;
  scrollbar-color: rgb(255 255 255 / 45%) transparent;
}
</style>
