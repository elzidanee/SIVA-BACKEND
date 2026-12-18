# Keputusan implementasi

Catatan keputusan yang tidak tertulis eksplisit di PRD (`prd_siva_sistem_identifikasi_dan_verifikasi_anomali.md`, Bagian 0 butir 1). Setiap butir: keputusan, alasan, dan bagian PRD terkait.

## M0 Fondasi (16 Desember 2026)

### D-001 Lokasi kode: root repositori, bukan `apps/api`
PRD Bagian 6 menyebut struktur di dalam `apps/api`. Repositori ini khusus backend, jadi aplikasi Laravel berada di root repositori. Struktur folder di bawah `app/` tetap mengikuti Bagian 6.

### D-002 Model Eloquent di `app/Models`, enum di `app/Enums`
Bagian 6 menaruh model di `app/Domain/Claims`. Semua model diletakkan di `app/Models` (konvensi Laravel; factory dan relasi bekerja tanpa konfigurasi tambahan). Folder `app/Domain`, `app/Agent`, dan `app/Approval` dipakai untuk service, aturan, dan agen. Aturan dependensi Bagian 6 tetap berlaku.

### D-003 Model audit bernama `AuditLogEntry`
Model untuk tabel `audit_log` diberi nama `App\Models\AuditLogEntry` agar tidak tertukar dengan service `App\Approval\AuditLog` (Bagian 11.5). Uji arsitektur Bagian 10.3 harus memeriksa `AuditLogEntry` (dan `GroundTruth`, `Decision`, `Approval`).

### D-004 Uji memakai PostgreSQL (`siva_backend_test`)
Trigger insert-only dan kolom `jsonb` khusus PostgreSQL, jadi uji tidak memakai SQLite. Kredensial dibaca dari `.env`; `phpunit.xml` hanya mengganti nama database, `LLM_MODE=fake`, dan `DEMO_PASSWORD` uji.

### D-005 Login gagal dijawab 422 `VALIDATION_FAILED`
Kredensial salah dijawab 422 dengan `errors.email` ("Email atau kata sandi salah."), sesuai pola Laravel. Kode 401 `UNAUTHENTICATED` khusus untuk permintaan tanpa token yang valid.

### D-006 Kedaluwarsa token per token
Token Sanctum dibuat dengan `expires_at = now + AUTH_TOKEN_TTL_MINUTES` (default 480 menit = 8 jam, Bagian 12). Rate limit login 10/menit per IP; rute terautentikasi 120/menit per pengguna.

### D-007 Resource tunggal tanpa pembungkus `data`
`JsonResource::withoutWrapping()` aktif, sehingga `GET /me` dan detail lain mengembalikan objek langsung (sesuai contoh Bagian 14.3). Daftar berpaginasi tetap `{"data":[...],"meta":{...}}`.

### D-008 Hak akses lewat enum `Ability` dan Gate
Matriks peran (Bagian 4 dan 14.2) dikodekan di `App\Enums\Ability` (peran minimum per aksi); setiap kasus didaftarkan sebagai Gate. Peran bersifat hierarkis (`verifier < supervisor < admin`). Policy per model ditambahkan bersama endpoint-nya (M1 dan seterusnya).

### D-009 Kolom tambahan dan timestamp
- Tabel referensi (`ref_*`) tanpa `created_at/updated_at` (data statis dengan kunci natural).
- `agent_steps`, `findings`, `memos`, `eval_runs`, `llm_cache` hanya `created_at`; `decisions` hanya `decided_at`; `audit_log` hanya `created_at` dengan presisi mikrodetik (dipakai di hash, Bagian 11.5).
- `approvals` memakai `created_at/updated_at` selain `signed_at`.
- `ref_tariffs.item_code` tanpa FK, karena baris kategori `tindakan` memakai kode prosedur sebagai `item_code`.
- Indeks tambahan: `agent_runs(claim_id, status)` untuk cek run aktif, `proposals(claim_id, status)` dan `proposals(status, expires_at)` untuk `ExpireProposals`.

### D-010 Penjaga klaim terkunci di model
`Claim` menolak update/delete bila `locked_at` sudah terisi sebelumnya; `ClaimLine` dan `ClaimDocument` menolak create/update/delete bila klaim induknya terkunci. Keduanya melempar `ClaimLockedException` (409 `CLAIM_LOCKED`).

