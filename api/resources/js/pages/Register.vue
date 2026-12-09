<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';

const demo = !!usePage().props.demo;
const form = useForm({
    type: 'owner',
    workshop_name: '',
    workshop_code: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const submit = () =>
    form.post('/daftar', { onFinish: () => form.reset('password', 'password_confirmation') });

const types = [
    { value: 'owner', title: 'Saya pemilik bengkel', text: 'Buat bengkel baru' },
    { value: 'customer', title: 'Saya pelanggan', text: 'Gabung dengan kode bengkel' },
];
const fields = [
    { key: 'name', label: 'Nama Anda', type: 'text', auto: 'name' },
    { key: 'email', label: 'Email', type: 'email', auto: 'email' },
    { key: 'password', label: 'Kata sandi', type: 'password', auto: 'new-password' },
    {
        key: 'password_confirmation',
        label: 'Ulangi kata sandi',
        type: 'password',
        auto: 'new-password',
    },
] as const;
</script>

<template>
    <div class="grid min-h-screen grid-rows-[auto_1fr] lg:grid-cols-[2fr_3fr] lg:grid-rows-1">
        <aside class="relative flex min-h-48 flex-col justify-between p-6 text-white lg:p-12">
            <img
                src="/images/hero.jpg"
                alt=""
                width="2000"
                height="1333"
                fetchpriority="high"
                class="absolute inset-0 h-full w-full object-cover object-[55%_center]"
            />
            <div
                class="from-ink via-ink/60 to-ink/30 absolute inset-0 bg-gradient-to-t"
                aria-hidden="true"
            ></div>
            <a href="/" class="display relative text-xl">BengkelPro</a>
            <p class="display relative hidden text-5xl lg:block">Buka bengkel Anda di sini.</p>
        </aside>

        <main class="flex flex-col justify-center px-5 py-10">
            <div class="mx-auto w-full max-w-md">
                <h1 class="text-3xl font-bold">Daftar akun</h1>
                <p v-if="demo" class="mt-3 rounded-md bg-amber-100 p-3 text-sm text-amber-950">
                    Ini demo publik: akun dan datanya dihapus setiap pukul 03.00. Pakai email
                    contoh, bukan email asli.
                </p>

                <form class="mt-6 space-y-4" @submit.prevent="submit">
                    <fieldset class="grid gap-3 sm:grid-cols-2">
                        <legend class="sr-only">Jenis akun</legend>
                        <label
                            v-for="t in types"
                            :key="t.value"
                            class="cursor-pointer rounded-md border-2 bg-white p-4"
                            :class="form.type === t.value ? 'border-orange-700' : ''"
                        >
                            <input v-model="form.type" type="radio" name="type" :value="t.value" />
                            <strong class="ml-2">{{ t.title }}</strong>
                            <span class="text-steel mt-1 block text-sm">{{ t.text }}</span>
                        </label>
                    </fieldset>

                    <div v-if="form.type === 'owner'">
                        <label for="workshop_name" class="block text-sm font-medium">
                            Nama bengkel
                        </label>
                        <input
                            id="workshop_name"
                            v-model="form.workshop_name"
                            required
                            class="mt-1 w-full rounded-md border px-3 py-2"
                        />
                        <p
                            v-if="form.errors.workshop_name"
                            class="mt-1 text-sm text-red-700"
                            role="alert"
                        >
                            {{ form.errors.workshop_name }}
                        </p>
                    </div>
                    <div v-else>
                        <label for="workshop_code" class="block text-sm font-medium">
                            Kode bengkel
                        </label>
                        <input
                            id="workshop_code"
                            v-model="form.workshop_code"
                            required
                            autocapitalize="none"
                            class="mt-1 w-full rounded-md border px-3 py-2"
                        />
                        <p class="text-steel mt-1 text-sm">Minta kode ini ke bengkel Anda.</p>
                        <p
                            v-if="form.errors.workshop_code"
                            class="mt-1 text-sm text-red-700"
                            role="alert"
                        >
                            {{ form.errors.workshop_code }}
                        </p>
                    </div>

                    <div v-for="f in fields" :key="f.key">
                        <label :for="f.key" class="block text-sm font-medium">{{ f.label }}</label>
                        <input
                            :id="f.key"
                            v-model="form[f.key]"
                            :type="f.type"
                            :autocomplete="f.auto"
                            required
                            class="mt-1 w-full rounded-md border px-3 py-2"
                        />
                        <p v-if="f.key === 'password'" class="text-steel mt-1 text-sm">
                            Minimal 10 karakter, ada huruf dan angka.
                        </p>
                        <p v-if="form.errors[f.key]" class="mt-1 text-sm text-red-700" role="alert">
                            {{ form.errors[f.key] }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded-md bg-orange-700 px-3 py-3 font-semibold text-white disabled:opacity-60"
                    >
                        Buat akun
                    </button>
                </form>
                <p class="mt-6 text-sm">
                    Sudah punya akun? <a href="/masuk" class="font-semibold underline">Masuk</a>
                </p>
            </div>
        </main>
    </div>
</template>
