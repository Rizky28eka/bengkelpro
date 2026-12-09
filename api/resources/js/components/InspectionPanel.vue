<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { errorMessage, http, type Inspection } from '../lib/api';

const props = defineProps<{ orderId: number; canEdit: boolean }>();

type Row = {
    id?: number;
    category: string;
    condition: string;
    notes: string;
    photo_url?: string | null;
};

const presets = [
    'Ban',
    'Rem',
    'Oli mesin',
    'Aki',
    'Lampu',
    'Kelistrikan',
    'Suspensi',
    'Rantai atau V-belt',
];
const conditions = [
    { value: 'baik', label: 'Baik' },
    { value: 'perhatian', label: 'Perlu perhatian' },
    { value: 'rusak', label: 'Rusak' },
];

const inspection = ref<Inspection | null>(null);
const rows = ref<Row[]>([]);
const loading = ref(true);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const signName = ref('');
const pad = ref<HTMLCanvasElement | null>(null);
let drawing = false;
let drawn = false;

function adopt(i: Inspection | null) {
    inspection.value = i;
    rows.value = (i?.items ?? []).map((r) => ({
        id: r.id,
        category: r.category,
        condition: r.condition,
        notes: r.notes ?? '',
        photo_url: r.photo_url,
    }));
}

async function load() {
    loading.value = true;
    try {
        adopt(
            (
                await http.get<{ data: Inspection | null }>(
                    `/work-orders/${props.orderId}/inspection`,
                )
            ).data.data,
        );
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        loading.value = false;
    }
}

function start() {
    rows.value = presets.map((category) => ({ category, condition: 'baik', notes: '' }));
}

async function run(fn: () => Promise<void>, done: string) {
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        await fn();
        notice.value = done;
    } catch (e) {
        error.value = errorMessage(e);
    } finally {
        busy.value = false;
    }
}

const save = () =>
    run(async () => {
        const res = await http.put<{ data: Inspection }>(
            `/work-orders/${props.orderId}/inspection`,
            {
                items: rows.value.map((r) => ({
                    id: r.id,
                    category: r.category,
                    condition: r.condition,
                    notes: r.notes || null,
                })),
            },
        );
        adopt(res.data.data);
    }, 'Daftar periksa tersimpan.');

const upload = (row: Row, e: Event) =>
    run(async () => {
        const file = (e.target as HTMLInputElement).files?.[0];
        if (!file || !row.id) return;
        const form = new FormData();
        form.append('photo', file);
        const res = await http.post<{ data: { photo_url: string | null } }>(
            `/work-orders/${props.orderId}/inspection/items/${row.id}/photo`,
            form,
        );
        row.photo_url = res.data.data.photo_url;
    }, 'Foto tersimpan.');

function point(ev: PointerEvent) {
    const c = pad.value!;
    const r = c.getBoundingClientRect();
    return {
        x: ((ev.clientX - r.left) * c.width) / r.width,
        y: ((ev.clientY - r.top) * c.height) / r.height,
    };
}
function down(ev: PointerEvent) {
    const ctx = pad.value!.getContext('2d')!;
    drawing = true;
    pad.value!.setPointerCapture(ev.pointerId);
    const p = point(ev);
    ctx.beginPath();
    ctx.moveTo(p.x, p.y);
}
function move(ev: PointerEvent) {
    if (!drawing) return;
    const ctx = pad.value!.getContext('2d')!;
    const p = point(ev);
    ctx.lineWidth = 3;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#1b1512';
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
    drawn = true;
}
const up = () => (drawing = false);
function clearPad() {
    pad.value?.getContext('2d')?.clearRect(0, 0, pad.value.width, pad.value.height);
    drawn = false;
}

const sign = () => {
    if (!drawn) {
        error.value = 'Minta pelanggan menandatangani di kotak tanda tangan.';
        return Promise.resolve();
    }
    return run(async () => {
        const res = await http.post<{ data: Inspection }>(
            `/work-orders/${props.orderId}/inspection/sign`,
            { name: signName.value, signature: pad.value!.toDataURL('image/png') },
        );
        adopt(res.data.data);
    }, 'Inspeksi ditandatangani dan dikunci.');
};

onMounted(load);
onBeforeUnmount(() => (drawing = false));
</script>

