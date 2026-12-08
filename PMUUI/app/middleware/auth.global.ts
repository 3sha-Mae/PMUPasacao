export default defineNuxtRouteMiddleware(async (to, from) => {
  if (import.meta.server) {
    return;
  }

  const publicPages = ["/", "/forgot-password", "/reset-password"];
  const normalizedPath = to.path.length > 1 ? to.path.replace(/\/+$/, "") : to.path;

  if (publicPages.includes(normalizedPath)) {
    return;
  }

  const { accessToken, hydrateUser } = useAuth();
  if (!accessToken.value) return navigateTo("/");

  await hydrateUser(from.matched.length > 0);
  if (!accessToken.value) return navigateTo("/");

  const { can, isPortManager } = usePermissions();
  if (normalizedPath === "/cms/accounts") {
    if (!isPortManager() || (!can("view users") && !can("view roles"))) return navigateTo("/dashboard");
    return;
  }

  const protectedPages = {
    "/cms": "view settings",
    "/revenue": "view reports",
    "/reports": "view reports",
    "/audit-logs": "view audit logs",
  };
  for (const [path, permission] of Object.entries(protectedPages)) {
    if ((normalizedPath === path || normalizedPath.startsWith(path + "/")) && !can(permission)) {
      return navigateTo("/dashboard");
    }
  }
});
