# System Testing Plan — ReconBank Stage 11

Dokumen perencanaan pengujian sistem untuk Tahap 11. Pengujian pada dokumen ini
merupakan rencana; status eksekusi dicatat pada laporan terpisah.

## 1. Tujuan

- Memverifikasi seluruh business workflow rekonsiliasi bank dari import sampai
  laporan dan audit.
- Memastikan integritas dan akurasi data keuangan.
- Mengukur kesiapan aplikasi untuk lingkungan production.
- Menyediakan bukti pengujian yang dapat diaudit.

## 2. Lingkup

| Area | Cakupan |
|---|---|
| Authentication | Login, logout, invalid credentials, session timeout |
| Authorization | Role permission dan direct access |
| Transaction | Search, filter, pagination, detail |
| Import | Upload, preview, konfirmasi, duplikat, file invalid |
| Matching | Akurasi pencocokan, toleransi tanggal, confidence score |
| Manual Review | Approve, reject, authorization, audit |
| Results | Summary, detail, pagination |
| Reporting | Filter rekening/periode/status, detail laporan |
| Export | Excel dan PDF integrity |
| Audit | Recording, filter, pagination, append-only |
| Security | Session, CSRF, XSS, SQL injection |
| Performance | Dataset kecil sampai stress |
| Recovery | Backup dan restore |

## 3. Environment

| Environment | Tujuan |
|---|---|
| Development | XAMPP, PHP 7.4, MariaDB 10.4 |
| Staging | Konfigurasi mendekati production, data sintetis |
| Production | PHP 8.2+, HTTPS, user database terbatas |

Data yang digunakan adalah data simulasi. Tidak ada data bank nyata.

## 4. Dataset Pengujian

| Dataset | Jumlah transaksi | Tujuan |
|---|---:|---|
| Small | 100 | Functional & UI |
| Medium | 1.000 | Integration |
| Large | 10.000 | Performance dasar |
| High-volume | 50.000 | Performance lanjutan |
| Stress | 100.000 | Batas dan stabilitas |

Dataset merupakan target pengujian, bukan kapasitas yang sudah terbukti.

## 5. Jenis Pengujian

### 5.1 Unit Testing

Service yang diuji:

- AuthService
- SessionService
- Authorization
- TransactionService
- ImportService
- MatchingService
- ReviewService
- ResultsService
- ReportService
- AuditService
- AuditLogService
- ExcelReportExporter
- PdfReportExporter

### 5.2 Integration Testing

- Login dan validasi role.
- Import transaksi internal dan bank statement.
- Reconciliation engine.
- Manual review.
- Reconciliation results.
- Reporting.
- Excel/PDF export.
- Audit trail.

### 5.3 End-to-End Testing

Skenario utama:

1. Finance Staff login.
2. Import transaksi internal.
3. Import mutasi bank.
4. Jalankan rekonsiliasi.
5. Auditor memeriksa transaksi unmatched.
6. Finance Staff menyusun laporan.
7. Export Excel dan PDF.
8. Auditor memeriksa System Audit Trail.
9. Administrator memverifikasi aktivitas pengguna.

### 5.4 Data Integrity Testing

- Presisi nominal dan perhitungan desimal.
- Penanganan transaksi duplikat.
- Rollback transaksi.
- Foreign key integrity.
- Konsistensi hasil rekonsiliasi.
- Konsistensi import batch.
- Akurasi ringkasan laporan.
- Konsistensi audit record.
- Operasi bersamaan (concurrent).

### 5.5 User Acceptance Testing

| Role | Fokus |
|---|---|
| Administrator | Pengawasan sistem, akses, audit |
| Finance Staff | Import, transaksi, rekonsiliasi, laporan |
| Auditor | Manual review, audit trail, laporan |

### 5.6 Performance Testing

Metrik:

- Response time halaman.
- Waktu eksekusi query.
- Waktu import.
- Waktu rekonsiliasi.
- Waktu pembuatan laporan.
- Penggunaan memori.
- Performa pagination.

Target awal (indikatif, belum terbukti):

| Operasi | Dataset | Target |
|---|---:|---:|
| Dashboard | 10.000 | < 2 detik |
| Pagination | 50.000 | < 1 detik |
| Import | 10.000 | < 30 detik |
| Rekonsiliasi | 10.000 | < 60 detik |
| Report | 10.000 | < 10 detik |

### 5.7 Security Testing

- Session fixation, timeout, logout invalidation.
- CSRF positif dan negatif pada seluruh form.
- XSS pada input dan output.
- SQL injection pada search/filter.
- Direct access ke endpoint tanpa role.
- Akses file internal melalui URL.
- Error handling production.

## 6. Acceptance Criteria

Rilis dinyatakan layak apabila:

- Seluruh critical dan high bug keamanan/integritas telah diperbaiki.
- Seluruh automated test lulus.
- E2E workflow utama berhasil.
- Export Excel dan PDF dapat dibuka dan datanya akurat.
- Audit trail mencatat seluruh aktivitas utama.
- Backup dan restore berhasil diuji.
- Tidak ada akses publik ke file internal.
- Dokumentasi deployment tersedia.

## 7. Dokumentasi Hasil

Setiap eksekusi menghasilkan:

- Test scenario dan expected result.
- Actual result.
- Status pass/fail.
- Bukti (log, screenshot, file export).
- Bug report dengan prioritas.
- Regression report.

## 8. Bug Classification

| Prioritas | Definisi | Target |
|---|---|---|
| Critical | Keamanan, kehilangan data, salah hitung material | Wajib sebelum release |
| High | Fitur utama gagal, workaround sulit | Wajib sebelum release |
| Medium | Gangguan terbatas, workaround tersedia | Evaluasi |
| Low | Kosmetik atau peningkatan | Backlog |

## 9. Jadwal Usulan

| Fase | Aktivitas |
|---|---|
| 11.1 | Finalisasi test plan dan dataset |
| 11.2–11.3 | Unit dan integration testing |
| 11.4–11.5 | E2E dan data integrity |
| 11.6 | UAT |
| 11.7 | Performance |
| 11.8 | Bug fixing |
| 11.9–11.11 | Production preparation dan deployment |
| 11.12 | Release v1.0.0 |
