<script setup lang="ts">
import LoginCard from '~/components/auth/LoginCard.vue';

</script>

<!-- pages/login.vue -->
<template>
  <div class="min-h-dvh bg-default">

    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1.4fr)_minmax(0,0.9fr)]">
      <AuthHero />

      <div class="flex min-w-0">
        <LoginCard />
      </div>
    </div>
  </div>
</template>
