<script setup lang="ts">
import { ref, onMounted } from "vue";
import { useRoute } from "vue-router";
import { useToast } from "#imports";
import { apiFetch } from "~/composables/useApiFetch";

const route = useRoute();
const toast = useToast();

const email = ref("");
const loading = ref(false);
const submitted = ref(false);

onMounted(() => {
  if (typeof route.query.email === "string") {
    email.value = route.query.email;
  }
});

const handleSubmit = async () => {
  if (loading.value) return;
  if (!email.value.trim()) {
    toast.add({ title: "Error", description: "Enter your email address.", color: "error" });
    return;
  }

  loading.value = true;
  submitted.value = false;
  try {
    await apiFetch("/v1/auth/forgot-password", {
      method: "POST",
      body: JSON.stringify({ email: email.value.trim() }),
      headers: { "Content-Type": "application/json" },
      parseJson: true,
      throwOnError: true,
    });
    submitted.value = true;
  } catch (err: any) {
    const message = err?.body?.message ?? "Unable to send reset email.";
    toast.add({ title: "Error", description: message, color: "error" });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <section class="space-y-6">
    <NuxtLink to="/" class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-primary hover:underline">
      <UIcon name="i-lucide-arrow-left" class="size-4" aria-hidden="true" />
      Back to Sign In
    </NuxtLink>
    <div class="space-y-2">
      <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">Forgot Password</h1>
      <p class="text-sm text-muted">Enter the email address you use to sign in.</p>
    </div>

    <UForm class="space-y-4" :disabled="loading" @submit.prevent="handleSubmit">
      <UFormField label="Email">
        <UInput
          v-model="email" type="email" autocomplete="email" size="lg" required
          placeholder="Email" class="w-full" @update:model-value="submitted = false"
        />
      </UFormField>
      <UButton type="submit" block size="lg" class="min-h-11" :loading="loading">Send Reset Link</UButton>
      <p v-if="submitted" role="status" class="text-sm text-muted">
        If an account matches that email, check your inbox and spam folder for a reset link.
      </p>
    </UForm>

  </section>
</template>
