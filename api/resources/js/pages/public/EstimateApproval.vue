<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { errorMessage, http, rupiah, type PublicEstimate } from '../../lib/api';

const props = defineProps<{ token: string }>();
const estimate = ref<PublicEstimate | null>(null);
const choices = ref<Record<number, 'yes' | 'no'>>({});
const error = ref('');
const sending = ref(false);

const complete = computed(() => !!estimate.value?.items.every((i) => choices.value[i.id]));
const approvedTotal = computed(() =>
    (estimate.value?.items ?? [])
        .filter((i) => choices.value[i.id] === 'yes')
        .reduce((sum, i) => sum + i.subtotal, 0),
);

async function load() {
    try {
        estimate.value = (
            await http.get<{ data: PublicEstimate }>(`/public/estimates/${props.token}`)
        ).data.data;
    } catch (e) {
        // 404 dan 410 membawa penjelasan dari server
        const message = (e as { response?: { data?: { message?: string } } }).response?.data
            ?.message;
        error.value = message ?? errorMessage(e);
    }
}

async function send() {
    if (!estimate.value || !complete.value) return;
    sending.value = true;
    error.value = '';
    try {
        await http.post(`/public/estimates/${props.token}`, {
            decisions: estimate.value.items.map((i) => ({
                id: i.id,
                approved: choices.value[i.id] === 'yes',
            })),
        });
        await load();
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        sending.value = false;
    }
}

onMounted(load);
</script>

<template>
    <main class="mx-auto max-w-md p-4">
        <p v-if="error" class="mb-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="!estimate && !error">Memuat…</p>
        <template v-if="estimate">
            <h1 class="text-xl font-bold">Estimasi biaya {{ estimate.workshop }}</h1>
            <p class="text-sm text-stone-600">{{ estimate.plate }} · {{ estimate.number }}</p>

            <template v-if="estimate.responded_at">
                <p class="mt-4 rounded bg-green-50 p-2 text-green-900">Jawaban sudah diterima.</p>
                <ul class="mt-3 divide-y rounded border bg-white">
                    <li v-for="i in estimate.items" :key="i.id" class="flex justify-between p-3">
                        <span>{{ i.name }} × {{ i.quantity }}</span>
                        <strong>{{
                            i.approval_status === 'approved' ? 'Disetujui' : 'Ditolak'
                        }}</strong>
                    </li>
                </ul>
            </template>

            <form v-else class="mt-4" @submit.prevent="send">
                <fieldset v-for="i in estimate.items" :key="i.id" class="mb-3 rounded border p-3">
                    <legend class="px-1 font-semibold">{{ i.name }} × {{ i.quantity }}</legend>
                    <p>{{ rupiah(i.subtotal) }}</p>
                    <label class="mr-4 inline-block py-2">
                        <input
                            v-model="choices[i.id]"
                            type="radio"
                            :name="`item-${i.id}`"
                            value="yes"
                        />
                        Setuju
                    </label>
                    <label class="inline-block py-2">
                        <input
                            v-model="choices[i.id]"
                            type="radio"
                            :name="`item-${i.id}`"
                            value="no"
                        />
                        Tolak
                    </label>
                </fieldset>
                <p class="font-semibold">Total disetujui: {{ rupiah(approvedTotal) }}</p>
                <p class="mt-1 text-xs text-stone-600">
                    Jawaban hanya bisa dikirim sekali. Berlaku sampai
                    {{ new Date(estimate.expires_at).toLocaleString('id-ID') }}.
                </p>
                <button
                    type="submit"
                    class="mt-3 w-full rounded bg-orange-700 px-3 py-3 font-semibold text-white disabled:opacity-50"
                    :disabled="!complete || sending"
                >
                    Kirim jawaban
                </button>
            </form>
        </template>
    </main>
</template>
