# SIVA Frontend: PRD dan Spesifikasi Teknis

Versi 1.1 · 18 Desember 2026 · Status: acuan implementasi frontend  
Pasangan dokumen: `prd_siva_sistem_identifikasi_dan_verifikasi_anomali.md`, `docs/PRD-API.md`, dan `docs/openapi.json`.  
Jika terdapat perbedaan kontrak data, **`docs/PRD-API.md` dan `docs/openapi.json` menjadi sumber kebenaran API**, sedangkan dokumen ini menjadi acuan perilaku antarmuka. Penyelarasan kontrak tercatat di Bagian 17.

---

## 0. Petunjuk untuk AI agent pengembang (BACA DULU)

1. **Jangan mengarang.** Bila sesuatu tidak ada di dokumen ini, pilih opsi paling sederhana yang konsisten, lalu catat di `docs/DECISIONS.md`. Bila ambigu dan berdampak besar, berhenti dan tanyakan.
2. **Kerjakan berurutan menurut Bagian 16 (milestone).** Jangan mengerjakan P1/P2 sebelum seluruh P0 pada milestone berjalan selesai.
3. **Frontend hanya menampilkan dan meneruskan aksi.** Semua perhitungan (skor, lane, prioritas, tarif, tenggat), keputusan, dan validasi bisnis ada di backend. Jangan menduplikasi logika bisnis. Jangan melakukan aritmetika uang; hanya format tampilan.
4. **Browser tidak pernah memegang token API.** Token Sanctum hanya hidup di server Next.js (cookie `httpOnly`). Semua panggilan data dari browser lewat BFF (`/api/bff/...`).
5. **Setiap respons API divalidasi Zod** sebelum dipakai (skema diselaraskan dengan `docs/PRD-API.md` dan `docs/openapi.json`). Respons yang tidak cocok skema ditampilkan sebagai kesalahan terkendali, bukan crash.
6. **Tidak ada data pribadi nyata** di fixture, contoh, atau tangkapan layar. Semua data sintetis (`pseudo_id`).
7. **Antarmuka dalam bahasa Indonesia.** Semua teks tampilan ada di `src/lib/strings.ts`, bukan tersebar di komponen. Identifier kode dalam bahasa Inggris.
8. **Bahasa temuan:** gunakan "indikasi ketidakwajaran" dan "perlu ditinjau". Jangan menampilkan kata "fraud" atau "penipuan" di UI.
9. **TypeScript `strict`.** Tanpa `any` kecuali dengan komentar alasan. Lint dan typecheck harus bersih sebelum commit.
10. **Commit kecil dan sering**, pesan jelas (`feat(claims): add queue table`). Jangan commit `.env` atau rahasia.
11. **Aksesibilitas bukan tambahan:** elemen interaktif memakai `<button>`/`<a>` asli, fokus terlihat, status tidak hanya dengan warna.
12. **Periksa dokumentasi resmi** untuk API Next.js, TanStack Query, dan shadcn/ui sebelum memakai contoh dari ingatan. Versi dibaca dari `package.json`, bukan diasumsikan.

---

## 1. Ringkasan produk (sisi antarmuka)

SIVA adalah AI agent untuk pemeriksaan awal klaim dan tagihan layanan kesehatan (sisi rumah sakit, pra-klaim). Frontend adalah **meja kerja verifikator**: melihat antrean klaim berprioritas, memeriksa temuan berbukti, mengikuti jejak kerja agen secara langsung, menyetujui permintaan klarifikasi, lalu memutuskan **Approve (lepas ke penjamin) / Hold for Audit / Reject**. Agen tidak pernah memutuskan; antarmuka harus membuat batas itu terlihat jelas.

Persona utama: verifikator/casemix RS (fiktif). Persona pendukung: supervisor (persetujuan kedua klaim bernilai besar, akses audit/evaluasi), admin (evaluasi dan reset demo).

### Prinsip UX
- **Bukti di depan:** setiap temuan menampilkan ID aturan, penjelasan, dan baris data pendukung.
- **Manusia memutuskan:** keputusan hanya lewat dialog konfirmasi yang menyebut konsekuensi (klaim dikunci).
- **Agen terlihat:** langkah agen tampil sebagai linimasa, termasuk jeda menunggu manusia, status `waiting_clarification`, dan langkah *fallback*.
- **Jujur tentang status:** tampilkan status nyata (menunggu, kedaluwarsa, basi), bukan optimistis.

---

## 2. Konteks kompetisi dan batasan

- Peserta Tech League 2026 (Software Development). Periode pengerjaan sampai 6 Januari 2027 (target kumpul 5 Jan). **Freeze fitur 31 Desember 2026.**
- Aplikasi harus berjalan dan tautannya **aktif sampai minimal 19 Januari 2027** (serta siap untuk eksibisi Awarding 30 Januari 2027). Demo wajib berjalan di tautan yang sama dengan yang dikumpulkan.
- Frontend berada di repositori/folder terpisah (`siva-frontend` / `apps/web`) yang mengonsumsi backend `siva-backend` via BFF.
- Data wajib sintetis. Seluruh aturan, tarif, dan referensi bersifat simulasi fiktif — tampilkan disclaimer simulasi fiktif secara jelas di aplikasi (footer / login).
- Penggunaan alat AI dalam pengembangan wajib dideklarasikan. Semua anggota harus bisa menjelaskan kode.
- Daftar library beserta lisensinya wajib dicatat (untuk pitch deck): pelihara `docs/LICENSES.md`.
- Tangkapan layar aplikasi yang berjalan (3–6) dibutuhkan untuk lampiran proposal: sediakan data demo yang rapi dan tampilan yang stabil.

---

## 3. Lingkup

**Masuk:** login (termasuk Quick Demo Access untuk *smoke test* juri), antrean klaim, detail klaim (Ringkasan, Temuan, Agent Trace, Klarifikasi, Memo, Keputusan), batch lane A (P1), dasbor mutu (`prevented_dispute_amount`, `override_rate`, sampling, evaluasi), audit log & verifikasi rantai SHA-256 (supervisor/admin), tindakan admin (evaluasi, reset demo).

**Tidak masuk (jangan dibangun):** registrasi pengguna, ubah kata sandi, edit data klaim, edit isi proposal/pesan klarifikasi (backend hanya mendukung setujui atau tolak), WebSocket/SSE, mode gelap, aplikasi seluler, i18n multi-bahasa, unggah berkas, grafik kompleks, state manager global.

---

## 4. Tech stack

| Lapisan | Pilihan | Catatan |
|---|---|---|
| Framework | Next.js 16 (App Router), React 19, TypeScript | Butuh Node.js 20.9+ dan TypeScript 5.1+ |
| Gaya | Tailwind CSS | Token desain di Bagian 12 |
| Komponen | shadcn/ui (disalin ke repo) | Catat lisensi di `docs/LICENSES.md` |
| Data | TanStack Query | Polling lewat `refetchInterval` |
| Validasi | Zod | Satu skema per respons API (sinkron `docs/openapi.json`) |
| Formulir | React Hook Form + Zod resolver (hanya bila perlu) | Form kecil boleh pakai state biasa |
| Markdown | `react-markdown` (tanpa `rehype-raw`) | Untuk memo, aman dari HTML mentah |
| Ikon | `lucide-react` | |
| Toast | `sonner` | |
| Uji | Vitest + Testing Library; Playwright (P1) | |
| Format/lint | ESLint, Prettier | |

