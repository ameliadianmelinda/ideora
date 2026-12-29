<?php

namespace App\Services;

use App\Models\Project;

/**
 * Single source of the project spec prompt (PRD, tech stack, work plan, database, costs),
 * used for a new project (CreateProject) and for a change requested in the studio chat (ProjectDetail).
 *
 * Standards: requirements per ISO/IEC/IEEE 29148 (ID, "Sistem harus …", testable), NFR categories
 * per ISO/IEC 25010, MoSCoW priorities, user stories with Diberikan/Ketika/Maka acceptance criteria,
 * and traceability (tasks and tables refer to FR IDs). The work plan borrows Odoo Project's milestones
 * and task fields.
 *
 * Every section has a size limit, so the answer stays about as long as before while following the
 * standards (a longer answer is slower and risks being cut off by the provider).
 */
class ProjectSpecPrompt
{
    /** The PRD headings, in order. The AI must use them exactly. */
    public const PRD_HEADINGS = [
        '1. Ringkasan Eksekutif',
        '2. Masalah, Dampak & Solusi',
        '3. Tujuan & Metrik Keberhasilan',
        '4. Ruang Lingkup MVP',
        '5. Peran Pengguna & Hak Akses',
        '6. Kebutuhan Fungsional',
        '7. User Story & Kriteria Penerimaan',
        '8. Alur Bisnis Utama',
        '9. Kebutuhan Non-Fungsional',
        '10. Integrasi, Asumsi & Risiko',
        '11. Rencana Rilis per Milestone',
    ];

    public static function forNewProject(string $idea, string $techPreference, string $refinementInfo): string
    {
        $idea = trim($idea);
        $inputGuard = '';
        if (mb_strlen($idea) < 10) {
            $inputGuard = "PERINGATAN INPUT: Deskripsi pengguna sangat singkat/kosong (\"{$idea}\"). Kamu WAJIB tetap menghasilkan output JSON valid. Interpretasikan input secara kreatif — jika hanya berupa satu kata (misal 'toko', 'sekolah', 'chat'), kembangkan menjadi aplikasi lengkap yang logis berdasarkan kata kunci tersebut. Jika benar-benar kosong atau tidak bermakna, buatkan proyek contoh berupa 'Aplikasi Manajemen Tugas Sederhana' sebagai fallback.\n\n";
        }

        return "PERAN: Kamu adalah IT Project Manager dan Business Analyst profesional berpengalaman 10+ tahun di industri software development Indonesia. Kamu menulis PRD sesuai standar ISO/IEC/IEEE 29148, merancang database relasional, mengestimasi biaya infrastruktur, dan menyusun rencana kerja seperti di Odoo Project.\n\n"
            . self::coreRules()
            . "\n\n{$inputGuard}IDE PROYEK DARI PENGGUNA:\n\"{$idea}\"\n\n"
            . trim($techPreference) . "\n\n"
            . trim($refinementInfo) . "\n\n"
            . self::standards()
            . "\n\nSTRUKTUR JSON YANG HARUS DIKEMBALIKAN (contoh isi, ganti dengan isi proyek ini):\n"
            . self::jsonShape(false);
    }

