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

const route = useRoute();
const pageTitles: Record<string, string> = {
  "/": "Sign In",
  "/forgot-password": "Forgot Password",
  "/reset-password": "Reset Password",
  "/dashboard": "Dashboard",
  "/transactions": "Transactions",
  "/stakeholders": "Stakeholders",
  "/stakeholders/buyers": "Buyers",
  "/stakeholders/brokers": "Brokers",
  "/inventory": "Inventory",
  "/inventory/inventory-list": "Inventory",
  "/inventory/planning": "Inventory Planning",
  "/revenue": "Revenue",
  "/forecast": "Forecasting",
  "/reports": "Reports",
  "/reports/daily": "Daily Reports",
  "/reports/monthly": "Monthly Reports",
  "/reports/yearly": "Yearly Reports",
  "/cms": "CMS",
  "/cms/accounts": "Access Control",
  "/audit-logs": "Audit Logs",
  "/fee-types": "Fee Types",
  "/profile": "Profile",
  "/profile/change_password": "Change Password",
  "/settings": "Settings",
  "/import": "Import",
  "/weather": "Weather",
};

useHead({
  title: computed(() => {
    const path = route.path.replace(/\/+$/, "") || "/";
    const section = "/" + path.split("/")[1];
    const page = pageTitles[path] ?? pageTitles[section];
    return page ? page + " | PMU Pasacao" : "PMU Pasacao";
  }),
});
</script>