Tidak dipakai: NextAuth/Auth.js, Prisma/Drizzle, tRPC, GraphQL, Redux/Zustand, WebSocket, pustaka grafik besar.

Detail Next.js 16 yang harus diperhatikan (verifikasi di dokumentasi resmi saat mulai):
- `proxy.ts` menggantikan `middleware.ts` dan berjalan di runtime Node.js.
- API permintaan bersifat asinkron: `await cookies()`, `await headers()`, serta `params` dan `searchParams` berupa Promise pada halaman dan Route Handler.
- Turbopack adalah bundler bawaan.

---

## 5. Arsitektur (pola BFF)

```
Browser  --(cookie httpOnly 'siva_session', same-origin)-->  Next.js
                                                              |
   /login (form) -> POST /api/auth/login  --server-->  Laravel POST /api/v1/auth/login
                                                       <- {token, user}  -> set cookie httpOnly
   Halaman (Client Components + TanStack Query) -> /api/bff/<path>
                                                       |
                       Route Handler: baca cookie, tambah 'Authorization: Bearer <token>',
                       teruskan ke Laravel /api/v1/<path>, kembalikan status dan JSON apa adanya
```

Alasan: Vercel dan host API (Railway) berbeda domain, sehingga cookie sesi Sanctum SPA tidak praktis. Dengan BFF, browser hanya berbicara ke satu origin, token tidak menyentuh JavaScript browser, dan CORS tidak perlu dibuka.

### 5.1 Cookie sesi
- Nama dari `SESSION_COOKIE_NAME` (default `siva_session`). Isi: token Sanctum (opak).
- Atribut: `httpOnly`, `secure` di produksi, `sameSite=lax`, `path=/`, `maxAge` 8 jam (28800 detik, selaras `AUTH_TOKEN_TTL_MINUTES=480`).
- Profil pengguna (nama, peran) **tidak** disimpan di cookie. Ambil dari `GET /me` lewat BFF dan cache di TanStack Query.

### 5.2 Route Handler BFF (`src/app/api/bff/[...path]/route.ts`)
Perilaku wajib:
1. Terima `GET|POST` (metode lain 405).
2. **Allowlist awalan path**: `me`, `claims`, `runs`, `proposals`, `batch`, `audit`, `dashboard`, `evaluation`, `admin/demo/reset`. Lainnya 404.
3. Tanpa cookie sesi → 401 JSON `{"message":"Sesi berakhir.","code":"UNAUTHENTICATED"}`.
4. Tambah `Authorization: Bearer <token>`, `Accept: application/json`, dan `Content-Type: application/json` bila ada badan. **Jangan** meneruskan cookie atau header klien lain.
5. Untuk metode bukan GET: periksa header `Origin` (atau `Referer`) cocok dengan host aplikasi. Bila tidak, 403 `FORBIDDEN`.
6. Timeout 30 detik, `cache: 'no-store'`. Batasi ukuran badan permintaan (maks 64 KB).
7. Teruskan status dan badan JSON dari Laravel apa adanya. Bila Laravel membalas 401, hapus cookie sesi pada respons.
8. Bila `MOCK_API=1`, jangan memanggil Laravel; layani dari `src/mocks` (Bagian 14).

Kerangka (sesuaikan dengan dokumentasi Next.js 16):
```ts
// src/app/api/bff/[...path]/route.ts
import { cookies } from 'next/headers';
import { NextRequest, NextResponse } from 'next/server';

const ALLOWED = ['me', 'claims', 'runs', 'proposals', 'batch', 'audit', 'dashboard', 'evaluation', 'admin/demo/reset'];

async function forward(req: NextRequest, ctx: { params: Promise<{ path: string[] }> }) {
  const { path } = await ctx.params;
  const target = path.join('/');
  if (!ALLOWED.some((p) => target === p || target.startsWith(p + '/'))) {
    return NextResponse.json({ message: 'Tidak ditemukan.', code: 'NOT_FOUND' }, { status: 404 });
  }
  const store = await cookies();
  const token = store.get(process.env.SESSION_COOKIE_NAME ?? 'siva_session')?.value;
  if (!token) return NextResponse.json({ message: 'Sesi berakhir.', code: 'UNAUTHENTICATED' }, { status: 401 });
  // ...periksa Origin untuk non-GET, bangun URL dengan req.nextUrl.search, fetch dengan header terbatas
}
export const GET = forward;
export const POST = forward;
```

### 5.3 Login dan logout
- `POST /api/auth/login` (Route Handler): menerima `email`, `password`; memanggil Laravel `POST /auth/login`; sukses → set cookie sesi, kembalikan `{user}` (tanpa token). Gagal → teruskan 422/429 dengan pesan (`422 VALIDATION_FAILED` untuk kredensial salah sesuai `PRD-API.md`).
- `POST /api/auth/logout`: panggil Laravel `POST /auth/logout` (abaikan kegagalan), hapus cookie, kembalikan 204.
- `proxy.ts` melindungi rute: tanpa cookie → alihkan ke `/login` (kecuali `/login`, `/api/auth/*`, aset statis); dengan cookie dan membuka `/login` → alihkan ke `/claims`.
- `proxy.ts` hanya memeriksa **keberadaan** cookie. Validitas token ditentukan backend; respons 401 di sisi klien memicu pembersihan dan pengalihan ke `/login`.

---

## 6. Struktur proyek (di dalam `apps/web` / `siva-frontend`)

```
src/
  app/
    layout.tsx  globals.css  not-found.tsx  error.tsx
    (auth)/login/page.tsx
    (app)/layout.tsx                 (shell: navigasi, menu pengguna, penyedia TanStack Query)
    (app)/claims/page.tsx
    (app)/claims/[id]/page.tsx
    (app)/batch/page.tsx             (P1)
    (app)/audit/page.tsx
    (app)/dashboard/page.tsx
    api/auth/login/route.ts  api/auth/logout/route.ts
    api/bff/[...path]/route.ts
  proxy.ts
  components/
    ui/            (shadcn)
    layout/        (AppShell, NavBar, UserMenu, PageHeader, DisclaimerBanner)
    claims/        (ClaimTable, ClaimFilters, ClaimHeader, StatusBadge, LaneBadge, SummaryCard)
    findings/      (FindingCard, SeverityMeter, EvidenceLines)
    agent/         (AgentTrace, StepItem, RunStatusBanner)
    decisions/     (DecisionBar, ConfirmDialog, ClarificationPanel, LockedBanner, ProposalExpiry)
    dashboard/     (KpiCard, LaneBars, EvaluationCard)
  lib/
    api.ts (klien BFF)  schemas.ts (Zod)  query.ts (kunci dan opsi query)
    rules.ts (kamus R01–R12)  status.ts  format.ts  strings.ts  errors.ts  session.ts
  hooks/   (useClaims, useClaim, useRun, useProposals, useApprove, useDashboard, useMe)
  mocks/   (fixtures/*.json, handler.ts)
tests/     (unit, e2e)
docs/      (DECISIONS.md, LICENSES.md)
```