### D-011 Format galat API terpusat
`App\Support\Exceptions\ApiExceptionRenderer` mengubah semua galat di bawah `/api/*` menjadi `{"message","code","errors"?}`. Galat domain diturunkan dari `ApiException` yang membawa kode dan status HTTP-nya sendiri.

### D-012 `siva:keygen` menulis ke `.env`
Perintah membuat pasangan kunci Ed25519 (base64) dan menuliskannya ke `.env`; menolak menimpa kunci yang sudah ada kecuali `--force`. `--show` hanya mencetak.

### D-013 `LlmClient` di M0 hanya `FakeClient`
Container mengikat `LlmClient` sesuai `LLM_MODE`. Di M0 baru mode `fake` yang tersedia; mode lain melempar galat saat di-resolve. `GeminiClient` menyusul di M2 dan `ReplayClient` di M3.

### D-014 Audit `auth.login` (selesai di M1)
Ditunda dari M0; sejak M1 `LoginService` mencatat `auth.login` lewat `AuditLog`.

### D-015 Dokumentasi API dengan Scramble (dev dependency)
`dedoc/scramble` (MIT) membuat spesifikasi OpenAPI otomatis untuk rute `api/v1` di `/docs/api`, dengan skema keamanan bearer dari middleware `auth:sanctum`. Halaman hanya terbuka saat `APP_ENV=local` (middleware `RestrictedDocsAccess`), karena repositori dan tautan demo bersifat publik. Disetujui pemilik proyek pada 16 Des 2026. Masuk daftar library dan lisensi.

## Celah PRD (dijawab 16 Desember 2026)

### D-016 Keputusan individual klaim lane A `cleared`: lewat run agen
Bagian 13 mengizinkan `cleared → released|held` lewat keputusan individual, tetapi tidak ada endpoint atau tool yang membuat proposal keputusan untuk klaim `cleared` selain batch.
Diputuskan tim pada 17 Des 2026: klaim `cleared` yang perlu ditinjau satu per satu (terutama klaim sampled seperti CL-0071) dikirim ke agen lewat `POST /claims/{id}/runs`. Klaim dibuka ulang ke `investigating`, agen menyusun memo dan proposal keputusan, lalu verifikator memutuskan lewat `POST /proposals/{id}/approve`. Transisi langsung `cleared → released|held` hanya dipakai batch lane A. Tidak ada endpoint proposal manual; dapat ditambahkan nanti bila demo butuh jalur cepat.

### D-017 R11 menghitung sendiri kondisi R03
R11 melewati pasangan klaim yang memenuhi kondisi R03 (anggota, faskes, dan diagnosis sama, jeda 0–24 jam) dengan memeriksa kondisi itu sendiri, bukan membaca temuan R03. Dengan begitu setiap aturan tetap murni dan tidak bergantung pada urutan eksekusi (Bagian 9.1).

### D-018 Klarifikasi ditolak dilanjutkan oleh `ResumeAgentRun`
Bila proposal klarifikasi ditolak, `DecisionGate` men-dispatch `ResumeAgentRun` (run `waiting_approval → running`, klaim `waiting_approval → investigating`). Planner melihat klarifikasi berstatus `expired` dan tidak memintanya lagi pada siklus yang sama.

## M1 Irisan vertikal (16 Desember 2026)

### D-019 Koneksi PostgreSQL dipaksa UTC
Server PostgreSQL lokal berzona `Asia/Bangkok`. Koneksi `pgsql` di `config/database.php` diset `timezone => UTC` agar semua waktu tersimpan dan terbaca dalam UTC (Bagian 0 butir 7), apa pun zona server.

### D-020 `CanonicalJson` di `App\Support`, bukan `App\Approval`
`evidence_hash` dihitung saat triase (Domain), sedangkan Domain tidak boleh memakai Approval (Bagian 6). Karena itu `CanonicalJson`, `Money` (bcmath), dan `IsoTime` diletakkan di `App\Support`, yang boleh dipakai semua lapisan.

