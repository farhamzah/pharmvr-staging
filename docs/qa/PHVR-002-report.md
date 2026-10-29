# PHVR-002 — VR Session & Completion Integrity

Tanggal pemeriksaan: 10 September 2026. Status: **GO untuk review code-level terbatas**, **NO-GO untuk release/acceptance produksi menyeluruh** sampai gate integrasi dan MySQL selesai. Tidak ada commit baru, push, merge, tag, deploy, koneksi database nyata, atau migration non-test.

## 1. Ringkasan dan baseline

WebXR dan headset sekarang memakai `VrSessionIntegrityService` untuk evidence dan completion. Backend mengunci session, menghitung bukti required step unik, menolak completion tidak lengkap, lalu menyimpan hasil resmi dan membuka journey/posttest dalam satu transaksi. Retry step mempertahankan evidence pertama; retry finish mengembalikan hasil final yang tersimpan. WebXR mempertahankan sesi saat backend menolak/tidak mengonfirmasi finish dan tidak lagi membuat score/count pengganti.

| Repository | Base/HEAD (tidak dibuat commit baru) | Worktree | Branch |
|---|---|---|---|
| Laravel | `941a033c55152e219b9dfdcf6c7327a2fa08c7a4` | `E:/Flutter/pharmvrpro/.worktrees/phvr-002-laravel` | `codex/phvr-002-vr-session-integrity` |
| WebXR | `768d48740586233536c5797f71dc51994480bddd` | `E:/Flutter/pharmvrpro/.worktrees/phvr-002-webxr` | `codex/phvr-002-vr-session-integrity` |

Panduan `E:/Flutter/AGENTS.md` dibaca. Lintas area dibatasi pada kontrak VR Laravel–WebXR yang diminta. Flutter, Web Admin, Research Mode, VIRA, materi, seed/rule penelitian, passing grade, dan desain scene tidak diubah. Penyesuaian report API hanya mencegah telemetry menggantikan official score NULL; certificate policy tetap.

Working tree lama: backend 63, Flutter 26 (di luar `.worktrees`), WebXR 5 file berubah. Jumlah dan hash agregat file tersebut sama dengan pemeriksaan awal; bukti `evidence/working-tree-preservation.json`. Lima overlay WebXR yang tetap MUST PRESERVE: `src/components/coating/props/CoatingMachines.tsx`, `src/components/mixing/MixingMachine.tsx`, `src/scenes/CoatingRoomScene.tsx`, `src/scenes/FinalMixingRoomScene.tsx`, `src/stores/useMixingStore.ts`. Tidak ada overlay pada dua service WebXR yang diedit.

## 2. Audit terarah: alur lama vs baru

| Bagian / bukti file & fungsi | Baseline | PHVR-002 |
|---|---|---|
| `WebxrSessionController::start/current`; WebXR `SessionManager::startSession/resumeActiveSession` | Sanctum user; start menginterupsi sesi active lama; current mengembalikan status, client resume mengosongkan evidence lokal | Start/auth dipertahankan; current menampilkan accepted step unik dan verification flag; resume memulihkan accepted slugs. Tidak mengklaim idempotency/concurrency START VR |
| `VrSessionController::headsetStart/mobileStart/current` | Token device/pairing; headset/mobile menciptakan sesi tanpa scene | Scene explicit atau satu scene active yang tidak ambigu dalam module; active legacy boleh bind hanya bila tidak ambigu. Tidak ada backfill historical. Pairing tidak didesain ulang |
| `WebxrSessionController::stepComplete`; endpoint headset baru `VrSessionController::stepComplete` | WebXR selalu insert score klien; headset tidak punya dedicated step endpoint | Service bersama memeriksa owner/device, scene/module, state, dan slug; lock parent; satu evidence per step pada retry baru; duplicate legacy tetap disimpan |
| `storeEvent/storeMistake`, headset `storeEvent/storeQuizEvent/storeStageResult/storeHintLog/storeUnifiedEvent/updateProgress/interruptSession` | Ada write tanpa lock/final guard; progress headset mengikuti angka klien | Mutasi berada di transaction+lock bersama; final tidak writable; related step harus milik scene jika diberikan. Event/quiz/stage/hint bukan pengganti step evidence. Progress headset dihitung dari required evidence |
| `WebxrSessionController::finish` | Percaya score/duration/count klien; langsung completed; journey exception ditelan | Verifier backend; client summary hanya telemetry; incomplete 422; result immutable setelah sukses |
| `VrSessionController::completeSession` | `final_progress`/100 membuat completed; lanjut heuristic analytics/award/AI | Verifier identik; tidak memanggil heuristic score/award/AI dari completion baru yang belum memiliki official score |
| `VrSessionIntegrityService::syncJourney` (menggantikan dua controller helper) | Journey base/canonical scene berbeda antar transport dan tidak atomik | Base module dan canonical scene module, jika ada, disinkronkan atomik; posttest locked menjadi available, status yang sudah passed dipertahankan |
| `LearningReadinessService::vrStatus/forModule`; `Scene::progressFor` | Status session/progress menjadi sumber readiness | Tidak dirombak; hanya verifier baru memfinalisasi sesi dari dua jalur. Test membuktikan `can_take_posttest=false` sebelum finish dan true sesudah verifikasi |
| `ProductionPathReportController::completionSummary/scoreFromSession` | Fallback score dari completion_summary bila total_score NULL | Untuk sesi verified, official NULL tetap NULL; telemetry tetap tersedia dengan provenance. Perilaku historical tidak ditulis ulang |

