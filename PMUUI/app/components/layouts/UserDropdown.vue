<script setup lang="ts">
const { user, logout } = useAuth()
const router = useRouter()

const dropdownItems = [
  [
    {
      label: user.value?.name || 'User Profile',
      icon: 'i-lucide-user',
      to: '/profile',
    },
    {
      label: 'Settings',
      icon: 'i-lucide-settings',
      to: '/settings',
    },
    // {
    //   label: 'Change Password',
    //   icon: 'i-lucide-lock',
    //   to: '/profile/change_password',
    // },
  ],
  [
    {
      label: 'Logout',
      icon: 'i-lucide-log-out',
      onSelect: async () => {
        await logout()
      },
    },
  ],
]
</script>

<template>
  <UDropdownMenu
    :items="dropdownItems"
  >
    <UButton variant="ghost" color="neutral" aria-label="User menu" class="min-h-10 min-w-10 justify-center gap-2">
      <UAvatar
        :src="user?.profile_picture || undefined"
        :name="user?.name || 'User'"
        size="md"
      />

      <div class="hidden max-w-28 text-left sm:block lg:max-w-44">
        <p class="truncate font-semibold">
          {{ user?.name || 'Loading...' }}
        </p>

        <p class="truncate text-xs text-muted">
          {{ user?.email || '' }}
        </p>
      </div>
    </UButton>
  </UDropdownMenu>
</template>
