# PHVR-001B — Assessment Acceptance Closure

Tanggal pemeriksaan: 2026-09-09 (Asia/Jakarta)

## 1. Ringkasan perubahan

PHVR-001B melanjutkan patch PHVR-001/PHVR-001A tanpa commit dan tanpa mengubah working tree lama.

- Flutter memperlakukan pretest berstatus final `failed` sebagai **sudah selesai**, tetapi tetap mempertahankan `passed=false` dan skor backend.
- Tindakan setelah hasil pretest ditentukan dari endpoint launch-readiness backend. Flutter hanya membuka atau melanjutkan WebXR saat readiness backend mengizinkan; kegagalan membaca readiness hanya menawarkan refresh.
- Posttest gagal tetap memakai jalur remediasi posttest dan tidak memakai aturan completion pretest.
- Laravel menandai legacy active attempt tanpa snapshot sebagai superseded hanya setelah fresh attempt dan seluruh snapshot berhasil dibuat.
- Record legacy tidak dihapus, tidak diberi snapshot palsu, tidak dihitung ulang, dan tidak diubah menjadi failed. Nilai, status, jawaban, serta timestamp historis dipertahankan.
- Migration hanya menambah metadata provenance `superseded_at` dan `superseded_by_attempt_id` beserta indeks pencarian.

Tidak ada dependency, materi CPOB, soal, passing grade, Research Mode, atau WebXR yang diubah.

## 2. File changed PHVR-001B

Laravel:

- `app/Services/AssessmentService.php`
- `app/Models/AssessmentAttempt.php`
- `app/Http/Controllers/Api/V1/Assessment/AssessmentController.php`
- `app/Http/Resources/Api/V1/Assessment/AssessmentResource.php`
- `app/Http/Resources/Api/V1/Assessment/AttemptResource.php`
- `database/migrations/2026_09_09_000001_add_legacy_transition_to_assessment_attempts.php`
- `tests/Feature/Api/V1/Assessment/AssessmentIntegrityTest.php`

Flutter:

- `lib/features/assessment/application/assessment_result_navigation.dart`
- `lib/features/assessment/domain/models/assessment_models.dart`
- `lib/features/assessment/presentation/screens/assessment_result_screen.dart`
- `test/features/assessment/assessment_result_navigation_test.dart`
- `test/features/assessment/launch_readiness_contract_test.dart`

Dokumentasi/bukti:

- `docs/qa/PHVR-001B-report.md`
- `artifacts/PHVR-001B/test-results/*`
- `artifacts/PHVR-001B/evidence/*`

## 3. Hasil test backend

Semua test backend dijalankan melalui `php tools/phvr-test.php`. Runner memverifikasi `APP_ENV=testing`, `DB_CONNECTION=sqlite`, dan `DB_DATABASE=:memory:` sebelum PHPUnit dijalankan.

| Perintah | Hasil |
|---|---|
| `php tools/phvr-test.php tests/Feature/Api/V1/Assessment/AssessmentIntegrityTest.php tests/Feature/Api/V1/Vr/HygieneGateTest.php` | PASS — 26 test, 345 assertion |
| `php tools/phvr-test.php` | KNOWN FAIL — 231 test, 1485 assertion, 5 failure |
| PHP lint pada 7 file backend PHVR-001B | PASS |
| `git diff --check` | PASS |
| Pint read-only pada 7 file backend terkait | 5 file melaporkan style lama/kumulatif; migration baru dan dua file lain tidak bermasalah |

Lima full-suite failure sama dengan baseline dan patch PHVR-001A: invalid JSON pada `VrSceneContentWebAdminTest`, tiga kasus `VrSceneLayoutWebAdminTest` (invalid JSON, duplicate IDs, unknown type), serta akses admin tanpa autentikasi. Semuanya menerima HTTP 500 alih-alih redirect yang diharapkan.

Perbandingan:

| Suite | Test | Assertion | Failure |
|---|---:|---:|---:|
| Baseline PHVR-001 | 181 | 1167 | 5 |
| Patch PHVR-001A | 228 | 1436 | 5 |
| Patch kumulatif PHVR-001B | 231 | 1485 | 5 |

Tidak ada failure baru pada full suite.

## 4. Hasil test Flutter

Package config dibuat secara offline dengan Flutter 3.38.9/Dart 3.10.8 dan lockfile yang sudah ada. `pubspec.lock` serta generated plugin registrants diverifikasi tidak berubah.

| Perintah | Hasil |
|---|---|
| Flutter test `test/features/assessment` dengan `--no-pub` | PASS — 17 test |
| Flutter analyze pada navigation, result screen, dan dua file test PHVR-001B | PASS — no issues |

Test mencakup parsing skor dan `passed=false`, completion pretest berstatus `failed`, launch/resume berdasarkan readiness backend, state terkunci, retry saat readiness gagal dibaca, serta pemisahan remediasi posttest.

## 5. MySQL 8+ migration rehearsal

