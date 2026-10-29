# PHVR-001 — Assessment Integrity per Attempt

Tanggal pelaksanaan: 7–8 September 2026  
Status: **IMPLEMENTED AND REVIEWABLE; CONDITIONAL NO-GO FOR ACCEPTANCE/MERGE** karena uji rebutan dua proses pada MySQL disposable belum dapat dijalankan. Tidak ada commit, push, merge, tag, migration non-test, akses data nyata, atau deployment.

## 1. Baseline dan isolasi

| Item | Nilai terverifikasi |
|---|---|
| Repository sumber Laravel | `E:\Flutter\pharmvrpro\backend` |
| Repository kerja baru | `E:\Flutter\pharmvrpro\.worktrees\phvr-001-laravel` |
| Branch kerja | `codex/phvr-001-assessment-integrity` |
| Base/HEAD | `2cd468f33f79155383d697596f534724d500d7f8` |
| Remote acuan | `farhamzah/pharmvr-laravel` (remote yang sudah tersedia) |
| Flutter/Admin acuan kontrak | commit `9df6ca474212a7b839a3536785ade6da18da8b16` tersedia; HEAD checkout juga sama |
| WebXR acuan | commit `768d48740586233536c5797f71dc51994480bddd` tersedia; HEAD checkout juga sama |

Worktree sumber Laravel berada pada `main` dan SHA yang sama. Sebelum worktree baru dibuat, sumber memiliki 39 tracked changes dan 24 untracked paths. Setelah implementasi, jumlahnya tetap 39 dan 24 serta HEAD tetap sama. Tidak ada stash/reset/clean/revert atau penulisan source pada worktree lama. Git Flutter pada akhir pemeriksaan memiliki 21 tracked changes lama dan enam untracked entries; satu entry baru adalah `.worktrees/`, yaitu lokasi checkout terisolasi ini, bukan perubahan source Flutter. WebXR memiliki lima tracked changes lama dan tidak ditulis oleh tugas ini. Semua perubahan lokal lama berstatus **MUST PRESERVE**.

Kontrak Flutter dibaca dari objek commit yang ditetapkan, bukan dari overlay lokal. Parser committed mengharapkan `question_number`, `selected_option_id`, dan `option_label`; respons snapshot mempertahankan field itu dan tetap memakai ID soal/opsi asal.

## 2. Runtime dan dependency

| Komponen | Versi/keadaan aktual |
|---|---|
| PHP CLI | 8.2.12 |
| Composer | 2.9.1 |
| Laravel (lockfile) | 12.53.0 |
| PHPUnit | 11.5.55 |
| SQLite library | 3.39.2 |
| Node/npm (hanya inventarisasi) | 22.16.0 / 10.9.2 |

`composer install --no-interaction --prefer-dist` memakai lockfile dan mengekstrak 124 paket tanpa update/removal, tetapi proses berhenti setelah menggantung pada `Generating optimized autoload files`; proses dihentikan dan berakhir exit 1. `composer dump-autoload --no-scripts --no-plugins --no-interaction` kemudian berhasil exit 0. Perubahan sementara pada opsi optimize-autoloader dikembalikan; `composer.json` dan `composer.lock` tidak memiliki diff. Script `composer setup`, update dependency, dan npm install tidak dijalankan.

## 3. Implementasi

### Snapshot dan schema

Migration aditif menambah pada `assessment_attempts`:

- `snapshot_version` nullable;
- `snapshot_status` nullable dan terindeks;
- `scoring_config_json` nullable, berisi jumlah soal, passing score, formula, tipe, dan durasi efektif saat start;
- `submission_fingerprint` nullable untuk retry identik.

Tabel baru `assessment_question_snapshots` menyimpan attempt, ID soal asal, posisi, teks, image URL bila tersedia, difficulty, explanation, dan JSON opsi yang memuat ID asal, label, teks, serta kunci server. FK hanya menuju attempt dengan cascade saat attempt sengaja dihapus. ID asal soal/opsi sengaja tidak menjadi FK agar edit/penghapusan bank soal tidak menghapus bukti historis. Constraint unik per attempt+soal asal dan attempt+posisi hanya berlaku pada tabel baru, sehingga tidak memaksa pembersihan data lama.

### Start, delivery, dan resume

`AssessmentService::startAttempt()` mengunci row assessment, menolak assessment inactive, jumlah konfigurasi nol, jumlah soal tidak cukup, soal tanpa opsi, dan soal yang tidak memiliki tepat satu jawaban benar. Attempt dan seluruh snapshot dibuat dalam satu transaction. Randomisasi soal/opsi dilakukan sekali dan posisi hasilnya disimpan.

