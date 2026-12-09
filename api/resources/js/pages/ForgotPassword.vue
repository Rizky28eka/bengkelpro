<script setup lang="ts">
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
const form = useForm({ email: '' });
const submit = () => form.post('/lupa-sandi');
const page = usePage();
const status = computed(() => page.props.flash as { status: string | null });
const demo = !!usePage().props.demo;
</script>

<template>
    <main class="bg-paper flex min-h-screen items-center justify-center p-4">
        <div class="w-full max-w-md rounded bg-white p-6 sm:p-8">
            <h1 class="display text-3xl">Lupa kata sandi</h1>
            <p
                v-if="status.status"
                class="mt-4 rounded bg-green-50 p-2 text-green-900"
                role="status"
            >
                {{ status.status }}
            </p>
            <p v-if="demo" class="mt-4 rounded bg-amber-50 p-2 text-amber-900" role="note">
                Dimatikan di mode demo: email tidak benar-benar dikirim.
            </p>
            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div>
                    <label for="email" class="block text-sm font-medium">Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        autocomplete="username"
                        class="mt-1 w-full rounded-lg border px-3 py-2"
                    />
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-700" role="alert">
                        {{ form.errors.email }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing || demo"
                    class="w-full rounded-md bg-orange-700 px-3 py-3 font-semibold text-white disabled:opacity-60"
                >
                    Kirim tautan atur ulang
                </button>
            </form>
            <p class="mt-6 text-sm">
                <a href="/masuk" class="font-semibold underline">Kembali ke halaman masuk</a>
            </p>
        </div>
    </main>
</template>
