<script setup lang="ts">
defineProps<{ appName: string }>();

const steps = [
    {
        name: 'Menunggu',
        text: 'Kasir mencatat plat, keluhan, dan kilometer. Estimasi biaya bisa dikirim lewat tautan.',
    },
    {
        name: 'Dikerjakan',
        text: 'Montir yang ditugaskan mencatat jasa dan suku cadang. Stok berkurang saat itu juga.',
    },
    {
        name: 'Selesai',
        text: 'Nota siap dicetak, garansi terbit, jadwal servis berikutnya dibuat otomatis.',
    },
    { name: 'Diambil', text: 'Kendaraan baru bisa diserahkan setelah tagihan lunas.' },
];

const roles = [
    ['Pemilik', 'Omzet harian, suku cadang terpakai, pembatalan tercatat, laporan CSV.'],
    ['Kasir', 'Pelanggan, kendaraan, estimasi, uang muka, pelunasan, nota, klaim garansi.'],
    ['Montir', 'Hanya pekerjaan yang ditugaskan kepadanya, diperbarui tanpa muat ulang.'],
    ['Gudang', 'Stok menipis, pemasok, pesanan pembelian, penerimaan barang.'],
];
</script>

<template>
    <div class="bg-paper">
        <header class="relative flex min-h-[92svh] flex-col text-white">
            <img
                src="/images/hero.jpg"
                alt="Montir memeriksa mesin mobil di bengkel"
                width="2000"
                height="1333"
                fetchpriority="high"
                class="absolute inset-0 h-full w-full object-cover object-[62%_center]"
            />
            <div
                class="from-ink via-ink/70 to-ink/20 absolute inset-0 bg-gradient-to-tr"
                aria-hidden="true"
            ></div>

            <nav
                class="relative mx-auto flex w-full max-w-7xl items-center justify-between gap-4 px-5 py-5"
                aria-label="Halaman depan"
            >
                <strong class="display text-xl">{{ appName }}</strong>
                <span class="flex items-center gap-6 text-sm">
                    <a href="#alur" class="hidden hover:underline sm:inline">Alur kerja</a>
                    <a href="#peran" class="hidden hover:underline sm:inline">Peran</a>
                    <a href="/masuk" class="rounded-md border border-white/60 px-4 py-2.5">Masuk</a>
                </span>
            </nav>

            <div class="relative mx-auto mt-auto w-full max-w-7xl px-5 pb-12 sm:pb-20">
                <span class="plate text-base">B 1234 XYZ</span>
                <h1 class="display mt-5 max-w-5xl text-[clamp(2.75rem,9vw,8rem)]">
                    Bengkel ramai, catatan tetap rapi.
                </h1>
                <div class="mt-8 flex flex-wrap items-end justify-between gap-8">
                    <p class="max-w-md text-lg text-white/85">
                        Order kerja, stok, nota, dan pengingat servis dalam satu tempat yang bisa
                        dibuka dari ponsel.
                    </p>
                    <a
                        href="/masuk"
                        class="rounded-md bg-orange-700 px-8 py-4 text-lg font-bold hover:bg-orange-800"
                    >
                        Buka demo bengkel
                    </a>
                </div>
            </div>
        </header>

        <main>
            <section id="alur" class="bg-ink text-white">
                <div class="mx-auto max-w-7xl px-5 py-24">
                    <h2 class="display max-w-3xl text-4xl sm:text-6xl">
                        Satu kendaraan, empat status.
                    </h2>
                    <ol class="mt-14">
                        <li
                            v-for="(s, i) in steps"
                            :key="s.name"
                            class="grid items-baseline gap-3 border-t border-white/15 py-8 md:grid-cols-[4rem_1fr_22rem]"
                        >
                            <span class="font-bold text-orange-500">{{ i + 1 }}</span>
                            <h3 class="display text-5xl sm:text-7xl">{{ s.name }}</h3>
                            <p class="text-white/70">{{ s.text }}</p>
                        </li>
                    </ol>
                </div>
            </section>

            <section id="peran" class="grid lg:grid-cols-[5fr_7fr]">
                <img
                    src="/images/inspeksi.jpg"
                    alt="Montir memeriksa mesin sambil memegang tablet"
                    width="900"
                    height="1600"
                    loading="lazy"
                    class="h-[28rem] w-full object-cover lg:h-full lg:max-h-[60rem]"
                />
                <div class="px-5 py-20 sm:px-14 lg:self-center">
                    <h2 class="display text-4xl sm:text-5xl">Tiap orang melihat bagiannya.</h2>
                    <dl class="mt-10">
                        <div
                            v-for="[name, text] in roles"
                            :key="name"
                            class="border-ink border-t-2 py-5"
                        >
                            <dt class="display text-2xl">{{ name }}</dt>
                            <dd class="text-steel mt-2 max-w-lg text-lg">{{ text }}</dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="bg-orange-700 text-white">
                <div class="mx-auto grid max-w-7xl gap-12 px-5 py-24 lg:grid-cols-[3fr_2fr]">
                    <div>
                        <h2 class="display text-4xl sm:text-6xl">
                            Pelanggan setuju dulu, baru dikerjakan.
                        </h2>
                        <p class="mt-6 max-w-lg text-lg">
                            Kasir membuat estimasi dan mengirim tautannya. Pelanggan menyetujui atau
                            menolak per item dari ponsel, tanpa membuat akun. Hanya yang disetujui
                            masuk ke order.
                        </p>
                    </div>
                    <figure
                        class="text-ink self-end rounded-lg bg-white p-6 lg:translate-y-36"
                        aria-label="Contoh estimasi"
                    >
                        <figcaption class="flex items-center justify-between">
                            <span class="plate">B 1234 XYZ</span>
                            <span class="text-steel text-sm">Contoh estimasi</span>
                        </figcaption>
                        <ul class="mt-4 divide-y">
                            <li class="flex justify-between gap-3 py-3">
                                <span>Kampas rem depan</span><strong>Disetujui</strong>
                            </li>
                            <li class="flex justify-between gap-3 py-3">
                                <span>Servis ringan</span><strong>Disetujui</strong>
                            </li>
                            <li class="text-steel flex justify-between gap-3 py-3">
                                <span>Poles bodi</span><strong>Ditolak</strong>
                            </li>
                        </ul>
                    </figure>
                </div>
            </section>
        </main>

        <footer class="bg-ink overflow-hidden pt-56 pb-8 text-white lg:pt-60">
            <div class="mx-auto max-w-7xl px-5">
                <div class="flex flex-wrap items-center justify-between gap-6">
                    <p class="max-w-md text-white/70">
                        Proyek peragaan Bolo Technology. Seluruh data fiktif dan pengiriman pesan ke
                        pelanggan hanya disimulasikan. Foto: Pexels.
                    </p>
                    <a href="/masuk" class="rounded-md bg-orange-700 px-8 py-4 font-bold">
                        Buka demo bengkel
                    </a>
                </div>
                <p class="display mt-16 text-[clamp(2.5rem,13.5vw,12rem)]">{{ appName }}</p>
            </div>
        </footer>
    </div>
</template>
