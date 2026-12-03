<script setup lang="ts">
import { apiFetch } from '~/composables/useApiFetch'
import { useAuth } from '~/composables/useAuth'
import { useRouteRefresh } from '~/composables/useRouteRefresh'
import { useToast } from '#imports'
import Loading from '~/components/Loading.vue'

definePageMeta({
    layout: "dashboard",
});

const { user } = useAuth();
const toast = useToast();
const { registerRefresh } = useRouteRefresh()

const isEditing = ref(false);
const loading = ref(false);
const uploading = ref(false);
const fetching = ref(true);
const profilePictureInput = ref<HTMLElement | null>(null);
const showPasswordModal = ref(false);

const form = reactive({
    name: "",
    email: "",
    role: "",
    status: "",
    created_at: "",
});

const originalForm = reactive({
    name: "",
    email: "",
    role: "",
    status: "",
    created_at: "",
});

const currentPassword = ref("");

// Helper to unwrap the API response
const unwrap = (response: any) => response?.data || response;

// Computed for profile picture URL
const profilePictureUrl = computed(() => {
    return user.value?.profile_picture || undefined;
});

async function loadProfile() {
    try {
        const response = await apiFetch("/v1/auth/me", {
            parseJson: true,
            throwOnError: true,
        });

        const profile = response?.data;
        console.log("Fetched profile:", profile);

        form.name = profile.name || "";
        form.email = profile.email || "";
        form.role = profile.roles || [];
        form.status = profile.status || "";
        form.created_at = profile.created_at || "";

        originalForm.name = form.name;
        originalForm.email = form.email;
        originalForm.role = form.role;
        originalForm.status = form.status;
        originalForm.created_at = form.created_at;
    } catch {
        toast.add({
            title: "Error",
            description: "Failed to load profile.",
            color: "error",
        });
    } finally {
        fetching.value = false;
    }
}

onMounted(async () => {
    await loadProfile()
    registerRefresh(loadProfile)
})

function startEdit() {
    isEditing.value = true;
}

function cancelEdit() {
    form.name = originalForm.name;
    form.email = originalForm.email;
    currentPassword.value = "";
    isEditing.value = false;
}

function saveProfile() {
    showPasswordModal.value = true;
}

async function confirmSave() {
    if (!currentPassword.value) {
        toast.add({
            title: "Password required",
            description: "Please enter your current password.",
            color: "error",
        });
        return;
    }

    loading.value = true;
    try {
        const profile = unwrap(user.value);
        const userId = profile?.id;
        if (!userId) throw new Error("User ID not found");

        await apiFetch(`/v1/users/${userId}`, {
            method: "PUT",
            body: JSON.stringify({
                name: form.name,
                email: form.email,
                current_password: currentPassword.value,
            }),
            headers: {
                "Content-Type": "application/json",
            },
            parseJson: true,
            throwOnError: true,
        });

        // Sync the global auth state so UserDropdown updates immediately
        if (user.value) {
            user.value.name = form.name;
            user.value.email = form.email;
        }

        originalForm.name = form.name;
        originalForm.email = form.email;
        currentPassword.value = "";
        isEditing.value = false;
        showPasswordModal.value = false;

        toast.add({
            title: "Success",
            description: "Profile updated successfully.",
            color: "success",
        });
    } catch (err: any) {
        toast.add({
            title: "Update failed",
            description: err?.body?.message || err?.message || "Failed to update profile.",
            color: "error",
        });
    } finally {
        loading.value = false;
    }
}

async function handleProfilePictureUpload() {
    const input = profilePictureInput.value as HTMLInputElement;
    if (!input?.files?.length) return;

    const file = input.files[0];
    if (!file) return;

    // Client-side size validation (matches backend max: 2048 KB)
    const maxSizeBytes = 2 * 1024 * 1024;
    if (file.size > maxSizeBytes) {
        toast.add({
            title: "File too large",
            description: `Please choose an image smaller than 2 MB (selected: ${(file.size / (1024 * 1024)).toFixed(2)} MB).`,
            color: "error",
        });
        input.value = "";
        return;
    }

    const formData = new FormData();
    formData.append("profile_picture", file);

    uploading.value = true;
    try {
        const response = await apiFetch("/v1/auth/profile-picture", {
            method: "POST",
            body: formData,
            parseJson: true,
            throwOnError: true,
        }) as { message: string; user: any };

        // Update the global auth state
        if (user.value && response.user) {
            user.value.profile_picture = response.user.profile_picture;
        }

        toast.add({
            title: "Success",
            description: response.message || "Profile picture updated successfully.",
            color: "success",
        });
    } catch (err: any) {
        const isSessionError = /session expired|unauthorized/i.test(err?.message || "");
        toast.add({
            title: isSessionError ? "Session expired" : "Upload failed",
            description: isSessionError
                ? "Please log in again to update your profile picture."
                : err?.body?.message || err?.message || "Failed to upload profile picture.",
            color: "error",
        });
    } finally {
        uploading.value = false;
        // Reset the input so the same file can be selected again
        input.value = "";
    }
}
</script>

