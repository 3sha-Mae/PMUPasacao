<script setup lang="ts">
import AuthHeader from "~/components/auth/AuthHeader.vue";
import AuthHero from "~/components/auth/AuthHero.vue";
import Copyright from "~/components/auth/Copyright.vue";
</script>

<template>
  <div class="grid min-h-dvh bg-default lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
    <AuthHero />
    <div class="flex min-w-0 flex-col">
      <AuthHeader />
      <main class="flex flex-1 items-center justify-center px-4 py-8 sm:px-8">
        <div class="w-full max-w-md"><slot /></div>
      </main>
      <Copyright />
    </div>
  </div>
</template>
