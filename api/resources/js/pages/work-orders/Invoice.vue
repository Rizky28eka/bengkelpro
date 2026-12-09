<script setup lang="ts">
import { onMounted, ref } from 'vue';
import AppLayout from '../../components/AppLayout.vue';
import { errorMessage, http, rupiah, type Invoice } from '../../lib/api';

const props = defineProps<{ id: number }>();
const invoice = ref<Invoice | null>(null);
const error = ref('');
const print = () => window.print();
const methodLabel: Record<string, string> = { cash: 'Tunai', transfer: 'Transfer' };

onMounted(async () => {
    try {
        invoice.value = (
            await http.get<{ data: Invoice }>(`/work-orders/${props.id}/invoice`)
        ).data.data;
    } catch (e) {
        error.value = errorMessage(e);
    }
});
</script>

<template>
    <AppLayout>
        <p v-if="error" class="rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-else-if="!invoice">Memuat…</p>
        <article v-else class="max-w-xl rounded border bg-white p-4 print:border-0">
            <h1 class="text-2xl font-bold">Nota {{ invoice.work_order.number }}</h1>
            <p class="mt-1 text-sm">
                {{ invoice.customer.name }} · {{ invoice.vehicle.plate }}
                {{ invoice.vehicle.brand }} {{ invoice.vehicle.model }}
            </p>
            <div class="overflow-x-auto">
                <table class="mt-4 w-full text-sm">
                    <thead>
                        <tr class="border-b text-left">
                            <th class="py-1">Item</th>
                            <th>Jumlah</th>
                            <th class="text-right">Harga</th>
                            <th class="text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="l in invoice.lines" :key="l.id">
                            <td class="py-1">{{ l.name }}</td>
                            <td>{{ l.quantity }}</td>
                            <td class="text-right">{{ rupiah(l.unit_price) }}</td>
                            <td class="text-right">{{ rupiah(l.subtotal) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-1 border-t pt-2 text-sm">
                <dt>Total</dt>
                <dd class="text-right">{{ rupiah(invoice.total) }}</dd>
                <template v-for="p in invoice.payments" :key="p.id">
                    <template v-if="!p.voided_at">
                        <dt>{{ p.is_deposit ? 'DP' : 'Bayar' }} {{ methodLabel[p.method] }}</dt>
                        <dd class="text-right">{{ rupiah(p.amount) }}</dd>
                    </template>
                </template>
                <dt class="font-semibold">Sisa</dt>
                <dd class="text-right font-semibold">{{ rupiah(invoice.balance) }}</dd>
            </dl>
            <button
                data-testid="print"
                class="mt-4 rounded bg-orange-700 px-3 py-1 text-white print:hidden"
                @click="print"
            >
                Cetak / simpan PDF
            </button>
        </article>
    </AppLayout>
</template>