<template>
    <div class="p-6 max-w-2xl space-y-6">
        <div>
            <!-- <h1 class="text-2xl font-bold">Profile</h1> -->
            <p class="text-slate-500">Manage your personal information.</p>
        </div>

        <div v-if="fetching" class="flex items-center justify-center py-20">
            <Loading size="48" color="#3b82f6" />
        </div>

        <UCard v-else>
            <template #header>
                <div class="flex items-center justify-between">
                    <span>Personal Information</span>
                    <UButton v-if="!isEditing" variant="ghost" color="neutral" icon="i-lucide-pencil"
                        @click="startEdit">
                        Edit
                    </UButton>
                </div>
            </template>

            <div class="flex flex-col items-center space-y-4 pb-4 border-b border-slate-200">
                <UAvatar :src="profilePictureUrl" :name="form.name || 'User'" size="xl"
                    class="ring-4 ring-primary/10" />
                <div class="flex gap-2">
                    <input type="file" ref="profilePictureInput" class="hidden" accept="image/*"
                        @change="handleProfilePictureUpload" />
                    <UButton variant="ghost" color="neutral" icon="i-lucide-camera" :loading="uploading"
                        @click="profilePictureInput?.click()">
                        {{ uploading ? 'Uploading...' : 'Change Photo' }}
                    </UButton>
                </div>
            </div>

            <UForm :state="form" @submit="saveProfile" class="space-y-4 pt-4">
                <UFormField label="Full Name" name="name">
                    <UInput v-model="form.name" :disabled="!isEditing" />
                </UFormField>

                <UFormField label="Email" name="email">
                    <UInput v-model="form.email" type="email" :disabled="!isEditing" />
                </UFormField>

                <div v-if="originalForm.role || originalForm.status"
                    class="text-sm text-slate-500 space-y-1 pt-4 border-t border-slate-200">
                    <p><strong class="text-slate-700">Role:</strong>

                    <ul v-if="originalForm.role && originalForm.role.length > 0">
                        <li v-for="role in originalForm.role" :key="role">
                            {{ role }}
                        </li>
                    </ul>

                    <ul v-else>
                        <li >N/A</li>
                    </ul>

                    </p>

                    <p><strong class="text-slate-700">Status:</strong> {{ originalForm.status || "N/A" }}</p>
                    <p v-if="originalForm.created_at">
                        <strong class="text-slate-700">Member since:</strong>
                        {{ new Date(originalForm.created_at).toLocaleDateString() }}
                    </p>
                </div>

                <div v-if="isEditing" class="flex gap-2 pt-4">
                    <UButton type="submit" :loading="loading"> Save Changes </UButton>
                    <UButton variant="ghost" color="neutral" @click="cancelEdit" :disabled="loading">
                        Cancel
                    </UButton>
                </div>
            </UForm>
        </UCard>

        <UModal v-model:open="showPasswordModal" class="max-w-md">
            <template #header>
                <h3 class="text-lg font-semibold">Confirm Password</h3>
            </template>
            <template #body>
                <div class="space-y-4">
                    <p class="text-sm text-slate-600">
                        Please enter your current password to save the changes.
                    </p>
                    <UFormField label="Password" name="password">
                        <UInput v-model="currentPassword" type="password" placeholder="Enter your password" />
                    </UFormField>
                </div>
            </template>
            <template #footer>
                <div class="flex gap-2 justify-end">
                    <UButton variant="ghost" color="neutral" @click="() => { showPasswordModal = false; }">
                        Cancel
                    </UButton>
                    <UButton :loading="loading" @click="confirmSave">
                        Confirm &amp; Save
                    </UButton>
                </div>
            </template>
        </UModal>
    </div>
</template>
