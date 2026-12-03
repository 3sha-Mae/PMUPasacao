export default defineNuxtRouteMiddleware((to) => {
  if (import.meta.server) {
    return;
  }

  const publicPages = ["/", "/forgot-password", "/reset-password"];
  const normalizedPath = to.path.length > 1 ? to.path.replace(/\/+$/, "") : to.path;

  if (publicPages.includes(normalizedPath)) {
    return;
  }

  const { accessToken } = useAuth();

  if (!accessToken.value) {
    return navigateTo("/");
  }
});
