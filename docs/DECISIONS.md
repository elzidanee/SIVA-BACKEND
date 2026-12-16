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

### D-016 Keputusan individual klaim lane A `cleared`: MENUNGGU
Bagian 13 mengizinkan `cleared → released|held` lewat keputusan individual, tetapi tidak ada endpoint atau tool yang membuat proposal keputusan untuk klaim `cleared` selain batch. Jawaban diserahkan ke anggota tim lain; belum diimplementasikan sampai ada keputusan.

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
- Persetujuan ganda (P1) belum diterapkan; ditambahkan di M2.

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

## Keputusan terbuka (PRD 19.3)
1. Laravel AI SDK atau loop sendiri: **loop sendiri** (D-032).
2. Dua koneksi database (P1): belum.
3. Nilai akhir ambang: memakai default Bagian 7.
4. Daftar akhir 30 diagnosis dan parameter aturan: belum.
5. Hosting API: belum.
