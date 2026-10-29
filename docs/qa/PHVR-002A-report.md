# PHVR-002A — VR Entry, Rule Snapshot & Evidence Contract Closure

Tanggal: 10 September 2026. Laporan implementasi pada worktree PHVR-002 yang sama; tidak mengulang audit arsitektur. **Rekomendasi keseluruhan: NO-GO untuk code-level acceptance PHVR-002.** A–D tertutup pada tingkat kode dan pengujian SQLite; E masih memiliki gap kontrak aktivitas serta overlay yang wajib dipertahankan. MySQL tetap BLOCKED sebagai gate terpisah, bukan diganti simulasi serial.

## 1. Executive summary dan baseline

| Komponen | Worktree terisolasi | HEAD/base | Branch |
|---|---|---|---|
| Laravel | `E:/Flutter/pharmvrpro/.worktrees/phvr-002-laravel` | `941a033c55152e219b9dfdcf6c7327a2fa08c7a4` | `codex/phvr-002-vr-session-integrity` |
| WebXR | `E:/Flutter/pharmvrpro/.worktrees/phvr-002-webxr` | `768d48740586233536c5797f71dc51994480bddd` | `codex/phvr-002-vr-session-integrity` |

Seluruh implementasi PHVR-002 dipertahankan. ZIP ini kumulatif PHVR-002 + PHVR-002A terhadap dua SHA di atas; PHVR-001 sudah berada dalam checkpoint Laravel, bukan patch ulang. Tidak membuat checkpoint commit baru, staging, push, merge, tag atau deploy. Tidak memakai database nyata, memperbarui dependency, mengubah Research Mode/VIRA, materi/soal/instrumen, passing grade, required flag, atau formula official VR scoring.

Backend sekarang menyatukan eligibility WebXR/mobile/headset, capture completion rule server per sesi fresh, memakai accepted evidence yang sama untuk current/resume/verifier, dan serialize START lewat parent user lock. WebXR memakai konfirmasi backend untuk start/finish, merawat accepted evidence pada resume, serta mengirim dedicated evidence dari aktivitas yang dapat dipetakan dengan aman.

Matriks mencakup **13 scene dan 67 required slugs: 53 MATCH, 8 GENERIC_ONLY, 6 MISSING**. Sembilan rule yang belum tertutup terkait Final Mixing/Coating dengan MUST PRESERVE overlay; lima gap lain pada source aman. MATCH menyatakan wiring kontrak pada caller yang disebut, bukan uji headset atau pembuktian aktivitas fisik. Seluruh 11 scene production path tanpa overlay sekarang mengecek success=true DAN completion_verified=true pada caller finish, termasuk shortcut pintu Gowning/Airlock/Production Corridor. Tiga caller finish dalam dua scene overlay masih menunggu rekonsiliasi proposal.

## 2. Current/resume accepted evidence

`app/Services/VrSessionIntegrityService.php::acceptedEvidence()` menjadi satu definisi yang digunakan `evidenceFacts()`, `WebxrSessionController::current/start`, dan `VrSessionController::formatSessionResponse/start`:

- completion harus nonnull completed_at;
- step ID masih milik scene session;
- untuk sesi baru, ID/slug berasal dari snapshot session;
- unique per step resmi; duplicate lama tidak dihapus.

Current tidak lagi memilih diam-diam saat multiple active. Status active dengan final facts juga ditolak 409. Sesi legacy tanpa rule dapat dibaca dengan evidence yang terfilter, tetapi resumable=false dan semua penulisan evidence/finish/start-resume fail closed. Corrupt rule menghasilkan 409, bukan rule baru. Test NULL menggunakan relaksasi schema **hanya dalam SQLite memory fixture** sebab kolom shipping baseline NOT NULL; migration aplikasi tidak membuatnya nullable.

## 3. Snapshot rule dan migration

Migration baru: `database/migrations/2026_09_10_000002_add_vr_session_rule_snapshot.php`, setelah migration 000001 dari PHVR-002. Menambah nullable JSON `completion_rule_snapshot`, string64 `completion_rule_hash`, timestamp `completion_rule_captured_at`. Tidak ada update/backfill/delete data lama. Down menolak penghapusan snapshot.

`VrSessionIntegrityService::captureRule()` menangkap scene ID, module ID, seluruh step IDs/slugs/is_required, required IDs/slugs, versi PHVR-002A/v1 dan timestamp dari server. `ruleFor()` memeriksa relasi dan hash kanonis (object-key order MySQL JSON tidak mengubah hash; list order tetap bermakna). Hash adalah deteksi konsistensi data, bukan attestation aktivitas peserta. Input rule dari klien tidak digunakan. `step()` memetakan slug snapshot ke ID yang masih milik scene; `evidenceFacts()` memverifikasi required snapshot, bukan is_required live. START ulang mengembalikan flags snapshot yang sama; title/order tampilan tetap live dan tidak dipakai sebagai authority completion.

Test membuktikan A+B required tetap memerlukan B sesudah B live optional; kebalikannya sesi lama mengikuti A saja dan sesi fresh mengikuti A+B terbaru. Snapshot yang kehilangan step live tidak diperbaiki diam-diam. Fresh scene tanpa required rule ditolak. Legacy active tetap tersimpan tanpa snapshot palsu; explicit interruption diikuti fresh start menjaga ID/evidence/started_at lama dan tidak mengisinya dengan nilai failed/completed. Historical completion PHVR-002 yang sudah terverifikasi mempertahankan hasil immutable pada retry; completion legacy tidak diklasifikasi ulang.