    public static function forChange(Project $project, string $request): string
    {
        $project->loadMissing(['techStacks', 'milestones', 'roadmaps', 'dbSchemas.columns']);
        $uiRules = self::uiRules($project);

        $request = trim($request);
        $inputGuard = '';
        if (mb_strlen($request) < 10) {
            $inputGuard = "PERINGATAN INPUT: Permintaan perubahan pengguna sangat singkat (\"{$request}\"). Interpretasikan secara cerdas berdasarkan konteks proyek yang ada — jika permintaan ambigu, lakukan perbaikan/optimasi umum pada arsitektur, database schema, dan rencana kerja proyek yang sudah ada. Jangan pernah menghasilkan output kosong.\n\n";
        }

        $state = "PROYEK SEBELUMNYA:\n"
            . '- Judul: ' . $project->title . "\n"
            . '- Deskripsi: ' . $project->description . "\n"
            . "- PRD:\n" . trim((string) $project->prd_markdown) . "\n\n";

        $state .= "TECH STACK SEBELUMNYA:\n";
        foreach ($project->techStacks as $tech) {
            $state .= "- Layer: {$tech->layer}, Nama: {$tech->name}, Deskripsi: {$tech->description}\n";
        }

        $state .= "\nRENCANA KERJA SEBELUMNYA (JSON):\n" . WorkPlan::forPrompt($project) . "\n";

        $state .= "\nDATABASE SCHEMA SEBELUMNYA:\n";
        foreach ($project->dbSchemas as $schema) {
            $state .= "- Tabel: {$schema->table_name} ({$schema->table_desc})\n";
            foreach ($schema->columns as $col) {
                $state .= "  * Kolom: {$col->name}, Tipe: {$col->type}, Nullable: {$col->nullable}, Deskripsi: {$col->desc}\n";
            }
        }

        return "PERAN: Kamu adalah IT Project Manager dan Business Analyst profesional berpengalaman 10+ tahun yang sedang melakukan iterasi perubahan pada proyek software existing. Kamu menulis PRD sesuai standar ISO/IEC/IEEE 29148, merancang database relasional, mengestimasi biaya infrastruktur, dan menyusun rencana kerja seperti di Odoo Project.\n\n"
            . self::coreRules()
            . "\n- Hasilkan versi TERBARU dari seluruh spesifikasi proyek berdasarkan permintaan perubahan pengguna."
            . "\n\n{$inputGuard}PERMINTAAN PERUBAHAN DARI PENGGUNA:\n\"{$request}\"\n\n"
            . $state . "\n"
            . <<<'TXT'
ATURAN MODE UBAH:
- Pertahankan semua bagian yang tidak diminta untuk diubah, termasuk ID FR/NFR, milestone, dan task yang masih relevan. Sesuaikan bagian yang terdampak (dampak domino ke PRD, database, rencana kerja, tech stack, dan biaya).
- Jika PRD sebelumnya belum memakai 11 heading standar di bawah, tulis ulang ke format baru tanpa menghilangkan isinya yang masih relevan.
- Jika rencana kerja sebelumnya masih berupa daftar langkah tanpa milestone, susun ulang menjadi "milestones" dan "roadmaps" sesuai format baru.
- ID FR yang sudah ada tetap dipakai. FR baru melanjutkan nomor terakhir.
- Jika urutan task berubah (task ditambah, dihapus, atau dipindah), nomori ulang "code" semua task secara urut (T-01, T-02, …) dan perbarui "blocked_by" agar merujuk kode yang baru.
- "change_summary" berisi 1-3 kalimat santai dan mudah dipahami (Bahasa Indonesia, sapa pengguna dengan "kamu") tentang apa saja yang kamu ubah.
- "next_suggestions" disusun ulang dari versi terbaru: jangan menyarankan lagi perubahan yang baru saja diminta.
TXT
            . $uiRules
            . "\n\n" . self::standards()
            . "\n\nSTRUKTUR JSON YANG HARUS DIKEMBALIKAN (contoh isi, ganti dengan isi proyek ini):\n"
            . self::jsonShape(true, $uiRules !== '');
    }

    /**
     * Short prompt for a chat request on a project with a prototype: is it only about the look, and what
     * changes on which screen? Much faster and more reliable than forChange(), which sends and may rewrite
     * the whole project. The answer has "ui_only": false when the rest of the project is involved.
     */
    public static function forLook(Project $project, string $request): string
    {
        return "PERAN: Kamu adalah lead product designer yang menerjemahkan permintaan pengguna menjadi perubahan pada prototype aplikasi \"{$project->title}\" ({$project->description}).\n\n"
            . "PERMINTAAN PENGGUNA:\n\"" . trim($request) . '"'
            . self::uiRules($project)
            . "\n\n" . <<<'TXT'
KHUSUS JAWABAN INI:
- Jika "ui_only" false (permintaan mengubah fitur, data, PRD, tech stack, rencana kerja, atau biaya), kembalikan HANYA {"ui_only": false}.
- "change_summary": 1-2 kalimat santai (Bahasa Indonesia, sapa dengan "kamu").
- "next_suggestions": 3 ide perubahan berikutnya untuk proyek ini, kalimat perintah, maksimal 60 karakter.
- Output raw JSON valid tanpa markdown, dengan bentuk:
{"ui_only": true, "change_summary": "...", "ui_design": {}, "ui_platform": null, "ui_all": "", "ui_changes": [{"slug": "slug-layar", "change": "..."}], "next_suggestions": ["...", "...", "..."]}
TXT;
    }