---

## 7. Environment

| Variabel | Default | Keterangan |
|---|---|---|
| `API_BASE_URL` | | Hanya server. URL basis Laravel termasuk `/api/v1`, mis. `https://api.example.com/api/v1` |
| `SESSION_COOKIE_NAME` | `siva_session` | |
| `MOCK_API` | `0` | `1` = BFF melayani dari fixture (pengembangan paralel) |
| `NEXT_PUBLIC_APP_NAME` | `SIVA` | |
| `NEXT_PUBLIC_DEMO_MODE` | `false` | `true` = tampilkan Quick Demo Access di `/login` & pintasan skenario demo |
| `NEXT_PUBLIC_DEMO_PASSWORD` | | *(Opsional demo lomba)* Memungkinkan tombol login demo 1-klik untuk *smoke test* juri |
| `NEXT_PUBLIC_BLIND_REVIEW` | `false` | (P2) sembunyikan usulan agen sampai verifikator memilih |

Sediakan `.env.example` tanpa nilai rahasia. Variabel tanpa awalan `NEXT_PUBLIC_` tidak boleh diakses dari komponen klien.

---

## 8. Klien API, skema, dan format

### 8.1 Klien (`src/lib/api.ts`)
- `apiGet(path, schema, params?)` dan `apiPost(path, body, schema)` memanggil `/api/bff/<path>` (same-origin, `credentials: 'same-origin'`, `cache: 'no-store'`).
- Respons non-2xx dilempar sebagai `ApiError { status, code, message, errors? }` (bentuk kesalahan backend: `{message, code, errors?}`).
- Respons 2xx diparse dengan `schema.safeParse`. Gagal → lempar `SchemaError` (di pengembangan, log jalur kolom yang salah).
- Respons 401 → bersihkan cache TanStack Query, arahkan ke `/login`.
- Status 202 pada `POST /proposals/{id}/approve` diperlakukan sebagai hasil sah (`pending_second_approval`), bukan kesalahan.

### 8.2 Skema Zod (`src/lib/schemas.ts`)
Satu skema per respons, mengikuti `docs/PRD-API.md` dan `docs/openapi.json`. Uang `z.string().regex(/^-?\d+\.\d{2}$/)`, tanggal dan waktu sebagai string ISO.
```ts
export const Money = z.string().regex(/^-?\d+\.\d{2}$/);
export const Lane = z.enum(['A', 'B', 'C']);
export const ClaimStatus = z.enum([
  'imported', 'triaged', 'cleared', 'investigating', 'waiting_approval',
  'waiting_clarification', 'ready_for_review', 'released', 'held', 'rejected',
]);
export const ClaimListItem = z.object({
  id: z.number(),
  claim_no: z.string(),
  dx_code: z.string(),
  provider: z.object({ id: z.number(), code: z.string(), class: z.string() }),
  admission_date: z.string(),
  discharge_date: z.string(),
  room_class: z.string(),
  total_amount: Money,
  status: ClaimStatus,
  lane: Lane.nullable(),
  score: z.number(),
  priority_score: z.string(),
  sampled: z.boolean(),
  version: z.number(),
  locked_at: z.string().nullable(),
  created_at: z.string(),
});
```
Skema lengkap lain (`User`, `Paginated<T>`, `ClaimDetail`, `Finding`, `Run`, `RunStep`, `Proposal`, `ApproveResult`, `Memo`, `DashboardSummary`, `AuditEntry`, `AuditVerify`, `Evaluation`, `BatchLaneA`, `ApiErrorBody`) didefinisikan persis sesuai kontrak pada Bagian 17.
Biarkan skema strict agar perubahan kontrak langsung terdeteksi saat uji.

### 8.3 Kamus dan label (`src/lib/rules.ts`, `status.ts`)
Aturan (kode → nama): R01 Klaim duplikat · R02 Item ganda · R03 Pemecahan episode · R04 Tarif di atas referensi · R05 Total di atas pembanding · R06 Lama rawat janggal · R07 Tindakan tidak cocok diagnosis · R08 Item tanpa indikasi · R09 Dokumen tidak lengkap · R10 Tanggal tidak konsisten · R11 Rawat ulang cepat · R12 Kode tidak valid.
Severity 1–5: Sangat rendah, Rendah, Sedang, Tinggi, Sangat tinggi.
Status klaim: `imported` Diimpor · `triaged` Ditriase · `cleared` Lolos pra-audit · `investigating` Sedang ditelusuri agen · `waiting_approval` Menunggu persetujuan · `waiting_clarification` Menunggu jawaban faskes · `ready_for_review` Siap ditinjau · `released` Dilepas ke penjamin · `held` Ditahan untuk audit · `rejected` Ditolak.
Status run: `queued` Antre · `running` Berjalan · `waiting_approval` Menunggu persetujuan · `waiting_clarification` Menunggu jawaban · `completed` Selesai · `failed` Gagal · `budget_exhausted` Anggaran langkah habis.
Lane: A Lolos otomatis · B Perlu ditinjau · C Prioritas tinggi.
Status dokumen: `required` Wajib · `requested` Diminta · `received` Diterima.
Jenis dokumen: `resume_medis` Resume medis · `hasil_penunjang` Hasil penunjang · `surat_rujukan` Surat rujukan · `lainnya` Lainnya.
Kode alasan: `NEEDS_AUDIT` Perlu audit · `INCOMPLETE_DOCS` Dokumen tidak lengkap · `PRICE_MISMATCH` Harga tidak sesuai · `DUPLICATE` Duplikat · `CODING_ERROR` Kesalahan kode · `OTHER` Lainnya.

### 8.4 Format (`src/lib/format.ts`)
- Rupiah: `Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', maximumFractionDigits:0})`, hanya untuk tampilan dari string uang.
- Tanggal: `Intl.DateTimeFormat('id-ID', {timeZone:'Asia/Jakarta', dateStyle:'medium'})`; tanggal-waktu dengan `timeStyle:'short'`. Waktu dari API adalah UTC.
- Relatif ("2 hari lalu"): `Intl.RelativeTimeFormat('id')`.
- Hash tampil singkat (8 karakter pertama) dengan nilai penuh pada `title`.

---

## 9. Halaman dan komponen

Navigasi menurut peran: `verifier`: Antrean, Batch lane A, Dasbor. `supervisor`: + Audit. `admin`: + Audit; Dasbor menampilkan aksi admin. Di footer/header aplikasi tampilkan label ringkas: *"Simulasi fiktif pra-klaim · Data sintetis (tanpa PII)"*.

