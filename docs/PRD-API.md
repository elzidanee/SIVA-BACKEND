# PRD API SIVA — Daftar Endpoint Lengkap

Dokumen turunan dari PRD utama (`prd_siva_sistem_identifikasi_dan_verifikasi_anomali.md`, Bagian 14). Isinya mengikuti kode di branch `feat/m3-hardening` per **18 Desember 2026**. Bila dokumen ini berbeda dengan kode, kode dan uji (`tests/Feature`) yang benar, lalu dokumen ini diperbarui.

Pembaca utama: tim frontend (Next.js BFF) dan penguji API.

**Kontrak mesin:** `docs/openapi.json` (OpenAPI 3.1, dibuat dari kode dengan `php artisan scramble:export`). Pakai file itu untuk tipe TypeScript dan mock server; pakai dokumen ini untuk memahami alur dan aturannya. Uji `OpenApiContractTest` gagal bila kontrak tertinggal dari kode.

---

## 1. Ringkasan endpoint

| # | Metode | Path | Peran | Status | Bagian |
|---|---|---|---|---|---|
| 1 | GET | `/health` | publik | ✅ ada | [5.1](#51-get-health) |
| 2 | POST | `/auth/login` | publik | ✅ ada | [5.2](#52-post-authlogin) |
| 3 | POST | `/auth/logout` | semua | ✅ ada | [5.3](#53-post-authlogout) |
| 4 | GET | `/me` | semua | ✅ ada | [5.4](#54-get-me) |
| 5 | GET | `/claims` | semua | ✅ ada | [5.5](#55-get-claims) |
| 6 | GET | `/claims/{id}` | semua | ✅ ada | [5.6](#56-get-claimsid) |
| 7 | GET | `/claims/{id}/findings` | semua | ✅ ada | [5.7](#57-get-claimsidfindings) |
| 8 | GET | `/claims/{id}/memo` | semua | ✅ ada | [5.8](#58-get-claimsidmemo) |
| 9 | GET | `/claims/{id}/proposals` | semua | ✅ ada | [5.9](#59-get-claimsidproposals) |
| 10 | POST | `/claims/{id}/runs` | verifier+ | ✅ ada | [5.10](#510-post-claimsidruns) |
| 11 | GET | `/runs/{id}` | semua | ✅ ada | [5.11](#511-get-runsid) |
| 12 | POST | `/proposals/{id}/approve` | verifier+ | ✅ ada | [5.12](#512-post-proposalsidapprove) |
| 13 | GET | `/batch/lane-a` | verifier+ | ✅ ada | [5.13](#513-get-batchlane-a) |
| 14 | POST | `/batch/lane-a/proposals` | verifier+ | ✅ ada | [5.14](#514-post-batchlane-aproposals) |
| 15 | GET | `/dashboard/summary` | semua | ✅ ada | [5.15](#515-get-dashboardsummary) |
| 16 | GET | `/audit/verify` | supervisor, admin | ✅ ada | [5.16](#516-get-auditverify) |
| 17 | GET | `/evaluation/latest` | supervisor, admin | ✅ ada | [5.17](#517-get-evaluationlatest) |
| 18 | POST | `/evaluation/run` | admin | ✅ ada | [5.18](#518-post-evaluationrun) |
| 19 | GET | `/audit` | supervisor, admin | ✅ ada | [5.19](#519-get-audit) |
| 20 | POST | `/admin/demo/reset` | admin | ✅ ada | [5.20](#520-post-admindemoreset) |

"semua" = setiap pengguna yang sudah login (verifier, supervisor, admin). "verifier+" = verifier, supervisor, admin. Karena verifier adalah peran terendah, "semua" dan "verifier+" saat ini berarti hal yang sama; pembedanya ada pada aturan di dalam endpoint (misalnya persetujuan kedua).

Dokumentasi interaktif (OpenAPI, dibuat Scramble) tersedia di `/docs/api` hanya saat `APP_ENV=local`.

---

## 2. Konvensi umum

### 2.1 Basis dan format
- Basis URL: `/api/v1` (lokal: `http://localhost:8000/api/v1`, Docker: `http://localhost:8080/api/v1`).
- Kirim header `Accept: application/json` di setiap permintaan, dan `Content-Type: application/json` untuk body.
- Nama field `snake_case`.
- **Uang** selalu string desimal dua angka: `"11213900.00"`. Jangan diolah sebagai float.
- **Rasio, persentil, metrik** juga string desimal: `"2.95"`, `"1.0000"`.
- **Waktu** ISO 8601 UTC dengan akhiran `Z`: `"2026-12-18T01:05:27Z"`. **Tanggal** tanpa jam: `"2026-09-01"`.
- Semua ID berupa integer.

### 2.2 Autentikasi
- Token Sanctum: `Authorization: Bearer <token>`. Didapat dari `POST /auth/login`.
- Token berlaku 8 jam (`AUTH_TOKEN_TTL_MINUTES=480`). Setelah kedaluwarsa, API menjawab 401 dan pengguna harus login ulang.
- Semua endpoint butuh token kecuali `GET /health` dan `POST /auth/login`.

### 2.3 Paginasi
Endpoint daftar memakai `page` (mulai 1) dan `per_page` (1–100, bawaan 20):
```json
{"data": [ ... ], "meta": {"page": 1, "per_page": 20, "total": 300}}
```

### 2.4 Format kesalahan
```json
{"message": "Data yang dikirim tidak valid.", "code": "VALIDATION_FAILED", "errors": {"action": ["..."]}}
```
`errors` hanya muncul pada 422. Gunakan `code` untuk logika di frontend; `message` berbahasa Indonesia dan boleh ditampilkan ke pengguna.

| HTTP | `code` | Arti |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Token tidak ada, salah, atau kedaluwarsa |
| 403 | `FORBIDDEN` | Peran tidak berhak, aturan persetujuan ganda dilanggar, atau reset demo dinonaktifkan |
| 404 | `NOT_FOUND` | Data tidak ada (ID salah, memo belum ada, belum ada evaluasi) |
| 409 | `PROPOSAL_NOT_OPEN` | Proposal sudah tidak `proposed` |
| 409 | `STALE_PROPOSAL` | Klaim berubah sejak proposal dibuat; proposal ditandai `superseded` |
| 409 | `TAMPERED` | Isi proposal atau persetujuan tidak cocok dengan hash/tanda tangan |
| 409 | `CLAIM_LOCKED` | Klaim sudah diputuskan dan terkunci |
| 409 | `RUN_ALREADY_ACTIVE` | Klaim sudah punya run agen aktif |
| 409 | `INVALID_TRANSITION` | Status klaim tidak mengizinkan aksi ini |
| 410 | `EXPIRED` | Proposal kedaluwarsa (bawaan 60 menit); ditandai `expired` |
| 422 | `VALIDATION_FAILED` | Masukan tidak valid (lihat `errors`) |
| 429 | `RATE_LIMITED` | Terlalu banyak permintaan; lihat header `Retry-After` |
| 500 | `SERVER_ERROR` | Kesalahan server |

### 2.5 Batas laju (rate limit)
| Limiter | Batas | Berlaku untuk |
|---|---|---|
| `login` | 10/menit per IP | `POST /auth/login` |
| `api` | 120/menit per pengguna | semua endpoint terautentikasi |
| `sensitive` | 30/menit per pengguna (tambahan) | `POST /claims/{id}/runs`, `POST /proposals/{id}/approve`, `POST /batch/lane-a/proposals`, `POST /evaluation/run`, `POST /admin/demo/reset` |

Untuk polling trace agen, interval 2–3 detik aman di bawah batas `api`.

### 2.6 Peran
| Peran | Hak |
|---|---|
| `verifier` | Melihat antrean dan detail, menjalankan agen, menyetujui klarifikasi, memutuskan klaim, persetujuan pertama klaim bernilai besar, batch lane A |
| `supervisor` | Semua hak verifier + persetujuan kedua klaim bernilai besar, `/audit`, `/audit/verify`, `/evaluation/latest` |
| `admin` | Semua hak supervisor + `/evaluation/run`, `/admin/demo/reset` |

Akun demo (kata sandi dari `DEMO_PASSWORD`): `verifier@siva.test`, `supervisor@siva.test`, `admin@siva.test`.

---

## 3. Nilai enum

| Enum | Nilai |
|---|---|
| Status klaim | `imported`, `triaged`, `cleared`, `investigating`, `waiting_approval`, `waiting_clarification`, `ready_for_review`, `released`, `held`, `rejected` |
| Lane | `A` (lolos, risiko rendah), `B` (perlu ditinjau), `C` (prioritas tinggi atau nilai ≥ Rp20 juta) |
| Status run agen | `queued`, `running`, `waiting_approval`, `waiting_clarification`, `completed`, `failed`, `budget_exhausted` |
| Tipe langkah agen | `plan`, `tool_call`, `tool_result`, `llm`, `fallback`, `note` |
| Jenis proposal | `clarification`, `decision`, `batch_release` |
| Status proposal | `proposed`, `executed`, `expired`, `superseded`, `declined` (nilai `approved` ada di skema tetapi tidak dipakai) |
| Aksi keputusan | `release`, `hold`, `reject` |
| Aksi persetujuan | proposal `decision`: `release`/`hold`/`reject`; `batch_release`: `release`; `clarification`: `approve`/`reject` |
| `reason_code` | `NEEDS_AUDIT`, `INCOMPLETE_DOCS`, `PRICE_MISMATCH`, `DUPLICATE`, `CODING_ERROR`, `OTHER` |
| Jenis dokumen | `resume_medis`, `hasil_penunjang`, `surat_rujukan`, `lainnya` |
| Status dokumen | `required` (belum ada), `requested` (sudah diminta ke faskes), `received` |
| Kategori baris | `kamar`, `tindakan`, `obat`, `penunjang`, `lain` |
| Peran | `verifier`, `supervisor`, `admin` |

### 3.1 Aturan (R01–R12, simulasi fiktif)
| Kode | Nama | Bobot |
|---|---|---|
| R01 | Klaim duplikat | 30 |
| R02 | Item ganda | 15 |
| R03 | Pemecahan episode | 25 |
| R04 | Tarif di atas referensi | 15 |
| R05 | Total di atas pembanding | 15 |
| R06 | Lama rawat janggal | 15 |
| R07 | Tindakan tidak cocok diagnosis | 20 |
| R08 | Item tanpa indikasi | 10 |
| R09 | Dokumen tidak lengkap | 10 |
| R10 | Tanggal tidak konsisten | 20 |
| R11 | Rawat ulang cepat | 10 |
| R12 | Kode tidak valid | 15 |

Skor temuan = round(bobot × severity / 5); skor klaim = jumlah skor temuan. Lane C bila skor ≥ 60 atau total ≥ Rp20 juta; lane B bila ada temuan severity > 2 atau aturan R01/R03/R10 atau skor ≥ 20; selain itu lane A. Usulan sistem `hold` bila skor ≥ 20 atau dokumen wajib belum ada, selain itu `release`.

### 3.2 Siklus status klaim
```
imported → triaged → cleared (lane A) ───────────────────────────────┐
                   └→ investigating (lane B/C, agen berjalan)          │
                        ├→ waiting_approval (agen minta klarifikasi)  │
                        │     └→ waiting_clarification → investigating │
                        └→ ready_for_review (proposal keputusan siap)  │
ready_for_review / cleared → released | held | rejected (terkunci) ←──┘
cleared → investigating (bila verifikator menjalankan agen, D-016)
```

---

## 4. Objek data

### 4.1 `Claim` (ringkas, dipakai di daftar)
| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `claim_no` | string | `CL-0001` … `CL-0300` |
| `dx_code` | string | Kode diagnosis fiktif, mis. `DX004` |
| `provider` | object | `{id, code, class}` — faskes fiktif |
| `admission_date`, `discharge_date` | date | |
| `room_class` | string | `K1`, `K2`, `K3` |
| `total_amount` | money | |
| `status` | enum | Status klaim |
| `lane` | enum\|null | `null` sebelum triase |
| `score` | int | Jumlah skor temuan |
| `priority_score` | decimal | Urutan antrean: skor × ln(1 + total/1.000.000) × (1 + min(umur jam, 72)/72) |
| `sampled` | bool | Lane A yang wajib ditinjau manusia |
| `version` | int | Naik setiap data klaim berubah (mis. dokumen baru diterima) |
| `locked_at` | datetime\|null | Terisi setelah keputusan; klaim tidak bisa diputuskan ulang |
| `created_at` | datetime | |

### 4.2 `Finding` (temuan aturan)
```json
{
  "id": 3, "rule_code": "R04", "claim_version": 1, "severity": 4, "score": 12,
  "evidence": {
    "refs": [{"median": "1433000.00", "max_ref": "1863000.00", "item_code": "PR013", "room_class": "K2"}],
    "values": [{"ratio": "2.95", "max_ref": "1863000.00", "item_code": "PR013", "unit_price": "5495900.00", "claim_line_id": 162}],
    "claim_line_ids": [162]
  },
  "explanation": "Harga satuan pada 1 baris melebihi tarif referensi maksimum kelas K2, dengan rasio tertinggi 2.95×. Perlu ditinjau.",
  "run_id": null, "created_at": "2026-12-18T01:04:42Z"
}
```
- `evidence.refs`: data referensi pembanding. `evidence.values`: angka dari klaim yang dibandingkan. `evidence.claim_line_ids`: baris tagihan yang ditandai (sorot di tabel baris). Isi `refs`/`values` berbeda per aturan.
- `run_id`: `null` bila dari triase, terisi bila dihitung ulang oleh agen.
- Hanya temuan untuk `version` klaim saat ini yang dikembalikan.

### 4.3 `Proposal`
| Field | Tipe | Keterangan |
|---|---|---|
| `id` | int | |
| `claim_id` | int\|null | `null` untuk `batch_release` |
| `kind` | enum | `clarification`, `decision`, `batch_release` |
| `claim_version` | int\|null | Versi klaim saat proposal dibuat |
| `payload` | object | Isi tergantung `kind` (lihat bawah) |
| `payload_hash` | string | sha256 isi payload |
| `suggested_action` | enum\|null | `release`/`hold` (decision, batch); `null` untuk klarifikasi |
| `status` | enum | |
| `approvals` | int | Jumlah persetujuan tercatat (penting untuk persetujuan ganda) |
| `expires_at` | datetime | Setelah lewat, persetujuan dijawab 410 |
| `created_by_type` | string | `agent` atau `user` |
| `created_at` | datetime | |

Isi `payload`:
- `clarification`: `{claim_id, claim_version, evidence_hash, doc_types[], message_draft}` — `message_draft` adalah draf pesan ke faskes (tampilkan untuk ditinjau).
- `decision`: `{claim_id, claim_version, evidence_hash, memo_id, finding_ids[], suggested_action}`.
- `batch_release`: `{items: [{claim_id, claim_version, evidence_hash}], created_at}`.

### 4.4 `Run` dan `Step`
`Run`: `{id, claim_id, status, step_count, max_steps, clarification_cycles, llm_mode, error, started_at, ended_at, created_at, steps[]}`.

`Step`: `{seq, type, tool_name, input, output, status, latency_ms, created_at}`.

| `type` | Arti untuk UI trace |
|---|---|
| `plan` | Awal run: planner yang dipakai (`llm`/`rule`), daftar tool, batas langkah |
| `llm` | Panggilan Gemini untuk memilih langkah. `status` `ok`/`invalid`/`error`; `output` berisi pilihan LLM atau masalahnya |
| `fallback` | LLM gagal/tidak valid, `RulePlanner` yang memilih. `input.reason`: `invalid_llm_output` atau `llm_unavailable` |
| `tool_call` | Agen memanggil tool. `input` = argumen, `output` = `{risk, reason}` (`R0` baca saja, `R2` butuh persetujuan manusia). `status` `rejected` bila tool tidak dikenal atau argumennya tidak valid (tool tidak dijalankan) |
| `tool_result` | Hasil tool. `input` = `{claim_version, args}`, `output` = hasil. `status` `ok` atau `error` (`output.error`/`output.errors` berisi masalahnya) |
| `note` | Catatan status: pause (`{status: waiting_approval, proposal_id}`), lanjut (`{reason: documents_received, received_document_ids}` atau `{reason: clarification_declined}`), batas langkah habis (`{reason: budget_exhausted, proposal_id}`) |

Sepuluh tool agen: `get_claim_bundle`, `run_rules`, `lookup_tariff`, `peer_benchmark`, `detect_duplicate_episode`, `extract_from_document`, `calc_priority`, `draft_review_memo`, `request_clarification` (R2), `propose_decision` (R2).

### 4.5 `Decision`
`{id, action, claim_version, reason_code, reason_text, decided_at}`.

### 4.6 `User`
`{id, name, email, role}`.

---

## 5. Detail endpoint

### 5.1 `GET /health`
Memeriksa API, database, dan antrean. Publik, tanpa token. Dipakai untuk health check hosting.

**200**
```json
{"status": "ok", "db": "ok", "queue": {"pending": 27}}
```
**503** bila database tidak terjangkau:
```json
{"status": "degraded", "db": "down", "queue": {"pending": null}}
```

---

### 5.2 `POST /auth/login`
Masuk dan mendapat token. Rate limit 10/menit per IP. Menulis audit `auth.login`.

**Body**
| Field | Aturan |
|---|---|
| `email` | wajib, email, maks 255 |
| `password` | wajib, string, maks 255 |

**200**
```json
{"token": "12|AbCdEf...", "user": {"id": 1, "name": "Verifikator Demo", "email": "verifier@siva.test", "role": "verifier"}}
```
**Kesalahan:** 422 `VALIDATION_FAILED` dengan `errors.email = ["Email atau kata sandi salah."]` bila kredensial salah (sengaja tidak membedakan email tidak terdaftar dan sandi salah); 429 `RATE_LIMITED`.

---

### 5.3 `POST /auth/logout`
Mencabut token yang sedang dipakai.

**204** tanpa body. **401** bila token tidak valid.

---

### 5.4 `GET /me`
Pengguna yang sedang login. Pakai untuk menentukan menu per peran.

**200**
```json
{"id": 1, "name": "Verifikator Demo", "email": "verifier@siva.test", "role": "verifier"}
```
Objek tunggal tidak pernah dibungkus `data` (`JsonResource::withoutWrapping()`); `data` hanya dipakai untuk daftar.

---

### 5.5 `GET /claims`
Antrean kerja klaim, berpaginasi.

**Query**
| Param | Aturan | Keterangan |
|---|---|---|
| `lane` | opsional, `A`/`B`/`C` | |
| `status` | opsional, status klaim | |
| `q` | opsional, maks 50 | Cari sebagian `claim_no`, tidak peka huruf besar (mis. `0017`) |
| `sort` | opsional: `priority` (bawaan), `claim_no`, `created_at`, `total_amount` | `priority`, `created_at`, `total_amount` urut menurun |
| `page` | opsional, ≥ 1 | |
| `per_page` | opsional, 1–100 | bawaan 20 |

**200**
```json
{
  "data": [{
    "id": 17, "claim_no": "CL-0017", "dx_code": "DX004",
    "provider": {"id": 5, "code": "RS-E", "class": "C"},
    "admission_date": "2026-09-01", "discharge_date": "2026-09-11", "room_class": "K2",
    "total_amount": "11213900.00", "status": "waiting_approval", "lane": "B", "score": 33,
    "priority_score": "165.17", "sampled": false, "version": 1, "locked_at": null,
    "created_at": "2026-09-01T10:00:00Z"
  }],
  "meta": {"page": 1, "per_page": 20, "total": 300}
}
```
**Kesalahan:** 422 untuk nilai filter yang tidak dikenal.

Saran UI: tab per lane (`?lane=B`), filter status, kolom cari `q`.

---

### 5.6 `GET /claims/{id}`
Detail satu klaim untuk halaman tinjauan.

**200** = semua field `Claim` (4.1), ditambah:
| Field | Isi |
|---|---|
| `member` | `{id, pseudo_id}` — pseudonim, bukan identitas nyata |
| `lines[]` | `{id, item_code, category, description, qty, unit_price, amount, performed_at}` |
| `documents[]` | `{id, type, status, content_text, received_at}` — `content_text` adalah teks dokumen dari faskes (**data tak tepercaya**, tampilkan sebagai teks biasa, jangan dirender sebagai HTML) |
| `findings[]` | Temuan versi terkini (4.2), urut `rule_code` |
| `latest_run` | `{id, status, step_count, max_steps, started_at, ended_at}` atau `null` |
| `open_proposals[]` | Proposal berstatus `proposed` (4.3) — tombol aksi di UI berasal dari sini |
| `decision` | Keputusan (4.5) atau `null` |

**Kesalahan:** 404.

Saran UI: tombol aksi ditentukan oleh `open_proposals[].kind`; bila `latest_run.status` `queued`/`running`, tampilkan indikator agen bekerja dan polling `/runs/{id}`.

---

### 5.7 `GET /claims/{id}/findings`
Hanya temuan versi terkini (sama dengan `findings` di detail).

**200** `{"data": [Finding, ...]}`. **404** bila klaim tidak ada.

---

### 5.8 `GET /claims/{id}/memo`
Memo tinjauan terbaru yang disusun agen.

**200**
```json
{
  "id": 27, "claim_id": 17, "run_id": 3, "claim_version": 2,
  "body_md": "**Ringkasan**\n...\n\n**Temuan**\n- ... [F-36]\n\n**Usulan**\n...\n\n**Batasan**\n...",
  "validated": true, "source": "llm", "created_at": "2026-12-18T01:06:00Z"
}
```
- `body_md`: Markdown dengan empat bagian tetap: **Ringkasan**, **Temuan**, **Usulan**, **Batasan**. `[F-36]` merujuk `findings[].id` — bisa dijadikan tautan ke temuan.
- `source`: `llm` (draf Gemini yang lolos `MemoValidator`: setiap angka dan tanggal dicocokkan dengan bukti) atau `template` (memo deterministik). Tampilkan sebagai lencana "Tervalidasi".
- `validated` selalu `true`; memo LLM yang gagal validasi tidak pernah disimpan.

**Kesalahan:** 404 bila klaim tidak ada atau belum punya memo (mis. klaim lane A yang tidak pernah dijalankan agen).

---

### 5.9 `GET /claims/{id}/proposals`
Riwayat semua proposal klaim (semua status), terbaru dulu.

**200** `{"data": [Proposal, ...]}`.

---

### 5.10 `POST /claims/{id}/runs`
Menjalankan agen untuk klaim. Body kosong.

Syarat:
- Status klaim `investigating`, atau `cleared` (klaim lane A, mis. yang ter-sampling — klaim dibuka ulang ke `investigating`, keputusan D-016).
- Tidak ada run aktif (`queued`, `running`, `waiting_approval`, `waiting_clarification`).
- Klaim belum terkunci.

**202** — run baru (objek `Run`, `steps` kosong):
```json
{"id": 40, "claim_id": 71, "status": "queued", "step_count": 0, "max_steps": 12, "clarification_cycles": 0, "llm_mode": "live", "error": null, "started_at": null, "ended_at": null, "created_at": "2026-12-18T03:00:00Z", "steps": []}
```
**Kesalahan:** 409 `RUN_ALREADY_ACTIVE`; 409 `INVALID_TRANSITION` (mis. klaim `ready_for_review` atau `waiting_approval`); 409 `CLAIM_LOCKED`; 404.

Setelah 202, polling `GET /runs/{id}`. Run dijalankan oleh worker antrean; tanpa worker, status tetap `queued`.

---

### 5.11 `GET /runs/{id}`
Status run dan trace langkahnya (panel *Agent Trace*).

**Query:** `after_seq` (opsional, int ≥ 0) — hanya langkah dengan `seq` lebih besar. Untuk polling bertahap: simpan `seq` terakhir, kirim sebagai `after_seq`.

**200**
```json
{
  "id": 3, "claim_id": 17, "status": "waiting_approval", "step_count": 3, "max_steps": 12,
  "clarification_cycles": 0, "llm_mode": "live", "error": null,
  "started_at": "2026-12-18T01:05:25Z", "ended_at": null, "created_at": "2026-12-18T01:04:42Z",
  "steps": [
    {"seq": 6, "type": "tool_call", "tool_name": "request_clarification",
     "input": {"claim_id": 17, "doc_types": ["resume_medis"]},
     "output": {"risk": "R2", "reason": "Minta dokumen wajib yang belum diterima kepada faskes."},
     "status": "ok", "latency_ms": 0, "created_at": "2026-12-18T01:05:25Z"},
    {"seq": 7, "type": "tool_result", "tool_name": "request_clarification",
     "input": {"args": {"claim_id": 17, "doc_types": ["resume_medis"]}, "claim_version": 1},
     "output": {"proposal_id": 3}, "status": "ok", "latency_ms": 2218, "created_at": "2026-12-18T01:05:27Z"},
    {"seq": 8, "type": "note", "tool_name": null, "input": {},
     "output": {"status": "waiting_approval", "proposal_id": 3}, "status": "ok", "latency_ms": 0, "created_at": "2026-12-18T01:05:27Z"}
  ]
}
```
- Berhenti polling saat `status` `completed`, `failed`, `budget_exhausted`, atau `waiting_approval` (menunggu manusia). Saat `waiting_clarification`, lanjutkan polling dengan interval lebih jarang: balasan simulator RS datang setelah `SIM_DELAY_SECONDS` (bawaan 8 detik), lalu run berlanjut.
- `step_count` hanya menghitung panggilan tool; batasnya `max_steps`.
- `failed` dengan `error` berisi pesan; klaim bisa dijalankan ulang lewat `POST /claims/{id}/runs`.

**Kesalahan:** 404.

---

### 5.12 `POST /proposals/{id}/approve`
Satu-satunya jalan untuk menyetujui atau menolak proposal. Persetujuan ditandatangani digital (Ed25519) dan dicatat di audit.

**Body**
| Field | Aturan |
|---|---|
| `action` | wajib: `release`, `hold`, `reject`, atau `approve`, dan harus cocok dengan jenis proposal (tabel 3) |
| `reason_code` | opsional, salah satu `reason_code`; **wajib** bila `action=reject` pada proposal keputusan |
| `reason_text` | opsional, maks 1000; **wajib minimal 10 karakter** bila `action=reject` pada proposal keputusan |

Pemeriksaan berurutan: proposal masih `proposed` → belum kedaluwarsa → klaim belum terkunci → klaim tidak berubah sejak proposal dibuat → aksi valid → aturan persetujuan ganda.

**Perilaku per jenis:**
| Jenis | Aksi | Akibat |
|---|---|---|
| `decision` | `release`/`hold`/`reject` | Keputusan dicatat, klaim menjadi `released`/`held`/`rejected` dan terkunci. Aksi boleh berbeda dari `suggested_action` (dihitung sebagai *override*) |
| `decision`, `release`, total ≥ Rp20 juta | `release` | **Persetujuan ganda**: persetujuan pertama dijawab 202; dieksekusi setelah persetujuan kedua dari pengguna lain yang berperan supervisor/admin |
| `clarification` | `approve` | Proposal `executed`. Worker lalu mengirim pesan ke faskes (simulator): klaim dan run menjadi `waiting_clarification`. Setelah balasan datang (`SIM_DELAY_SECONDS`), versi klaim naik, dokumen menjadi `received`, run agen lanjut otomatis |
| `clarification` | `reject` | Proposal `declined`. Worker melanjutkan run agen tanpa dokumen baru; klaim kembali `investigating` |
| `batch_release` | `release` | Semua klaim dalam batch menjadi `released` dan terkunci, satu keputusan per klaim |

**200** (eksekusi selesai)
```json
{
  "proposal": {"id": 31, "status": "executed"},
  "decision": {"id": 5, "action": "hold", "claim_version": 2, "decided_at": "2026-12-18T02:10:00Z"},
  "released_claim_ids": [],
  "claim": {"id": 17, "status": "held", "locked_at": "2026-12-18T02:10:00Z"}
}
```
- Klarifikasi: `decision` `null`. `claim.status` di respons masih `waiting_approval`, karena pengiriman pesan dan kelanjutan run dikerjakan worker setelah respons dikirim. Muat ulang `GET /claims/{id}` atau polling run untuk status terbaru.
- Batch: `decision` `null`, `claim` `null`, `released_claim_ids` berisi ID klaim yang dirilis.

**202** (menunggu persetujuan kedua)
```json
{"status": "pending_second_approval", "approvals": 1, "required": 2}
```

**Kesalahan**
| Kode | Kapan |
|---|---|
| 403 `FORBIDDEN` | Persetujuan kedua oleh pengguna yang sama, atau oleh verifier |
| 404 | Proposal tidak ada |
| 409 `PROPOSAL_NOT_OPEN` | Sudah dieksekusi/ditolak/diganti |
| 409 `STALE_PROPOSAL` | Klaim berubah; muat ulang detail klaim dan pakai proposal terbaru |
| 409 `CLAIM_LOCKED` | Klaim sudah diputuskan |
| 409 `TAMPERED` | Isi proposal/persetujuan tidak cocok dengan hash/tanda tangan (dicatat di audit) |
| 410 `EXPIRED` | Lewat `expires_at` |
| 422 `VALIDATION_FAILED` | Aksi tidak cocok dengan jenis proposal, atau `reject` tanpa alasan |

---

### 5.13 `GET /batch/lane-a`
Klaim lane A untuk dirilis massal.

**200**
```json
{
  "eligible": {"count": 253, "total_amount": "1012345600.00", "claims": [Claim, ...]},
  "sampled":  {"count": 18,  "total_amount": "72000000.00",   "claims": [Claim, ...]},
  "open_proposal": null
}
```
- `eligible`: lane A, `cleared`, tidak ter-sampling, belum terkunci, total di bawah ambang persetujuan ganda.
- `sampled`: lane A yang wajib ditinjau satu per satu (tidak boleh ikut batch). Arahkan ke `POST /claims/{id}/runs`.
- `open_proposal`: proposal `batch_release` yang masih terbuka, atau `null`.
- Daftar tidak berpaginasi (paling banyak sekitar 300 klaim pada data demo).

---

### 5.14 `POST /batch/lane-a/proposals`
Membuat proposal `batch_release`. Proposal batch terbuka sebelumnya ditandai `superseded`.

**Body (opsional)**
| Field | Aturan |
|---|---|
| `claim_ids` | opsional, array 1–500 integer unik. Tanpa field ini, semua klaim `eligible` diambil |

**201** objek `Proposal` dengan `kind: "batch_release"`, `claim_id: null`, `suggested_action: "release"`, `payload.items[]`.

**Kesalahan:** 422 bila ada klaim yang tidak memenuhi syarat (pesan menyebut ID-nya) atau tidak ada klaim yang memenuhi syarat.

Lalu setujui dengan `POST /proposals/{id}/approve` `{"action": "release"}`. Bila salah satu klaim berubah sebelum disetujui, seluruh batch dijawab 409 `STALE_PROPOSAL`; buat batch baru.

---

### 5.15 `GET /dashboard/summary`
Ringkasan untuk halaman dashboard.

**200**
```json
{
  "counts": {
    "by_lane": {"A": 271, "B": 28, "C": 1},
    "by_status": {"cleared": 271, "ready_for_review": 26, "waiting_approval": 3}
  },
  "prevented_dispute_amount": "11213900.00",
  "override_rate": {"decided": 4, "overridden": 1, "rate": "25.00"},
  "sampling": {"sampled": 18, "reviewed": 1, "flagged": 0},
  "latest_evaluation": {"id": 1, "rule_pack_version": "v0", "metrics": { ... }, "created_at": "2026-12-18T01:06:41Z"}
}
```
| Field | Arti |
|---|---|
| `counts.by_status` | Hanya status yang ada klaimnya (status tanpa klaim tidak muncul) |
| `prevented_dispute_amount` | Total nilai klaim yang diputuskan `hold`/`reject` sebelum dilepas ke penjamin |
| `override_rate` | Keputusan manusia (proposal `decision`) yang berbeda dari usulan sistem; `rate` dalam persen |
| `sampling` | `sampled`: klaim lane A ter-sampling; `reviewed`: yang sudah diputuskan; `flagged`: yang diputuskan `hold`/`reject` |
| `latest_evaluation` | Sama dengan `GET /evaluation/latest`, atau `null` |

---

### 5.16 `GET /audit/verify`
Memeriksa ulang rantai hash `audit_log` dari awal. Supervisor dan admin.

**200**
```json
{"valid": true, "checked": 123, "first_bad_seq": null}
```
Bila ada baris yang diubah: `{"valid": false, "checked": 57, "first_bad_seq": 58}`. **403** untuk verifier.

---

### 5.17 `GET /evaluation/latest`
Hasil evaluasi terakhir. Supervisor dan admin.

**200**
```json
{
  "id": 1, "rule_pack_version": "v0", "created_at": "2026-12-18T01:06:41Z",
  "metrics": {
    "min_severity": 2, "claims": 300, "labelled_claims": 32,
    "overall": {"tp": 32, "fp": 0, "fn": 0, "tn": 268, "precision": "1.0000", "recall": "1.0000", "f1": "1.0000"},
    "per_rule": {"R01": {"tp": 4, "fp": 0, "fn": 0, "tn": 296, "precision": "1.0000", "recall": "1.0000", "f1": "1.0000"}},
    "missed_in_lane_a": 3,
    "agent": {"runs": 26, "avg_duration_ms": 2269, "tool_calls": 99, "tool_calls_ok": 99, "tool_call_success_rate": "1.0000"},
    "note": "Metrik ini hanya memvalidasi mekanisme terhadap anomali sintetis buatan sendiri, bukan akurasi di dunia nyata."
  }
}
```
- `precision`/`recall`/`f1` bisa `null` bila penyebutnya nol. Urutan kunci di `metrics` tidak dijamin.
- `note` **wajib** ditampilkan bersama metrik.

**Kesalahan:** 403 untuk verifier; 404 bila belum pernah ada evaluasi.

---

### 5.18 `POST /evaluation/run`
Mengantre evaluasi baru. Admin saja. Body kosong.

**202** `{"status": "queued"}`. Hasil muncul di `GET /evaluation/latest` setelah worker memprosesnya (beberapa detik). **403** untuk verifier dan supervisor.

---

### 5.19 `GET /audit`
Log audit berpaginasi, terbaru dulu. Supervisor dan admin.

**Query**
| Param | Aturan | Keterangan |
|---|---|---|
| `event` | opsional, maks 100 | Nama peristiwa persis, mis. `decision.executed` |
| `subject_type` | opsional, maks 50; **wajib bila `subject_id` diisi** | Mis. `claim`, `proposal`, `user`, `eval_run`, `system` |
| `subject_id` | opsional, maks 50 | ID subjek (string), mis. `17` |
| `page`, `per_page` | seperti 2.3 | |

**200**
```json
{
  "data": [{
    "seq": 123, "event": "decision.executed", "actor_type": "user", "actor_id": 1,
    "subject_type": "claim", "subject_id": "17", "payload": {"action": "hold"},
    "prev_hash": "9f2c…", "hash": "41ab…", "created_at": "2026-12-18T02:10:00.123456Z"
  }],
  "meta": {"page": 1, "per_page": 20, "total": 123}
}
```
- `actor_type`: `user`, `agent`, atau `system`. `actor_id` `null` untuk `system`.
- `subject_id` berupa string. `created_at` memakai presisi mikrodetik (bagian dari hash).
- `hash` entri = sha256(`prev_hash` + isi entri); `prev_hash` entri pertama adalah 64 angka nol. Klien bisa menampilkan rantainya; pemeriksaan resmi tetap `GET /audit/verify`.
- Riwayat satu klaim: `?subject_type=claim&subject_id=17`.

Peristiwa yang dicatat: `auth.login`, `claim.triaged`, `run.started`, `run.paused`, `run.resumed`, `run.completed`, `proposal.created`, `proposal.expired`, `approval.recorded`, `decision.executed`, `decision.tampered`, `clarification.approved`, `clarification.declined`, `clarification.sent`, `clarification.answered`, `evaluation.completed`, `demo.reset`.

**Kesalahan:** 403 untuk verifier; 422 untuk filter tidak valid.

---

### 5.20 `POST /admin/demo/reset`
Mengembalikan data demo ke kondisi awal yang deterministik. Admin saja, dan hanya bila `ALLOW_DEMO_RESET=true`. Body kosong. Versi HTTP dari `php artisan demo:reset`.

**202** `{"status": "queued"}`. Reset dijalankan worker dan memakan waktu sekitar satu menit.

Yang terjadi:
- Klaim, run, proposal, keputusan, memo, evaluasi, dan log audit dikosongkan lalu diisi ulang. ID-nya kembali sama seperti seed awal (checksum data identik).
- **Akun dan token login tetap berlaku**; admin tidak perlu login ulang.
- Jawaban LLM terekam (`llm_cache`) dipertahankan untuk mode replay.
- Job yang masih menunggu di antrean dibuang (menunjuk data lama), lalu run agen awal diantrekan lagi.
- Log audit dimulai ulang: entri `claim.triaged` dari seed, lalu `demo.reset` dengan `actor_id` admin dan checksum data.

Reset berjalan dalam satu transaksi: data lama tetap terlihat sampai data baru siap, tanpa keadaan setengah terisi. Selama itu (~1 menit) request lain bisa tertahan menunggu, jadi sebaiknya frontend menampilkan "Reset sedang berjalan" lalu memuat ulang, mis. sampai entri audit `demo.reset` muncul.

**Kesalahan:** 403 `FORBIDDEN` untuk verifier dan supervisor; 403 `FORBIDDEN` dengan pesan `Reset demo dinonaktifkan. Set ALLOW_DEMO_RESET=true untuk mengizinkannya.` bila reset tidak diizinkan; 429.

---

## 6. Alur utama untuk frontend

### 6.1 Login dan sesi
1. `POST /auth/login` → simpan `token` di sisi server (BFF), jangan di `localStorage`.
2. `GET /me` → tentukan menu per `role`.
3. Saat 401 di endpoint mana pun → arahkan ke login.

### 6.2 Investigasi dengan klarifikasi (CL-0017)
1. `GET /claims?lane=B` → pilih klaim.
2. `GET /claims/17` → `status: waiting_approval`, `open_proposals[0].kind: clarification`. Tampilkan `payload.message_draft` dan `payload.doc_types`.
3. `POST /proposals/{id}/approve` `{"action": "approve"}` → proposal `executed`; beberapa saat kemudian klaim dan run menjadi `waiting_clarification`.
4. Polling `GET /runs/{latest_run.id}?after_seq=N` sampai `completed`. Trace memperlihatkan `note documents_received`, `extract_from_document`, `run_rules`, `draft_review_memo`, `propose_decision`.
5. `GET /claims/17` → `version: 2`, temuan baru (R09 hilang), `open_proposals[0].kind: decision`. Bandingkan skor sebelum dan sesudah untuk tampilan "Before vs After".
6. `GET /claims/17/memo` → tampilkan memo dan lencana sumber.
7. `POST /proposals/{id}/approve` dengan `hold` + alasan → klaim `held`, terkunci.

### 6.3 Persetujuan ganda (CL-0120)
1. Verifier: `approve` `{"action": "release"}` → **202** `pending_second_approval`. Tampilkan "Menunggu persetujuan supervisor (1/2)".
2. Supervisor (login terpisah) membuka klaim yang sama; `open_proposals[0].approvals` = 1.
3. Supervisor: `approve` `{"action": "release"}` → **200**, klaim `released`.

### 6.4 Batch lane A
1. `GET /batch/lane-a` → tampilkan jumlah dan total `eligible`, serta daftar `sampled` terpisah.
2. `POST /batch/lane-a/proposals` → proposal batch.
3. `POST /proposals/{id}/approve` `{"action": "release"}` → `released_claim_ids`.

### 6.5 Klaim ter-sampling (CL-0071)
`POST /claims/71/runs` → polling run → keputusan seperti 6.2 langkah 5–7.

---

## 7. Catatan keamanan untuk klien
- `documents[].content_text` dan `payload.message_draft` berasal dari pihak luar atau LLM: tampilkan sebagai teks, jangan sebagai HTML.
- `body_md` memo dirender sebagai Markdown dengan sanitasi (tanpa HTML mentah).
- Jangan menyimpan token di browser bila memakai BFF; kirim lewat server.
- Seluruh data bersifat sintetis dan fiktif (`pseudo_id`, faskes, kode, tarif).

---

## 8. Perbedaan dengan PRD 14.2
| Hal | PRD 14.2 | Implementasi |
|---|---|---|
| `POST /admin/demo/reset` | tidak dirinci | 202 lalu diproses worker; akun dan token tetap berlaku (D-049) |
| Respons approve batch | tidak dirinci | field `released_claim_ids` |
| Respons proposal | tidak dirinci | field `approvals` (jumlah persetujuan) |
| Respons memo | `body_md`, `validated` | ditambah `source` (`llm`/`template`), `claim_version`, `run_id` |
| `POST /claims/{id}/runs` pada klaim `cleared` | tidak dirinci | membuka ulang klaim ke `investigating` (D-016) |
