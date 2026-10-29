# PHVR-001A — Laporan revisi assessment integrity

Tanggal penyelesaian: 9 September 2026  
Produk: PharmVR v1.0-development  
Keputusan teknis: **siap untuk review PM pada SQLite terisolasi; NO-GO untuk acceptance final/merge/deploy/penelitian karena MySQL disposable dan keputusan transisi legacy masih blocked.**

## 1. Titik kerja dan perlindungan baseline

- Repository: `farhamzah/pharmvr-laravel`, remote `origin` mengarah ke repository tersebut.
- Worktree: `E:\Flutter\pharmvrpro\.worktrees\phvr-001-laravel`.
- Branch: `codex/phvr-001-assessment-integrity`.
- HEAD/base: `2cd468f33f79155383d697596f534724d500d7f8`.
- Overlay PHVR-001 dipertahankan; checkpoint sebelum PHVR-001A ada di `artifacts/PHVR-001A/checkpoint`. SHA-256 ZIP checkpoint adalah `D4BA7CE3831B7229EA04EF206F0F07C5B04195BE6F5656D399EEAA3CDB1C4493`, sama dengan paket yang direview PM.
- Tidak ada commit, stash, reset, clean, revert, push, merge, tag, migration non-test, akses database nyata, atau deployment.

Hash agregat file dirty yang wajib dipertahankan dibandingkan sebelum/sesudah PHVR-001A:

| Working tree lama | Jumlah file | SHA-256 awal | SHA-256 akhir | Hasil |
|---|---:|---|---|---|
| Laravel lama `pharmvrpro/backend` | 63 | `545E1D716A960149ADD767BDF311EE372091E6A83BC244B9420B7994B5000A0F` | sama | MUST PRESERVE terjaga |
| Flutter/admin `pharmvrpro`, mengecualikan `.worktrees` | 26 | `85D7405C4622981E542C609F22456D88B64BB287597FDCFA59EC2C73FD59B0C8` | sama | MUST PRESERVE terjaga |
| WebXR `VRXR` | 5 | `5C2FC477DD36858E61E7947EEE17485154BFFF0AACAB898F01B2FD8C893A0D14` | sama | MUST PRESERVE terjaga |

Agregat dihitung dari baris terurut `relative-path|SHA256-file`, dipisahkan LF. Folder worktree baru dikecualikan dari inventaris Flutter karena merupakan keluaran tugas ini.

## 2. Status R1–R7