### 9.1 `/login`
- Formulir `email` dan `password`, tombol "Masuk", pesan galat (`422` dari `errors.email`, `429` batas laju), status memuat pada tombol. Setelah sukses ke `/claims`.
- **Quick Demo Access** (jika `NEXT_PUBLIC_DEMO_MODE=true`): menyediakan 3 tombol pilih peran (`Verifikator`, `Supervisor`, `Admin`) untuk mengisi email demo (`verifier@siva.test`, `supervisor@siva.test`, `admin@siva.test`). Jika `NEXT_PUBLIC_DEMO_PASSWORD` diisi, mendukung masuk 1-klik untuk mempermudah *smoke test* juri dan pergantian akun saat demo persetujuan ganda (`CL-0120`).

### 9.2 `/claims` (Antrean klaim)
- Data: `GET /claims?lane&status&q&sort=priority&page&per_page=20`, plus `GET /dashboard/summary` untuk ringkasan.
- Filter (chip lane Semua/A/B/C, pilihan status, pencarian `q`) disinkronkan ke URL (`?lane=B&status=...&q=...&page=2`) agar bisa dibagikan dan tombol kembali bekerja.
- Kolom: No klaim, Diagnosis (`dx_code`), Nilai, Skor, Lane, Status, Umur (dari `created_at`). Klaim lane A dengan `sampled=true` diberi tanda "Sampel wajib ditinjau". Baris adalah tautan ke detail.
- Urutan hanya dari server (`sort=priority`). Tidak ada pengurutan sisi klien.
- Panel samping: Ringkasan antrean (jumlah lane C, B, A) dan kartu Batch lane A.
- Keadaan: skeleton saat memuat; kosong "Tidak ada klaim yang cocok dengan filter."; galat dengan tombol "Coba lagi".
- Polling 10 detik.

### 9.3 `/claims/[id]` (Detail klaim)
Header: `claim_no`, `dx_code`, nilai, lane, status, versi klaim (`v{version}`), serta indikator gembok bila terkunci. Jika `version > 1`, tampilkan lencana *"Diperbarui setelah klarifikasi (v{version})"* untuk memperjelas kondisi *before vs after*. Dua kolom: kiri tab, kanan panel samping. Data: `GET /claims/{id}`; run dari `latest_run`; memo dari `GET /claims/{id}/memo`.

**Tab (kiri)**
- **Ringkasan:** fakta klaim (penyedia, anggota `pseudo_id`, tanggal masuk/keluar, kelas kamar `room_class`), daftar baris tagihan (kategori, item, jumlah, harga satuan, nilai). Baris yang dirujuk `findings[].evidence.claim_line_ids` diberi sorotan dan lencana kode aturan. Daftar dokumen dengan status (`required`/`requested`/`received`) dan pratinjau `content_text` sebagai **teks biasa** (data tak tepercaya, tanpa HTML).
- **Temuan:** `FindingCard` terurut severity menurun lalu skor. Kosong: "Tidak ada temuan pada versi klaim ini."
- **Agent Trace:** komponen `AgentTrace` (9.6).
- **Klarifikasi:** riwayat proposal klarifikasi dari `GET /claims/{id}/proposals` (filter `kind=clarification`: status, jenis dokumen, draf pesan).
- **Memo:** `MemoView` (Markdown 4 bagian: Ringkasan, Temuan `[F-id]` yang dapat diklik menuju temuan, Usulan, Batasan), lencana **"Tervalidasi Deterministik"** (`validated=true`) dan penanda sumber (`source === 'llm'` vs `source === 'template'`: *"Dibuat dari templat"*). Belum ada (404): "Memo belum dibuat."

**Panel samping (kanan)**
- Kartu **Skor risiko**: angka skor, lane, versi, catatan "Dihitung oleh kode, bukan LLM".
- Panel aksi menurut status (9.4).

### 9.4 Panel aksi menurut status klaim
| Status | Tampilan panel aksi |
|---|---|
| `investigating` | Banner "Agen sedang menelusuri" dengan indikator, tab Agent Trace diperbarui langsung. Tombol keputusan nonaktif |
| `waiting_approval` | `ClarificationPanel` (dari `open_proposals` `kind=clarification`: `payload.doc_types`, `payload.message_draft` hanya-baca, `expires_at`) dengan tombol "Setujui dan kirim" dan "Tolak" |
| `waiting_clarification` | Banner "Menunggu jawaban faskes (simulasi)". Polling aktif |
| `ready_for_review` | `DecisionBar` aktif (9.5), memo ditampilkan |
| `cleared` dan `sampled=true` | Tombol "Jalankan agen" (`POST /claims/{id}/runs`) untuk memulai peninjauan tunggal (sesuai keputusan D-016 backend) |
| `cleared` dan `sampled=false` | Info "Lolos pra-audit. Dilepas lewat batch lane A." |
| `released`, `held`, `rejected` | `LockedBanner`: aksi, alasan, waktu, versi klaim. Tanpa tombol keputusan |

Tombol "Jalankan agen" (`POST /claims/{id}/runs`) tampil bila tidak ada run aktif (`latest_run.status` bukan `queued`/`running`/`waiting_*`) dan klaim belum terkunci, khususnya pada `cleared` (`sampled=true`) atau saat run sebelumnya `failed` / proposal `expired` (409 `RUN_ALREADY_ACTIVE` ditangani).

### 9.5 `DecisionBar` dan dialog konfirmasi
- Menampilkan **Usulan agen** ("bukan keputusan") dari `suggested_action` pada proposal terbuka `kind=decision`. Pada mode `NEXT_PUBLIC_BLIND_REVIEW=true` (P2), usulan disembunyikan sampai verifikator mengklik "Tampilkan usulan agen" atau memilih aksi.
- Tiga tombol: **Approve (lepas ke penjamin)** → `release`; **Hold for Audit** → `hold`; **Reject** → `reject`.
- Isian: pilihan `reason_code` dan `reason_text`. Untuk Reject keduanya wajib dan `reason_text` minimal 10 karakter (validasi klien dan server).
- Klik tombol membuka dialog konfirmasi: aksi, `claim_no`, "versi klaim v{n}", "Klaim akan dikunci dan tidak dapat diputuskan ulang", serta masa berlaku usulan. Bila nilai klaim `≥ 20.000.000` (atau `proposal.approvals > 0`) dan aksi `release`: tampilkan catatan *"Memerlukan persetujuan kedua dari Supervisor (Dual Approval)."*
- Kirim: `POST /proposals/{id}/approve` dengan `{action, reason_code?, reason_text?}`. Tanpa pembaruan optimistis. Selama mengirim, semua tombol nonaktif.
- `200` → toast sukses, muat ulang klaim, tampil `LockedBanner`. `202` → tampil *"Persetujuan pertama tercatat ({approvals}/{required}). Menunggu persetujuan kedua oleh Supervisor."* dan tombol tetap menunggu supervisor lain untuk persetujuan kedua.
- `ProposalExpiry` menampilkan sisa waktu. Setelah `expires_at`, tombol nonaktif dengan pesan *"Usulan kedaluwarsa. Jalankan agen lagi untuk usulan baru."*
- Isi proposal tidak dapat diubah di UI. Tidak ada tombol "Ubah pesan".