Endpoint utama read/resume mengambil snapshot milik attempt dan tidak lagi membaca bank soal live. Payload peserta tetap memakai original `question_id`/`option_id`; `is_correct`, kunci, dan explanation tidak dikirim saat pengerjaan. Endpoint delivery alternatif tetap read-only/preview, hanya menerima assessment active, ditandai `delivery_mode=preview_only` dan `can_submit=false`, serta tidak memiliki jalur submit/nilai sendiri.

### Validasi, scoring, dan transaction

`SubmitAssessmentRequest` memvalidasi bentuk/integer/duplikasi tanpa memakai `exists` global sebagai bukti keanggotaan. Service kemudian, di dalam transaction dan setelah `lockForUpdate()` attempt:

1. memeriksa ulang status;
2. menangani retry identik melalui fingerprint;
3. menolak attempt legacy aktif tanpa snapshot;
4. memvalidasi setiap soal berada dalam snapshot dan opsi berada pada soal snapshot tersebut;
5. memvalidasi seluruh payload sebelum satu pun jawaban ditulis;
6. menghitung numerator, denominator, persentase bulat, dan passing result dari snapshot;
7. menyimpan jawaban, finalisasi attempt, dan sinkronisasi progress dalam transaction yang sama.

Retry identik mengembalikan hasil resmi tanpa row jawaban tambahan. Retry berbeda setelah finalisasi menghasilkan HTTP 409. Payload bebas seperti `user_id`, `assessment_id`, `score`, `passed`, `status`, `research_attempt_id`, dan `practice_mode` tidak menentukan data resmi.

Kebijakan jawaban kosong dipertahankan: array kosong ditolak seperti perilaku `required` Laravel sebelumnya; payload parsial non-kosong tetap diterima karena tidak ada dasar untuk mewajibkan semua soal. Denominator tetap jumlah soal snapshot dan soal tidak dijawab dihitung sebagai tidak benar. Respons hasil menambah `answered_count` dan menghitung `correct_count` langsung dari jawaban+snapshot agar tidak kehilangan numerator akibat pembulatan persentase.

### Progress, Admin, dan legacy

Pretest yang selesai dengan nilai gagal tetap menyimpan `pre_test_status=failed` dan `vr_status=available`. `LearningReadinessService` kini memakai keputusan resmi `attempt.passed` dan tidak membandingkan ulang nilai lama dengan passing grade bank yang mungkin sudah berubah.

Detail/summary Admin memakai snapshot untuk teks, opsi, kunci, explanation, dan passing score attempt baru. Penggantian opsi lewat Admin API dan Blade, perubahan passing grade, penonaktifan, serta penghapusan soal sumber tidak mengubah snapshot, jawaban, nilai, atau hasil attempt yang diuji.

Attempt legacy selesai tetap dibaca dengan nilai tersimpan dan provenance `legacy_record`; tidak dihitung ulang dan tidak dibuatkan snapshot palsu. Attempt legacy aktif tanpa provenance menghasilkan HTTP 409 dan tetap utuh. Resolusi operasional untuk attempt aktif seperti ini wajib ditentukan sebelum rilis; implementasi ini tidak mereset atau menghabiskan retake.

ResearchStudy/Participant/Attempt, practice/research mode, passing grade, materi, instrumen, VR completion, fallback skor VR, certificate, dan progress engine lintas perangkat tidak diubah.

## 4. File diubah/dibuat

### Tracked modified

- `app/Http/Controllers/Admin/Api/AdminAttemptController.php`
- `app/Http/Controllers/Api/AssessmentDeliveryController.php`
- `app/Http/Controllers/Api/V1/Assessment/AssessmentController.php`
- `app/Http/Requests/Api/V1/Assessment/SubmitAssessmentRequest.php`
- `app/Http/Resources/Api/V1/Assessment/AttemptResource.php`
- `app/Models/AssessmentAttempt.php`
- `app/Services/AssessmentService.php`
- `app/Services/LearningReadinessService.php`
- `tests/TestCase.php`

### New

- `app/Exceptions/AssessmentIntegrityException.php`
- `app/Models/AssessmentQuestionSnapshot.php`
- `database/migrations/2026_09_07_000001_add_assessment_attempt_snapshots.php`
- `tests/Feature/Api/V1/Assessment/AssessmentIntegrityTest.php`
- `tests/Support/TestDatabaseGuard.php`
- `tests/Unit/TestDatabaseGuardTest.php`
- `docs/qa/PHVR-001-report.md`

## 5. Bukti isolasi test

`tests/TestCase.php::setUp()` menjalankan `TestDatabaseGuard` sebelum `parent::setUp()`, sehingga guard berjalan sebelum Laravel boot dan sebelum `RefreshDatabase` dapat memanggil migration. Guard hanya mengizinkan kombinasi literal:

- `APP_ENV=testing`;
- `DB_CONNECTION=sqlite`;
- `DB_DATABASE=:memory:`;
- `DB_URL` kosong;
- tidak ada variabel tambahan `DB_*_URL` yang berisi nilai.