Migration hanya dijalankan oleh RefreshDatabase pada database testing SQLite memory yang sudah lolos guard. **Incremental legacy-data migration rehearsal MySQL belum dijalankan.**

## 4. Unified launch eligibility

`LearningReadinessService::vrEntryDecision(User, Scene)` adalah keputusan entry bersama yang dipakai `VrSessionStartService::start()`. Assessment canonical scene diprioritaskan atas umbrella module. Student harus memenuhi scene/module active dan existing scene prerequisites; pretest completed cukup tanpa passed=true atau min_score=80. Rule posttest scene sebelumnya tetap berlaku. Peran instructor/admin/dosen/lecturer serta flag bypass yang sah tetap didukung.

WebXR memakai authenticated Sanctum user. Mobile memakai user authenticated dan device owned/online yang sah. Headset memakai token device tervalidasi lalu **device→user**; request actor tidak menggantikan owner. Bila user context tidak ada, 403. Tidak mengarang bypass. Nilai pretest failed=0 dalam fixture dibuktikan tidak berubah setelah start berulang.

SessionManager tidak lagi menduplikasi gate Hygiene/minimum pretest dari cache frontend; request START backend menentukan hasil akhir. Rule akses lain pada UI/scene tetap hanya petunjuk, bukan authority backend.

## 5. START idempotency dan kontrak API

`VrSessionStartService::start()` transaction: lock parent user → lock/validasi device bila ada → keputusan readiness → lock active sessions. Parent user lock mencakup kasus belum ada session. Satu active starting/playing, nonfinal, key user+scene+platform/device sama, dan snapshot valid: return object lama; tidak mengubah timestamp, evidence, snapshot, atau membuat sesi lain. Multiple active/final-state conflict/corrupt snapshot: 409. Final/interrupted tidak menghalangi fresh start yang eligible.

| Entry | Request tambahan / respons |
|---|---|
| POST `/api/v1/vr/webxr/sessions/start` | scene_slug; optional replace_session_id; fresh 201/resume 200; data session_id, resumable, completion_rule, completed_steps, started_at |
| POST `/api/v1/vr/sessions/start` | module_slug/device context existing; optional replace_session_id; session/rule/accepted steps dari service bersama |
| POST `/api/v1/vr/headset/sessions/start` | training_module_id, optional scene_slug, valid device token; optional replace_session_id; owner device dipakai untuk eligibility |
| POST `/api/v1/vr/webxr/sessions/{id}/interrupt` (baru) | authenticated owner, reason wajib; mempertahankan evidence/rule/history dan mencatat interruption aktual |

Active berbeda scene/device/platform memerlukan ID active eksplisit. Fresh creation dan interruption lama commit atomik setelah rule/eligibility sah; gagal membuat fresh tidak menginterrupt lama. WebXR mengirim replace ID ketika pengguna memang berpindah scene dari sesi yang dikenalnya. Unknown active menghasilkan conflict; tidak diambil alih otomatis. Headset/mobile client yang sebelumnya mengandalkan implicit replacement perlu mengirim parameter eksplisit atau melakukan interruption terpisah.

SessionManager coalesces repeated START lokal, menolak race antar dua scene berbeda pada request in-flight, memakai started_at/completed_steps backend, menunggu aktivitas yang masih menanti START sebelum finish, serta retry hanya evidence aktivitas yang benar-benar pernah dicatat tetapi belum diakui backend. Tidak menyintesis missing required steps saat finish. Tests dua Promise membuktikan perilaku antrean klien, **bukan concurrency dua proses database**.

## 6. Scene evidence contract

Matriks lengkap terdapat pada lampiran di bawah dan `PHVR-002A-scene-evidence-contract.md`; JSON yang dapat diaudit ada pada `evidence/scene-evidence-contract.json`. Acuan canonical diverifikasi dari `config/production_path.php` dan method yang benar-benar direturn oleh SceneSeeder. Array seeder lama yang unreachable tidak digunakan; seeder tidak dijalankan pada database.

Mapping baru mempertahankan generic telemetry dan mengirim dedicated requests hanya pada aksi/postcondition yang disebut. Raw-material checklist slugs dan transfer slug diperbaiki; mini-review yang tidak ada pada rule tidak dikirim sebagai step palsu. Granulation dan Warehouse canonical evidence yang sudah ada dipertahankan. Tidak ada perubahan materi/rule untuk memaksa seluruh scene lulus.

Pemeriksaan batch record memerlukan select judul monitor existing; pemeriksaan pressure memerlukan select indikator setelah stabil. Kedua hook tidak mengganti teks/layout materi. Mobile guided shortcut yang melewati inspeksi tersebut tetap gagal finish bila evidence kurang. Beberapa interaksi existing masih berupa checklist/knowledge inspection; validitas simulasi pedagogis dan perangkat belum diuji pada tugas ini.

## 7. Laravel/WebXR tests dan regression

Isolasi terbukti sebelum execution: .env/.env.testing/config cache tidak ada, resolved APP_ENV=testing, DB sqlite :memory:, cache/mail/session array, queue sync, external HTTP prevented. `tools/phvr-test.php` dan guard dalam `tests/TestCase.php` tetap aktif. Tidak ada penggantian target dengan database nyata. Runtime PHP8.2.12/PHPUnit11.5.55 dan Node22.16.0; dependency tidak diinstall/diupdate.