### 9.6 `AgentTrace`
- Data: `GET /runs/{id}?after_seq=<seq_terakhir>`. Langkah baru ditambahkan ke daftar, digabung menurut `seq` (unik, tanpa duplikat), urut naik.
- Header: status run, `llm_mode`, "langkah {step_count}/{max_steps}".
- Tiap langkah: ikon menurut `type`, nama tool, ringkasan, lencana status (`ok`, `error`, `skipped`, `rejected`, `invalid`), latensi ms, dan area "Lihat JSON" yang dapat dilipat (terbatas tinggi, bisa digulir).
- Tipe `fallback` ditandai lencana kuning: "Beralih ke planner aturan (LLM gagal)". Langkah `note` (`waiting_approval`, `documents_received`, `clarification_declined`, `budget_exhausted`) ditampilkan sebagai penanda peristiwa yang jelas.
- Ringkasan per tool (baca defensif; bila field tidak ada, tampilkan ringkasan generik dari kunci tingkat pertama):
  - `get_claim_bundle`: "memuat paket data klaim & riwayat"
  - `run_rules`: "{n} temuan · skor {score} · lane {lane}"
  - `peer_benchmark`: "persentil total {x}, LOS {y} (n={n})" atau "data pembanding kurang"
  - `lookup_tariff`: "median {median}, batas referensi {max_ref}"
  - `detect_duplicate_episode`: "{k} duplikat atau episode"
  - `extract_from_document`: "{k} selisih dengan data klaim"
  - `calc_priority`: "skor {score} · lane {lane} · usulan {suggested_action}"
  - `draft_review_memo`: "memo dibuat"
  - `request_clarification`: "usulan klarifikasi #{proposal_id}"
  - `propose_decision`: "usulan keputusan #{proposal_id}"
- Gulir otomatis ke langkah terbaru dengan saklar untuk menonaktifkan.

### 9.7 `FindingCard`
Judul "{rule_code} · {nama}", `SeverityMeter` (lima titik + label teks), poin skor, penjelasan, ringkasan bukti ("Bukti: baris #7, #9") dengan tautan yang membuka tab Ringkasan dan menyorot baris, serta "Rincian bukti" yang dapat dilipat (JSON `evidence` yang rapi).

### 9.8 `/batch` (P1)
Data `GET /batch/lane-a` (`eligible: {count, total_amount, claims}`, `sampled: {count, total_amount, claims}`, `open_proposal`):
- Tab/Daftar **Eligible** (`eligible.claims`, dengan ringkasan `count` & `total_amount`): tabel dengan kotak centang dan "pilih semua". Tombol "Buat usulan batch" → `POST /batch/lane-a/proposals` → tampil ringkasan & dialog konfirmasi → `POST /proposals/{id}/approve` dengan `action: release` → tampilkan jumlah `released_claim_ids`.
- Tab/Daftar **Sampled** (`sampled.claims`): tautan ke detail dengan label *"Sampel wajib ditinjau satu per satu"* (arahkan ke `POST /claims/{id}/runs`).

### 9.9 `/audit` (supervisor, admin)
Tabel `GET /audit` berpaginasi: seq, waktu, aktor (`actor_type`, `actor_id`), peristiwa (`event`), subjek (`subject_type`, `subject_id`), hash singkat (hover `title` untuk hash penuh). Tombol **"Verifikasi rantai"** → `GET /audit/verify` → tampil lencana **"Rantai valid ({checked} entri)"** atau alert merah **"Rantai rusak pada seq {first_bad_seq}"**.

### 9.10 `/dashboard`
- Kartu KPI dari `GET /dashboard/summary`:
  1. **Potensi Klaim Bermasalah Tertahan (`prevented_dispute_amount`)** dalam Rupiah
  2. **Distribusi Lane** (`counts.by_lane`: A, B, C) sebagai batang CSS sederhana dengan label dan angka
  3. **Override Rate** (`override_rate.rate`%, `overridden / decided`) sebagai indikator kalibrasi manusia–AI
  4. **Sampling Lane A** (`sampling.reviewed / sampling.sampled`, `flagged`)
- Kartu evaluasi (`latest_evaluation`): `metrics.overall` (`precision`, `recall`, `f1`), `metrics.agent.tool_call_success_rate`, `metrics.missed_in_lane_a`, serta `per_rule`. Kosong: "Belum ada evaluasi." Catatan tetap: *"Metrik memvalidasi mekanisme terhadap anomali buatan sendiri, bukan akurasi di dunia nyata."*
- Pintasan Demo (`NEXT_PUBLIC_DEMO_MODE=true`): tautan cepat ke klaim demo (`CL-0017`, `CL-0042`, `CL-0071`, `CL-0099`, `CL-0120`).
- Admin: tombol "Jalankan evaluasi" (`POST /evaluation/run`, 202, lalu poll `GET /evaluation/latest` tiap 3 detik maksimal 60 detik) dan "Reset demo" (dialog konfirmasi ganda, `POST /admin/demo/reset`; tangani 403/404 dengan pesan wajar).

---

## 10. Pengambilan data, polling, mutasi

Pengaturan TanStack Query: `staleTime` 5 detik; retry hanya untuk galat 5xx atau jaringan (maks 2 kali), tidak untuk 4xx; `refetchOnWindowFocus: true`. Polling dijeda otomatis saat tab tersembunyi (`refetchIntervalInBackground: false`).

| Query (kunci) | Interval polling |
|---|---|
| Daftar klaim `['claims', filter]` | 10 detik |
| Ringkasan dasbor `['dashboard']` | 15 detik |
| Detail klaim `['claim', id]` | 3 detik bila status `investigating` atau `waiting_clarification`; 10 detik bila `waiting_approval`; tanpa polling selain itu |
| Run `['run', runId]` | 2 detik bila `queued`, `running`, atau `waiting_clarification`; berhenti bila `completed`, `failed`, `budget_exhausted`, atau `waiting_approval` |
| Memo `['memo', claimId, version]` | Tanpa polling; muat ulang saat versi klaim berubah atau status menjadi `ready_for_review` |
| Audit `['audit', page]` | Manual |
| Pengguna `['me']` | Sekali, cache selama sesi |

Mutasi: `useApprove` dan `useStartRun`. Setelah sukses, invalidasi `['claim', id]`, `['claims']`, `['dashboard']`. **Tidak ada pembaruan optimistis** untuk persetujuan atau keputusan. Setelah `useStartRun`, mulai polling run dari `latest_run` yang baru.

---

## 11. Kesalahan dan keadaan UI

