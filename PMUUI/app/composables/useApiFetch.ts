// composables/useApiFetch.ts
import { ref } from "vue";
import { accessToken, clearSession } from "./useAuth";

export const loading = ref(false);
let requestCount = 0;

type ApiFetchOptions = RequestInit & {
  parseJson?: boolean;
  throwOnError?: boolean;
  timeout?: number;
};

/**
 * Universal API Fetch (Nuxt 4)
 *
 * - JSON support
 * - Sanctum Bearer token auto-attach
 * - Centralized error handling
 * - SSR safe
 * - Request timeout support
 */
export async function apiFetch<T = any>(
  input: string,
  init: ApiFetchOptions = {},
): Promise<Response | T> {
  const config = useRuntimeConfig();
  const router = useRouter();
  const baseURL = config.public.apiBase + "/api" as string;
  // + "/api"

  const { timeout = 30000, parseJson, throwOnError, ...fetchInit } = init;

  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), timeout);

  const buildHeaders = (token?: string | null) => {
    const headers = new Headers(fetchInit.headers);

    if (token) {
      headers.set("Authorization", `Bearer ${token}`);
    }

    if (!headers.has("Accept")) {
      headers.set("Accept", "application/json");
    }

    if (fetchInit.body && !headers.has("Content-Type") && !(fetchInit.body instanceof FormData)) {
      headers.set("Content-Type", "application/json");
    }

    return headers;
  };

  const execute = (token?: string | null) =>
    fetch(`${baseURL}${input}`, {
      ...fetchInit,
      credentials: "include",
      headers: buildHeaders(token),
      signal: controller.signal,
    });

  const token = accessToken.value;
  let response: Response;

  requestCount++;
  loading.value = true;

  try {
    response = await execute(token);
  } catch (err: any) {
    clearTimeout(timeoutId);
    if (err.name === "AbortError") {
      throw new Error("Request timeout");
    }
    throw err;
  } finally {
    clearTimeout(timeoutId);
    requestCount--;
    loading.value = requestCount > 0;
  }

  if (response.status === 401) {
    if (token && token === accessToken.value) {
      clearSession();
      if (input !== "/v1/auth/me") void router.push("/");
    }
    throw new Error("Unauthorized");
  }

  // fetch with redirect: "manual" does not follow 3xx responses.
  // Treat 3xx (e.g. 302 to /login or /profile) as an auth/session error
  // instead of parsing the redirect target's HTML as JSON.
  if (response.status >= 300 && response.status < 400) {
    throw new Error("Session expired. Please log in again.");
  }

  return handleResponse<T>(response, { parseJson, throwOnError });
}

async function handleResponse<T>(
  response: Response,
  init: { parseJson?: boolean; throwOnError?: boolean },
): Promise<Response | T> {
  if (init.throwOnError && !response.ok) {
    let errorBody: any = null;

    try {
      errorBody = await response.json();
    } catch {
      errorBody = await response.text();
    }

    throw {
      status: response.status,
      body: errorBody,
    };
  }

  if (init.parseJson) {
    if (response.status === 204) {
      return null as T;
    }

    if (!response.ok) {
      throw new Error(`HTTP ${response.status}: ${response.statusText}`);
    }

    const contentType = response.headers.get("content-type") || "";
    if (!contentType.includes("application/json")) {
      const text = await response.text();
      throw new Error(
        `Expected JSON response but received ${contentType || "no content-type"}: ${text.slice(0, 200)}`,
      );
    }

    return (await response.json()) as T;
  }

  return response;
}
