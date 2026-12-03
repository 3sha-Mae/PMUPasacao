<script setup lang="ts">
import { useAuth } from "~/composables/useAuth";
import { useRouter } from "#imports";
import { ref, reactive } from "vue";
import { useToast } from "#imports";
import Loading from "~/components/Loading.vue";

definePageMeta({
  layout: "dashboard",
});

const { user } = useAuth();
const router = useRouter();
const toast = useToast();

const saving = ref(false);
const showPasswordModal = ref(false);
const currentPassword = ref("");

const form = reactive({
  orgName: "PMU Pasacao",
  address: "Pasacao, Camarines Sur",
  contact: "09391234567",
  email: "admin@pmu.gov.ph",
});

function validateForm() {
  if (!form.orgName.trim()) return "Organization name is required.";
  if (!form.address.trim()) return "Address is required.";
  if (!form.contact.trim()) return "Contact number is required.";
  if (!form.email.trim()) return "Email is required.";
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email))
    return "Invalid email format.";
  return null;
}

function save() {
  const error = validateForm();
  if (error) {
    toast.add({ title: "Validation error", description: error, color: "error" });
    return;
  }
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
  saving.value = true;
  try {
    console.log(form, currentPassword.value);
    await new Promise((r) => setTimeout(r, 500));
    toast.add({
      title: "Success",
      description: "Settings saved successfully.",
      color: "success",
    });
    showPasswordModal.value = false;
    currentPassword.value = "";
  } finally {
    saving.value = false;
  }
}

function goToChangePassword() {
  router.push("/profile/change_password");
}

function goToForgotPassword() {
  const email = user.value?.email || "";
  router.push(
    `/forgot-password${email ? `?email=${encodeURIComponent(email)}` : ""}`,
  );
}
</script>

<template>
  <div class="p-6 max-w-2xl space-y-6">
    <div>
      <h1 class="text-2xl font-bold">Settings</h1>
      <p class="text-slate-500">Manage port profile and fee configuration.</p>
    </div>

    <div v-if="loading" class="flex items-center justify-center py-20">
      <Loading size="48" color="#3b82f6" />
    </div>

    <UForm v-else :state="form" @submit="save" class="space-y-4">
      <UCard>
        <template #header> Organization </template>
        <UFormField label="Organization Name">
          <UInput v-model="form.orgName" />
        </UFormField>
        <UFormField label="Address">
          <UInput v-model="form.address" />
        </UFormField>
        <UFormField label="Contact Number">
          <UInput v-model="form.contact" />
        </UFormField>
        <UFormField label="Email">
          <UInput type="email" v-model="form.email" />
        </UFormField>
        <template #footer>
          <UButton type="submit" :loading="saving"> Save Changes </UButton>
        </template>
      </UCard>

      <UCard>
        <template #header> Security </template>
        <UFormField label="Change Password" class="mb-3">
          <UButton
            variant="outline"
            color="primary"
            @click="goToChangePassword"
          >
            Change Password
          </UButton>
          <template #hint>
            <p class="text-xs text-slate-500">
              Update your account password (requires current password).
            </p>
          </template>
        </UFormField>
        <!-- <UFormField label="Forgot Password" class="mb-3">
          <UButton variant="outline" color="neutral" @click="goToForgotPassword">
            Request Reset Link
          </UButton>
          <template #hint>
            <p class="text-xs text-slate-500">Receive a password reset link via email.</p>
          </template>
        </UFormField> -->
      </UCard>
    </UForm>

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
          <UButton :loading="saving" @click="confirmSave">
            Confirm &amp; Save
          </UButton>
        </div>
      </template>
    </UModal>
  </div>
</template>