### D-021 Hasil aturan bernama `RuleFinding`
Objek hasil aturan (Bagian 9.1 menyebutnya `Finding`) diberi nama `App\Domain\Rules\RuleFinding` agar tidak bentrok dengan model `App\Models\Finding`. Engine membungkusnya dalam `ScoredFinding` (bobot dan skor). Skor dibulatkan setengah ke atas dengan aritmetika integer, tanpa float.

### D-022 Aturan yang belum diimplementasikan dilewati
Paket `v0` memuat 12 aturan (bobot Bagian 9.2). Engine hanya menjalankan aturan yang terdaftar di `RuleRegistry` (M1: R01, R04, R09); aturan lain dilewati sampai kelasnya ada (M2).

### D-023 Detail aturan
- R01: selisih total dihitung relatif terhadap total klaim yang sedang dinilai; klaim tanpa total positif dilewati.
- R04: rasio dihitung dengan bcmath skala 4, ditampilkan di bukti dengan 2 desimal. Baris tanpa tarif referensi dilewati.
- R09: dokumen wajib dihitung ulang dari baris klaim (`RequiredDocuments`), sama seperti saat impor.

### D-024 Penyimpanan temuan per versi
Penilaian ulang pada versi yang sama mengganti temuan versi itu (untuk `run_rules` dengan `codes`, hanya kode tersebut). Temuan versi lama tidak disentuh.

### D-025 Sampling hanya untuk lane A
`sampled` dihitung hanya untuk klaim lane A; klaim lane B/C selalu `sampled = false`.

### D-026 Tool punya `outputSchema()`
Antarmuka `Tool` ditambah `outputSchema()` agar keluaran tool divalidasi (Bagian 10.2 "keluaran juga divalidasi"). Validator skema (`ToolInputValidator`) ditulis sendiri untuk subset JSON Schema yang dipakai, tanpa dependensi baru. Setiap tool memeriksa `claim_id` sama dengan klaim milik run.

### D-027 `RulePlanner` M1 dan langkah agen
- M1 hanya punya aturan 6 (`calc_priority → draft_review_memo → propose_decision`); aturan 1–5 ditambahkan bersama tool M2.
- Tool dianggap sudah dijalankan bila ada langkah `tool_result` berstatus `ok` untuk versi klaim yang sama, sehingga perubahan versi membuat planner mengulang.
- `step_count` menghitung panggilan tool. Langkah `plan` dan `note` tidak dihitung.
- Tool di luar allowlist, argumen yang tidak lolos skema, atau galat tool membuat run `failed` (di M2 akan diganti fallback ke `RulePlanner` untuk LLM).

### D-028 Audit run ditulis oleh job, bukan oleh kode agen
`run.started` dan `run.completed` ditulis oleh job `RunAgent` (di luar `app/Agent`). `proposal.created` ditulis oleh `ProposalService` (lapisan Approval) yang dipanggil tool `propose_decision`. Kode di `app/Agent` tidak mereferensikan `AuditLog`, `DecisionGate`, `ApprovalRecorder`, maupun model `Decision`, `Approval`, `AuditLogEntry`, `GroundTruth` (diuji di `tests/Agent/ArchitectureTest`).

### D-029 Alur persetujuan
- Proposal keputusan baru menandai proposal keputusan lama yang masih terbuka sebagai `superseded`.
- `ProposalService::approve` memeriksa status, kedaluwarsa, klaim terkunci, kecocokan versi dan `evidence_hash`, serta aksi; lalu menyimpan persetujuan bertanda tangan. Eksekusi dilakukan `DecisionGate` dalam transaksi terpisah.
- Status `expired`/`superseded` disimpan dulu, baru galat 410/409 dilempar, agar perubahan status tidak ikut di-rollback.
- Galat `TAMPERED` dicatat sebagai peristiwa audit `decision.tampered` di luar transaksi yang gagal.
- `signed_at` dibulatkan ke detik agar hash persetujuan dapat dihitung ulang persis dari data tersimpan.
- Persetujuan ganda (P1) belum diterapkan; ditambahkan di M2 (D-041).

