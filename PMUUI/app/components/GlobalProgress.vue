<script setup lang="ts">
import { onMounted, onUnmounted, ref } from "vue";
import { useRouter } from "#imports";

const router = useRouter();
const isLoading = ref(false);
const progress = ref(0);

let progressInterval: ReturnType<typeof setInterval> | null = null;

function startProgress() {
  isLoading.value = true;
  progress.value = 0;
  progressInterval = setInterval(() => {
    if (progress.value < 90) {
      progress.value += Math.random() * 10;
    }
  }, 200);
}

function finishProgress() {
  if (progressInterval) {
    clearInterval(progressInterval);
    progressInterval = null;
  }
  progress.value = 100;
  setTimeout(() => {
    isLoading.value = false;
    progress.value = 0;
  }, 300);
}

onMounted(() => {
  router.beforeEach((to) => {
    if (to.meta?.skipProgress) return;
    startProgress();
  });

  router.afterEach(() => {
    finishProgress();
  });

  router.onError(() => {
    finishProgress();
  });
});

onUnmounted(() => {
  if (progressInterval) {
    clearInterval(progressInterval);
  }
});
</script>

<template>
  <Transition name="progress">
    <div v-if="isLoading" class="fixed top-0 left-0 right-0 h-1.5 bg-primary z-[9999] origin-scale-x" :style="{ transform: `scaleX(${progress / 100})` }" />
  </Transition>
</template>

<style scoped>
.progress-enter-active,
.progress-leave-active {
  transition: opacity 0.3s ease;
}
.progress-enter-from,
.progress-leave-to {
  opacity: 0;
}
</style>