**BLOCKED — tidak dijalankan.** Docker client 28.3.2 ditemukan, tetapi Docker daemon pipe tidak tersedia dan service `com.docker.service` berstatus `Stopped`. Executable `mysql` dan `mysqld` juga tidak ditemukan pada PATH. Karena tidak ada MySQL 8+ disposable yang dapat dibuktikan sebagai testing, database lain tidak digunakan sebagai pengganti.

Akibatnya, rehearsal data sintetis pre-PHVR-001, penerapan migration pada MySQL 8+, serta verifikasi preservasi data di MySQL belum memiliki hasil PASS.

## 6. Concurrency dua proses

**BLOCKED — tidak dijalankan.** Pengujian dua koneksi/proses dan conflicting concurrent payload mensyaratkan MySQL 8+ disposable. Test idempotency SQLite yang ada tidak diperlakukan sebagai pengganti dan tidak diklaim sebagai bukti concurrency MySQL.

## 7. Bukti legacy transition

`test_fresh_start_preserves_and_supersedes_legacy_active_attempt_with_auditable_provenance` membuktikan:

- fresh attempt memiliki snapshot lengkap dan dapat disubmit;
- legacy attempt tetap `in_progress`, skor tetap `null`, `completed_at` tetap `null`, dan timestamp historis tidak berubah;
- tidak ada snapshot yang dibuat untuk record legacy;
- endpoint questions dan submit legacy mengembalikan 409;
- result legacy tetap dapat dibaca dengan state `legacy_superseded`, provenance `legacy_active_preserved_superseded`, waktu transition, dan ID fresh attempt;
- selector current attempt mengabaikan legacy yang sudah superseded;
- hanya jawaban fresh attempt yang tersimpan.

`test_legacy_transition_and_fresh_snapshot_roll_back_together` membuktikan metadata supersession, fresh attempt, dan snapshot berada dalam transaksi yang sama. Kegagalan terinjeksi setelah transition mengembalikan seluruh perubahan dan membiarkan legacy attempt dalam state awal.

`test_invalid_fresh_start_does_not_transition_legacy_attempt` membuktikan bank soal yang tidak valid tidak menandai legacy attempt sebagai superseded.

## 8. Sisa risiko

- DDL, indeks, preservasi data sintetis, dan row-lock concurrency belum diverifikasi pada MySQL 8+.
- Handoff UI ke WebXR belum diuji end-to-end pada perangkat; unit/state test hanya membuktikan keputusan navigasi.
- Launch tetap memerlukan pemetaan route WebXR lokal untuk module slug yang dikembalikan aplikasi. Eligibility tetap berasal dari backend.
- Full suite masih mempunyai lima failure Web Admin yang sudah ada pada baseline dan berada di luar PHVR-001B.
- `superseded_by_attempt_id` sengaja tidak memakai foreign key agar provenance legacy tidak terhapus melalui cascade/set-null; integritas referensinya bergantung pada kebijakan preservasi attempt.

## 9. Rekomendasi GO/NO-GO PHVR-001

**NO-GO untuk acceptance final saat ini.** Implementasi Flutter dan legacy transition siap direview, targeted regression lulus, dan tidak ada failure full-suite baru. Acceptance final tetap tertahan sampai MySQL 8+ disposable berhasil menjalankan migration rehearsal serta concurrency dua proses, termasuk conflicting payload.

## 10. Rollback note

Belum ada deployment atau migration yang dijalankan di luar database SQLite in-memory test. Untuk review lokal, rollback kode dilakukan dengan tidak menerapkan patch selektif. Jika migration ini kelak sudah diterapkan pada lingkungan disposable, rollback schema akan menghapus dua kolom provenance dan indeksnya; langkah itu tidak boleh dijalankan pada database nyata tanpa keputusan preservasi data karena metadata transition akan hilang. Rollback aplikasi yang aman setelah deployment harus mempertahankan kolom aditif tersebut sampai versi lama dipastikan tidak menulis atau membaca lifecycle attempt yang baru.

## 11. Preservasi working tree lama

Aggregate SHA-256 sebelum dan sesudah PHVR-001B tetap identik:

| Working tree | Dirty files | Aggregate SHA-256 |
|---|---:|---|
| Laravel lama `E:/Flutter/pharmvrpro/backend` | 63 | `545E1D716A960149ADD767BDF311EE372091E6A83BC244B9420B7994B5000A0F` |
| Flutter lama `E:/Flutter/pharmvrpro` (mengecualikan `.worktrees/`) | 26 | `85D7405C4622981E542C609F22456D88B64BB287597FDCFA59EC2C73FD59B0C8` |
| WebXR `E:/Flutter/VRXR` | 5 | `5C2FC477DD36858E61E7947EEE17485154BFFF0AACAB898F01B2FD8C893A0D14` |

Tidak ada commit, push, merge, tag, deploy, akses database nyata, atau reset pada working tree lama.