### D-030 Data sintetis M1
- Klaim bersih dibuat agar tidak memicu aturan mana pun: harga median ±15% dan tidak melebihi `max_ref`, kode dan pasangan dari tabel referensi, tiap item sekali, tanggal di dalam masa rawat, dan klaim satu anggota berjarak ≥33 hari (menghindari R03/R11).
- Suntikan M1: R01 dua pasang (4 klaim; satu pasang tanggal sama, satu pasang selisih 1 hari), R04 ×4 (rasio 1,35; 1,6; 2,4; 3,2), R09 ×3. Nomor fixture Bagian 16.3 dicadangkan dan dibiarkan bersih sampai M2.
- `TriageSeeder` menjalankan triase secara sinkron; run agen masuk antrean (`php artisan queue:work`).

### D-031 Rate limit rute sensitif
`POST /proposals/{id}/approve` memakai limiter `sensitive` (30/menit per pengguna), selain limiter umum `api`.

## M2 Perluasan (17 Desember 2026)

### D-032 Loop agen buatan sendiri, bukan Laravel AI SDK (PRD 19.3 butir 1)
Diputuskan pemilik proyek pada 17 Des 2026. Loop tool-calling di Laravel AI SDK dijalankan oleh model di dalam SDK, sedangkan PRD mewajibkan kode yang memvalidasi, mencatat (`agent_steps`), membatasi langkah, berhenti pada tool R2, jeda/lanjut lewat job, fallback ke `RulePlanner`, dan replay dari `llm_cache`. Karena itu LLM hanya dipanggil lewat `GeminiClient` (HTTP client Laravel ke endpoint `generateContent`) di balik `LlmClient`, tanpa dependensi baru.

### D-033 Model Gemini
`GEMINI_MODEL=gemini-3.5-flash-lite` (stabil, tanpa alias `-latest`/`-preview`). Diuji 16 Des 2026: JSON valid dalam ±7 detik, sedangkan `gemini-3.6-flash` melewati batas 20 detik saat server padat. Dapat diganti lewat `.env`.

### D-034 Aturan M2 melewati data yang tidak dapat dinilai
R06, R07 dan R08 tidak membuat temuan untuk kode diagnosis/prosedur yang tidak ada di referensi, dan R06 juga tidak untuk tanggal terbalik. Keduanya sudah ditangkap R12 dan R10, sehingga satu cacat tidak dihitung berkali-kali. R11 mengabaikan pasangan yang sudah menjadi R03. R05 butuh minimal 10 klaim sejawat (dx dan kelas kamar sama); bila kurang, tidak ada temuan.

### D-035 Desain suntikan anomali (PRD 16.2)
- Tiga diagnosis terakhir dicadangkan untuk kelompok sejawat R05 (12 klaim per kelompok, kelas K2/K3/K1); klaim alami memakai 27 diagnosis lainnya.
- Suntikan yang membutuhkan klaim lanjutan (R03, R11) atau rawat panjang (R06) memakai klaim terakhir tiap anggota, supaya tidak bertabrakan dengan klaim lain anggota itu.
- Tiga anomali severity 2 tetap jatuh di lane A (sejak D-044: CL-0122 R04, CL-0143 R07, CL-0211 R11). Ini sesuai skor PRD dan menjadi angka `missed_in_lane_a` di evaluasi.
- `TriageSeeder` memaksa `sampled = true` untuk CL-0071 (fixture 16.3); klaim lain mengikuti rumus crc32.
- CL-0017: resume dari simulator memakai tanggal keluar yang sama dengan klaim, sehingga setelah dokumen diterima R09 hilang tetapi R04 dan R06 tetap (skor turun dari 33 ke 27, usulan tetap `hold`).

### D-036 Indeks pencarian klaim
Migrasi `add_lookup_indexes` menambah indeks untuk kolom yang dipakai aturan dan agen (anggota+tanggal keluar, dx+kelas kamar, `claim_id` di baris/dokumen/klarifikasi, `proposal_id` di persetujuan/klarifikasi, klaim+versi di memo). PostgreSQL tidak mengindeks foreign key otomatis; tanpa indeks ini seed penuh butuh ±4 menit.

