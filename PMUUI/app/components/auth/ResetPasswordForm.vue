<script setup lang="ts">
import { ref, computed } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useToast } from "#imports";
import { apiFetch } from "~/composables/useApiFetch";

const route = useRoute();
const router = useRouter();
const toast = useToast();

const token = computed(() => typeof route.query.token === "string" ? route.query.token : "");
const email = computed(() => typeof route.query.email === "string" ? route.query.email : "");

const password = ref("");
const confirmPassword = ref("");
const loading = ref(false);

const showPassword = ref(false);
const showConfirm = ref(false);

const passwordsMatch = computed(() => password.value === confirmPassword.value);

const handleSubmit = async () => {
  if (loading.value) return;
  if (!password.value || !confirmPassword.value) {
    toast.add({ title: "Error", description: "Fill in both password fields.", color: "error" });
    return;
  }

  if (!passwordsMatch.value) {
    toast.add({ title: "Error", description: "Passwords do not match.", color: "error" });
    return;
  }

  if (password.value.length < 8) {
    toast.add({ title: "Error", description: "Password must be at least 8 characters.", color: "error" });
    return;
  }

  if (!token.value || !email.value) {
    toast.add({ title: "Error", description: "Invalid or missing reset link.", color: "error" });
    return;
  }

  loading.value = true;
  try {
    await apiFetch("/v1/auth/reset-password", {
      method: "POST",
      body: JSON.stringify({
        token: token.value,
        email: email.value,
        password: password.value,
        password_confirmation: confirmPassword.value,
      }),
      headers: { "Content-Type": "application/json" },
      parseJson: true,
      throwOnError: true,
    });
    toast.add({ title: "Password reset", description: "Your password has been updated.", color: "success" });
    router.push("/");
  } catch (err: any) {
    const message = err?.body?.message ?? "Unable to reset password.";
    toast.add({ title: "Error", description: message, color: "error" });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <section class="space-y-6">
    <div class="space-y-2">
      <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">Reset Password</h1>
      <p class="text-sm text-muted">Choose a new password with at least 8 characters.</p>
    </div>

    <UForm v-if="token && email" class="space-y-4" :disabled="loading" @submit.prevent="handleSubmit">
      <UFormField label="New Password">
        <UInput
          v-model="password" :type="showPassword ? 'text' : 'password'" autocomplete="new-password"
          size="lg" class="w-full" required
        >
          <template #trailing>
            <UButton
              type="button" color="neutral" variant="link" size="sm"
              :icon="showPassword ? 'i-lucide-eye-off' : 'i-lucide-eye'"
              :aria-label="showPassword ? 'Hide new password' : 'Show new password'" :aria-pressed="showPassword"
              @click="showPassword = !showPassword"
            />
          </template>
        </UInput>
      </UFormField>
      <UFormField label="Confirm Password">
        <UInput
          v-model="confirmPassword" :type="showConfirm ? 'text' : 'password'" autocomplete="new-password"
          size="lg" class="w-full" required
        >
          <template #trailing>
            <UButton
              type="button" color="neutral" variant="link" size="sm"
              :icon="showConfirm ? 'i-lucide-eye-off' : 'i-lucide-eye'"
              :aria-label="showConfirm ? 'Hide confirmation password' : 'Show confirmation password'"
              :aria-pressed="showConfirm" @click="showConfirm = !showConfirm"
            />
          </template>
        </UInput>
      </UFormField>
      <UButton type="submit" block size="lg" class="min-h-11" :loading="loading">Reset Password</UButton>
    </UForm>
    <div v-else class="space-y-2 text-sm">
      <p class="text-muted">This reset link is incomplete.</p>
      <NuxtLink to="/forgot-password" class="font-medium text-primary underline underline-offset-4">Request a new reset link</NuxtLink>
    </div>

    <NuxtLink to="/" class="text-sm font-medium text-primary underline underline-offset-4">Back to Sign In</NuxtLink>
  </section>
</template>