Pemetaan kode kesalahan backend (`code`) ke perilaku UI:
| Kode (status) | Perilaku |
|---|---|
| `UNAUTHENTICATED` (401) | Bersihkan sesi, arahkan ke `/login`, toast "Sesi berakhir." |
| `FORBIDDEN` (403) | Toast "Anda tidak memiliki akses ke aksi ini." |
| `NOT_FOUND` (404) | Halaman/panel "Tidak ditemukan." |
| `VALIDATION_FAILED` (422) | Pesan per field di bawah isian; ringkasan di atas formulir |
| `PROPOSAL_NOT_OPEN` (409) | "Usulan ini sudah diproses." lalu muat ulang klaim |
| `STALE_PROPOSAL` (409) | "Data klaim berubah sejak usulan dibuat. Muat ulang dan tinjau kembali." lalu muat ulang |
| `TAMPERED` (409) | "Verifikasi gagal: isi persetujuan tidak cocok. Kejadian dicatat." Tanpa percobaan ulang otomatis |
| `CLAIM_LOCKED` (409) | "Klaim sudah diputuskan dan terkunci." lalu muat ulang |
| `RUN_ALREADY_ACTIVE` (409) | "Agen sudah berjalan untuk klaim ini." lalu muat ulang detail & mulai polling |
| `INVALID_TRANSITION` (409) | "Aksi tidak dapat dilakukan pada status klaim saat ini." lalu muat ulang |
| `EXPIRED` (410) | "Usulan kedaluwarsa. Jalankan agen lagi untuk usulan baru." |
| `RATE_LIMITED` (429) | "Terlalu banyak permintaan. Coba lagi sebentar." |
| `SERVER_ERROR` atau jaringan | "Terjadi gangguan. Coba lagi." dengan tombol coba lagi |
| `SchemaError` | Produksi: pesan umum "Data tidak dapat ditampilkan." dan log; pengembangan: tampilkan jalur field yang salah |

Setiap rute punya `error.tsx` (batas galat) dan skeleton pemuatan. Setiap daftar punya keadaan kosong yang menjelaskan. Setiap tombol aksi punya keadaan memuat dan nonaktif.

---

## 12. Sistem desain

Gaya: bersih, padat informasi, netral (abu-abu) dengan satu warna aksen. Desktop-first (≥ 1024 px, nyaman di resolusi screen share Zoom 1280×720), tata letak satu kolom di bawah itu. Seluruh warna dan jarak lewat token (variabel CSS di `globals.css` dan konfigurasi Tailwind). **Dilarang** menulis warna heks langsung di komponen.

| Token | Nilai awal | Catatan |
|---|---|---|
| `--bg` | `#f5f5f4` | Latar halaman |
| `--surface` | `#ffffff` | Kartu, tabel |
| `--border` | `#9ca3af` (kuat), `#d1d5db` (halus) | |
| `--text` | `#1f2937` | Kontras tinggi |
| `--muted` | `#4b5563` | Teks sekunder, tetap ≥ 4,5:1 di atas surface |
| `--accent` | `#1d4ed8` | Tombol utama, tautan |
| `--danger` | `#991b1b` | Reject, galat |
| Lane A | latar `#e5e7eb`, teks `#1f2937` | |
| Lane B | latar `#fef3c7`, teks `#92400e` | |
| Lane C | latar `#fee2e2`, teks `#991b1b` | |

- Font: Inter lewat `next/font`, dengan *fallback* sistem. Skala: 12, 13, 14, 16, 20, 26, 32 px.
- Jarak: kelipatan 4 px. Radius: 8 px. Lebar maksimal konten 1280 px.
- Lencana lane, status, dan severity **selalu memuat teks**, tidak hanya warna.
- Komponen shadcn yang dipakai: Button, Badge, Card, Tabs, Table, Dialog/AlertDialog, Select, Input, Textarea, Skeleton, Tooltip, Sonner.
- Tabel data memakai elemen tabel semantik (`<table>`, `<th scope>`), bukan susunan `div`.

---

## 13. Aksesibilitas dan keamanan

**Aksesibilitas**
- Semua kontrol dapat dijangkau dan dioperasikan dengan keyboard; fokus terlihat; urutan tab logis.
- Dialog konfirmasi memerangkap fokus, dapat ditutup dengan Esc, dan mengembalikan fokus ke pemicu.
- Perubahan status yang datang lewat polling (agen selesai, klarifikasi dijawab) diumumkan lewat wilayah `aria-live="polite"`.
- Label formulir terhubung ke input; pesan galat terhubung lewat `aria-describedby`.
- Kontras teks minimal 4,5:1. Ukuran target sentuh/klik minimal 32 px.
- Tab menggunakan pola ARIA yang benar (komponen Tabs shadcn).

**Keamanan**
- Token tidak pernah ada di JavaScript browser, `localStorage`, atau URL.
- Pemeriksaan `Origin` pada semua permintaan non-GET di BFF (Bagian 5.2).
- Tanpa `dangerouslySetInnerHTML`. Markdown dirender tanpa HTML mentah (`rehype-raw` tidak dipasang). `claim_documents.content_text` dirender sebagai teks biasa (`<pre>` atau teks ter-escape).
- Teks dari API selalu diperlakukan sebagai data (React melakukan escape). Tautan eksternal memakai `rel="noopener noreferrer"`.
- Tambahkan header keamanan dasar lewat `next.config` (`X-Content-Type-Options`, `Referrer-Policy`, pembatasan `frame-ancestors`); CSP yang lebih ketat adalah P1 dan harus diuji agar tidak merusak aplikasi.
- Jangan mencatat (log) token, isi dokumen, atau badan permintaan lengkap. Pesan galat ke pengguna tidak membocorkan detail internal.
- Variabel rahasia hanya di server. Periksa bahwa bundel klien tidak memuat `API_BASE_URL`.

---

## 14. Mode mock (pengembangan paralel)

Tujuan: tim frontend dapat bekerja atau melakukan pengujian UI terisolasi tanpa menunggu backend.
- `MOCK_API=1` membuat Route Handler BFF melayani semua rute dari `src/mocks/handler.ts` dan `src/mocks/fixtures/*.json`, tanpa memanggil Laravel.
- Login mock menerima tiga akun demo (`verifier@siva.test`, `supervisor@siva.test`, `admin@siva.test`) dengan kata sandi `demo` (hanya di mode mock).
- Mock **berstatus** di memori: menyetujui proposal mengubah status klaim dan mengunci; menjalankan agen memunculkan langkah demi langkah menurut waktu (untuk menguji polling dan penggabungan `after_seq`), termasuk jeda `waiting_approval` dan `waiting_clarification`.
- Fixture mencakup klaim demo backend: `CL-0017` (investigasi + klarifikasi), `CL-0042` (duplikat), `CL-0063` (lane A bersih), `CL-0071` (lane A sampled), `CL-0099` (dokumen berisi instruksi terselip), `CL-0120` (bernilai besar, butuh persetujuan ganda).
- Skenario galat yang dapat dipicu: klaim `CL-0999` membalas `STALE_PROPOSAL`; `CL-0998` membalas `EXPIRED`; `CL-0997` membalas `TAMPERED`.
- Semua fixture harus lolos skema Zod (diuji otomatis). Fixture memakai data sintetis.
- Begitu tersambung ke backend Laravel, ganti ke `MOCK_API=0` tanpa mengubah kode komponen.