```text
WebXR: Sanctum user -> start(playing) -> current/resume
Headset: token perangkat aktif -> start(starting, scene terikat)
                        |
                        v
                 starting / playing
                        |
                 lock session + validasi owner/device/scene/module
                        |
                 step-complete -> evidence unik -> progress berdasarkan required steps
                        |
         finish -> lock + required-step verifier
                    |                     |
              kurang/config kosong     lengkap
                    |                     |
                 422 active           satu transaction:
                 posttest locked      session completed + official facts + journey/posttest
                                          |
                                     retry -> result tersimpan sama

interrupted atau final legacy -> tidak dapat dipaksa completed
final -> step/mistake/hint/event/progress/interruption ditolak
```

## 3. Definisi completion dan score authority

**Official completion:** session dimiliki user/device pemanggil; scene mempunyai module yang sama; state `starting`/`playing`, belum memiliki completed/verified timestamp; required steps diambil dari `SceneStep.is_required` pada waktu finish; semua ID required hadir dalam `vr_step_completions` sesi itu, hanya ID milik scene, dihitung unik. Zero required steps ditolak dengan `vr_required_steps_unconfigured`: tidak ditemukan rule explicit yang membolehkan zero-step completion. `completed=true`, score 100, count 999, event bernama step_completed, dan progress 100 tidak menggantikan evidence tersebut.

Server menyimpan required IDs, completed IDs/slugs, required_count, completed_required_count, missing_required_steps, session/status, verification version/time, duration dari timestamp server, jumlah event mistake tersimpan, score provenance, serta next_scene. `completion_facts_json` merupakan result final yang dikembalikan pada retry; tidak dibangun ulang dari konfigurasi yang kemudian berubah. Seratus persen evidence sebelum finish belum membuat status completed atau membuka posttest.

Required flags, `max_score`, `scoring_weight`, `mistake_penalty`, `validation_rule` ditemukan pada model/migration `SceneStep` dan `database/seeders/SceneSeeder.php`. Namun `VrRuleService::evaluate` sebagian mempercayai client `expected`/`is_correct`, dan `SessionSummaryService::summarize` menggunakan heuristic baseline 100, accuracy/speed 70:30 serta total-steps fallback 10. Itu bukan evaluator tervalidasi untuk seluruh step scene. Tidak dibuat formula baru.

Untuk hasil PHVR-002, `total_score=null`, `rank=null`, `score_provenance=unavailable_no_validated_server_scoring_rule`. Skor 0 klien disimpan tetap 0 di telemetry dan kolom step legacy-compatible, tidak dijumlah menjadi official score. Step response membedakan `score=null` dan `client_score`; mistake penalty dan headset stage score diberi label client telemetry. Payload completion tersimpan di `summary_json.client_completion_telemetry`; device token tidak disalin. Tidak ada analytics/achievement/AI baru yang dibangun dari heuristic tersebut. Source analytics/AI dan data historical tidak diubah.

