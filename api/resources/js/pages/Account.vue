<script setup lang="ts">
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../components/AppLayout.vue';
import { errorMessage, http } from '../lib/api';

type Pref = { type: string; label: string; in_app: boolean; push: boolean; email: boolean };
const prefs = ref<Pref[]>([]);
const prefMsg = ref('');
const prefError = ref('');
async function loadPrefs() {
    try {
        prefs.value = (await http.get<{ data: Pref[] }>('/notification-preferences')).data.data;
    } catch (e) {
        prefError.value = errorMessage(e);
    }
}
async function savePrefs() {
    prefMsg.value = '';
    prefError.value = '';
    try {
        prefs.value = (
            await http.put<{ data: Pref[] }>('/notification-preferences', {
                preferences: prefs.value,
            })
        ).data.data;
        prefMsg.value = 'Preferensi notifikasi tersimpan.';
    } catch (e) {
        prefError.value = errorMessage(e);
    }
}
onMounted(loadPrefs);

const form = useForm({ current_password: '', password: '', password_confirmation: '' });
const submit = () =>
    form.post('/akun/sandi', {
        onFinish: () => form.reset('current_password', 'password', 'password_confirmation'),
    });
const page = usePage();
const status = computed(() => page.props.flash as { status: string | null });
</script>

<template>
    <AppLayout>
        <h1>Akun saya</h1>
        <form class="mt-6 max-w-md space-y-4" @submit.prevent="submit">
            <h2 class="text-lg">Ubah kata sandi</h2>
            <p v-if="status.status" class="rounded bg-green-50 p-2 text-green-900" role="status">
                {{ status.status }}
            </p>
            <div>
                <label for="current_password" class="block text-sm font-medium"
                    >Kata sandi saat ini</label
                >
                <input
                    id="current_password"
                    v-model="form.current_password"
                    type="password"
                    autocomplete="current-password"
                    class="mt-1 w-full rounded-lg border px-3 py-2"
                />
                <p
                    v-if="form.errors.current_password"
                    class="mt-1 text-sm text-red-700"
                    role="alert"
                >
                    {{ form.errors.current_password }}
                </p>
            </div>
            <div>
                <label for="password" class="block text-sm font-medium"
                    >Kata sandi baru (minimal 10 karakter, huruf dan angka)</label
                >
                <input
                    id="password"
                    v-model="form.password"
                    type="password"
                    autocomplete="new-password"
                    class="mt-1 w-full rounded-lg border px-3 py-2"
                />
                <p v-if="form.errors.password" class="mt-1 text-sm text-red-700" role="alert">
                    {{ form.errors.password }}
                </p>
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-medium"
                    >Ulangi kata sandi baru</label
                >
                <input
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    class="mt-1 w-full rounded-lg border px-3 py-2"
                />
                <p
                    v-if="form.errors.password_confirmation"
                    class="mt-1 text-sm text-red-700"
                    role="alert"
                >
                    {{ form.errors.password_confirmation }}
                </p>
            </div>
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded bg-orange-700 px-4 py-3 font-semibold text-white disabled:opacity-60"
            >
                Ubah kata sandi
            </button>
        </form>
        <section class="mt-10 max-w-md" aria-labelledby="pref-judul">
            <h2 id="pref-judul" class="text-lg">Notifikasi</h2>
            <p class="text-steel text-sm">
                Pilih jenis yang tampil di lonceng. Push dan email belum aktif di versi ini.
            </p>
            <p v-if="prefMsg" class="mt-2 rounded bg-green-50 p-2 text-green-900" role="status">
                {{ prefMsg }}
            </p>
            <p v-if="prefError" class="mt-2 rounded bg-red-50 p-2 text-red-800" role="alert">
                {{ prefError }}
            </p>
            <ul class="mt-3 divide-y rounded border bg-white">
                <li
                    v-for="p in prefs"
                    :key="p.type"
                    class="flex items-center justify-between gap-3 p-3"
                >
                    <label :for="`pref-${p.type}`" class="text-sm">{{ p.label }}</label>
                    <input
                        :id="`pref-${p.type}`"
                        v-model="p.in_app"
                        type="checkbox"
                        class="size-5"
                    />
                </li>
            </ul>
            <button
                type="button"
                class="mt-3 min-h-11 rounded bg-orange-700 px-4 font-semibold text-white"
                @click="savePrefs"
            >
                Simpan preferensi
            </button>
        </section>
    </AppLayout>
</template>
