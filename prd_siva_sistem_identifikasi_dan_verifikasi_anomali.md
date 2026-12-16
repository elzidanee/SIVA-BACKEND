# Product Requirements Document (PRD)
## SIVA: Sistem Identifikasi dan Verifikasi Anomali
**Pengembangan AI Agent untuk Pemeriksaan Awal Klaim dan Tagihan Layanan Kesehatan**

| Metadata Dokumen | Detail |
| :--- | :--- |
| **Nama Produk** | SIVA (Sistem Identifikasi dan Verifikasi Anomali) |
| **Versi Dokumen** | 1.0 (MVP Specification) |
| **Status** | Draft Awal |
| **Kategori** | HealthTech / AI Agent / Pre-Audit System |
| **Pendekatan Teknis** | Hybrid Pre-Audit Pipeline (Rule Engine + AI Agent + Human-in-the-Loop) |

---

## 1. Ringkasan Eksekutif

### 1.1 Latar Belakang Masalah
Fasilitas layanan kesehatan (rumah sakit dan klinik) menghasilkan volume tagihan dan klaim medis yang sangat besar setiap harinya. Dalam proses penyusunan klaim, sering terjadi ketidakwajaran seperti duplikasi biaya, ketidaksesuaian tarif terhadap plafon resmi, pemecahan paket (*unbundling*), hingga ketidaksesuaian antara tindakan medis/obat dengan diagnosis pasien.

Pemeriksaan secara manual membutuhkan waktu, ketelitian tinggi, dan tenaga verifikator yang besar. Ketika volume klaim membeludak, potensi kesalahan administrasi maupun indikasi kecurangan (*fraud*) sering terlambat diketahui hingga klaim ditolak (*pending/dispute*) oleh pihak pembayar atau asuransi.

### 1.2 Solusi yang Ditawarkan
**SIVA** adalah *Claim-Anomaly & Pre-Audit Agent* berbasis AI yang mendampingi petugas fasilitas kesehatan dalam melakukan **pemeriksaan awal (pre-audit)** terhadap klaim dan rincian tagihan sebelum difinalisasi. SIVA tidak menggantikan manusia, melainkan menemukan indikasi ketidakwajaran, menjelaskan alasan temuan secara transparan (*Explainable AI*), dan mengurutkan prioritas pemeriksaan berdasarkan tingkat risiko.

### 1.3 Pembeda dari Inovasi Lain
| Sistem | Fokus Utama | Posisi SIVA |
| :--- | :--- | :--- |
| **RAEVA** | Deteksi kecurangan klaim JKN pasca-klaim dan potensi pemulihan dana. | SIVA bergerak di hulu (*pre-audit* sebelum finalisasi) untuk mencegah klaim bermasalah keluar dari RS. |
| **SIDAK** | Deteksi dini pola klaim tidak wajar secara makro. | SIVA melakukan pemeriksaan mikro lintas komponen hingga ke baris item tagihan, obat, dan tindakan. |
| **TAPAL** | Fokus pada deteksi anomali tarif. | SIVA menggabungkan pemeriksaan tarif, duplikasi, *unbundling*, dan kesesuaian klinis (`ICD-10` vs tindakan) dilengkapi penjelasan naratif. |

---

## 2. Tujuan Produk & Metrik Keberhasilan (KPI)

### 2.1 Tujuan Utama
1. **Mempercepat proses pre-audit** klaim dan tagihan rumah sakit sebelum tahap finalisasi.
2. **Meningkatkan akurasi deteksi** terhadap kesalahan penagihan dan ketidaksesuaian klinis secara menyeluruh.
3. **Memberikan transparansi analisis** agar verifikator memahami *mengapa* suatu item ditandai bermasalah.
4. **Menjaga kendali manusia (*Human-in-the-Loop*)** dalam setiap keputusan akhir klaim.