Ini verifikasi **kelengkapan evidence yang diterima server**, bukan bukti kriptografis gerakan fisik atau kebenaran pedagogis setiap aksi. Client autentik masih dapat mengklaim slug yang sah. Attestation/validator aksi dan skor tervalidasi merupakan pekerjaan terpisah.

## 4. Perubahan schema dan kontrak

Migration aditif `2026_09_10_000001_add_vr_completion_integrity_facts.php`: tiga kolom nullable pada `vr_sessions`: `completion_verified_at` timestamp, `completion_facts_json` JSON, `score_provenance` string(100). Tidak ada unique constraint baru, backfill, penghapusan duplicate, atau perubahan fakta lama. Migration dijalankan hanya oleh RefreshDatabase pada SQLite memory testing. `down()` menolak penghapusan fakta; lihat runbook.

Endpoint baru: `POST /api/v1/vr/headset/sessions/{session}/step-complete`, device token seperti auth lama, payload `step_slug`, `time_seconds`, optional `score`, `mistakes_count`, `metadata`. Scene start optional `scene_slug`; diperlukan jika module punya lebih dari satu active scene. Client headset lama yang hanya mengirim final_progress belum kompatibel untuk successful completion.

Finish WebXR dan headset mengembalikan envelope API yang sama dengan `completion_verified=true`, `status/session_status=completed`, official facts dan provenance. Tidak ada `analytics_summary` heuristic pada headset baru. WebXR hanya membersihkan state setelah response success, status completed, verification true, dan session_id cocok. Error 422 dipropagasikan beserta `errors.missing_required_steps`; local-dev mengembalikan `official_completion=false` dan tidak disimpan sebagai hasil resmi.

## 5. File changed

Laravel (paths relatif repository; semua raw files terdapat dalam ZIP):

- `app/Exceptions/VrIntegrityException.php` (baru): error kontrak terstruktur.
- `app/Services/VrSessionIntegrityService.php` (baru): lock/evidence/verifier/finalization/journey bersama.
- `app/Http/Controllers/Api/V1/Vr/WebxrSessionController.php`: delegasi, final write guard, current evidence, provenance.
- `app/Http/Controllers/Api/V1/Vr/VrSessionController.php`: delegasi headset, binding scene, dedicated evidence, progress telemetry.
- `app/Http/Controllers/Api/V1/Vr/ProductionPathReportController.php`: cegah fallback official NULL ke client score; provenance.
- `app/Models/VrSession.php`: fillable/casts fakta baru.
- `routes/api.php`: endpoint headset step-complete.
- `database/migrations/2026_09_10_000001_add_vr_completion_integrity_facts.php` (baru).
- `tests/Feature/Api/V1/Vr/VrSessionIntegrityTest.php` (baru): 23 test integrity/contract.
- `tests/Feature/Api/V1/Vr/VrPhase4Test.php`: fixture scene/evidence sintetis; angka progress palsu tidak lagi diharapkan menjadi progres resmi.
- `tests/Feature/Api/V1/Analytics/AnalyticsTest.php`: expectation completion baru tidak menghasilkan heuristic score/side effects; test read historical tetap.
- `docs/qa/PHVR-002-report.md`, `docs/qa/PHVR-002-mysql-disposable-spec.md`, `docs/qa/PHVR-002-rollback-runbook.md` (baru).

WebXR:

- `src/services/SessionManager.ts`: zero/count, queue acknowledgement, resume, error/retry, official cleanup, lindungi sesi lain dari response tertunda.
- `src/services/api/apiClient.ts`: `ApiRequestError` mempertahankan status/details kontrak.
- `tests/session-integrity.test.mjs` (baru): Node built-in test + TypeScript dependency yang sudah terkunci, adapter memory tanpa HTTP.

## 6. Pengujian yang benar-benar dijalankan

Isolasi dibuktikan oleh `tools/phvr-test.php`, `tests/Support/TestDatabaseGuard.php`, dan `tests/TestCase.php`: tidak ada `.env`/`.env.testing`/config cache, APP_ENV testing, SQLite `:memory:`, cache/session/mail array, queue sync, serta resolved/established DB diperiksa sebelum migrasi test. Laravel mencegah stray HTTP. Bukti `evidence/isolation.json`. Dependency disalin dari cache lokal dengan isi lock sama (normalisasi CRLF), tidak install/update. Runtime PHP 8.2.12, PHPUnit 11.5.55, Node 22.16.0, npm 10.9.2, Vite 5.4.21.

