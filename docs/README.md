# ReconBank Documentation

Indeks dokumentasi proyek ReconBank.

## Security

| Dokumen | Isi |
|---|---|
| [SESSION_SECURITY.md](security/SESSION_SECURITY.md) | Session terpusat, timeout, fingerprint, rotasi ID, logout |
| [CSRF_PROTECTION.md](security/CSRF_PROTECTION.md) | Token per konteks, alur form, method validation |
| [AUDIT_INTEGRITY.md](security/AUDIT_INTEGRITY.md) | Audit trail, append-only, metadata sanitasi, pengujian |
| [PRODUCTION_READINESS.md](security/PRODUCTION_READINESS.md) | Checklist kesiapan production dan outstanding items |

## Testing

| Dokumen | Isi |
|---|---|
| [TEST_PLAN.md](testing/TEST_PLAN.md) | Rencana pengujian Tahap 11 |
| [FINAL_REGRESSION_REPORT.md](testing/FINAL_REGRESSION_REPORT.md) | Hasil regression Stage 10 |

## Deployment

| Dokumen | Isi |
|---|---|
| [DEPLOYMENT_GUIDE.md](deployment/DEPLOYMENT_GUIDE.md) | Langkah deployment production, backup, restore, go-live |

## Release

| Dokumen | Isi |
|---|---|
| [RELEASE_NOTES_STAGE10.md](release/RELEASE_NOTES_STAGE10.md) | Catatan rilis Stage 10 |

## Menjalankan Test

```bash
php tests/run_all.php
```
