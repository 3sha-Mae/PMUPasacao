<script setup lang="ts">
import { useRouter } from "vue-router";
import { useAuth } from "~/composables/useAuth";
import { useToast } from "#imports";

const router = useRouter();
const auth = useAuth();
const toast = useToast();

const username = ref("");
const loading = ref(false);

const show = ref(false);
const password = ref("");

const rememberMe = ref(false);

const handleSubmit = async () => {
  if (loading.value) return;
  if (!username.value || !password.value) {
    toast.add({ title: "Error", description: "Enter your email and password.", color: "error" });
    return;
  }

  loading.value = true;
  try {
    await auth.login(username.value.trim(), password.value, rememberMe.value);
    toast.add({ title: "Welcome back", description: "Signed in successfully.", color: "success" });
    router.push("/dashboard");
  } catch (err: any) {
    const message = err?.body?.message ?? "Unable to sign in.";
    toast.add({ title: "Login failed", description: message, color: "error" });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <section class="space-y-6">
    <h1 class="text-2xl font-bold text-highlighted sm:text-3xl">Sign In</h1>

    <UForm class="space-y-4" :disabled="loading" @submit.prevent="handleSubmit">
      <UFormField label="Email">
        <UInput
          v-model="username" type="email" autocomplete="username" size="lg"
          placeholder="Email" class="w-full" required
        />
      </UFormField>
      <UFormField label="Password">
        <UInput
          id="sign-in-password" v-model="password" :type="show ? 'text' : 'password'"
          autocomplete="current-password" size="lg" placeholder="Password" class="w-full" required
        >
          <template #trailing>
            <UButton
              type="button" color="neutral" variant="link" size="sm"
              :icon="show ? 'i-lucide-eye-off' : 'i-lucide-eye'"
              :aria-label="show ? 'Hide password' : 'Show password'" :aria-pressed="show"
              aria-controls="sign-in-password" @click="show = !show"
            />
          </template>
        </UInput>
      </UFormField>
      <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <label class="flex cursor-pointer items-center gap-2 text-muted">
          <input v-model="rememberMe" type="checkbox" class="size-4 accent-primary" />
          Remember me
        </label>
        <NuxtLink to="/forgot-password" class="font-medium text-primary underline underline-offset-4">Forgot password?</NuxtLink>
      </div>
      <UButton type="submit" block size="lg" class="min-h-11" :loading="loading">Sign In</UButton>
    </UForm>
  </section>
</template>