| Perintah (cwd repository masing-masing) | Hasil |
|---|---|
| Baseline `php tools/phvr-test.php --log-junit ../phvr-002-review/evidence/laravel-baseline.xml` | 233 tests, 1510 assertions, 5 failures baseline; exit 1 |
| Patch `php tools/phvr-test.php --filter 'VrSessionIntegrityTest\|VrPhase4Test\|AssessmentIntegrityTest\|HygieneGateTest\|AnalyticsTest\|ProductionPathCertificateTest' --log-junit ../phvr-002-review/evidence/laravel-targeted.xml` (gunakan `|` tanpa backslash di shell) | **83 tests, 729 assertions, 0 failures; exit 0** |
| Patch `php tools/phvr-test.php --log-junit ../phvr-002-review/evidence/laravel-patch-full.xml` | 256 tests, 1686 assertions, 5 failures yang sama; exit 1 |
| Baseline dan patch `npm.cmd run build` | **PASS**, TypeScript + Vite build; warning circular chunks yang sama pada baseline; build artifact tidak dimasukkan ZIP |
| `node --test tests/session-integrity.test.mjs` | **14 tests PASS**, 0 failure; tidak ada HTTP nyata |
| `git diff --check` masing-masing worktree | PASS; tidak ada whitespace error pada final delta |
| Pemeriksaan Docker (CLI/context/info) | BLOCKED: daemon named pipe tidak tersedia; tidak ada validasi MySQL/concurrency server |

Full suite **bukan PASS**. Lima failure identik secara nama/kategori: `VrSceneContentWebAdminTest::test_web_admin_rejects_invalid_json_payload`; `VrSceneLayoutWebAdminTest::{test_web_admin_rejects_invalid_json_payload,test_web_admin_rejects_duplicate_component_ids,test_web_admin_rejects_unknown_component_type,test_unauthenticated_users_cannot_access_admin_ui}`. Expected redirect masih menerima 500. Tidak diperbaiki. Ada 44 PHPUnit deprecations pada baseline maupun patch. JUnit/text log dan machine comparison disertakan.

Percobaan awal runner/build saat penyalinan dependency belum selesai gagal sebelum test/build berjalan; diselesaikan tanpa update dependency. Test baru sempat mengungkap ketidaksesuaian enum fixture dan snapshot attribute fixture; fixture diperbaiki. Regresi lama completion/analytics diperbarui sesuai kontrak baru, bukan menghapus assertion integrity. Tabel di atas adalah eksekusi final setelah koreksi.

## 7. Bukti penerimaan inti

| Kebutuhan | Test/bukti |
|---|---|
| Step asing ditolak | `test_foreign_step_is_rejected_without_evidence`, `test_foreign_mistake_and_hint_steps_are_rejected` |
| Step retry satu evidence/progress | `test_repeated_step_preserves_first_evidence_and_unique_progress`: ID/kolom evidence sama, 1 row + 1 event, progress 50 |
| Incomplete tidak membuka posttest | `test_incomplete_evidence_cannot_complete_or_unlock_posttest`, `test_forged_client_completion_does_not_override_server_facts`; sesudah 2/2 evidence readiness masih false sampai finish |
| Complete atomik & rollback | `test_all_required_steps_finalize_and_unlock_only_on_finish`; `test_failure_after_journey_write_rolls_back_entire_finalization` inject exception setelah parent syncJourney |
| 0 bukan 100 | `test_zero_is_preserved_as_telemetry_and_never_becomes_official_100`; WebXR test pertama memeriksa payload score/count 0; report test tidak fallback ke client100 |
| Finish retry/conflict immutable | `test_repeated_and_conflicting_finish_return_exact_same_result`: official response, seluruh atribut session dan progress sama setelah time advance/retry konflik |
| Final tidak writable | WebXR final step/mistake/event; headset final hint/event/quiz/stage; interrupted dan final legacy tidak direklasifikasi |
| Ownership/device/scene | wrong-user, device-owner mismatch, scene/module mismatch, ambiguous legacy/start binding tests |
| Current/resume | backend mengembalikan accepted unique slugs; Node resume memulihkan accepted steps tanpa completion |
| Duplicate legacy | tiga row tetap ada; dua unique required facts; optional/foreign legacy rows tidak menggantikan required steps |
| WebXR failure state | HTTP error, success=false, queued, absent verification, wrong-session response mempertahankan sesi; hanya confirmed result membersihkan |
| Queue/race client | evidence ditunggu sebelum snapshot; satu request finish untuk pemanggil bersamaan; delayed evidence/result tidak menimpa state sesi baru. Ini bukan test concurrency database |