### D-037 RulePlanner M2 (PRD 10.4)
- Lookup pendukung (`lookup_tariff`, `peer_benchmark`, `detect_duplicate_episode`) dihitung sekali per run; `run_rules`, `calc_priority`, `draft_review_memo` dan `propose_decision` diulang per versi klaim.
- `lookup_tariff` paling banyak 3 kali per run.
- Dokumen yang baru diterima dicatat di langkah `note` `{reason: documents_received, received_document_ids}`; planner mengekstrak dokumen-dokumen itu dulu sebelum menilai ulang.
- Di `phpunit.xml`, `AGENT_PLANNER=rule`; di `.env`, `llm`.

### D-038 Alur klarifikasi dan audit
- Peristiwa audit tambahan: `clarification.approved`, `clarification.declined`, `run.paused`, `run.resumed`, `proposal.expired`.
- Klarifikasi yang ditolak atau kedaluwarsa (`ExpireProposals`, tiap menit) melanjutkan run tanpa dokumen (D-018).
- Dokumen dari faskes hanya dikirim ke LLM di dalam `<dokumen>…</dokumen>` dengan perintah untuk mengabaikan instruksi di dalamnya; hasil ekstraksi divalidasi skema dan selisih dengan data klaim hanya dilaporkan, tidak mengubah klaim.

### D-039 LlmPlanner
- Pilihan LLM diterima hanya bila tool ada di allowlist run, argumen lolos skema, `claim_id` sama, dan sesuai keadaan run: tidak mengulang tool dengan argumen sama di versi yang sama, ekstraksi hanya untuk dokumen tertunda, klarifikasi hanya bila ada R09, skor/memo tidak selagi dokumen tertunda, usulan hanya setelah memo versi ini.
- Satu percobaan perbaikan; bila tetap tidak valid, langkah `fallback` dicatat dan `RulePlanner` memilih tool.
- Bila LLM tidak dapat dihubungi, sisa run memakai `RulePlanner` tanpa mencoba lagi.
- Kunci `llm_cache` = sha256 kanonik `{model, messages}` (tanpa `run_id`), sehingga replay berlaku lintas run.

### D-040 Memo LLM
`MemoComposer` meminta memo ke LLM dari data hasil kode saja. `MemoValidator` menolak memo yang kehilangan salah satu dari empat judul, merujuk `[F-id]` di luar temuan versi ini atau melewatkan salah satunya, memuat angka/tanggal yang tidak ada di klaim atau bukti (format Indonesia dan Inggris dinormalkan), menyebut aksi selain usulan kode, atau memuat kata terlarang. Satu percobaan ulang, lalu templat. Sumber memo (`llm`/`template`) diturunkan dari penanda templat, tanpa kolom baru.

### D-041 Persetujuan ganda dan batch
- Persetujuan kedua harus dari pengguna lain berperan supervisor atau admin (PRD 13); verifier sebagai persetujuan kedua ditolak 403 `FORBIDDEN`. `DecisionGate` memeriksa ulang aturan ini sebelum eksekusi.
- Hold atau reject klaim bernilai besar cukup satu persetujuan.
- Klaim batch: lane A, `cleared`, tidak sampled, belum terkunci, dan di bawah `DUAL_APPROVAL_THRESHOLD`. Batch baru menandai batch terbuka sebelumnya `superseded`. Saat disetujui, setiap klaim dikunci dan dicek versi serta `evidence_hash`; satu klaim berubah membuat seluruh batch `STALE_PROPOSAL`.

### D-042 Evaluasi
Nilai precision, recall dan F1 disimpan sebagai string empat desimal (dibulatkan setengah ke atas); `null` bila penyebut nol. Evaluasi membaca temuan versi klaim terkini. Kode di `app/Domain/Evaluation` boleh membaca `ground_truth`; `app/Agent` tetap tidak.

### D-043 CA bundle PHP lokal
PHP XAMPP tidak membawa CA bundle, sehingga panggilan HTTPS ke Gemini gagal (`cURL error 60`). Di mesin pengembang, `curl.cainfo` dan `openssl.cafile` di `php.ini` diarahkan ke `C:\xampp\php\extras\ssl\cacert.pem` (cadangan `php.ini.bak-siva-ca`). Ini pengaturan mesin, bukan bagian repositori.

## M3 Penguatan (18 Desember 2026)