| Test class terarah | Tests | Assertions | Failures |
|---|---:|---:|---:|
| AssessmentIntegrityTest | 26 | 317 | 0 |
| HygieneGateTest | 2 | 53 | 0 |
| VrEntrySnapshotTest | 19 | 111 | 0 |
| VrPhase4Test | 18 | 113 | 0 |
| VrSessionIntegrityTest | 23 | 173 | 0 |

**Targeted backend: 88 tests, 767 assertions, 0 failures.** Termasuk readiness di HygieneGate, VrPhase4, AssessmentIntegrity dan VrSessionIntegrity. WebXR session-integrity + scene-evidence: **29/29 PASS**. Build final `tsc && vite build` PASS. Percobaan awal `npm run build` gagal sebelum compiler karena launcher npm menunjuk global npm-cli.js yang tidak ada; pemanggilan npm CLI lokal eksplisit berhasil. Tidak memperbarui dependency untuk memperbaikinya.

| Full Laravel suite | Tests | Assertions | Failures | Keputusan |
|---|---:|---:|---:|---|
| PHVR-002 reviewed baseline sebelum edit 002A | 256 | 1686 | 5 | Bukan PASS |
| Patch final PHVR-002A | 275 | 1797 | 5 | Bukan PASS; 270 nonfailing tests |

Nama, jenis failure, dan dua baris pertama signature sama pada lima failure: `VrSceneContentWebAdminTest::test_web_admin_rejects_invalid_json_payload`; `VrSceneLayoutWebAdminTest::{test_web_admin_rejects_invalid_json_payload, test_web_admin_rejects_duplicate_component_ids, test_web_admin_rejects_unknown_component_type, test_unauthenticated_users_cannot_access_admin_ui}`. Tidak ada baseline Admin fix dalam patch. Keduanya melaporkan 44 PHPUnit deprecations. Evidence JSON membandingkan signature, bukan hanya jumlah kegagalan.

Run final menjadi dasar rekomendasi. Log intermediate disertakan dan tidak ditandai PASS: initial entry test memiliki tiga kegagalan perbandingan fixture attributes sebelum ekspektasi di-refresh; final 19 entry/snapshot cases lulus. Perintah, exit code, JUnit dan raw output ada di `evidence/commands.md` dan berkas terkait. PHP guard/lint diff checks lulus. Build/unit test tidak menggantikan QA browser/headset atau pengujian semua production-path scene dari awal sampai akhir.

## 8. MySQL status

**BLOCKED.** Docker CLI ada, tetapi probe server pada named pipe lokal ditolak akses; tidak ada versi server/container testing disposable yang bisa diverifikasi. Tidak ada MySQL migration, dua-proses START, step/finish race atau journey locking yang dijalankan. Tidak ada klaim PASS dari simulasi serial/Promise. `PHVR-002A-mysql-disposable-spec.md` memperluas spesifikasi dengan repeated/concurrent START, persistence/canonical hash rule, duplicate step, step-vs-finish, finish identical/conflicting, explicit transitions dan journey locking. PHVR-001C tidak dikerjakan ulang atau digabung.

## 9. Risks / MUST PRESERVE / rollback

- **Blocker E:** Final Mixing dan Coating belum memiliki dedicated evidence lengkap; tiga caller finish di overlay belum memakai strict verification. Proposal diff terpisah hanya bahan rekonsiliasi, tidak diterapkan/tidak diklaim build-tested.
- **Lima gap aktivitas pada source aman:** corridor follow_personnel_path dan check_line_clearance; blister leak_test dan record_blistering; secondary cartoning_setup. Tidak mengubah rule atau memakai generic telemetry/threshold step sebagai bukti pengganti. Satu gap tambahan load_tablets berada pada Coating overlay.
- **MySQL:** row-lock behavior, firstOrCreate journey race, deadlock/retry dan data legacy pada incremental migration belum dibuktikan di engine target. SQLite lulus tidak menutup gate tersebut.
- **Legacy recovery/client compatibility:** legacy active tidak dapat dilanjutkan; perlu explicit interruption dan fresh session. Flutter/headset UI yang belum menangani resumable=false/409/replace_session_id memerlukan QA lanjutan. Flutter tidak diubah pada tugas ini. Live delete/move required step membuat snapshot session fail closed; tidak ada remapping historis otomatis.
- **Pedagogi/perangkat:** dedicated endpoint membuktikan event server-accepted dari client yang sah, bukan anti-cheat/physical attestation. Existing guided shortcuts/knowledge inspections belum mendapat acceptance headset/pedagogis baru. Tidak ada Research Mode/instrument change.
- **Known debt:** lima Web Admin failures dan 44 deprecations dipertahankan.

Kelima MUST PRESERVE files: `CoatingMachines.tsx`, `MixingMachine.tsx`, `CoatingRoomScene.tsx`, `FinalMixingRoomScene.tsx`, `useMixingStore.ts` (path lengkap dalam `proposals/README.md`). Byte hash aggregate tiga old dirty trees cocok sebelum/sesudah: Flutter 26 files, Laravel lama 63 files, WebXR lama 5 files. Protected files di worktree terisolasi tetap cocok content SHA dasar setelah normalisasi checkout CRLF. ZIP PHVR-002 lama juga tidak berubah (SHA `5763481c53a119984c0820efcd7f361abe7740b0f39f0f51209c5773d9fe2b64`).