---

## 15. Pengujian

Skrip `package.json`: `dev`, `build`, `lint`, `typecheck` (`tsc --noEmit`), `test` (Vitest), `test:e2e` (Playwright). Semua harus hijau sebelum merge.

- **Unit:** skema Zod terhadap fixture (termasuk bentuk `BatchLaneA`, `Memo`, `Evaluation`, `DashboardSummary`); fungsi format (Rupiah, tanggal Asia/Jakarta, relatif); peta status dan label; pemetaan kode kesalahan; validasi `DecisionBar` (alasan wajib untuk Reject, minimal 10 karakter); penggabungan langkah `AgentTrace` menurut `seq`.
- **Komponen (Testing Library):** `FindingCard`, `AgentTrace` (langkah `fallback`, duplikasi `seq`), `ClaimTable` (tautan baris, tanda sampel), `DecisionBar` (dialog konfirmasi, keadaan memuat, 202), `ProposalExpiry`.
- **E2E (P1, mode mock):** (1) login verifier → antrean → buka `CL-0017` → lihat Agent Trace → setujui klarifikasi → tunggu jeda → memo muncul → Hold for Audit → banner terkunci; (2) `CL-0120`: persetujuan pertama oleh verifier (202), persetujuan kedua oleh supervisor (200); (3) sesi berakhir (401) mengarahkan ke login.
- Uji tidak boleh memanggil backend atau LLM sungguhan.

---

## 16. Milestone dan backlog

Prioritas: **P0** wajib, **P1** wajib sebelum freeze, **P2** stretch. **Freeze fitur 31 Desember 2026.** Setelah itu hanya perbaikan bug, README, dan persiapan demo.

### F0 Fondasi (15–17 Des)
- [ ] P0 Proyek Next.js 16 (`apps/web` / `siva-frontend`), TypeScript strict, Tailwind, shadcn/ui, ESLint/Prettier, Vitest
- [ ] P0 Token desain, `AppShell`, navigasi menurut peran, `error.tsx`, `not-found.tsx`, `DisclaimerBanner`
- [ ] P0 BFF: Route Handler login/logout/proxy, `proxy.ts`, cookie sesi, pemeriksaan Origin
- [ ] P0 `lib/api.ts`, `lib/schemas.ts`, `lib/format.ts`, `lib/strings.ts`, `lib/rules.ts`, `lib/status.ts`
- [ ] P0 Mode mock dengan fixture dan login mock
- [ ] P0 `.env.example`, `docs/DECISIONS.md`, `docs/LICENSES.md`
**Penerimaan:** `npm run build`, `lint`, `typecheck`, `test` hijau; login mock berhasil dan rute terlindungi mengalihkan ke `/login`.

### F1 Antrean dan detail (≤ 22 Des)
- [ ] P0 `/claims`: tabel, filter yang disinkronkan ke URL, paginasi, ringkasan, polling
- [ ] P0 `/claims/[id]`: header, tab Ringkasan dan Temuan, kartu skor, panel aksi menurut status
- [ ] P0 `DecisionBar` + dialog konfirmasi + penanganan 200/202/409/410
- [ ] P0 Sambungkan ke backend nyata (`MOCK_API=0`) untuk alur backend yang sudah siap
**Penerimaan:** alur impor → antrean → detail → Hold → banner terkunci berjalan di backend nyata.

### F2 Agen, klarifikasi, dasbor (≤ 28 Des)
- [ ] P0 `AgentTrace` dengan polling `after_seq`, langkah `fallback`, ringkasan per tool
- [ ] P0 `ClarificationPanel`, banner status run, tab Klarifikasi, tab Memo (`source` & `validated`)
- [ ] P0 `/dashboard` (`prevented_dispute_amount`, KPI, sebaran lane, `override_rate`, kartu evaluasi)
- [ ] P1 `/batch`, `/audit`, persetujuan ganda (UI), aksi admin (evaluasi, reset demo)
**Penerimaan:** skenario `CL-0017` berjalan penuh di UI (investigasi → klarifikasi → jeda → lanjut → memo → keputusan); `CL-0120` butuh dua persetujuan; `CL-0099` teks dokumen tak tepercaya tampil aman.

### F3 Penguatan (≤ 31 Des)
- [ ] P1 Keadaan kosong/galat/memuat di semua halaman, pemeriksaan aksesibilitas, header keamanan
- [ ] P1 E2E Playwright (tiga skenario Bagian 15)
- [ ] P1 Deploy (Vercel / Railway), variabel lingkungan produksi (`API_BASE_URL`), pemeriksaan tautan aktif (min. s.d. 19 Jan 2027)
- [ ] P1 Data dan tampilan demo yang stabil; 3–6 tangkapan layar untuk lampiran proposal
- [ ] P1 Kontribusi ke README (stack, variabel lingkungan, cara menjalankan, mode mock, lisensi)
- [ ] P2 Mode review buta (`NEXT_PUBLIC_BLIND_REVIEW`), CSP ketat
**Freeze 31 Desember.**

---

## 17. Kontrak API Tersinkron (Acuan `docs/PRD-API.md`)

Seluruh skema di bawah telah **diselaraskan dengan implementasi aktual `siva-backend` (`docs/PRD-API.md` & `docs/openapi.json`)**:

