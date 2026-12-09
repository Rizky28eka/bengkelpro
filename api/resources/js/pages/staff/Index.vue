<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http } from '../../lib/api';

type Staff = { id: number; name: string; email: string; role: string; revoked: boolean };

const me = (usePage().props.auth as { user: { id: number } }).user.id;
const people = ref<Staff[]>([]);
const loading = ref(true);
const error = ref('');
const confirming = ref(0);
const blank = () => ({ name: '', email: '', password: '', role: 'mechanic' });
const form = ref(blank());
const roleNames: Record<string, string> = {
    owner: 'Pemilik',
    cashier: 'Kasir',
    mechanic: 'Montir',
    warehouse: 'Gudang',
    customer: 'Pelanggan',
};

async function load() {
    try {
        people.value = (await http.get<{ data: Staff[] }>('/users')).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function act(fn: () => Promise<unknown>) {
    error.value = '';
    try {
        await fn();
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

const add = () =>
    act(async () => {
        await http.post('/users', form.value);
        form.value = blank();
    });
const revoke = (id: number) => {
    confirming.value = 0;
    return act(() => http.post(`/users/${id}/revoke`));
};

onMounted(load);
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-bold">Staf</h1>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>

        <form
            class="mt-4 grid gap-3 rounded border bg-white p-4 sm:grid-cols-2"
            @submit.prevent="add"
        >
            <h2 class="font-semibold sm:col-span-2">Tambah staf</h2>
            <label class="text-sm" for="staff-name">
                Nama
                <input
                    id="staff-name"
                    v-model="form.name"
                    required
                    class="mt-1 w-full rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm" for="staff-email">
                Email
                <input
                    id="staff-email"
                    v-model="form.email"
                    type="email"
                    required
                    class="mt-1 w-full rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm" for="staff-password">
                Kata sandi awal (10+ karakter, huruf dan angka)
                <input
                    id="staff-password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                    required
                    class="mt-1 w-full rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm" for="staff-role">
                Peran
                <select
                    id="staff-role"
                    v-model="form.role"
                    class="mt-1 w-full rounded border px-2 py-1"
                >
                    <option
                        v-for="r in ['mechanic', 'cashier', 'warehouse', 'owner']"
                        :key="r"
                        :value="r"
                    >
                        {{ roleNames[r] }}
                    </option>
                </select>
            </label>
            <button class="rounded bg-orange-700 px-4 py-2 text-white sm:justify-self-start">
                Tambah staf
            </button>
        </form>

        <p v-if="loading" class="mt-4">Memuat…</p>
        <p v-else-if="people.length === 0" class="text-steel mt-4">Belum ada pengguna.</p>
        <ul v-else class="mt-4 divide-y rounded border bg-white">
            <li
                v-for="p in people"
                :key="p.id"
                class="flex flex-wrap items-center justify-between gap-2 p-3"
            >
                <span>
                    <strong>{{ p.name }}</strong>
                    <span class="text-steel block text-sm"
                        >{{ p.email }}, {{ roleNames[p.role] }}</span
                    >
                </span>
                <span v-if="p.revoked" class="text-steel text-sm">Akses dicabut</span>
                <template v-else-if="p.id !== me">
                    <button
                        v-if="confirming !== p.id"
                        :data-testid="`revoke-${p.id}`"
                        class="rounded border px-3 py-2 text-sm"
                        @click="confirming = p.id"
                    >
                        Cabut akses
                    </button>
                    <span v-else class="text-sm">
                        <button
                            :data-testid="`confirm-${p.id}`"
                            class="rounded bg-red-700 px-3 py-2 text-white"
                            @click="revoke(p.id)"
                        >
                            Ya, cabut
                        </button>
                        <button class="ml-2 underline" @click="confirming = 0">Batal</button>
                    </span>
                </template>
            </li>
        </ul>
    </AppLayout>
</template>