    /**
     * When the project has a UI prototype, the AI also says what changes on its screens
     * (applied by ProjectStudio::applyUiChange). Empty without a prototype.
     */
    protected static function uiRules(Project $project): string
    {
        $screens = $project->screens()->get(['slug', 'name', 'description']);
        if ($screens->isEmpty()) {
            return '';
        }

        $direction = UiDesignSystem::direction($project);
        $platform = $project->ui_platform === 'mobile' ? 'mobile' : 'web';
        $list = $screens->map(fn ($screen) => "- {$screen->slug}: {$screen->name}. {$screen->description}")->implode("\n");
        $palettes = implode(', ', config('ui_generation.palettes'));
        $neutrals = implode(', ', config('ui_generation.neutrals'));
        $fonts = collect(config('ui_generation.typography'))->map(fn ($type, $key) => "{$key} ({$type['sans']})")->implode(', ');
        $max = (int) config('ui_generation.max_screens_total', 8);

        return "\n\n" . <<<TXT
TAMPILAN (PROTOTYPE) YANG SUDAH ADA:
Bentuk: {$platform}.
Warna utama: {$direction['primary']}. Warna netral: {$direction['neutral']}. Font: {$direction['typography']}.
Daftar layar (slug: nama. isi):
{$list}

ATURAN PERUBAHAN TAMPILAN:
- "ui_only": true jika permintaan HANYA soal tampilan (warna, font, tata letak, gaya, teks, tombol, gambar, urutan elemen, tambah/hapus layar yang fiturnya sudah ada di PRD). Dalam kasus ini kembalikan HANYA key "change_summary", "title" (tidak berubah), "ui_only", "ui_design", "ui_platform", "ui_all", dan "ui_changes". JANGAN tulis PRD, database, rencana kerja, atau key lain. Selain itu false, dan semua key wajib ada.
- "ui_design": isi hanya key yang diminta berubah untuk SELURUH aplikasi, selain itu {}. Pilihan "primary": {$palettes}. Pilihan "neutral": {$neutrals}. Pilihan "typography": {$fonts}. Sistem langsung menerapkannya ke semua layar, jadi jangan diulang di "ui_changes". Kalau warna yang diminta tidak ada, pilih yang paling dekat.
- "ui_platform": "mobile" jika pengguna minta tampilannya dijadikan aplikasi mobile/HP, "web" jika minta dijadikan website, selain itu null. Sistem otomatis menyusun ulang SEMUA layar ke bentuk itu. "Frame HP" juga berarti "mobile": bingkai HP dan status bar sudah digambar sistem, jadi jangan pernah menyuruh menggambarnya.
- "ui_all": instruksi konkret yang berlaku untuk SEMUA layar (mode gelap, sudut lebih bulat, ganti navigasi, ubah tata letak atau gaya menyeluruh). Pakai ini setiap kali pengguna tidak menyebut layar tertentu dan permintaannya menyangkut tampilan aplikasi secara umum. Selain itu "".
- "ui_changes": daftar layar yang isinya harus berubah secara KHUSUS, masing-masing {"slug": "...", "change": "..."}. "change" adalah instruksi konkret untuk desainer: elemen apa yang ditambah, diubah, atau dihapus, posisinya, dan isinya. Jangan kabur.
  - Pengguna menyebut layar tertentu: hanya layar itu.
  - Perubahan fitur atau data ("ui_only": false): semua layar yang menampilkan fitur atau data itu, jangan ada yang terlewat. Kosongkan [] jika tidak ada yang terlihat oleh pengguna (misal ganti hosting).
  - Butuh layar baru: pakai slug baru (huruf kecil, tanda hubung) dan tambahkan "name" serta isi layarnya di "change". Sertakan juga satu layar yang sudah ada untuk diberi tautan ke layar baru itu. Total layar maksimal {$max}.
  - Pengguna meminta layar dihapus secara jelas: {"slug": "...", "remove": true}. Jangan pernah menghapus layar tanpa diminta.
- "change_summary" juga menyebut perubahan tampilannya.
TXT;
    }