```ts
export const Proposal = z.object({
  id: z.number(),
  claim_id: z.number().nullable(),
  kind: z.enum(['clarification', 'decision', 'batch_release']),
  claim_version: z.number().nullable(),
  payload: z.record(z.string(), z.unknown()),
  payload_hash: z.string(),
  suggested_action: z.enum(['release', 'hold']).nullable(),
  status: z.enum(['proposed', 'approved', 'executed', 'expired', 'superseded', 'declined']),
  approvals: z.number(), // jumlah persetujuan tercatat (0, 1, 2)
  expires_at: z.string(),
  created_by_type: z.string(),
  created_at: z.string(),
});

export const ClaimDetail = ClaimListItem.extend({
  member: z.object({ id: z.number(), pseudo_id: z.string() }),
  lines: z.array(z.object({
    id: z.number(),
    item_code: z.string(),
    category: z.string(),
    description: z.string(),
    qty: z.number(),
    unit_price: Money,
    amount: Money,
    performed_at: z.string().nullable(),
  })),
  documents: z.array(z.object({
    id: z.number(),
    type: z.string(),
    status: z.enum(['required', 'requested', 'received']),
    content_text: z.string().nullable(),
    received_at: z.string().nullable(),
  })),
  findings: z.array(Finding),
  latest_run: z.object({
    id: z.number(),
    status: z.string(),
    step_count: z.number(),
    max_steps: z.number(),
    started_at: z.string().nullable(),
    ended_at: z.string().nullable(),
  }).nullable(),
  open_proposals: z.array(Proposal),
  decision: z.object({
    id: z.number(),
    action: z.enum(['release', 'hold', 'reject']),
    reason_code: z.string().nullable(),
    reason_text: z.string().nullable(),
    claim_version: z.number(),
    decided_at: z.string(),
  }).nullable(),
});

export const Finding = z.object({
  id: z.number(),
  rule_code: z.string(),
  claim_version: z.number(),
  severity: z.union([z.literal(1), z.literal(2), z.literal(3), z.literal(4), z.literal(5)]),
  score: z.number(),
  evidence: z.object({
    claim_line_ids: z.array(z.number()).optional(),
    refs: z.unknown().optional(),
    values: z.unknown().optional(),
  }),
  explanation: z.string(),
  run_id: z.number().nullable(),
  created_at: z.string(),
});

export const RunStep = z.object({
  seq: z.number(),
  type: z.enum(['plan', 'tool_call', 'tool_result', 'llm', 'note', 'fallback']),
  tool_name: z.string().nullable(),
  input: z.unknown(),
  output: z.unknown(),
  status: z.string(),
  latency_ms: z.number(),
  created_at: z.string(),
});

export const Run = z.object({
  id: z.number(),
  claim_id: z.number(),
  status: z.string(),
  step_count: z.number(),
  max_steps: z.number(),
  clarification_cycles: z.number(),
  llm_mode: z.string(),
  error: z.string().nullable(),
  started_at: z.string().nullable(),
  ended_at: z.string().nullable(),
  created_at: z.string(),
  steps: z.array(RunStep),
});

export const Memo = z.object({
  id: z.number(),
  claim_id: z.number(),
  run_id: z.number(),
  claim_version: z.number(),
  body_md: z.string(),
  validated: z.boolean(),
  source: z.enum(['llm', 'template']),
  created_at: z.string(),
}); // 404 bila belum ada

export const Evaluation = z.object({
  id: z.number(),
  rule_pack_version: z.string(),
  created_at: z.string(),
  metrics: z.object({
    min_severity: z.number(),
    claims: z.number(),
    labelled_claims: z.number(),
    overall: z.object({
      tp: z.number(), fp: z.number(), fn: z.number(), tn: z.number(),
      precision: z.string().nullable(), recall: z.string().nullable(), f1: z.string().nullable(),
    }),
    per_rule: z.record(z.string(), z.object({
      tp: z.number(), fp: z.number(), fn: z.number(), tn: z.number(),
      precision: z.string().nullable(), recall: z.string().nullable(), f1: z.string().nullable(),
    })),
    missed_in_lane_a: z.number(),
    agent: z.object({
      runs: z.number(),
      avg_duration_ms: z.number(),
      tool_calls: z.number(),
      tool_calls_ok: z.number(),
      tool_call_success_rate: z.string().nullable(),
    }),
  }),
});

export const DashboardSummary = z.object({
  counts: z.object({
    by_lane: z.object({ A: z.number(), B: z.number(), C: z.number() }),
    by_status: z.record(z.string(), z.number()),
  }),
  prevented_dispute_amount: Money,
  override_rate: z.object({
    decided: z.number(),
    overridden: z.number(),
    rate: z.string(),
  }),
  sampling: z.object({
    sampled: z.number(),
    reviewed: z.number(),
    flagged: z.number(),
  }),
  latest_evaluation: Evaluation.nullable(),
});

export const BatchLaneA = z.object({
  eligible: z.object({ count: z.number(), total_amount: Money, claims: z.array(ClaimListItem) }),
  sampled: z.object({ count: z.number(), total_amount: Money, claims: z.array(ClaimListItem) }),
  open_proposal: Proposal.nullable(),
});

export const AuditEntry = z.object({
  seq: z.number(),
  actor_type: z.string(),
  actor_id: z.number().nullable(),
  event: z.string(),
  subject_type: z.string(),
  subject_id: z.string().nullable(),
  payload: z.unknown(),
  hash: z.string(),
  created_at: z.string(),
});
```

Catatan kontrak penting:
- `POST /batch/lane-a/proposals` mengembalikan `Proposal` (`201`) dengan `kind: "batch_release"`.
- `POST /proposals/{id}/approve` mengembalikan `200`: `{proposal: {id, status}, decision, released_claim_ids, claim}` atau `202`: `{status: 'pending_second_approval', approvals, required}`.
- Penentuan perlu persetujuan ganda di UI: `proposal.kind === 'decision' && Number(claim.total_amount) >= 20000000` (untuk aksi `release`) atau `proposal.approvals > 0`.
- `payload` proposal klarifikasi berisi `{claim_id, claim_version, evidence_hash, doc_types[], message_draft}`.
- Tidak ada endpoint untuk mengubah isi proposal pada v0.

---

## 18. Kriteria selesai, README, skrip demo, keputusan terbuka

### 18.1 Definition of Done (per tugas)
Lint, typecheck, dan uji hijau; setiap respons API divalidasi Zod; teks tampilan ada di `strings.ts`; keadaan memuat, kosong, dan galat tersedia; aksesibilitas dasar terpenuhi (keyboard, fokus, kontras); tidak ada rahasia atau data nyata; keputusan non-trivial dicatat di `docs/DECISIONS.md`; library baru dicatat beserta lisensinya di `docs/LICENSES.md`.

### 18.2 Kontribusi ke README akar (bagian yang relevan dari sembilan bagian wajib)
Tech stack frontend dengan versi dari `package.json`; prasyarat (Node.js 20.9+); variabel lingkungan (Bagian 7); cara menjalankan (`npm install`, salin `.env.example`, `npm run dev`, mode mock); contoh penggunaan (skrip demo di bawah); akun demo; daftar library dan lisensi; deklarasi alat AI yang dipakai.

### 18.3 Skrip demo 3 menit (satu take, tanpa potongan)
1. Login sebagai verifier; tampilkan antrean berprioritas (lane C, B, A).
2. Buka `CL-0017`; tunjukkan temuan berbukti (R04, R06, R09) dan baris yang disorot.
3. Buka Agent Trace saat agen berjalan; tunjukkan pemilihan tool dan usulan klarifikasi.
4. Setujui klarifikasi; tunggu jawaban faskes (simulasi); lihat skor dihitung ulang dan memo berbukti.
5. Pilih **Hold for Audit** dengan alasan; dialog konfirmasi; klaim terkunci.
6. Tunjukkan audit log dan verifikasi rantai (supervisor); dasbor dengan `prevented_dispute_amount` dan `override_rate`.
Latih berulang dengan `demo:reset` agar data identik tiap kali.

### 18.4 Keputusan terbuka (catat jawabannya di `docs/DECISIONS.md`)
1. Manajer paket (`npm` atau `pnpm`) dan kunci versi.
2. Hosting dan domain frontend (Vercel / Railway); pastikan tautan aktif sampai 19 Januari 2027.
3. Pengambilan data awal di sisi server (P2) atau tetap sepenuhnya klien.
4. Mode review buta: dibangun atau tidak.
5. *(Selesai)* Bentuk respons Bagian 17 telah diselaraskan penuh dengan `docs/PRD-API.md` dan `docs/openapi.json`.
