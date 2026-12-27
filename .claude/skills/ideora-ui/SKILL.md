---
name: ideora-ui
description: Panduan UI/UX dan design system Ideora (dark theme, aksen ungu, Satoshi + Inter, Tailwind CSS v4, Livewire 4, Alpine.js, komponen x-dash). Gunakan setiap kali membuat atau mengubah tampilan di project ini, seperti halaman, komponen, modal, form, tabel, tombol, atau file Blade di resources/views.
---

# Panduan UI/UX Ideora

Gaya: clean, rapi, lega, dan enak dilihat (terinspirasi template Luro). Tampilan dashboard sengaja lebih kalem daripada landing page.
Jangan menambah warna, font, atau library UI baru kecuali diminta.

## Prinsip
1. **Satu aksi utama per layar.** Jangan menaruh tombol yang sama dua kali (misalnya "Proyek baru" di header dan lagi di empty state).
2. **Jangan mengulang informasi** yang sudah ada di sidebar/header (workspace aktif, nama user, saldo) kecuali memang konteksnya berbeda.
3. **Hapus yang tidak penting**, tapi jangan pernah menghapus fungsi. Kalau sebuah kontrol duplikat dihapus, aksi yang sama harus tetap tersedia di tempat lain.
4. Fitur yang belum berfungsi (mock) tampilkan jujur sebagai "Segera hadir", jangan berpura-pura bekerja.

## Stack
- Tailwind CSS v4 lewat Vite. Token di `@theme` pada resources/css/app.css. `primary` = `violet-600` (`#7f22fe`), `primary-foreground` = putih (teks putih di atasnya lolos WCAG AA; jangan kembali ke `#8b5cf6`, kontrasnya hanya 4.2:1).
- Livewire 4 + Alpine.js (dibundel Livewire). Jangan tambahkan React, Vue, jQuery, atau CDN library.
- Ikon: `<x-dash.icon name="..." class="h-4 w-4" />` (lucide). Daftar nama ada di resources/views/components/dash/icon.blade.php.
- Font: judul `lp-heading-font` (Satoshi), teks konten di dalam wrapper `lp-body` (Inter).
- Style & animasi bersama ada di resources/css/app.css (kelas `lp-*`) dan resources/js/motion.js.

## Komponen (resources/views/components/dash)
```blade
<x-dash.page-header title="Inbox" description="Undangan dan notifikasi workspace.">
    <x-slot:actions><x-dash.button variant="primary" icon="plus" href="/dashboard/new">Proyek baru</x-dash.button></x-slot:actions>
</x-dash.page-header>

<x-dash.section title="Proyek aktif" description="Dari seluruh workspace" :padded="false"> ... </x-dash.section>
<x-dash.stat label="Saldo token" :value="$tokens" unit="token" icon="gem" href="/dashboard/pricing" link-label="Top up" />
<x-dash.button variant="primary|secondary|ghost|danger" size="sm|md|icon" icon="plus" icon-right="arrow-right" href="...">Teks</x-dash.button>
<x-dash.badge variant="neutral|violet|emerald|amber|red" dot>PRD siap</x-dash.badge>
<x-dash.empty-state icon="inbox" title="Belum ada pesan" description="..." />
```
- Pada komponen x-dash pakai `x-on:click` / `wire:click`, bukan shorthand `@click`.
- `x-dash.section` dan `x-dash.stat` sudah memakai animasi muncul (`lp-reveal`). Jangan pakai di dalam modal (pakai `:reveal="false"` untuk section). Urutan munculnya diatur dengan `style="--d: .1s"` (tanpa `--d` berarti tanpa jeda).

## Kerangka halaman
```blade
<div class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6">
    <x-dash.page-header ... />
    ...section-section...
</div>
```

## Warna & permukaan
| Peran | Class |
|---|---|
| Latar | `bg-zinc-950` (dari layout) |
| Kartu/section | `rounded-2xl border border-white/[0.08] bg-[#100f1b]` (latarnya sama dengan `lp-card-inner` dan panel modal) |
| Kartu interaktif (cahaya ikut cursor) | `lp-card` + anak `lp-card-inner` (latar `#100f1b`) |
| Baris list hover | `rounded-xl hover:bg-white/[0.04]` |
| Teks utama / sekunder | `text-white` / `text-zinc-400` (teks kecil yang harus terbaca, seperti deskripsi, meta, hint, dan satuan, juga `text-zinc-400`) |
| Redup | `text-zinc-500` hanya untuk teks besar (minimal 24px, atau 19px tebal), ikon, dan state disabled. Di latar gelap kontrasnya sekitar 4:1, di bawah WCAG AA (4.5:1) untuk teks kecil. Jangan pakai `text-zinc-600` untuk teks yang harus dibaca. |
| Aksen | `violet-*` (tombol utama `bg-violet-600 hover:bg-violet-500`) |
| Sukses / peringatan / bahaya | `emerald-*` / `amber-*` / `red-*` |
| Token | ikon `assets/icon-images/emerald-icon.png` |

## Form
- Label: `mb-1.5 block text-xs font-medium text-zinc-300` dengan `for`.
- Input/textarea/select: `w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20`.
- Pesan error: `mt-1 text-xs text-red-400`.

## Modal
- Latar: `fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm`.
- Panel: `relative w-full max-w-lg overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl`.
- Header: judul `lp-heading-font text-lg font-medium text-white` + tombol tutup ikon `x` (dengan `aria-label`) hanya kalau footer tidak punya tombol Batal/Tutup. Satu popup cukup satu tombol penutup. Isi `p-6`. Footer `flex justify-end gap-2 border-t border-white/5 px-6 py-4`.
- Aksi yang memotong token atau menghapus data wajib lewat modal konfirmasi yang menyebut jumlah token / apa yang dihapus.

## Aturan UX
- Teks UI Bahasa Indonesia yang singkat dan ramah (sapa pengguna dengan "kamu").
- Mobile-first: rancang untuk HP dulu (`sm:`, `md:`, `lg:`), tidak boleh ada scroll horizontal.
- Setiap data atau aksi punya state loading, kosong, error, dan sukses. Tombol yang sedang memproses di-disable.
- Aksesibilitas: `<label for>`, `alt`, `aria-label` untuk tombol ikon, fokus terlihat.
- Animasi seperlunya: `lp-reveal` hanya untuk blok utama halaman. Di dashboard tidak memakai efek miring 3D/tombol magnet.

## Keamanan tampilan
- Jangan pakai `{!! !!}` atau `x-html` untuk data dari user atau AI.
- Data dari PHP yang masuk ke Alpine/JavaScript ditulis dengan `@js($value)`, bukan `'{{ $value }}'` di dalam string JS.

## Setelah selesai
- Tailwind v4 hanya membaca class yang ditulis utuh. Jangan merakit nama class secara dinamis seperti `bg-{{ $color }}-500`; tulis class lengkapnya (boleh memilih dari array berisi class lengkap).
- Jalankan `npm run dev` selama mengembangkan, atau `npm run build` sebelum deploy.
