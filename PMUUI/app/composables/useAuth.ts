// composables/useAuth.ts
import { ref } from "vue";
import { useRouter } from "vue-router";

const getStoredToken = (): string | null => {
  if (typeof localStorage !== "undefined") {
    return localStorage.getItem("access_token") ?? sessionStorage.getItem("access_token");
  }
  return null;
};

export const accessToken = ref<string | null>(getStoredToken());
export const user = ref<any>(null);

export function clearSession() {
  accessToken.value = null;
  user.value = null;
  localStorage.removeItem("access_token");
  sessionStorage.removeItem("access_token");
}

export function useAuth() {
  const router = useRouter();

  async function login(email: string, password: string, rememberMe = false) {
    const response = (await apiFetch("/v1/auth/login", {
      method: "POST",
      body: JSON.stringify({ email, password }),
      headers: { "Content-Type": "application/json" },
      parseJson: true,
      throwOnError: true,
    })) as { user: any; token: string };

    accessToken.value = response.token;
    user.value = response.user;

    if (rememberMe) {
      localStorage.setItem("access_token", response.token);
    } else {
      sessionStorage.setItem("access_token", response.token);
    }

    return { status: "SUCCESS" };
  }

  async function logout() {
    const hadToken = !!accessToken.value;

    try {
      if (accessToken.value) {
        await apiFetch("/v1/auth/logout", { method: "POST" });
      }
    } catch {
      // ignore network errors on logout
    }

    clearSession();

    if (hadToken) {
      try {
        router.push("/");
      } catch {
        // ignore navigation errors
      }
    }
  }

  async function hydrateUser(force = false) {
    const token = accessToken.value;
    if (!token || (!force && user.value)) return;

    try {
      const response = (await apiFetch("/v1/auth/me", {
        parseJson: true,
        throwOnError: true,
      })) as { data?: any };

      if (token === accessToken.value && response?.data) {
        user.value = response.data;
      }
    } catch {
      // apiFetch clears expired sessions. Keep the last profile during a temporary network failure.
    }
  }

  function refresh() {
    return Promise.resolve(accessToken.value);
  }

  return { login, logout, refresh, hydrateUser, accessToken, user };
}
