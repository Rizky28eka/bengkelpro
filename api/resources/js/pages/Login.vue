<script setup lang="ts">
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';

const demo = !!usePage().props.demo;
const form = useForm({ email: '', password: '', remember: false });
const flash = computed(() => usePage().props.flash as { status: string | null });
const submit = () => form.post('/masuk', { onFinish: () => form.reset('password') });

const roles = [
    { role: 'owner', name: 'Pemilik', text: 'Laporan dan semua menu' },
    { role: 'cashier', name: 'Kasir', text: 'Order, estimasi, pembayaran' },
    { role: 'mechanic', name: 'Montir', text: 'Pekerjaan yang ditugaskan' },
    { role: 'warehouse', name: 'Gudang', text: 'Stok dan pembelian' },
    { role: 'customer', name: 'Pelanggan', text: 'Kendaraan sendiri' },
];
const enterAs = (role: string) => router.post('/masuk/demo', { role });
</script>

<template>
    <div class="grid min-h-screen grid-rows-[auto_1fr] lg:grid-cols-[3fr_2fr] lg:grid-rows-1">
        <aside class="relative flex min-h-56 flex-col justify-between p-6 text-white lg:p-12">
            <img
                src="/images/inspeksi.jpg"
                alt=""
                width="900"
                height="1600"
                fetchpriority="high"
                class="absolute inset-0 h-full w-full object-cover object-[center_40%]"
            />
            <div
                class="from-ink via-ink/50 to-ink/30 absolute inset-0 bg-gradient-to-t"
                aria-hidden="true"
            ></div>
            <a href="/" class="display relative text-xl">BengkelPro</a>
            <p class="display relative hidden max-w-xl text-6xl lg:block">Mulai dari plat nomor.</p>
        </aside>

        <main class="flex flex-col justify-center px-5 py-10">
            <div class="mx-auto w-full max-w-sm">
                <h1 class="text-2xl font-bold">Masuk ke BengkelPro</h1>

                <section v-if="demo" class="mt-6" aria-label="Akun demo">
                    <p class="text-steel text-sm">
                        Pilih peran untuk mencoba. Data fiktif dan dikembalikan ke awal setiap pukul
                        03.00.
                    </p>
                    <ul class="mt-3 divide-y divide-stone-200 rounded-md border bg-white">
                        <li v-for="r in roles" :key="r.role">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-orange-50"
                                @click="enterAs(r.role)"
                            >
                                <span class="font-semibold">{{ r.name }}</span>
                                <span class="text-steel text-sm">{{ r.text }}</span>
                            </button>
                        </li>
                    </ul>
                    <p class="text-steel mt-6 text-sm">Atau masuk dengan akun:</p>
                </section>

                <p
                    v-if="flash.status"
                    class="mt-4 rounded bg-green-50 p-2 text-green-900"
                    role="status"
                >
                    {{ flash.status }}
                </p>
                <form class="mt-4 space-y-4" @submit.prevent="submit">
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
                    <div>
                        <label for="password" class="block text-sm font-medium">Kata sandi</label>
                        <input
                            id="password"
                            v-model="form.password"
                            type="password"
                            autocomplete="current-password"
                            class="mt-1 w-full rounded-lg border px-3 py-2"
                        />
                    </div>
                    <p class="text-sm">
                        <a href="/lupa-sandi" class="underline">Lupa kata sandi?</a>
                    </p>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full rounded-md bg-orange-700 px-3 py-3 font-semibold text-white disabled:opacity-60"
                    >
                        Masuk
                    </button>
                </form>
                <p class="mt-6 text-sm">
                    Belum punya akun?
                    <a href="/daftar" class="font-semibold underline">Daftar</a>
                </p>
            </div>
        </main>
    </div>
</template>