### D-044 Generator acak seeder terpisah dari PHP global
Faker menarik angka dari engine Mt19937 global PHP. Kode lain yang ikut menarik dari engine itu di tengah seeding (misalnya destructor yang dijalankan garbage collector) menggeser urutan, sehingga dua seed dengan `SEED` sama bisa berbeda; ini terlihat saat uji determinisme dijalankan setelah uji lain. `ReferenceSeeder` dan `ClaimSeeder` kini memakai `SeededRandom` (`Random\Randomizer` dengan engine `Mt19937` sendiri). Isi data sintetis berubah sekali karena itu; jumlah per lane, fixture, dan hasil evaluasi tetap sama.

### D-045 `demo:reset` dan checksum seed
- `demo:reset` (hanya bila `ALLOW_DEMO_RESET=true`) mengosongkan data demo lalu menjalankan seeder; cara pengosongannya diubah di D-049. Isi `llm_cache` tidak ikut dihapus, agar mode replay tetap bisa memutar ulang jawaban LLM yang terekam.
- `SeedChecksum` meng-hash tabel referensi, klaim, baris, dokumen, temuan, dan `ground_truth`, tanpa `created_at`/`updated_at` dan tanpa `priority_score` (bergantung pada jam saat dihitung). Hash dicetak oleh `demo:reset`.
- Uji determinisme menjalankan dua kali `demo:reset` di luar transaksi tes, karena sequence id PostgreSQL tidak ikut di-rollback.

### D-046 Kegagalan LLM dan job agen
- `LlmBudget` membatasi waktu LLM per putaran agen (`LLM_RUN_BUDGET_SECONDS`, bawaan 120) dan berfungsi sebagai pemutus: setelah satu panggilan gagal karena LLM tidak tersedia, atau anggaran habis, semua panggilan LLM berikutnya dalam putaran itu langsung memakai cadangan deterministik (RulePlanner, parser, templat).
- Timeout job `RunAgent` dan `ResumeAgentRun` 300 detik; `DB_QUEUE_RETRY_AFTER` 360 agar job yang masih berjalan tidak diambil worker lain.
- Bila job dicoba ulang dan run masih `running` (percobaan sebelumnya dihentikan karena timeout atau worker mati), run ditandai `failed` dengan pesan untuk menjalankan ulang lewat `POST /claims/{id}/runs`, sehingga klaim tidak terkunci oleh run yang macet.

### D-047 Dua koneksi database tidak diterapkan (PRD 19.3 butir 2)
Diputuskan 18 Des 2026. Bila `DecisionGate` dan `AuditLog` menulis lewat koneksi `pgsql_gate`, satu persetujuan terbagi ke dua transaksi: tidak atomik lagi, dan insert `decisions` lewat koneksi gate (yang mengambil kunci `FOR KEY SHARE` pada klaim lewat foreign key) akan menunggu kunci `FOR UPDATE` yang dipegang koneksi utama di proses yang sama, sehingga macet. Audit juga ditulis dari job di luar gerbang. Perlindungan yang ada dinilai cukup: trigger insert-only pada `decisions` dan `audit_log`, tanda tangan Ed25519 yang diverifikasi saat eksekusi, rantai hash audit, dan uji arsitektur yang melarang kode agen menyentuh model keputusan, persetujuan, dan audit. `DB_GATE_*` dan `docs/DB-ROLES.md` tidak dibuat.

### D-048 Image Docker
Satu image (`alpine:3.25` dengan paket `php85-*` siap pakai) untuk tiga proses yang dipilih lewat perintah kontainer: `web` (nginx + php-fpm lewat supervisord, migrasi bila `RUN_MIGRATIONS=true`), `worker` (`queue:work`), `scheduler` (`schedule:work`). Konfigurasi berada di folder `docker/` (disetujui pemilik proyek). Dependensi dev Composer tidak dipasang, sehingga Scramble (`/docs/api`) tidak tersedia di image produksi.
Image `php:8.5-fpm-alpine` sempat dicoba, tetapi ekstensinya (bcmath, intl, pcntl, pdo_pgsql) harus dikompilasi dan unduhan toolchain-nya macet di jaringan pengembang; paket Alpine tidak perlu kompilasi dan menghasilkan image 235 MB.