| Item | Status | Bukti implementasi dan batas |
|---|---|---|
| R1 konteks attempt | **FIXED pada kode/SQLite; validasi race MySQL BLOCKED** | Migration aditif menyimpan `context_module_id` dan `context_assessment_type`. `AssessmentService::startAttempt` mengunci assessment dan menangkap konteks serta metadata tampilan. `AssessmentConfigurationService::update` memakai transaksi dan lock assessment yang sama, menolak perubahan type/module/scene setelah attempt pertama dengan 409, tetapi mengizinkan perubahan nonstruktural. Submit, progress, readiness, Admin filters/dashboard/report membaca konteks attempt. Tes mencakup pretest, posttest, perubahan sebelum/sesudah attempt, scene mapping, filter, dan snapshot konfigurasi. Overlap Admin-update versus start pada MySQL belum dijalankan. |
| R2 legacy/incomplete | **FIXED** | `AssessmentAttempt::integrityState` membedakan `legacy_unknown`, `captured_incomplete`, dan `captured_complete`. Hasil legacy mempertahankan score/status/ID/timestamp yang tersimpan; total/correct/incorrect/passing key historis tidak dibuat. Admin hanya menampilkan ID jawaban tersimpan dan memisahkan live bank sebagai `current_reference_not_historical_fact`. Snapshot captured yang rusak memberi 409 pada read/submit/result dan tidak fallback atau menulis. |
| R3 rekomendasi pretest | **FIXED pada kontrak backend** | `AttemptResource::recommendation` meminta `LearningReadinessService::recommendationAfterCompletedPretest`. Nilai 0 maupun lulus dapat menuju VR; scene terkunci tetap terkunci; sesi aktif diarahkan resume. Posttest gagal/lulus dan attempt in-progress mempertahankan perilaku masing-masing. |
| R4 runner/guard | **FIXED untuk SQLite memory; MySQL positif BLOCKED** | `tools/phvr-test.php` menjalankan preflight sebelum bootstrap Laravel/Artisan. Guard menolak env file, config cache, `APP_CONFIG_CACHE`, konflik process/`$_ENV`/`$_SERVER`, DB URL/named setting, SQLite file, MySQL, persistent cache/session/queue, dan mail network. Setelah kernel membaca config, `tests/TestCase.php` memeriksa default/effective connection serta connection yang sudah terbentuk sebelum trait test menjalankan migration. `Http::preventStrayRequests()` dan driver array/sync mencegah layanan eksternal. Negative tests memakai callback spy; callback tidak dipanggil ketika guard menolak. |
| R5 rollback | **FIXED sebagai runbook; tidak dieksekusi** | Bagian rollback di `PHVR-001-report.md` direvisi: binary baseline dilarang menerima captured active attempt; write start/submit harus dihentikan sementara atau digunakan hotfix/binary snapshot-aware; schema dan bukti dipertahankan; down/reset/auto-score/auto-final dilarang. |
| R6 cakupan/baseline | **FIXED untuk cakupan yang dapat dijalankan** | Tes menutup randomisasi stabil saat resume, jawaban nol/parsial/full, batas pembulatan, invalid count/bank/options/keys, validasi sebelum write, retry dengan urutan payload dibalik, tiga titik rollback transaksi, auth/no-key leakage, context/report/readiness, legacy/incomplete, posttest dan R4. Baseline dan patch memakai lockfile serta harness sama. Kelima failure full-suite identik pada keduanya. |
| R7 MySQL/legacy transition | **BLOCKED** | Docker CLI ada tetapi daemon tidak tersedia; client/server MySQL tidak ditemukan. Tidak ada target dengan UUID/origin/schema/grants disposable yang dapat diverifikasi. Rehearsal migration MySQL dan uji rebutan dua proses tidak dijalankan. Transisi legacy aktif memerlukan keputusan PM/data owner. |

## 3. R1 — implementasi konteks yang dibekukan

`2026_09_08_000001_add_context_snapshot_to_assessment_attempts.php` hanya menambah dua kolom nullable dan index; tidak melakukan backfill. Attempt lama tetap unknown.

`AssessmentService::startAttempt` dan `AssessmentConfigurationService::update` sama-sama mengambil row lock pada assessment di dalam transaksi. Start menangkap:

- user dari session/backend argument;
- assessment ID dari route/model backend;
- module `module_id`, `assessment_type`, passing score, jumlah soal, judul/slug modul dan judul assessment dari row yang dikunci.

`AssessmentService::submitAttempt` tidak menerima user/module/type/score/status dari klien. Progress menggunakan context attempt. Pembaca langsung yang diperbarui mencakup `AttemptResource`, `AdminAttemptController`, `AdminDashboardSummaryController`, `AdminReportController`, `AdminReportApiController`, `ReportingController`, tiga view laporan, dan `LearningReadinessService`.

Proteksi Admin API mengembalikan 409 untuk type/module/scene mapping sesudah attempt. Form Blade hanya meneruskan field tervalidasi dan menggunakan service transaksi yang sama. Perubahan title, passing score, status, count, time limit, dan randomization tetap dapat diubah untuk attempt berikutnya; attempt yang sudah mulai memakai snapshot lama.

## 4. R2 — kontrak legacy dan snapshot rusak

Kontrak participant untuk legacy selesai tetap memiliki `id`, `assessment_id`, `score`, `passed`, `status`, attempt number, serta timestamps. `assessment_type` dan `module_summary` bernilai null; summary berisi `availability=unavailable`, jumlah record jawaban faktual, waktu tersimpan, serta daftar field yang tidak tersedia. Field total/correct/incorrect/passing tidak dikirim sebagai angka palsu.

Flutter SHA `9df6ca474212a7b839a3536785ade6da18da8b16` diperiksa statis. Parser `AssessmentResult.fromJson` memakai cast nullable dan fallback untuk type, percentage, serta field summary yang tidak ada, sehingga payload legacy ini tidak crash. Ada gap UI yang harus ditangani di tugas Flutter: `assessment_result_screen.dart` masih memilih cabang berdasarkan `isPre && !passed` dan tombolnya hard-code kembali ke intro, sehingga route rekomendasi backend untuk pretest gagal belum selalu diikuti. Tidak ada source Flutter yang diubah pada PHVR-001A.