Unit test murni membuktikan konfigurasi aman diterima dan lima konfigurasi palsu ditolak: environment non-testing, SQLite persisten, MySQL, `DB_URL`, dan URL database tambahan. Tidak ada koneksi database nyata pada test guard. `phpunit.xml` juga memakai cache/session/mail array, queue sync, dan SQLite memory. Tidak ada `.env` atau cached config `bootstrap/cache/config.php` pada worktree.

## 6. Pengujian yang benar-benar dijalankan

| Kelompok/perintah | Exit | Hasil |
|---|---:|---|
| `php vendor/bin/phpunit tests/Unit/TestDatabaseGuardTest.php` | 0 | PASS — 6 tests, 11 assertions; dijalankan sebelum feature migration |
| `php artisan test --filter=HygieneGateTest` sebelum implementasi inti | 0 | PASS — 53 assertions, 2 runner warnings; pembanding terarah baseline |
| `php vendor/bin/phpunit tests/Unit/TestDatabaseGuardTest.php tests/Feature/Api/V1/Assessment/AssessmentIntegrityTest.php` | 0 | PASS — 15 tests, 151 assertions pada iterasi akhir sebelum perluasan regression |
| `php vendor/bin/phpunit tests/Unit/TestDatabaseGuardTest.php tests/Feature/Api/V1/Assessment/AssessmentIntegrityTest.php tests/Feature/Api/V1/Admin/AdminAssessmentsQuestionsManagementTest.php tests/Feature/Api/V1/Admin/AdminAttemptsScoresMonitoringTest.php tests/Feature/Api/V1/Vr/HygieneGateTest.php` | 0 | PASS — **39 tests, 349 assertions** pada source akhir |
| `php vendor/bin/phpunit --no-output --log-junit storage/framework/testing/phvr001-full-suite.xml` | 1 | FAIL — 196 tests, 1210 assertions, 19 errors, 4 failures, 0 skipped |
| `composer validate --no-check-publish` | 0 | PASS |
| `php vendor/bin/pint --test` untuk enam file baru | 0 | PASS — 6 files |
| `php vendor/bin/pint --test` untuk 14 file baru/tersentuh | 1 | 8 legacy-file style issues; pemeriksaan tidak menulis file |
| `php -l` untuk seluruh file PHP baru/diubah | 0 | PASS |
| `git diff --check` | 0 | PASS |

Full suite gagal hanya pada kelompok di luar assessment target: 18 case Web Admin VR layout/content (APP_KEY testing/build Vite tidak tersedia), satu ExampleTest dengan APP_KEY, dan empat AiAvatarVrIntegrationTest karena konfigurasi Gemini null. Tidak ada failure/error dari test PHVR-001 atau tiga suite regresi terkait. Karena full suite baseline belum dijalankan sebelum patch, masalah itu tidak diklaim secara formal sebagai kegagalan baseline; bukti yang ada menunjukkan ketergantungan test environment/unrelated component, bukan failure pada jalur yang diubah. File JUnit berada di storage ignored dan tidak dimasukkan ke arsip.

Pint pada file lama melaporkan format lama seperti spacing/alignment/docblock di seluruh file yang disentuh; file baru lulus. Tidak dilakukan reformasi massal karena akan memperbesar diff di luar perubahan fungsional.

### Matriks penerimaan

| Kelompok | Status | Bukti/batas |
|---|---|---|
| Owner start/read-resume/submit/result; pengguna lain ditolak | PASS | Feature HTTP test |
| Soal asing, opsi silang, duplikasi, empty/malformed payload tanpa write | PASS | Feature HTTP + DB assertions |
| Snapshot stabil setelah Admin API/Blade edit, passing-grade change, disable/delete | PASS | Feature HTTP + DB assertions |
| Penggantian/penghapusan opsi tidak menghapus bukti/hasil | PASS | Feature HTTP + DB assertions |
| 0%, 100%, batas 67%, set kosong/invalid, denominator/numerator snapshot | PASS | Service/HTTP tests |
| Tidak bocor key/explanation pada pengerjaan/preview | PASS | Recursive response assertions |
| Retry identik dan retry berbeda | PASS untuk serial retry | Satu row jawaban; timestamp final tetap; 409 untuk payload berbeda |
| Dua proses/koneksi berebut attempt yang sama di MySQL 8+ | **BLOCKED / NOT RUN** | Docker daemon tidak tersedia; tidak ada MySQL disposable/kredensial test yang terbukti aman |
| Rollback kegagalan di tengah submit | PASS | Controlled injected exception; jawaban/result/progress rollback |
| Pretest gagal tetap memenuhi completion gate | PASS | Progress DB + launch-readiness endpoint |
| Legacy completed/active | PASS | Completed readable unchanged; active 409/no reset |
| Kontrak Flutter/Admin dan field research bebas | PASS untuk kontrak HTTP/backend | Parser Flutter committed diperiksa statis; aplikasi Flutter/headset tidak dijalankan |
| Guard menolak target tidak aman; source lama terjaga | PASS | Pure unit tests + status/HEAD before/after |