Rollback note: simpan patch/worktree, jangan reset tree lama atau down/drop kolom integrity. Verifier sebelum 002A membaca live rule sehingga rollback aplikasi yang membuka kembali endpoint tanpa snapshot awareness tidak aman. Pertahankan verifier/fail-closed endpoint sampai patch kompatibel tersedia; detail di `PHVR-002A-rollback-runbook.md`. Tidak ada tindakan rollback/deployment yang dijalankan.

## 10. Files changed (kumulatif PHVR-002 + PHVR-002A)

Daftar berikut berasal dari Git diff dan untracked enumeration; tidak ada file unrelated yang dipilih. PHVR-002 unchanged tetap diarsipkan karena paket kumulatif. Raw source, tests dan docs yang terdaftar disertakan bersama full patch dan tracked-only patch per repository.

### Laravel: 22 raw files

| Path | Working tree | Asal perubahan |
|---|---|---|
| `app/Exceptions/VrIntegrityException.php` | untracked/new | PHVR-002 unchanged |
| `app/Http/Controllers/Api/V1/Vr/ProductionPathReportController.php` | modified tracked | PHVR-002 unchanged |
| `app/Http/Controllers/Api/V1/Vr/VrSessionController.php` | modified tracked | PHVR-002A changed/new |
| `app/Http/Controllers/Api/V1/Vr/WebxrSessionController.php` | modified tracked | PHVR-002A changed/new |
| `app/Models/VrSession.php` | modified tracked | PHVR-002A changed/new |
| `app/Services/LearningReadinessService.php` | modified tracked | PHVR-002A changed/new |
| `app/Services/VrSessionIntegrityService.php` | untracked/new | PHVR-002A changed/new |
| `app/Services/VrSessionStartService.php` | untracked/new | PHVR-002A changed/new |
| `database/migrations/2026_09_10_000001_add_vr_completion_integrity_facts.php` | untracked/new | PHVR-002 unchanged |
| `database/migrations/2026_09_10_000002_add_vr_session_rule_snapshot.php` | untracked/new | PHVR-002A changed/new |
| `docs/qa/PHVR-002-mysql-disposable-spec.md` | untracked/new | PHVR-002A changed/new |
| `docs/qa/PHVR-002-report.md` | untracked/new | PHVR-002 unchanged |
| `docs/qa/PHVR-002-rollback-runbook.md` | untracked/new | PHVR-002 unchanged |
| `docs/qa/PHVR-002A-mysql-disposable-spec.md` | untracked/new | PHVR-002A changed/new |
| `docs/qa/PHVR-002A-report.md` | untracked/new | PHVR-002A changed/new |
| `docs/qa/PHVR-002A-rollback-runbook.md` | untracked/new | PHVR-002A changed/new |
| `docs/qa/PHVR-002A-scene-evidence-contract.md` | untracked/new | PHVR-002A changed/new |
| `routes/api.php` | modified tracked | PHVR-002A changed/new |
| `tests/Feature/Api/V1/Analytics/AnalyticsTest.php` | modified tracked | PHVR-002A changed/new |
| `tests/Feature/Api/V1/Vr/VrEntrySnapshotTest.php` | untracked/new | PHVR-002A changed/new |
| `tests/Feature/Api/V1/Vr/VrPhase4Test.php` | modified tracked | PHVR-002A changed/new |
| `tests/Feature/Api/V1/Vr/VrSessionIntegrityTest.php` | untracked/new | PHVR-002A changed/new |

### WebXR: 22 raw files

| Path | Working tree | Asal perubahan |
|---|---|---|
| `src/components/packing/SecondaryPackingScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/components/weighing/ui/WeighingUI.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/AirlockScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/BlisteringRoomScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/GowningScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/GranulationRoomScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/HygieneScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/ProductionCorridorScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/RawMaterialWarehouseScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/TablettingRoomScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/WarehouseRoomScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/scenes/WeighingRoomScene.tsx` | modified tracked | PHVR-002A changed/new |
| `src/services/SessionManager.ts` | modified tracked | PHVR-002A changed/new |
| `src/services/api/apiClient.ts` | modified tracked | PHVR-002A changed/new |
| `src/services/sceneEvidence.ts` | untracked/new | PHVR-002A changed/new |
| `src/stores/useAirlockStore.ts` | modified tracked | PHVR-002A changed/new |
| `src/stores/useBlisterStore.ts` | modified tracked | PHVR-002A changed/new |
| `src/stores/useGowningStore.ts` | modified tracked | PHVR-002A changed/new |
| `src/stores/useHygieneStore.ts` | modified tracked | PHVR-002A changed/new |
| `src/stores/useSecondaryPackingStore.ts` | modified tracked | PHVR-002A changed/new |
| `tests/scene-evidence.test.mjs` | untracked/new | PHVR-002A changed/new |
| `tests/session-integrity.test.mjs` | untracked/new | PHVR-002A changed/new |

## 11. Selective ZIP / manifest

Paket `PHVR-002A-review.zip`: raw Laravel/WebXR cumulatives, full/tracked patches terhadap SHA baseline, report, matriks, proposal overlay **not applied**, runbook/spec, test logs/JUnit, preservation/isolation/regression evidence, verifier. Tidak memuat .env/secrets, database atau user storage, vendor/node_modules, build/dist, .git, ataupun raw overlay lama.

`MANIFEST.json` mendaftarkan path/byte-count/SHA-256 setiap payload. `MANIFEST.sha256` adalah hash exact bytes manifest; manifest dan sidecar tidak mencantumkan dirinya sendiri agar tidak menciptakan hash sirkular. ZIP SHA ada pada external `PHVR-002A-review.zip.sha256`. `archive-verification.json` menyatakan hasil verifikasi archive hash, manifest self hash, payload dan reverse-check patches. Proposal overlay dipisahkan dari patch aplikasi yang diterapkan.

