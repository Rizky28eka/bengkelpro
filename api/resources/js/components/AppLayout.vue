<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CommandPalette from './CommandPalette.vue';
import NotificationBell from './NotificationBell.vue';

type Auth = { user: { name: string; role: string; role_label: string } | null };
const page = usePage<{ auth: Auth }>();
const user = computed(() => page.props.auth.user);

// Menu disembunyikan per peran hanya demi kerapian; akses tetap diperiksa server.
const links = [
    {
        href: '/dashboard',
        label: 'Beranda',
        roles: ['owner', 'cashier', 'mechanic', 'warehouse', 'customer'],
    },
    { href: '/order', label: 'Order kerja', roles: ['owner', 'cashier', 'mechanic', 'customer'] },
    { href: '/pelanggan', label: 'Pelanggan', roles: ['owner', 'cashier'] },
    {
        href: '/katalog',
        label: 'Jasa & suku cadang',
        roles: ['owner', 'cashier', 'mechanic', 'warehouse'],
    },
    { href: '/pembelian', label: 'Pembelian', roles: ['owner', 'warehouse'] },
    { href: '/pengingat', label: 'Pengingat', roles: ['owner', 'cashier', 'customer'] },
    { href: '/pesan', label: 'Pesan', roles: ['owner', 'cashier'] },
    { href: '/staf', label: 'Staf', roles: ['owner'] },
    { href: '/laporan', label: 'Laporan', roles: ['owner'] },
    { href: '/audit', label: 'Riwayat perubahan', roles: ['owner'] },
];
const visible = computed(() =>
    links.filter((l) => user.value && l.roles.includes(user.value.role)),
);
const logout = () => router.post('/keluar');
const open = ref(false);
const current = (href: string) => page.url?.startsWith(href) ?? false;
const demo = computed(() => !!(page.props as { demo?: boolean }).demo);
</script>

<template>
    <div class="min-h-screen lg:grid lg:grid-cols-[15rem_1fr]">
        <header class="bg-ink text-white print:hidden lg:sticky lg:top-0 lg:h-screen">
            <div class="flex items-center justify-between px-5 py-4">
                <strong class="display text-lg">BengkelPro</strong>
                <button
                    type="button"
                    class="rounded-lg border border-white/30 px-3 py-1 text-sm lg:hidden"
                    :aria-expanded="open"
                    @click="open = !open"
                >
                    Menu
                </button>
            </div>
            <nav
                aria-label="Utama"
                class="flex-col gap-1 px-3 pb-4 lg:flex lg:h-[calc(100%-4rem)]"
                :class="open ? 'flex' : 'hidden'"
            >
                <Link
                    v-for="l in visible"
                    :key="l.href"
                    :href="l.href"
                    :aria-current="current(l.href) ? 'page' : undefined"
                    class="rounded-lg px-3 py-2 text-sm"
                    :class="
                        current(l.href)
                            ? 'bg-orange-700 font-semibold'
                            : 'text-white/75 hover:bg-white/10'
                    "
                >
                    {{ l.label }}
                </Link>
                <div class="mt-4 flex flex-wrap gap-2 px-3">
                    <CommandPalette />
                    <NotificationBell />
                </div>
                <div class="mt-4 border-t border-white/15 px-3 pt-3 lg:mt-auto">
                    <p v-if="user" class="text-sm">{{ user.name }}</p>
                    <p v-if="user" class="text-xs text-white/60">{{ user.role_label }}</p>
                    <a href="/akun" class="mt-2 block text-sm underline">Akun saya</a>
                    <button type="button" class="mt-2 text-sm underline" @click="logout">
                        Keluar
                    </button>
                </div>
            </nav>
        </header>
        <div class="min-w-0">
            <p v-if="demo" class="bg-amber-100 px-5 py-2 text-xs text-amber-950 print:hidden">
                Mode demo: data fiktif, pesan ke pelanggan disimulasikan, direset tiap pukul 03.00.
            </p>
            <main class="mx-auto w-full max-w-5xl px-5 py-8">
                <slot />
            </main>
        </div>
    </div>
</template>
