<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, type Customer, type Paginated } from '../../lib/api';

type Msg = {
    id: number;
    direction: 'out' | 'in';
    phone_masked: string;
    customer: string | null;
    body: string;
    status: string;
    error: string | null;
    created_at: string | null;
};
type Mail = { id: number; to: string; subject: string; body: string; created_at: string | null };

const role = (usePage().props.auth as { user: { role: string } }).user.role;
const isOwner = role === 'owner';

const tab = ref<'wa' | 'mail'>('wa');
const messages = ref<Msg[]>([]);
const mails = ref<Mail[]>([]);
const customers = ref<Customer[]>([]);
const sandbox = ref(false);
const loading = ref(true);
const error = ref('');
const notice = ref('');
const form = ref({ customer_id: 0, text: '' });

const statusText: Record<string, string> = {
    sent: 'Terkirim',
    delivered: 'Sampai',
    read: 'Dibaca',
    failed: 'Gagal',
    received: 'Diterima',
};
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('id-ID') : '-');

async function load() {
    loading.value = true;
    try {
        const res = await http.get<{ data: Msg[]; sandbox: boolean }>('/messages');
        messages.value = res.data.data;
        sandbox.value = res.data.sandbox;
        error.value = '';
        if (isOwner) mails.value = (await http.get<{ data: Mail[] }>('/emails')).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

async function send() {
    notice.value = '';
    error.value = '';
    try {
        await http.post('/messages', form.value);
        form.value.text = '';
        notice.value = 'Pesan dikirim.';
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

async function simulate(m: Msg, event: string) {
    notice.value = '';
    error.value = '';
    try {
        await http.post(`/messages/${m.id}/simulate`, { event });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    }
}

onMounted(async () => {
    await load();
    customers.value = await http
        .get<Paginated<Customer>>('/customers')
        .then((r) => r.data.data.filter((c) => c.phone))
        .catch(() => []);
});
</script>

<template>
    <AppLayout>
        <h1>Pesan pelanggan</h1>
        <p v-if="sandbox" class="mt-3 rounded bg-amber-50 p-2 text-sm text-amber-900" role="note">
            Mode simulasi: tidak ada pesan WhatsApp atau email yang benar-benar terkirim. Status dan
            balasan bisa disimulasikan di bawah.
        </p>
        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="notice" class="mt-3 rounded bg-green-50 p-2 text-green-900" role="status">
            {{ notice }}
        </p>

        <div class="mt-4 flex gap-2" role="tablist" aria-label="Jenis pesan">
            <button
                role="tab"
                :aria-selected="tab === 'wa'"
                class="min-h-11 rounded border px-4"
                :class="tab === 'wa' ? 'bg-ink text-white' : ''"
                @click="tab = 'wa'"
            >
                WhatsApp
            </button>
            <button
                v-if="isOwner"
                role="tab"
                :aria-selected="tab === 'mail'"
                class="min-h-11 rounded border px-4"
                :class="tab === 'mail' ? 'bg-ink text-white' : ''"
                @click="tab = 'mail'"
            >
                Kotak email
            </button>
        </div>

        <section v-if="tab === 'wa'" class="mt-4" aria-label="WhatsApp">
            <form class="flex flex-wrap gap-2" @submit.prevent="send">
                <select
                    v-model.number="form.customer_id"
                    aria-label="Penerima"
                    class="rounded border px-2 py-1"
                    required
                >
                    <option :value="0" disabled>Pilih pelanggan</option>
                    <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <input
                    v-model="form.text"
                    aria-label="Isi pesan"
                    maxlength="600"
                    placeholder="Tulis pesan"
                    class="min-w-0 flex-1 rounded border px-2 py-1"
                    required
                />
                <button class="min-h-11 rounded bg-orange-700 px-4 font-semibold text-white">
                    Kirim
                </button>
            </form>

            <p v-if="loading" class="mt-4">Memuat…</p>
            <p v-else-if="messages.length === 0" class="text-steel mt-4">Belum ada pesan.</p>
            <ul v-else class="mt-4 divide-y rounded border bg-white">
                <li
                    v-for="m in messages"
                    :key="m.id"
                    class="p-3 text-sm"
                    :class="m.direction === 'in' ? 'bg-stone-50' : ''"
                    data-testid="message-row"
                >
                    <p>
                        <strong
                            >{{ m.direction === 'out' ? 'Ke' : 'Dari' }}
                            {{ m.customer ?? m.phone_masked }}</strong
                        >
                        <span class="text-steel"> · {{ when(m.created_at) }} · </span>
                        <span data-testid="status">{{ statusText[m.status] }}</span>
                    </p>
                    <p class="mt-1">{{ m.body }}</p>
                    <p v-if="m.error" class="mt-1 text-red-800">{{ m.error }}</p>
                    <p v-if="sandbox && m.direction === 'out'" class="mt-2 flex flex-wrap gap-2">
                        <button
                            class="min-h-11 rounded border px-3"
                            @click="simulate(m, 'delivered')"
                        >
                            Simulasikan sampai
                        </button>
                        <button class="min-h-11 rounded border px-3" @click="simulate(m, 'read')">
                            Simulasikan dibaca
                        </button>
                        <button class="min-h-11 rounded border px-3" @click="simulate(m, 'reply')">
                            Simulasikan balasan
                        </button>
                    </p>
                </li>
            </ul>
        </section>

        <section v-else class="mt-4" aria-label="Kotak email">
            <p v-if="mails.length === 0" class="text-steel">Belum ada email.</p>
            <ul v-else class="divide-y rounded border bg-white">
                <li v-for="e in mails" :key="e.id" class="p-3 text-sm">
                    <p>
                        <strong>{{ e.subject }}</strong>
                        <span class="text-steel">
                            · untuk {{ e.to }} · {{ when(e.created_at) }}</span
                        >
                    </p>
                    <p class="mt-1 break-words whitespace-pre-line">{{ e.body }}</p>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