## 8. Batasan, risiko, dan tindak lanjut

1. **MySQL migration/row-lock concurrency belum divalidasi.** PHVR-001C tidak dikerjakan; spesifikasi PHVR-002 terpisah disertakan. Tidak ada klaim dua proses MySQL PASS.
2. **Integrasi scene/headset belum end-to-end.** Baseline beberapa scene mengirim generic event `step_completed` (mis. Coating/FinalMixing), sedangkan yang lain memakai `trackStepComplete`; slug frontend dan required rules server belum terbukti selaras untuk seluruh scene. PHVR-002 tidak mengubah materi/rule atau mengonversi event generik menjadi bukti resmi secara diam-diam. Scene tanpa evidence/rule yang cukup akan fail closed. File overlay Coating/FinalMixing tidak disentuh. Perlu tugas rekonsiliasi kontrak evidence dengan PM sebelum release.
3. Sebagian caller scene lama mengabaikan return value finish dan dapat berpindah UI secara lokal; SessionManager sekarang tetap menyimpan sesi dan backend tetap menolak completion/posttest yang tidak sah. Integrasi tampilan error per scene (terutama file overlay) belum divalidasi dengan headset fisik/browser E2E. Tidak ada redesign scene dalam tugas ini.
4. **Skor resmi unavailable** sampai rule/evaluator tervalidasi. Headset consumer yang mengharapkan analytics_summary numerik/award/AI otomatis harus menangani kontrak baru. Telemetry dan historical analytics tetap ada; tidak ada rekalkulasi.
5. Historical completed sessions/progress tetap dibaca sebagai legacy oleh reader lama; tidak diberikan verified timestamp palsu dan tidak direklasifikasi. Policy penanganan eligibility historical memerlukan keputusan terpisah. Verifier baru menjaga finalisasi dari dua jalur yang diperbaiki.
6. Start headset/mobile masih memakai perilaku eligibility baseline (termasuk pemeriksaan passed di mobileStart dan start langsung via device); PHVR-002 menyatukan completion, tidak merombak start authorization/pairing atau progress engine. START idempotency VR, perubahan rule ketika sesi berlangsung, dan lintas-sesi concurrency masih perlu acceptance tersendiri.
7. Hasil ini tidak membuktikan interaksi fisik atau kebenaran instrumen. Generic telemetry bukan official evidence; backend memverifikasi membership/uniqueness/completeness sebagaimana scope yang diminta.

Rekomendasi: **GO review PM code-level untuk enforcement completion/evidence PHVR-002** karena test kontrak terkait lulus dan tidak ada failure full-suite baru. **NO-GO release** sampai disposable MySQL serta kontrak evidence/consumer headset dan scene terkait diverifikasi. Rollback aplikasi/schema harus mengikuti `PHVR-002-rollback-runbook.md`; jangan membuka ulang jalur finish baseline terhadap traffic aktif.

## 9. Paket review

`PHVR-002-review.zip` berisi raw changed/new files kedua repository, full patch dan tracked patch per repo dari base di atas, laporan, runbook, spesifikasi MySQL, serta bukti pengujian final. Manifest mendata path/ukuran/SHA-256 setiap payload. `MANIFEST.sha256` adalah hash atas byte `MANIFEST.json` (tidak memakai definisi hash self-referential). Hash ZIP berada di sidecar `PHVR-002-review.zip.sha256`; hasil validasi disimpan di `archive-verification.json` di luar ZIP agar tidak membentuk hash cycle.

Paket adalah delta kumulatif PHVR-002 terhadap checkpoint yang diminta; tidak menyertakan ulang seluruh PHVR-001 atau overlay working tree lama. Tidak menyertakan `.env`, token/kredensial nyata, database, data pengguna, vendor/node_modules, build/dist, storage, atau `.git`. Tidak dibuat checkpoint commit karena opsional; perubahan tetap tersedia untuk review pada worktree terisolasi.
