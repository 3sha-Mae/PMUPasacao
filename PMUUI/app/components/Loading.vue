<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  size?: number
  color?: string
  thickness?: number
}

const props = withDefaults(defineProps<Props>(), {
  size: 24,
  color: 'currentColor',
  thickness: 3,
})

const wrapperStyle = computed(() => ({
  width: `${props.size}px`,
  height: `${props.size}px`,
}))

const pathStyle = computed(() => ({
  stroke: props.color,
  strokeWidth: `${props.thickness}px`,
}))
</script>

<template>
  <div class="loading-wrapper" :style="wrapperStyle" role="status" aria-label="Loading">
    <svg class="loading-spinner" viewBox="0 0 50 50">
      <circle
        class="loading-path"
        :style="pathStyle"
        cx="25"
        cy="25"
        r="20"
        fill="none"
      />
    </svg>
  </div>
</template>

<style scoped>
.loading-wrapper {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.loading-spinner {
  width: 100%;
  height: 100%;
  transform-origin: center;
  animation: loading-rotate 1.4s linear infinite;
}

.loading-path {
  stroke-linecap: round;
  stroke-dasharray: 90, 150;
  stroke-dashoffset: 0;
  animation: loading-dash 1.4s ease-in-out infinite;
}

@keyframes loading-rotate {
  to {
    transform: rotate(360deg);
  }
}

@keyframes loading-dash {
  0% {
    stroke-dasharray: 1, 150;
    stroke-dashoffset: 0;
  }
  50% {
    stroke-dasharray: 90, 150;
    stroke-dashoffset: -35;
  }
  100% {
    stroke-dasharray: 90, 150;
    stroke-dashoffset: -124;
  }
}
</style>