### 2.2 Indikator Keberhasilan (KPI)
* **Efisiensi Waktu Verifikasi:** Mengurangi rata-rata waktu pemeriksaan awal per klaim minimal **50%** dibandingkan pemeriksaan manual penuh.
* **Akurasi Deteksi (Rule Engine):** **100%** konsistensi pada pemeriksaan matematis (subtotal, duplikasi persis, batas plafon tarif).
* **Kualitas Penalaran AI (Precision/Recall):** Minimal **85%** *precision* pada pengujian dataset klaim sintetis untuk kategori ketidaksesuaian klinis dan *unbundling*.
* **Adopsi Explainability:** Minimal **90%** temuan menyertakan referensi aturan yang valid dan baris item bukti yang spesifik.

---

## 3. Target Pengguna & Persona

1. **Verifikator Klaim / Petugas Casemix (Pengguna Utama)**
   * *Tugas:* Memeriksa kelengkapan dan kewajaran tagihan sebelum dikirim ke penjamin (BPJS/Asuransi/Pasien).
   * *Kebutuhan:* Daftar antrean klaim yang sudah terurut dari risiko tertinggi, sorotan langsung pada item bermasalah, dan alasan singkat yang jelas.
2. **Auditor Internal / Kepala Unit Casemix (Pengguna Sekunder)**
   * *Tugas:* Menangani klaim berisiko tinggi yang dieskalasi serta memantau tren kesalahan penagihan antar unit.
   * *Kebutuhan:* Riwayat keputusan (*audit trail*), ringkasan potensi selisih biaya, dan kemampuan meninjau dasar aturan.
3. **Admin Sistem / Pengelola Referensi**
   * *Tugas:* Memperbarui tabel referensi tarif rumah sakit, aturan paket (*bundling*), dan pedoman klinis.
   * *Kebutuhan:* Manajemen data referensi yang terstruktur agar logika SIVA selalu relevan.

---

## 4. Ruang Lingkup Produk (Scope)

### 4.1 In-Scope (Versi MVP)
* Input data klaim dan rincian tagihan melalui Form Web atau unggah berkas terstruktur (`JSON` / `CSV`).
* *Hybrid Pre-Audit Engine*: Rule Engine deterministik + AI Agent dengan *Function Calling*.
* Deteksi 4 kategori anomali utama: Duplikasi Biaya, Ketidaksesuaian Tarif/Hitungan, Ketidaksesuaian Klinis, serta Indikasi *Upcoding/Unbundling*.
* Perhitungan *Risk Score* (0–100) dan pengelompokan prioritas otomatis (Tinggi, Sedang, Rendah).
* Dashboard Verifikator dengan sorotan baris item bermasalah dan panel *Explainable AI*.
* Fitur keputusan *Human-in-the-Loop* (*Lanjutkan*, *Perlu Revisi*, *Eskalasi Audit*) beserta catatan dan *audit log*.
* Dataset klaim sintetis dan basis referensi mini (ICD-10, tarif acuan, aturan paket) untuk simulasi dan pengujian.

### 4.2 Out-of-Scope (Fase Lanjutan)
* Integrasi langsung (*real-time API*) dengan SIMRS produksi atau sistem BPJS VClaim.
* Ekstraksi otomatis dari dokumen fisik/PDF hasil pindai menggunakan OCR/Document AI.
* Pelatihan ulang model (*fine-tuning*) secara otomatis dari umpan balik verifikator.
* Pemrosesan data rekam medis asli pasien tanpa proses anonimisasi/de-identifikasi.

---

## 5. Alur Pengguna (User Flow)

