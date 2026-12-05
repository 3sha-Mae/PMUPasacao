<script setup lang="ts">
import Copyright from "./Copyright.vue";
import LoginForm from "./LoginForm.vue";
</script>

<template>
  <UCard
    class="flex w-full rounded-none"
    :ui="{
      body: 'flex min-w-0 flex-1 flex-col p-0 sm:p-0',
    }"
  >
    <AuthHeader />
    <div class="flex flex-1 items-center justify-center px-4 py-6 sm:px-12 sm:py-8">
      <LoginForm />
    </div>

    <Copyright />
  </UCard>
</template>