Admin JSON baru memberi state/provenance eksplisit. Untuk legacy, `answers=[]`, `stored_answers` hanya berisi ID yang tersimpan, dan current bank hanya disajikan sebagai referensi kini. Tes mengubah teks, kunci, passing score, lalu menghapus opsi; score historis tetap dan tidak muncul detail benar/salah hasil rekonstruksi.

## 5. R3 — matriks rekomendasi yang diuji

| Kondisi | Action | Route |
|---|---|---|
| Pretest final score 0, gate lain terbuka | Luncurkan Pelatihan VR | `/vr/launch/{module}` |
| Pretest final lulus, gate lain terbuka | Luncurkan Pelatihan VR | `/vr/launch/{module}` |
| Pretest selesai, scene prasyarat terkunci | Scene terkunci | null |
| Pretest selesai, sesi VR aktif | Lanjutkan Sesi VR | `/vr/sessions/current` |
| Posttest final gagal | Ulangi Assessment | `/assessment-intro` |
| Posttest final lulus | Selesaikan Pelatihan | `/home` |
| Attempt posttest belum final | Lanjutkan Assessment | `/assessment/question/{module}/post` |

Response submit dan result diuji. Aturan passing grade, retake, CPOB, dan penelitian tidak diubah.

## 6. R4 — urutan keselamatan runner

Urutan aktual:

1. PHP memuat Composer autoloader, tanpa bootstrap Laravel.
2. `tools/phvr-test.php` memverifikasi root Git, ketiadaan `.env`/`.env.testing`, ketiadaan cached config, sumber environment, dan nilai aman di `phpunit.xml`.
3. Runner baru memanggil binary PHPUnit langsung; entry point Artisan tidak dipakai.
4. Setiap Laravel test mengulang preflight di `createApplication`, lalu bootstrap kernel.
5. Config Laravel efektif dan semua connection object yang sudah terbentuk diperiksa sebagai SQLite `:memory:`.
6. Baru sesudah itu `RefreshDatabase` boleh menjalankan migration pada database memory.
7. HTTP eksternal diblokir; cache/session/mail array dan queue sync.

Runner sengaja fail-closed untuk seluruh MySQL. Spesifikasi kebutuhan dan skenario overlap ada di `PHVR-001A-mysql-disposable-harness.md`; jalur positif tidak dibuat seolah terverifikasi tanpa instance nyata.

## 7. Pengujian aktual

| Perintah | Exit | Hasil |
|---|---:|---|
| `php tools\phvr-test.php tests\Feature\Api\V1\Assessment\AssessmentIntegrityTest.php tests\Unit\TestDatabaseGuardTest.php --log-junit ...\targeted-junit.xml` | 0 | 47 tests, 269 assertions |
| `php tools\phvr-test.php tests\Feature\Api\V1\Admin\AdminAttemptsScoresMonitoringTest.php tests\Feature\Api\V1\Admin\AdminReportsExportTest.php tests\Feature\Api\V1\Admin\AdminDashboardSummaryTest.php --testdox` | 0 | 24 tests, 177 assertions |
| `php tools\phvr-test.php tests\Feature\Api\V1\Admin\AdminCompletionCertificateManagementTest.php tests\Feature\Api\V1\Vr\HygieneGateTest.php tests\Feature\Api\V1\Vr\VrPhase4Test.php` | 0 | 30 tests, 249 assertions; 18 existing deprecations |
| Baseline detached: `php tools\phvr-test.php --log-junit ...\baseline-full-junit.xml` | 1 | 181 tests, 1.167 assertions, 5 failures, 44 deprecations |
| Patch: `php tools\phvr-test.php --log-junit ...\patch-full-junit.xml` | 1 | 228 tests, 1.436 assertions, 5 failures, 44 deprecations |
| PHP lint seluruh PHP changed/new | 0 | seluruh file tanpa syntax error |
| `composer validate --no-check-publish` | 0 | composer.json valid; dependency tidak diperbarui |
| `git diff --check` | 0 | tidak ada whitespace error |
| Pint `--test` pada 24 file | 1 | 13 file melaporkan style issue; tidak diformat otomatis untuk menghindari churn pada file legacy |
| Docker/MySQL availability probe | 1 | Docker daemon tidak ada; binary MySQL tidak ditemukan |