1. **Unggah / Input Klaim:** Petugas memasukkan data klaim baru (header klaim + daftar rincian tagihan) melalui form atau unggah CSV/JSON.
2. **Analisis Otomatis (Pre-Audit):** Sistem menormalisasi data, menjalankan Rule Engine, lalu memanggil AI Agent untuk penalaran klinis dan perhitungan skor risiko.
3. **Antrean Prioritas:** Klaim masuk ke Dashboard Verifikator dan otomatis diurutkan berdasarkan *Risk Score* tertinggi (Merah $\rightarrow$ Kuning $\rightarrow$ Hijau).
4. **Inspeksi Detail (Explainable AI):** Petugas membuka salah satu klaim. Rincian tagihan menampilkan sorotan warna pada item yang terindikasi anomali, dilengkapi panel alasan temuan, dasar aturan, dan estimasi dampak finansial.
5. **Keputusan Verifikator (Human-in-the-Loop):** Petugas meninjau bukti dan memilih satu dari tiga aksi:
   * **Lanjutkan Klaim:** Anomali dianggap wajar/valid secara medis (wajib isi catatan jika skor tinggi).
   * **Perlu Revisi:** Dikembalikan ke unit terkait untuk perbaikan tagihan.
   * **Eskalasi Audit:** Diteruskan ke Auditor Internal untuk investigasi lanjutan.
6. **Pencatatan Log:** Keputusan, identitas petugas, waktu, dan catatan tersimpan permanen di *Audit Trail*.

---

## 6. Persyaratan Fungsional (Functional Requirements)

### FR-01: Manajemen Input & Normalisasi Data Klaim
* Sistem harus mendukung input data klaim dalam format JSON, CSV, atau form manual.
* Sistem harus memvalidasi kelengkapan *field* wajib: `claim_id`, `patient_ref_id` (anonim), `admission_date`, `discharge_date`, `primary_icd10`, `secondary_icd10` (opsional), `procedure_codes` (ICD-9-CM), dan daftar `billing_items` (`item_id`, `item_code`, `item_name`, `category`, `service_date`, `qty`, `unit_price`, `subtotal`).

### FR-02: Hybrid Pre-Audit Engine
* **Lapis 1 (Rule Engine Deterministik):** Harus berjalan sebelum AI Agent untuk menjamin nol halusinasi (*zero hallucination*) pada perhitungan angka. Menghasilkan daftar `rule_flags`.
* **Lapis 2 (AI Agent dengan Tool Calling):** Menerima payload klaim dan `rule_flags`, lalu memanggil *tools* internal untuk verifikasi konteks klinis dan aturan paket sebelum menyusun penjelasan akhir.

### FR-03: Logika Deteksi 4 Kategori Anomali
1. **Duplikasi Biaya (Rule Engine):** Menandai item dengan `item_code` dan `service_date` identik dalam satu klaim atau pengulangan tidak wajar tanpa catatan klinis.
2. **Ketidaksesuaian Tarif & Hitungan (Rule Engine):** Menandai ketidaksesuaian $\text{qty} \times \text{unit\_price} \neq \text{subtotal}$ serta `unit_price` yang melebihi batas toleransi (misal $>10\%$) dari tabel tarif referensi.
3. **Ketidaksesuaian Klinis (AI Agent):** Menandai obat, pemeriksaan lab, atau tindakan yang tidak relevan dengan kode diagnosis `ICD-10` berdasarkan panduan klinis.
4. **Upcoding & Unbundling (Hybrid):** Menandai komponen yang ditagih terpisah padahal sudah termasuk dalam paket tindakan utama, atau ketidaksesuaian tingkat keparahan diagnosis dengan tindakan penunjang.

### FR-04: Sistem Penilaian Risiko & Prioritas
Skor risiko dihitung secara deterministik di backend menggunakan rumus:

$$\text{Risk Score} = \min\left(100,\ \sum (\text{Bobot Keparahan}) + \text{Bonus Dampak Finansial}\right)$$

* **Bobot Keparahan:**
  * Kritis (*Critical*): $+40$ poin
  * Tinggi (*High*): $+25$ poin
  * Sedang (*Medium*): $+15$ poin
  * Rendah (*Low*): $+5$ poin