### D-049 Reset demo lewat HTTP dan cara pengosongan data
- `POST /admin/demo/reset` (PRD 14.2) hanya untuk admin dan hanya bila `ALLOW_DEMO_RESET=true` (bila tidak: 403 `FORBIDDEN`). Reset mengisi ulang 300 klaim, sekitar satu menit, terlalu lama untuk satu request; karena itu endpoint menjawab 202 dan job `ResetDemo` menjalankannya di worker. Job memeriksa ulang `ALLOW_DEMO_RESET` sebelum mulai.
- `migrate:fresh` tidak lagi dipakai. Ia menghapus tabel `users` dan `personal_access_tokens` (admin yang meminta reset ikut ter-logout) serta tabel `jobs` milik worker yang sedang menjalankan reset, sehingga ID job lama dan baru bisa bertabrakan. `DemoResetter` kini menjalankan `migrate` (untuk DB kosong), lalu `TRUNCATE ... RESTART IDENTITY CASCADE` pada semua tabel kecuali tabel sistem (`DemoResetter::KEEP_TABLES`: migrasi, akun, token, sesi, cache, antrean, `llm_cache`), menghapus job yang masih menunggu (job itu menunjuk data lama), lalu `db:seed`.
- ID data demo tetap sama karena identitas di-restart; checksum di DB dev tetap `cb80286…`, sama dengan hasil `migrate:fresh`.
- Setiap reset dicatat di audit yang baru (setelah entri triase dari seed) sebagai `demo.reset`, dengan pelakunya (`user` untuk endpoint, `system` untuk perintah artisan) dan checksum data.
- Pengosongan dan seed berjalan dalam satu transaksi, dan checksum dihitung sebelum commit. Tanpa itu, worker yang sedang hidup langsung memproses run agen yang diantrekan seeder dan mengubah klaim sebelum checksum dihitung (terlihat saat uji `docker compose`: checksum berbeda). Selama reset (~1 menit) request lain menunggu kunci tabel, lalu melihat data baru; tidak ada keadaan setengah terisi.

### D-050 `GET /audit`
Log audit berpaginasi untuk supervisor dan admin, terbaru dulu (`seq` menurun), dengan filter `event`, `subject_type` + `subject_id`. Setiap entri menyertakan `prev_hash` dan `hash` agar klien bisa menelusuri rantai sendiri; pemeriksaan resmi tetap `GET /audit/verify`.

### D-051 Kontrak OpenAPI `docs/openapi.json`
- Kontrak untuk frontend dibuat oleh Scramble dari kode dan disimpan di repositori (`scramble.export_path`). `OpenApiContractTest` membuat ulang dokumen dan gagal bila file yang di-commit berbeda, bila ada respons error tanpa `code`, atau bila ada skema kosong.
- `ApiErrorResponseExtension` mendokumentasikan error persis seperti `ApiExceptionRenderer` mengirimnya (`message`, `code`, `errors` untuk 422). Kode dan status error domain dibaca dari kelas exception-nya. Respons ditulis inline karena Scramble hanya menggabungkan respons inline yang berstatus sama (mis. empat 409 pada approve); reference per status saling menimpa.
- Error dari service tercantum lewat `@throws` di controller. Respons yang dibangun dari array memakai anotasi `@body`/`@status` di statement `return`, dan kolom JSON di resource memakai `@var object`. Semuanya komentar PHPDoc, karena Scramble adalah dependensi dev dan tidak ada di image produksi.
- `servers` ditetapkan di config (lokal 8000 dan Docker 8080) agar isi kontrak tidak bergantung pada `APP_URL` mesin.
- Dua perubahan kecil di kode demi kontrak, perilaku tetap: `GET /health` memakai dua `return` (200 dan 503), dan `after_seq` dibaca di `RunController` lalu diteruskan ke `RunResource::afterSeq()` agar parameternya terdokumentasi.

## Keputusan terbuka (PRD 19.3)
1. Laravel AI SDK atau loop sendiri: **loop sendiri** (D-032).
2. Dua koneksi database (P1): **tidak diterapkan** (D-047).
3. Nilai akhir ambang: memakai default Bagian 7.
4. Daftar akhir 30 diagnosis dan parameter aturan: belum.
5. Hosting API: belum.