Pemeriksaan `docker version` gagal karena pipe daemon tidak ada; inventarisasi service/client juga tidak menemukan target MySQL disposable. Sesuai instruksi, tidak ada koneksi alternatif, migration MySQL, atau simulasi serial yang diklaim sebagai bukti concurrency.

## 7. Risiko dan pekerjaan tersisa

1. Jaminan `lockForUpdate()` terhadap dua proses nyata belum dibuktikan pada MySQL 8+. Ini blocker penerimaan penuh PHVR-001.
2. Migration hanya dijalankan oleh `RefreshDatabase` pada SQLite memory. DDL dan waktu lock harus direhearsal pada clone schema MySQL disposable sebelum review merge.
3. Attempt legacy aktif perlu kebijakan transisi eksplisit dari PM/data owner. Saat ini datanya aman tetapi tidak dapat disubmit.
4. Kunci jawaban berada dalam snapshot backend agar scoring historis dapat diverifikasi. Endpoint peserta yang diuji menyaringnya, tetapi akses database/admin tetap harus mengikuti kontrol akses yang berlaku.
5. Endpoint preview alternatif tetap menampilkan bank live dan dapat berbeda dari attempt berikutnya; respons kini menyatakan preview-only dan tidak dapat disubmit. UI yang memakai endpoint itu harus memperlakukannya sebagai preview.
6. Full backend suite belum hijau karena test environment Web Admin/AI di luar scope. Perlu baseline test-environment task terpisah tanpa credentials nyata atau panggilan provider berbayar.

## 8. Rencana penerapan dan rollback untuk review (direvisi PHVR-001A; belum dijalankan)

Penerapan hanya dapat dipertimbangkan setelah blocker MySQL dan keputusan transisi legacy selesai: backup terverifikasi; rehearsal migration pada clone disposable berisi fixture legacy sintetis; deploy migration aditif; deploy aplikasi snapshot-aware; smoke-test start/read/submit/result dengan data sintetis; observasi error 409 legacy dan latency lock; baru kemudian putuskan aktivasi rilis.

Rollback binary ke SHA baseline **tidak aman selama ada attempt captured yang masih aktif**. Binary lama menilai dari bank/config live dan tidak memahami snapshot, sehingga mempertahankan schema saja tidak menjaga perilaku. Runbook operasional harus:

1. mempertahankan seluruh tabel/kolom snapshot dan melarang down migration atau reset;
2. menghentikan sementara write start/submit assessment sebelum memindahkan traffic, tanpa menghapus, memfinalisasi otomatis, atau memakai kesempatan retake;
3. menginventarisasi hanya jumlah/status attempt captured aktif tanpa mengekspor data peserta;
4. memilih binary snapshot-aware yang telah diuji, atau hotfix kompatibilitas yang tetap membaca snapshot; jangan arahkan attempt captured aktif ke submit baseline;
5. menguji kompatibilitas pada clone disposable dan membuka write kembali hanya setelah start/read/submit/result serta progress menggunakan snapshot;
6. bila pemulihan gagal, mempertahankan write quiesced, menyimpan bukti, dan melakukan eskalasi; jangan mengubah attempt menjadi legacy.

Backup/restore drill hanya boleh memakai fixture sintetis pada database disposable. Attempt legacy aktif tetap mendapat 409 sampai PM/data owner menetapkan transisi; tidak ada auto-reset, auto-score, atau konsumsi retake. Tidak ada penerapan atau rollback yang dijalankan dalam PHVR-001/PHVR-001A.

## 9. Keputusan

Patch siap untuk code review dan pengujian integrasi lanjutan. Keputusan merge/release adalah **NO-GO bersyarat** sampai uji concurrency pada MySQL 8+ disposable lulus dan migration direhearsal pada engine target. Flutter/WebXR/headset, produksi, staging, dan data penelitian tetap tidak disentuh.

## 10. Paket hasil

- `artifacts/PHVR-001/PHVR-001-tracked.patch` berisi binary-safe `git diff` untuk seluruh tracked modifications terhadap base SHA. File baru memang tidak tercakup oleh diff tracked ini.
- `artifacts/PHVR-001/PHVR-001-selective.zip` berisi hanya file baru/diubah yang tercantum dalam `artifacts/PHVR-001/manifest.txt`, termasuk migration, model snapshot, guard, test, dan laporan ini.
- Arsip tidak memuat `.env`, secret, credentials, database, data peserta, dependency, cache, log, atau output JUnit.