## 12. GO / NO-GO

**A–D: GO untuk review kode berdasarkan pengujian lokal terisolasi. E: NO-GO; kontrak scene/overlay belum tertutup penuh. MySQL: BLOCKED. Keseluruhan PHVR-002: NO-GO untuk code-level accepted.** PM dapat mereview perubahan backend dan wiring yang aman sekarang; acceptance keseluruhan memerlukan rekonsiliasi sembilan rule overlay/lima aktivitas lain serta regression dan QA terkait. Gate MySQL tetap harus ditutup dengan target disposable dan bukti dua proses nyata, bukan database pengganti.

## Lampiran: matriks lengkap 13 scene / 67 required steps

# PHVR-002A — Scene evidence contract

Cakupan: 13 scene dari `config/production_path.php`, 67 required steps dari `SceneSeeder::canonicalSceneData()`. `getSceneData()` langsung return canonical data; array lama setelah return tidak dijadikan acuan. Seeder tidak dijalankan, database nyata tidak diperiksa.

MATCH berarti caller dedicated dan slug sesuai kontrak canonical pada jalur yang disebut; bukan bukti uji headset end-to-end, keabsahan pedagogis shortcut, atau bukti aktivitas dunia fisik. MISSING berarti aktivitas/ack yang cukup spesifik belum ada. GENERIC_ONLY berarti aktivitas mengirim telemetry umum. MISMATCH pada kolom sebelum berarti slug dedicated lama tidak cocok.

Required flag, materi dan instrumen tidak diubah. Pemeriksaan tekanan dilakukan dengan select indikator existing setelah stabil; pemeriksaan batch record dengan select judul monitor existing. Jalur mobile shortcut yang tidak melakukan kedua interaksi itu tetap akan ditolak backend bila evidence kurang.

