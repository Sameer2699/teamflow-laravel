
<script setup lang="ts">
import { ref } from 'vue';
import api from '../services/api';

const email = ref('');
const password = ref('');
const loading = ref(false);
const errorMessage = ref('');

const emit = defineEmits<{
    loginSuccess: [];
}>();

const login = async () => {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await api.post('/login', {
            email: email.value,
            password: password.value,
        });

        sessionStorage.setItem('teamflow_token', response.data.token);
        sessionStorage.setItem(
    'teamflow_user',
    JSON.stringify(response.data.user)
);

        emit('loginSuccess');
    } catch (error: any) {
        errorMessage.value =
            error.response?.data?.message || 'Login failed. Please check your credentials.';
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <main class="flex min-h-screen items-center justify-center bg-slate-100 p-5">
        <section class="w-full max-w-md rounded-2xl bg-white p-8 shadow-lg">
            <div class="mb-8 text-center">
                <h1 class="text-3xl font-bold text-indigo-600">
                    TeamFlow
                </h1>
                <p class="mt-2 text-sm text-slate-500">
                    Sign in to your workspace
                </p>
            </div>

            <form @submit.prevent="login" class="space-y-5">
                <div>
                    <label class="mb-2 block text-sm font-medium">Email</label>
                    <input
                        v-model="email"
                        type="email"
                        required
                        placeholder="Enter your email"
                        class="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none focus:border-indigo-500"
                    />
                </div>

                <div>
                    <label class="mb-2 block text-sm font-medium">Password</label>
                    <input
                        v-model="password"
                        type="password"
                        required
                        placeholder="Enter your password"
                        class="w-full rounded-lg border border-slate-300 px-4 py-3 outline-none focus:border-indigo-500"
                    />
                </div>

                <p v-if="errorMessage" class="text-sm text-red-600">
                    {{ errorMessage }}
                </p>

                <button
                    type="submit"
                    :disabled="loading"
                    class="w-full rounded-lg bg-indigo-600 py-3 font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    {{ loading ? 'Signing in...' : 'Sign In' }}
                </button>
            </form>

            <p class="mt-6 text-center text-xs text-slate-400">
                TeamFlow Project Management Workspace
            </p>
        </section>
    </main>
</template>