* **Bonus Dampak Finansial:** $+15$ poin jika total estimasi selisih biaya anomali melebihi ambang batas (default: Rp1.000.000).
* **Klasifikasi Prioritas:**
  * **Tinggi (Merah):** Skor $70 - 100$
  * **Sedang (Kuning):** Skor $40 - 69$
  * **Rendah (Hijau):** Skor $0 - 39$

### FR-05: Dashboard Verifikator & Explainable AI
* Menampilkan ringkasan metrik harian (total klaim diperiksa, jumlah risiko tinggi, total potensi selisih biaya).
* Menampilkan tabel rincian tagihan dengan indikator visual (highlight merah/kuning) pada baris yang terkait dengan `flagged_item_ids`.
* Setiap temuan wajib menampilkan: Kategori Anomali, Sumber Deteksi (`RULE_ENGINE` / `AI_AGENT`), Tingkat Keparahan, Referensi Aturan, Dampak Finansial, dan Penjelasan Naratif yang jelas.

### FR-06: Aksi Human-in-the-Loop & Audit Trail
* Menyediakan tombol aksi: `APPROVE` (Lanjutkan), `REVISE` (Perlu Revisi), dan `ESCALATE` (Eskalasi Audit).
* Menyediakan kolom catatan verifikator (wajib diisi jika verifikator memilih `APPROVE` pada klaim berisiko Tinggi).
* Menyimpan riwayat perubahan status klaim secara kronologis.

---

## 7. Arsitektur Teknis & AI Agent

### 7.1 Daftar Tools AI Agent (Function Calling)
| Nama Tool | Deskripsi Fungsi | Sumber Data |
| :--- | :--- | :--- |
| `lookup_tariff_reference(item_code)` | Mengambil tarif standar dan batas atas resmi untuk suatu item/tindakan. | Tabel Referensi Tarif |
| `get_clinical_guideline(icd10_code)` | Mengambil daftar tindakan, pemeriksaan penunjang, dan obat standar untuk diagnosis terkait. | Knowledge Base Klinis |
| `check_claim_duplicates(patient_ref_id, item_code, date)` | Mengecek riwayat penagihan item serupa pada tanggal sama atau klaim sebelumnya. | Database Klaim |
| `verify_bundling_rules(procedure_codes, billing_items)` | Mengecek apakah item yang ditagih terpisah merupakan bagian dari paket tindakan. | Tabel Aturan Bundling |

### 7.2 Kontrak Structured Output (JSON Schema)
AI Agent wajib mengembalikan respons dalam format JSON terstruktur agar dapat langsung diproses oleh UI:

```json
{
  "claim_id": "CLM-2026-00418",
  "risk_score": 80,
  "priority": "HIGH",
  "recommended_action": "REVISE_BEFORE_FINALIZE",
  "summary": "Ditemukan 2 indikasi anomali dengan potensi selisih biaya Rp1.650.000.",
  "findings": [
    {
      "finding_id": "FND-01",
      "source": "RULE_ENGINE",
      "category": "DUPLICATE_BILLING",
      "severity": "HIGH",
      "flagged_item_ids": ["ITEM-04", "ITEM-05"],
      "financial_impact": 450000,
      "rule_reference": "RULE-DUP-01",
      "explanation": "Pemeriksaan Darah Lengkap ditagihkan dua kali pada tanggal yang sama tanpa catatan pengulangan medis."
    }
  ]
}
```

### 7.3 Rekomendasi Tech Stack (MVP)
* **Frontend:** React / Next.js + Tailwind CSS (untuk dashboard interaktif dan sorotan tabel tagihan).
* **Backend & Rule Engine:** Python (FastAPI) — ideal untuk orkestrasi AI Agent, validasi Pydantic, dan kalkulasi deterministik.
* **AI Orchestration:** LLM dengan dukungan *Native Function Calling* & *Structured Outputs* (misalnya Gemini API).
* **Database:** PostgreSQL (menyimpan data klaim, temuan, log audit, dan tabel referensi).

---

## 8. Persyaratan Non-Fungsional (Non-Functional Requirements)