| Scene | Required backend slug (lokasi) | WebXR caller / hook | Actual emitted setelah patch | Status | Sebelum | Catatan |
|---|---|---|---|---|---|---|
| hygiene | `handwash_sequence` (database/seeders/SceneSeeder.php:688) | `src/stores/useHygieneStore.ts:32` — `applySanitizer: ()` | dedicated step-complete: handwash_sequence | MATCH | MISSING |  |
| hygiene | `hygiene_check` (database/seeders/SceneSeeder.php:689) | `src/stores/useHygieneStore.ts:33` — `completeApdCheck: ()` | dedicated step-complete: hygiene_check | MATCH | MISSING |  |
| gowning | `wear_hairnet` (database/seeders/SceneSeeder.php:696) | `src/stores/useGowningStore.ts:47` — `wearItem: (item) =>` | dedicated step-complete: wear_hairnet | MATCH | MISSING |  |
| gowning | `wear_mask` (database/seeders/SceneSeeder.php:697) | `src/stores/useGowningStore.ts:47` — `wearItem: (item) =>` | dedicated step-complete: wear_mask | MATCH | MISSING |  |
| gowning | `wear_gown` (database/seeders/SceneSeeder.php:698) | `src/stores/useGowningStore.ts:47` — `wearItem: (item) =>` | dedicated step-complete: wear_gown | MATCH | MISSING |  |
| gowning | `wear_gloves` (database/seeders/SceneSeeder.php:699) | `src/stores/useGowningStore.ts:47` — `wearItem: (item) =>` | dedicated step-complete: wear_gloves | MATCH | MISSING |  |
| gowning | `final_gowning_check` (database/seeders/SceneSeeder.php:700) | `src/stores/useGowningStore.ts:31` — `passQuiz: () =>` | dedicated step-complete: final_gowning_check | MATCH | MISSING |  |
| airlock | `close_outer_door` (database/seeders/SceneSeeder.php:707) | `src/stores/useAirlockStore.ts:30` — `closeDoorIn: () =>` | dedicated step-complete: close_outer_door | MATCH | MISSING |  |
| airlock | `check_pressure` (database/seeders/SceneSeeder.php:708) | `src/scenes/AirlockScene.tsx:333` — `const inspectPressure` | dedicated step-complete: check_pressure | MATCH | MISSING | Select/click indikator existing setelah stabil; bukan otomatis dari tampilan. |
| airlock | `wait_stabilization` (database/seeders/SceneSeeder.php:709) | `src/stores/useAirlockStore.ts:32` — `finishStabilization: () =>` | dedicated step-complete: wait_stabilization | MATCH | MISSING |  |
| airlock | `open_inner_door` (database/seeders/SceneSeeder.php:710) | `src/stores/useAirlockStore.ts:35` — `openDoorOut: () =>` | dedicated step-complete: open_inner_door | MATCH | MISSING |  |
| production_corridor | `identify_zones` (database/seeders/SceneSeeder.php:717) | `src/scenes/ProductionCorridorScene.tsx:90` — `const handleOpenHotspot` | dedicated step-complete: identify_zones | MATCH | GENERIC_ONLY | Inspeksi room_class; telemetry hotspot tetap disimpan. |
| production_corridor | `follow_personnel_path` (database/seeders/SceneSeeder.php:718) | `src/scenes/ProductionCorridorScene.tsx:422` — `{/* Teleport Points along the corridor */}` | TeleportPoint navigation / hotspot_opened(personnel_flow); tidak ada dedicated path completion. | MISSING | MISSING | Membaca hotspot tidak membuktikan navigasi jalur; perlu kontrak aktivitas yang disetujui. |
| production_corridor | `check_line_clearance` (database/seeders/SceneSeeder.php:719) | `src/scenes/ProductionCorridorScene.tsx:90` — `const handleOpenHotspot` | hotspot_opened / inspeksi fasilitas umum; tidak ada acknowledgement line-clearance spesifik. | MISSING | MISSING | Jangan mengganti minimal 10 hotspot menjadi bukti line clearance. |
| production_corridor | `find_emergency_exit` (database/seeders/SceneSeeder.php:720) | `src/scenes/ProductionCorridorScene.tsx:85` — `const completeStep` | dedicated step-complete: find_emergency_exit | MATCH | MISMATCH | Memperbaiki slug emergency_exit menjadi find_emergency_exit. |
| raw_material_warehouse | `raw-material-briefing` (database/seeders/SceneSeeder.php:727) | `src/scenes/RawMaterialWarehouseScene.tsx:97` — `const handleBriefing` | dedicated step-complete: raw-material-briefing | MATCH | MATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-receiving` (database/seeders/SceneSeeder.php:728) | `src/scenes/RawMaterialWarehouseScene.tsx:157` — `const handleProcessAction` | dedicated step-complete: raw-material-receiving | MATCH | MATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-quarantine` (database/seeders/SceneSeeder.php:729) | `src/scenes/RawMaterialWarehouseScene.tsx:157` — `const handleProcessAction` | dedicated step-complete: raw-material-quarantine | MATCH | MATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-qc-sampling` (database/seeders/SceneSeeder.php:730) | `src/scenes/RawMaterialWarehouseScene.tsx:157` — `const handleProcessAction` | dedicated step-complete: raw-material-qc-sampling | MATCH | MATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-release` (database/seeders/SceneSeeder.php:731) | `src/scenes/RawMaterialWarehouseScene.tsx:157` — `const handleProcessAction` | dedicated step-complete: raw-material-release | MATCH | MATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-reject-hold` (database/seeders/SceneSeeder.php:732) | `src/scenes/RawMaterialWarehouseScene.tsx:127` — `const handleChecklist` | dedicated step-complete: raw-material-reject-hold | MATCH | MISMATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-fefo` (database/seeders/SceneSeeder.php:733) | `src/scenes/RawMaterialWarehouseScene.tsx:127` — `const handleChecklist` | dedicated step-complete: raw-material-fefo | MATCH | MISMATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-stock-card` (database/seeders/SceneSeeder.php:734) | `src/scenes/RawMaterialWarehouseScene.tsx:127` — `const handleChecklist` | dedicated step-complete: raw-material-stock-card | MATCH | MISMATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-temp-rh` (database/seeders/SceneSeeder.php:735) | `src/scenes/RawMaterialWarehouseScene.tsx:127` — `const handleChecklist` | dedicated step-complete: raw-material-temp-rh | MATCH | MISMATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| raw_material_warehouse | `raw-material-transfer-weighing` (database/seeders/SceneSeeder.php:736) | `src/scenes/RawMaterialWarehouseScene.tsx:157` — `const handleProcessAction` | dedicated step-complete: raw-material-transfer-weighing | MATCH | MISMATCH | Checklist kontrol spesifik atau process action; mini-review tidak dikirim sebagai slug palsu. |
| weighing | `check_batch_record` (database/seeders/SceneSeeder.php:743) | `src/components/weighing/ui/WeighingUI.tsx:41` — `export const BatchRecordMonitor` | dedicated step-complete: check_batch_record | MATCH | MISSING | Batch record: select judul monitor existing; lainnya setelah state aktivitas valid. |
| weighing | `select_material` (database/seeders/SceneSeeder.php:744) | `src/scenes/WeighingRoomScene.tsx:150` — `if (selectedMaterial) {` | dedicated step-complete: select_material | MATCH | GENERIC_ONLY | Batch record: select judul monitor existing; lainnya setelah state aktivitas valid. |
| weighing | `tare_scale` (database/seeders/SceneSeeder.php:745) | `src/scenes/WeighingRoomScene.tsx:166` — `if (isTared) {` | dedicated step-complete: tare_scale | MATCH | GENERIC_ONLY | Batch record: select judul monitor existing; lainnya setelah state aktivitas valid. |
| weighing | `weigh_material` (database/seeders/SceneSeeder.php:746) | `src/scenes/WeighingRoomScene.tsx:170` — `if (weighingStatus === 'PASS')` | dedicated step-complete: weigh_material | MATCH | GENERIC_ONLY | Batch record: select judul monitor existing; lainnya setelah state aktivitas valid. |
| weighing | `submit_record` (database/seeders/SceneSeeder.php:747) | `src/scenes/WeighingRoomScene.tsx:181` — `if (batchRecordSubmitted) {` | dedicated step-complete: submit_record | MATCH | GENERIC_ONLY | Batch record: select judul monitor existing; lainnya setelah state aktivitas valid. |
| granulation | `line_clearance` (database/seeders/SceneSeeder.php:754) | `src/scenes/GranulationRoomScene.tsx:1682` — `const handleProcessLineClearance` | dedicated step-complete: line_clearance | MATCH | MATCH | Dedicated canonical mapping sudah ada; dipertahankan, hanya finish guard diperketat. |
| granulation | `hsg_process` (database/seeders/SceneSeeder.php:755) | `src/scenes/GranulationRoomScene.tsx:1762` — `const handleProcessWetSieve` | dedicated step-complete: hsg_process | MATCH | MATCH | Dedicated canonical mapping sudah ada; dipertahankan, hanya finish guard diperketat. |
| granulation | `fbd_drying` (database/seeders/SceneSeeder.php:756) | `src/scenes/GranulationRoomScene.tsx:1792` — `const handleProcessCheckLod` | dedicated step-complete: fbd_drying | MATCH | MATCH | Dedicated canonical mapping sudah ada; dipertahankan, hanya finish guard diperketat. |
| granulation | `record_granulation` (database/seeders/SceneSeeder.php:757) | `src/scenes/GranulationRoomScene.tsx:1818` — `const handleProcessIpcBmr` | dedicated step-complete: record_granulation | MATCH | MATCH | Dedicated canonical mapping sudah ada; dipertahankan, hanya finish guard diperketat. |
| final_mixing | `check_material` (database/seeders/SceneSeeder.php:764) | `src/scenes/FinalMixingRoomScene.tsx:544` — `const handleVerifyMaterials` | step_completed(verify_granules / verify_lubricant_glidant) | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; proposal terpisah, belum diterapkan. |
| final_mixing | `load_granules` (database/seeders/SceneSeeder.php:765) | `src/scenes/FinalMixingRoomScene.tsx:560` — `const handleLoadGranules` | final_mixing.process_action(load_dried_granules), checklist_item_completed(dried_granules_loaded) | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; proposal terpisah, belum diterapkan. |
| final_mixing | `add_lubricant` (database/seeders/SceneSeeder.php:766) | `src/scenes/FinalMixingRoomScene.tsx:570` — `const handleAddLubricant` | final_mixing.process_action(add_lubricant / add_glidant), checklist_item_completed | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; proposal terpisah, belum diterapkan. |
| final_mixing | `run_mixing` (database/seeders/SceneSeeder.php:767) | `src/scenes/FinalMixingRoomScene.tsx:608` — `const handleStartMixing` | step_completed(final_mixing_started), mixing_time_checked | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; proposal terpisah, belum diterapkan. |
| final_mixing | `record_mixing` (database/seeders/SceneSeeder.php:768) | `src/scenes/FinalMixingRoomScene.tsx:651` — `const handleCompleteIpcBmr` | step_completed(ipc_bmr), checklist_item_completed(bmr_documentation_completed) | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; proposal terpisah, belum diterapkan. |
| tabletting | `machine_setup` (database/seeders/SceneSeeder.php:775) | `src/scenes/TablettingRoomScene.tsx:933` — `const handleSetCompressionParams` | dedicated step-complete: machine_setup | MATCH | GENERIC_ONLY | trackStepCompleted → tablettingActivityEvidence → dedicated endpoint; generic event tetap telemetry. |
| tabletting | `compression` (database/seeders/SceneSeeder.php:776) | `src/scenes/TablettingRoomScene.tsx:950` — `const handleStartPress` | dedicated step-complete: compression | MATCH | GENERIC_ONLY | trackStepCompleted → tablettingActivityEvidence → dedicated endpoint; generic event tetap telemetry. |
| tabletting | `ipc_check` (database/seeders/SceneSeeder.php:777) | `src/scenes/TablettingRoomScene.tsx:994` — `const handleCompleteIpc` | dedicated step-complete: ipc_check | MATCH | GENERIC_ONLY | trackStepCompleted → tablettingActivityEvidence → dedicated endpoint; generic event tetap telemetry. |
| tabletting | `record_tabletting` (database/seeders/SceneSeeder.php:778) | `src/scenes/TablettingRoomScene.tsx:1017` — `const handleCompleteBmr` | dedicated step-complete: record_tabletting | MATCH | GENERIC_ONLY | trackStepCompleted → tablettingActivityEvidence → dedicated endpoint; generic event tetap telemetry. |
| coating | `prepare_solution` (database/seeders/SceneSeeder.php:785) | `src/scenes/CoatingRoomScene.tsx:225` — `const solutionPrepared` | step_completed(workflow step) / materialApproved state; generic checklist telemetry. | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; verifikasi postcondition aktual, jangan memakai stepReached sebagai bukti. |
| coating | `load_tablets` (database/seeders/SceneSeeder.php:786) | `src/scenes/CoatingRoomScene.tsx:225` — `const solutionPrepared` | Tidak ditemukan aksi load tablet eksplisit pada store; threshold workflow bukan bukti load. | MISSING | MISSING | BLOCKED MUST PRESERVE overlay; verifikasi postcondition aktual, jangan memakai stepReached sebagai bukti. |
| coating | `run_coating` (database/seeders/SceneSeeder.php:787) | `src/scenes/CoatingRoomScene.tsx:310` — `const trackStepCompleted` | step_completed(coating_process), machine_state_changed; generic telemetry. | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; verifikasi postcondition aktual, jangan memakai stepReached sebagai bukti. |
| coating | `coating_qc` (database/seeders/SceneSeeder.php:788) | `src/scenes/CoatingRoomScene.tsx:310` — `const trackStepCompleted` | step_completed(qc_sampling/completed), QC state; generic telemetry. | GENERIC_ONLY | GENERIC_ONLY | BLOCKED MUST PRESERVE overlay; verifikasi postcondition aktual, jangan memakai stepReached sebagai bukti. |
| blistering | `film_foil_setup` (database/seeders/SceneSeeder.php:795) | `src/stores/useBlisterStore.ts:102` — `toggleChecklist: (key) =>` | dedicated step-complete: film_foil_setup | MATCH | GENERIC_ONLY | Kedua konfirmasi PVC dan foil pada setup existing; validasi interaksi pemasangan fisik tetap memerlukan QA scene. |
| blistering | `run_blistering` (database/seeders/SceneSeeder.php:796) | `src/stores/useBlisterStore.ts:83` — `setStatus: (status) =>` | dedicated step-complete: run_blistering | MATCH | GENERIC_ONLY | Aksi RUNNING, bukan sekadar memasuki nomor step. |
| blistering | `leak_test` (database/seeders/SceneSeeder.php:797) | `src/stores/useBlisterStore.ts:114` — `grabSample: (defect) =>` | Inspeksi/sortir sampel POOR_SEALING dan generic IPC; tidak ada uji kebocoran. | MISSING | MISSING | Tidak menyamakan visual QC dengan leak test. |
| blistering | `record_blistering` (database/seeders/SceneSeeder.php:798) | `src/scenes/BlisteringRoomScene.tsx:175` — `const codingCuttingChecked` | batchValidated/coding atau currentStep >= 5; belum ada submit packaging record aktual. | MISSING | MISSING | Nomor batch atau threshold langkah bukan pencatatan proses. |
| secondary_packing | `cartoning_setup` (database/seeders/SceneSeeder.php:805) | `src/components/packing/SecondaryPackingScene.tsx:1785` — `const codingChecked` | generic cartoning/coding telemetry; convenience flag bisa true karena RUNNING. | MISSING | GENERIC_ONLY | Setup leaflet/carton/coding belum mempunyai checkpoint lengkap yang terpisah dari state RUNNING. |
| secondary_packing | `vision_check` (database/seeders/SceneSeeder.php:806) | `src/stores/useSecondaryPackingStore.ts:139` — `visitHotspot: (id) =>` | dedicated step-complete: vision_check | MATCH | GENERIC_ONLY | Dua inspeksi bernama: coding_info+vision_info atau weigher_info+reject_info. Kualitas simulasi/inspeksi perlu QA perangkat. |
| secondary_packing | `checkweigher` (database/seeders/SceneSeeder.php:807) | `src/stores/useSecondaryPackingStore.ts:139` — `visitHotspot: (id) =>` | dedicated step-complete: checkweigher | MATCH | GENERIC_ONLY | Dua inspeksi bernama: coding_info+vision_info atau weigher_info+reject_info. Kualitas simulasi/inspeksi perlu QA perangkat. |
| secondary_packing | `final_pack` (database/seeders/SceneSeeder.php:808) | `src/stores/useSecondaryPackingStore.ts:75` — `finishTraining: () =>` | dedicated step-complete: final_pack | MATCH | GENERIC_ONLY | Explicit finish dengan documentation dan finished_goods; tidak diisi otomatis dari summary. |
| warehouse | `warehouse-briefing` (database/seeders/SceneSeeder.php:834) | `src/scenes/WarehouseRoomScene.tsx:104` — `const handleBriefing` | dedicated step-complete: warehouse-briefing | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-line-clearance` (database/seeders/SceneSeeder.php:835) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-line-clearance | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-batch-identity` (database/seeders/SceneSeeder.php:836) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-batch-identity | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-status-label` (database/seeders/SceneSeeder.php:837) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-status-label | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-storage-condition` (database/seeders/SceneSeeder.php:838) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-storage-condition | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-fefo` (database/seeders/SceneSeeder.php:839) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-fefo | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-checklist-dispatch` (database/seeders/SceneSeeder.php:840) | `src/scenes/WarehouseRoomScene.tsx:133` — `const handleChecklist` | dedicated step-complete: warehouse-checklist-dispatch | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-receiving` (database/seeders/SceneSeeder.php:841) | `src/scenes/WarehouseRoomScene.tsx:164` — `const handleProcessAction` | dedicated step-complete: warehouse-receiving | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-quarantine` (database/seeders/SceneSeeder.php:842) | `src/scenes/WarehouseRoomScene.tsx:164` — `const handleProcessAction` | dedicated step-complete: warehouse-quarantine | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-release` (database/seeders/SceneSeeder.php:843) | `src/scenes/WarehouseRoomScene.tsx:164` — `const handleProcessAction` | dedicated step-complete: warehouse-release | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-dispatch` (database/seeders/SceneSeeder.php:844) | `src/scenes/WarehouseRoomScene.tsx:164` — `const handleProcessAction` | dedicated step-complete: warehouse-dispatch | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |
| warehouse | `warehouse-mini-review` (database/seeders/SceneSeeder.php:845) | `src/scenes/WarehouseRoomScene.tsx:238` — `const handleAnswerReview` | dedicated step-complete: warehouse-mini-review | MATCH | MATCH | Mapping canonical existing dipertahankan; generic telemetry tidak menjadi authority. |

Jumlah: {'MATCH': 53, 'MISSING': 6, 'GENERIC_ONLY': 8}. Sembilan rule pada Final Mixing/Coating terkait overlay; lima gap aktivitas lainnya ada di source tanpa overlay.

Helper dedicated: `src/services/sceneEvidence.ts::recordSceneSteps` → `SessionManager::trackSceneStepComplete` → `trackStepComplete` → POST step-complete. Backend tetap memvalidasi ownership, snapshot, scene membership dan final state.