    protected static function coreRules(): string
    {
        return <<<'TXT'
INSTRUKSI INTI:
- Bahasa output WAJIB Bahasa Indonesia, namun istilah teknis (nama teknologi, tipe data SQL, HTTP method, kategori ISO 25010) tetap dalam bahasa Inggris.
- PADAT, BUKAN PANJANG: patuhi batas jumlah baris, poin, dan kalimat di setiap bagian. Setiap kalimat membawa informasi baru. Jangan mengulang isi bagian lain dan jangan menulis kalimat pembuka atau penutup.
- Output HARUS berupa raw JSON valid tanpa pembungkus markdown (jangan gunakan ```json). Tulis JSON ringkas tanpa indentasi.
TXT;
    }

    /**
     * Quality rules for the PRD, the work plan and the other parts, with their size limits.
     */
    protected static function standards(): string
    {
        $headings = implode("\n", array_map(fn ($heading) => '   ## ' . $heading, self::PRD_HEADINGS));

        return <<<TXT
STANDAR PRD (`prd_markdown`), target total 700-1000 kata:
- Baris pertama "# PRD — [Judul Proyek]", lalu TEPAT 11 heading level 2 berikut, berurutan dan ditulis persis sama:
{$headings}
- Setiap kebutuhan (FR dan NFR) mengikuti ISO/IEC/IEEE 29148: punya ID unik, ditulis "Sistem harus …", satu kebutuhan per baris, spesifik, dan bisa diuji. Hindari kata kabur seperti "cepat", "mudah", "user-friendly", "dll".
- Isi dan batas tiap bagian:
  1. Ringkasan Eksekutif: 2-3 kalimat (apa produknya, untuk siapa, nilai utamanya).
  2. Masalah, Dampak & Solusi: tabel | Masalah | Dampak | Solusi |, 2-4 baris.
  3. Tujuan & Metrik Keberhasilan: tabel | Tujuan | Metrik | Target |, 3 baris, target berupa angka dan waktu (misal "≥ 80% transaksi tercatat dalam 1 bulan").
  4. Ruang Lingkup MVP: "Termasuk" maksimal 6 poin dan "Tidak termasuk (Won't)" maksimal 3 poin.
  5. Peran Pengguna & Hak Akses: tabel | Peran | Hak akses utama |, 2-4 baris.
  6. Kebutuhan Fungsional: tabel | ID | Kebutuhan | Peran | MoSCoW |, 6-10 baris. ID FR-01, FR-02, dst. MoSCoW: Must, Should, Could, atau Won't; sekitar setengahnya Must.
  7. User Story & Kriteria Penerimaan: 3-5 story untuk FR berprioritas Must. Tiap story dua baris: "**US-01 (FR-01)** Sebagai [peran], saya ingin [aksi] agar [manfaat]." lalu "Diberikan [kondisi awal], Ketika [aksi], Maka [hasil yang bisa diuji]."
  8. Alur Bisnis Utama: 1-2 alur utama, masing-masing maksimal 6 langkah bernomor.
  9. Kebutuhan Non-Fungsional: tabel | ID | Kategori ISO 25010 | Kebutuhan |, 4-6 baris. ID NFR-01, NFR-02, dst. Kategori dari ISO/IEC 25010: Functional Suitability, Performance Efficiency, Compatibility, Usability, Reliability, Security, Maintainability, Portability. Sertakan angka terukur (misal "Sistem harus menampilkan daftar produk dalam ≤ 2 detik untuk 100 pengguna bersamaan").
  10. Integrasi, Asumsi & Risiko: maksimal 3 poin per kelompok; setiap risiko disertai mitigasi singkat.
  11. Rencana Rilis per Milestone: tabel | Milestone | Target | Cakupan FR |, satu baris per milestone, sama dengan isi "milestones".

RENCANA KERJA (ala Odoo Project):
- "milestones": 3-4 item, urut. "code" M1, M2, …; "name" singkat; "deadline_day" = angka hari kerja saat milestone selesai (naik terus); "goal" = 1 kalimat kondisi selesai yang bisa dicek.
- "roadmaps": 6-10 task, urut sesuai urutan pengerjaan. BUKAN fase generik ("Desain", "Development"), tetapi pekerjaan konkret. Field tiap task:
  - "code": T-01, T-02, … urut.
  - "milestone": kode milestone tempat task ini berada (misal "M1").
  - "title": kata kerja + objek yang spesifik (misal "Buat migration & model Produk").
  - "time": "Hari X-Y", konsisten dengan deadline_day milestone-nya.
  - "allocated_hours": angka jam kerja yang realistis (2-16).
  - "priority": "high" untuk task kritis di jalur utama (maksimal sepertiga task), selain itu "normal".
  - "assignee_role": satu peran, misal Backend Developer, Frontend Developer, Full-stack Developer, UI/UX Designer, QA Engineer, atau DevOps.
  - "tags": 1-3 kata kunci huruf kecil.
  - "requirements": ID FR yang dipenuhi task ini. Setiap FR Must dan Should muncul di minimal satu task.
  - "blocked_by": kode task yang harus selesai lebih dulu ([] jika tidak ada), hanya task sebelumnya.
  - "sub_tasks": 2-4 checklist singkat (maksimal 8 kata), sebut file, migration, endpoint, atau komponen yang spesifik.
  - "description": 1-2 kalimat: apa yang dikerjakan dan hasil akhirnya.
  - "icon": satu emoji.

KETERLACAKAN DAN BAGIAN LAIN:
- `db_schemas`: hanya tabel yang dibutuhkan MVP, 100% konsisten dengan FR dan peran di PRD. Sertakan id (PK), foreign key yang relevan, timestamps (created_at, updated_at), dan soft delete jika sesuai. "desc" kolom maksimal 8 kata.
- `table_desc` setiap tabel: 1 kalimat fungsi tabel, diakhiri ID FR terkait dalam kurung, misal "Menyimpan data produk dan stok (FR-02, FR-03)."
- `tech_stacks`: 4-6 layer (minimal Frontend, Backend, Database, Deployment; tambahkan Authentication, Storage, Payment Gateway, AI/ML, dll. jika relevan), "description" 1 kalimat.
- `costs`: 3-6 item, realistis untuk pasar Indonesia. Pisahkan biaya sekali bayar (one_time, misal domain) dan biaya berulang per bulan (recurring, misal hosting). Jika bisa gratis (free tier), cantumkan harga 0.
- `first_deployment_cost` adalah total biaya one_time + 1 bulan pertama recurring.
- `next_suggestions`: TEPAT 3 ide perubahan berikutnya yang paling berguna untuk proyek INI. Ditulis sebagai permintaan yang bisa langsung dikirim pengguna ke chat: kalimat perintah, 3-8 kata, maksimal 60 karakter, tanpa titik di akhir (misal untuk aplikasi presensi: "Tambah rekap kehadiran per semester"). Ambil dari kebutuhan Could/Won't, risiko, atau kebutuhan peran pengguna yang belum tercakup. Jangan menyarankan hal yang sudah ada di spesifikasi, dan jangan memberi saran umum yang tidak terkait domain proyek.
TXT;
    }

    protected static function jsonShape(bool $change, bool $ui = false): string
    {
        $summary = $change ? "  \"change_summary\": \"Sudah aku tambahkan fitur ... Tabel ... dan task T-04 juga ikut diperbarui.\",\n" : '';
        if ($ui) {
            $summary .= "  \"ui_only\": false,\n  \"ui_design\": {},\n  \"ui_platform\": null,\n  \"ui_all\": \"\",\n  \"ui_changes\": [{\"slug\": \"slug-layar\", \"change\": \"Tambahkan kolom ... di tabel, di antara ... dan ...\"}],\n";
        }

        return "{\n" . $summary . <<<'TXT'
  "title": "Nama proyek yang deskriptif dan profesional",
  "description": "Deskripsi singkat 1-2 kalimat dalam Bahasa Indonesia tentang apa aplikasi ini dan siapa penggunanya.",
  "prd_markdown": "# PRD — [Judul Proyek]\n\n## 1. Ringkasan Eksekutif\n...\n\n## 2. Masalah, Dampak & Solusi\n| Masalah | Dampak | Solusi |\n|---|---|---|\n| ... | ... | ... |\n\n## 3. Tujuan & Metrik Keberhasilan\n| Tujuan | Metrik | Target |\n|---|---|---|\n| ... | ... | ... |\n\n## 4. Ruang Lingkup MVP\n**Termasuk:**\n- ...\n\n**Tidak termasuk (Won't):**\n- ...\n\n## 5. Peran Pengguna & Hak Akses\n| Peran | Hak akses utama |\n|---|---|\n| ... | ... |\n\n## 6. Kebutuhan Fungsional\n| ID | Kebutuhan | Peran | MoSCoW |\n|---|---|---|---|\n| FR-01 | Sistem harus ... | ... | Must |\n\n## 7. User Story & Kriteria Penerimaan\n**US-01 (FR-01)** Sebagai ..., saya ingin ... agar ....\nDiberikan ..., Ketika ..., Maka ....\n\n## 8. Alur Bisnis Utama\n1. ...\n\n## 9. Kebutuhan Non-Fungsional\n| ID | Kategori ISO 25010 | Kebutuhan |\n|---|---|---|\n| NFR-01 | Performance Efficiency | Sistem harus ... dalam ≤ 2 detik ... |\n\n## 10. Integrasi, Asumsi & Risiko\n- ...\n\n## 11. Rencana Rilis per Milestone\n| Milestone | Target | Cakupan FR |\n|---|---|---|\n| M1 · ... | Hari 3 | FR-01, FR-02 |",
  "first_deployment_cost": 0,
  "tech_stacks": [
    {"layer": "Frontend", "name": "React.js", "icon": "🌐", "description": "Penjelasan singkat peran teknologi ini dalam proyek."}
  ],
  "milestones": [
    {"code": "M1", "name": "Fondasi & Autentikasi", "deadline_day": 3, "goal": "Pengguna bisa daftar, masuk, dan membuka dashboard."},
    {"code": "M2", "name": "Fitur Inti", "deadline_day": 8, "goal": "..."}
  ],
  "roadmaps": [
    {"code": "T-01", "milestone": "M1", "title": "Setup proyek & koneksi database", "time": "Hari 1", "allocated_hours": 4, "priority": "high", "assignee_role": "Full-stack Developer", "tags": ["setup", "database"], "requirements": ["FR-01"], "blocked_by": [], "sub_tasks": ["Inisialisasi proyek Laravel", "Atur koneksi MySQL di .env"], "description": "Menyiapkan kerangka proyek sampai bisa terhubung ke database.", "icon": "⚙️"},
    {"code": "T-02", "milestone": "M1", "title": "Buat autentikasi pengguna", "time": "Hari 2-3", "allocated_hours": 8, "priority": "high", "assignee_role": "Backend Developer", "tags": ["auth"], "requirements": ["FR-01", "FR-02"], "blocked_by": ["T-01"], "sub_tasks": ["Migration tabel users", "Halaman daftar dan masuk"], "description": "...", "icon": "🔐"}
  ],
  "db_schemas": [
    {"table_name": "users", "table_desc": "Menyimpan akun dan peran pengguna (FR-01, FR-02).", "columns": [
      {"name": "id", "type": "BigInt (PK, Auto Increment)", "nullable": "No", "desc": "ID unik pengguna"}
    ]}
  ],
  "costs": [
    {"type": "one_time", "name": "Domain .com", "price": 150000},
    {"type": "recurring", "name": "VPS Hosting / bulan", "price": 50000}
  ],
  "next_suggestions": ["Ide perubahan pertama yang spesifik", "Ide kedua", "Ide ketiga"]
}
TXT;
    }
}
