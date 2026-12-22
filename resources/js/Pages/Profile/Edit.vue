<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});
</script>

<template>
    <Head title="Profile — Laptech Solutions" />

    <AuthenticatedLayout>
        <template #header>
            Profile &amp; <span class="text-red">Security</span>
        </template>

        <div class="space-y-6">
            <div class="bg-surface border border-line p-6 sm:p-8 rounded-2xl shadow-xs">
                <UpdateProfileInformationForm
                    :must-verify-email="mustVerifyEmail"
                    :status="status"
                    class="max-w-xl"
                />
            </div>

            <div class="bg-surface border border-line p-6 sm:p-8 rounded-2xl shadow-xs">
                <UpdatePasswordForm class="max-w-xl" />
            </div>

            <div class="bg-surface border border-line p-6 sm:p-8 rounded-2xl shadow-xs">
                <DeleteUserForm class="max-w-xl" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