* **Privasi & Keamanan Data (UU PDP):** Tidak menyimpan PII (*Personally Identifiable Information*) pasien seperti NIK atau nama lengkap pada fase MVP; gunakan `patient_ref_id` yang telah dianonimisasi.
* **Performa & Latensi:**
  * Eksekusi Rule Engine: $< 500\text{ ms}$ per klaim.
  * Analisis end-to-end (termasuk AI Agent): $< 10\text{ detik}$ per klaim.
* **Keandalan (Reliability):** Jika layanan LLM mengalami gangguan/timeout, sistem tetap harus menampilkan hasil analisis dari Rule Engine beserta status parsial agar operasional verifikasi tidak berhenti total.
* **Auditabilitas:** Setiap *tool call* dan hasil analisis AI Agent dicatat dalam log sistem untuk keperluan penelusuran ulang (*traceability*).

---

## 9. Model Data Dasar (High-Level Schema)

1. **`claims`**: `id`, `claim_number`, `patient_ref_id`, `primary_icd10`, `total_amount`, `risk_score`, `priority`, `status` (`PENDING_REVIEW`, `APPROVED`, `NEEDS_REVISION`, `ESCALATED`), `created_at`.
2. **`claim_items`**: `id`, `claim_id`, `item_code`, `item_name`, `category`, `service_date`, `qty`, `unit_price`, `subtotal`.
3. **`audit_findings`**: `id`, `claim_id`, `source`, `category`, `severity`, `flagged_item_ids` (JSONB), `financial_impact`, `rule_reference`, `explanation`.
4. **`verification_logs`**: `id`, `claim_id`, `verifier_id`, `decision`, `notes`, `decided_at`.
5. **`tariff_references`**: `item_code`, `item_name`, `standard_price`, `max_tariff`, `category`.
6. **`clinical_guidelines`**: `icd10_code`, `diagnosis_name`, `allowed_procedures` (JSONB), `allowed_medications` (JSONB), `notes`.

---

## 10. Roadmap Pengembangan

* **Fase 1 — MVP & Validasi Konsep (Minggu 1–4):**
  * Pembuatan skema database, tabel referensi mini, dan dataset klaim sintetis (normal + skenario anomali).
  * Pengembangan Rule Engine + AI Agent (*Tool Calling* & *Structured Output*).
  * Pembuatan Dashboard Verifikator dan alur *Human-in-the-Loop*.
* **Fase 2 — Otomatisasi Input & Ekspansi Aturan (Bulan 2–3):**
  * Penambahan modul ekstraksi dokumen tagihan PDF/gambar (OCR).
  * Ekspansi basis referensi tarif INA-CBG dan pedoman klinis PPK.
  * Fitur *batch upload* untuk memeriksa puluhan klaim sekaligus.
* **Fase 3 — Integrasi & Analitik Lanjutan (Bulan 4+):**
  * Integrasi API dengan SIMRS melalui standar interoperabilitas kesehatan (HL7 FHIR).
  * Dashboard analitik tren anomali per poli/unit untuk pencegahan jangka panjang.

---

## 11. Risiko & Mitigasi

| Risiko | Dampak | Strategi Mitigasi |
| :--- | :--- | :--- |
| **Halusinasi AI pada angka/tarif** | Temuan tidak akurat dan menurunkan kepercayaan petugas. | Semua perhitungan angka dan batas tarif dikunci di **Rule Engine deterministik**; AI hanya menerima fakta terverifikasi dan memanggil *tools*. |
| **Ketergantungan berlebih pada AI** | Verifikator menyetujui rekomendasi tanpa memeriksa ulang. | Penerapan mekanisme **Human-in-the-Loop** wajib dengan catatan konfirmasi pada kasus berisiko tinggi. |
| **Perbedaan aturan antar RS** | Aturan baku tidak cocok dengan kebijakan tarif lokal. | Pisahkan data referensi tarif dan aturan *bundling* ke dalam tabel konfigurasi yang mudah diperbarui admin RS. |