<template>
    <section class="mt-6 rounded border bg-white p-4" aria-labelledby="inspeksi-judul">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="inspeksi-judul" class="display text-lg">Inspeksi kendaraan</h2>
            <a
                v-if="inspection"
                :href="`/order/${props.orderId}/inspeksi`"
                class="text-sm underline"
                >Cetak atau simpan PDF</a
            >
        </div>

        <p v-if="error" class="mt-3 rounded bg-red-50 p-2 text-red-800" role="alert">{{ error }}</p>
        <p v-if="notice" class="mt-3 rounded bg-green-50 p-2 text-green-900" role="status">
            {{ notice }}
        </p>
        <p v-if="loading" class="mt-3">Memuat…</p>

        <template v-else>
            <template v-if="rows.length === 0">
                <p class="text-steel mt-3">Belum ada inspeksi untuk order ini.</p>
                <button
                    v-if="props.canEdit"
                    class="mt-3 rounded bg-orange-700 px-4 py-2 text-white"
                    @click="start"
                >
                    Mulai daftar periksa
                </button>
            </template>

            <ul v-else class="mt-3 divide-y">
                <li
                    v-for="(r, i) in rows"
                    :key="r.id ?? `n${i}`"
                    class="py-3"
                    data-testid="inspection-row"
                >
                    <fieldset :disabled="!props.canEdit || inspection?.signed">
                        <legend class="font-semibold">{{ r.category }}</legend>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                            <label v-for="c in conditions" :key="c.value" class="text-sm">
                                <input
                                    v-model="r.condition"
                                    type="radio"
                                    :name="`kondisi-${i}`"
                                    :value="c.value"
                                />
                                {{ c.label }}
                            </label>
                        </div>
                        <label class="mt-2 block text-sm">
                            Catatan {{ r.category }}
                            <input
                                v-model="r.notes"
                                maxlength="300"
                                class="mt-1 block w-full rounded border px-2 py-1"
                            />
                        </label>
                        <div v-if="r.id" class="mt-2 flex flex-wrap items-center gap-3 text-sm">
                            <label>
                                Foto {{ r.category }}
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="ml-1"
                                    @change="upload(r, $event)"
                                />
                            </label>
                            <img
                                v-if="r.photo_url"
                                :src="r.photo_url"
                                :alt="`Foto ${r.category}`"
                                width="96"
                                height="96"
                                class="h-24 w-24 rounded object-cover"
                            />
                        </div>
                    </fieldset>
                </li>
            </ul>

            <button
                v-if="rows.length && props.canEdit && !inspection?.signed"
                :disabled="busy"
                class="mt-3 rounded bg-orange-700 px-4 py-2 text-white disabled:opacity-60"
                @click="save"
            >
                Simpan daftar periksa
            </button>

            <div
                v-if="inspection && !inspection.signed && props.canEdit"
                class="mt-6 border-t pt-4"
            >
                <h3 class="font-semibold">Tanda tangan pelanggan</h3>
                <p class="text-steel text-sm">
                    Setelah ditandatangani, daftar periksa tidak bisa diubah.
                </p>
                <label class="mt-2 block text-sm">
                    Nama penanda tangan
                    <input
                        v-model="signName"
                        maxlength="100"
                        class="mt-1 block w-full rounded border px-2 py-1 sm:w-80"
                    />
                </label>
                <canvas
                    ref="pad"
                    width="600"
                    height="200"
                    aria-label="Kotak tanda tangan"
                    class="mt-2 h-32 w-full max-w-xl touch-none rounded border bg-stone-50"
                    @pointerdown="down"
                    @pointermove="move"
                    @pointerup="up"
                    @pointercancel="up"
                ></canvas>
                <div class="mt-2 flex gap-2">
                    <button class="rounded border px-3 py-2" @click="clearPad">
                        Hapus tanda tangan
                    </button>
                    <button
                        :disabled="busy || !signName.trim()"
                        class="bg-ink rounded px-4 py-2 text-white disabled:opacity-60"
                        @click="sign"
                    >
                        Tandatangani dan kunci
                    </button>
                </div>
            </div>

            <div v-if="inspection?.signed" class="mt-4 border-t pt-3 text-sm">
                <p>
                    Ditandatangani oleh <strong>{{ inspection.signature_name }}</strong>, daftar
                    periksa terkunci.
                </p>
                <img
                    v-if="inspection.signature_url"
                    :src="inspection.signature_url"
                    alt="Tanda tangan pelanggan"
                    width="300"
                    height="100"
                    class="mt-2 h-20 w-auto border bg-white"
                />
            </div>
        </template>
    </section>
</template>