Full-suite baseline dan patch mempunyai lima failure yang sama:

1. `VrSceneContentWebAdminTest::test_web_admin_rejects_invalid_json_payload`;
2. `VrSceneLayoutWebAdminTest::test_web_admin_rejects_invalid_json_payload`;
3. `VrSceneLayoutWebAdminTest::test_web_admin_rejects_duplicate_component_ids`;
4. `VrSceneLayoutWebAdminTest::test_web_admin_rejects_unknown_component_type`;
5. `VrSceneLayoutWebAdminTest::test_unauthenticated_users_cannot_access_admin_ui`.

Semuanya mengharapkan redirect tetapi menerima HTTP 500 pada baseline dan patch. Ini diklasifikasikan sebagai baseline failure, bukan regresi PHVR-001/001A. Ringkasan JUnit tersanitasi ada di `artifacts/PHVR-001A/evidence/full-suite-comparison.md`; JUnit mentah tidak dimasukkan ke ZIP.

## 8. MySQL dan transisi legacy

**MySQL BLOCKED / NOT RUN.** Satu kebutuhan lingkungan spesifik: instance MySQL 8+ disposable khusus PHVR-001A yang disertai server UUID/origin provisioning, host/port khusus, schema sintetis kosong/clone baseline, user sementara dengan grants hanya pada schema itu, dan masa berlaku pendek. Sesudah identitas serta grants diverifikasi tanpa mencetak password, harness harus menjalankan rehearsal migration dengan fixture legacy sintetis, gagal/retry migration, race start-versus-Admin-update, serta dua proses/koneksi dengan barrier pada satu attempt untuk payload sama dan berbeda.

Tidak ada simulasi request serial atau SQLite yang diklaim sebagai bukti locking MySQL. Engine produksi juga tidak diasumsikan.

Attempt legacy aktif tanpa snapshot tetap 409 dan tidak ditulis. Sebelum rilis, PM/data owner perlu memilih transisi operasional tanpa reset, auto-score, auto-finalize, atau perubahan kesempatan retake. Attempt legacy selesai tetap terbaca sebagai record tersimpan dengan detail historis unknown.

## 9. Runbook rollback

Rollback schema dan rollback perilaku dipisahkan. Schema snapshot harus dipertahankan. Binary baseline tidak boleh menerima traffic start/submit bila terdapat captured active attempt karena binary itu membaca bank live. Sebelum rollback binary, write assessment harus dihentikan sementara; lalu deploy hotfix/binary snapshot-aware yang sudah diuji pada clone disposable. Traffic hanya dibuka setelah compatibility start/read/submit/result/progress lulus. Kegagalan mempertahankan mode quiesced dan bukti; tidak ada down migration, reset, delete, auto-finalize, atau konversi attempt.

Runbook rinci juga telah menggantikan bagian 8 laporan PHVR-001. Tidak ada drill rollback nyata.

## 10. Batas keputusan

Patch menutup temuan kode R1–R4 dan R5/R6 pada pengujian SQLite memory. Acceptance final tetap **NO-GO** sampai MySQL disposable membuktikan migration dan overlap deterministik, keputusan legacy aktif dibuat, dan gap tombol Flutter untuk pretest gagal ditangani pada tugas klien terpisah. Laporan ini tidak menyatakan siap penelitian, tidak memvalidasi instrumen/CPOB, dan tidak menyentuh data peserta.

## 11. Artefak review

Paket selektif memuat seluruh file changed/new kumulatif PHVR-001 + PHVR-001A terhadap base SHA, patch tracked, laporan, spesifikasi harness, runner/test, migration, manifest SHA-256, dan ringkasan JUnit tersanitasi. Paket mengecualikan env, secret, database, data peserta, vendor, node_modules, raw JUnit, dan log aplikasi.

SHA-256 patch tracked: `2F14279B0D0496BCE77AEEFF996E72B58AE60874F65AECEE56624673BB7E8D38`. SHA-256 ZIP disampaikan bersama path artefak karena ZIP tidak dapat memuat hash dirinya sendiri.
