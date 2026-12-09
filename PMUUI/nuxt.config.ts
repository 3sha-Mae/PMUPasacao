// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@nuxt/ui', '@nuxtjs/color-mode'],
  runtimeConfig: {
    public: {
      apiBase: process.env.API_BASE_URL,
    },
  },

  ssr: false,
  app: {
    head: {
      title: 'PMU Pasacao',
      htmlAttrs: { lang: 'en-PH' },
    },
  },
  css: ["~/assets/css/main.css"],
  icon: {
    clientBundle: {
      scan: {
        globInclude: [
          'app/components/layouts/AppSidebar.vue',
          'app/components/auth/*.vue',
          'app/layouts/dashboard.vue',
          'app/pages/inventory/inventory-list/index.vue',
        ],
      },
    },
  },

  vite: {
    optimizeDeps: {
      include: [
        '@vue/devtools-core',
        '@vue/devtools-kit',
      ]
    }
  }

})
