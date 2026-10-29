> Historical draft — superseded for PHVR-002B on 2026-09-25. User explicitly scoped leak_test to the performed/check action, with no invented numeric acceptance limit. The proposed scientific-method approval gate below is not a prerequisite for that action-only implementation. Retained for provenance; it is not an approved protocol or runtime contract.

# PHVR-002C — Leak-test acceptance plan

Acuan: `PHVR-002C-leak-test-contract-DRAFT.md`. Plan ini belum menjadi persetujuan SOP/metode, belum merupakan hasil QA perangkat, dan tidak mengubah materi/instrumen atau API.

## Status skenario

| ID | Skenario dan expected behavior | Bukti saat ini | Status acceptance |
|---|---|---|---|
| LT-01 | Tiga step selain leak selesai; finish ditolak dan posttest tetap locked | `VrBlisterEvidenceGateTest::test_canonical_blister_requires_leak_evidence_after_other_three_steps` | Regression diuji; lihat log run |
| LT-02 | Generic telemetry berlabel leak/step_complete dan summary passed/score=100 tidak menjadi leak evidence | `test_visual_qc_telemetry_and_forged_finish_summary_cannot_substitute_for_leak` | Regression diuji; lihat log run |
| LT-03 | Alias ipc/leak_test_done/LEAK/POOR_SEALING tidak menjadi canonical leak step | `test_storyboard_or_ipc_aliases_are_not_canonical_leak_evidence` | Regression diuji; lihat log run |
| LT-04 | Legacy row dengan completed_at NULL dan perubahan live required flag tidak melemahkan snapshot | `test_pending_legacy_leak_row_and_live_optional_flag_do_not_weaken_captured_rule` | Regression diuji hanya pada SQLite memory; perubahan nullable hanya fixture |
| LT-05 | **Bare canonical leak slug tanpa prosedur tervalidasi harus ditolak** | `test_characterization_bare_canonical_leak_claim_is_currently_accepted_without_procedure` membuktikan current menerima 201 lalu finish verified | **OPEN/BLOCKER**. Test karakterisasi PASS bukan acceptance PASS |
| LT-06 | Semua klasifikasi sampel visual dan BMR tetap leakTest=not_recorded | `scene-activity.test.mjs` all existing sample classifications | Regression diuji; lihat log |
| LT-07 | Backend menolak finish karena missing leak; retry tidak mengisi leak otomatis atau cache success | `session-integrity.test.mjs` blister missing leak scenario | Diuji dengan API stub, bukan browser E2E |
| LT-08 | Metode/versi yang disetujui, urutan valid dan observasi valid diterima | Belum ada D1–D8 atau validator/fixture metode | **BLOCKED / NOT RUN** |
| LT-09 | Hasil sampel dengan kebocoran, invalid/abort dan koreksi diperlakukan sesuai keputusan pembelajaran | Tidak boleh memilih rubric/retake sendiri | **BLOCKED / NOT RUN** |
| LT-10 | Foreign run/session/version, incomplete action, conflicting replay ditolak; request identik idempoten | Generic ownership/snapshot tests tetap ada; method-specific run belum tersedia | **BLOCKED / NOT RUN** untuk kontrak metode |
| LT-11 | Desktop browser, mobile touch, Quest/controller/gaze menjalankan objek/urutan/feedback aktual | Belum ada actual leak activity yang disetujui | **BLOCKED / NOT RUN** |
| LT-12 | MySQL migration rehearsal, dua-proses finish/step race/identical/conflicting payload | Hanya setelah disposable terbukti; PHVR-002A MySQL spec tetap berlaku | **BLOCKED / NOT RUN** |

## Prasyarat QA perangkat

Backend QA lokal/terisolasi harus dibuktikan sebelum server/test dibuka: database disposable kosong yang dibuat khusus pengujian, credential sintetis unik, APP_ENV=testing, koneksi/cache/queue/mail nonproduksi, dan tanpa salinan data pengguna. Browser menggunakan origin lokal yang ditetapkan harness; API outbound ke host lain harus diblokir oleh harness. Jangan mengandalkan nama database saja sebagai bukti isolasi.

Sediakan fixture disetujui untuk masing-masing D5/D6/D7; jangan menggantinya dengan hasil selalu PASS. Catat commit + patch/manifest yang dipakai, perangkat/input mode, skenario, aksi, response backend, accepted steps, missing steps, final result, dan perubahan readiness. Sertakan bukti visual bila perangkat benar-benar digunakan; jangan mengisi kolom hasil berdasarkan pembacaan source saja.

Case perangkat minimum: urutan valid; urutan tidak lengkap; observasi salah; instruksi dihentikan; disconnect sebelum/selama submit; retry; pindah sesi; resume; endpoint direct claim tanpa bukti; finish tanpa leak; completed=true atau score=100 dari client. Tidak ada return-to-lobby/posttest atau official success sebelum backend verified.

## Gate MySQL terpisah

PHVR-001C tetap acceptance assessment, tidak dikerjakan di sini. Untuk VR gunakan spesifikasi PHVR-002A dan tambahkan method-contract scenarios setelah desain persistence disetujui. Target harus MySQL 8+ yang baru dibuat untuk test, dengan container/process/schema teridentifikasi dan credential sintetis; jangan gunakan credential PharmVR atau database dev/staging berisi data. Kegagalan Docker probe berarti BLOCKED, bukan alasan beralih ke database nyata atau mengklaim concurrency dari simulasi serial.

## Exit criteria

LT-05 ditutup dengan validator backend; D1–D8 disetujui; LT-08–LT-11 benar-benar dijalankan dan bukti tersimpan; semua regression terkait lulus; matrix 67/67 memiliki caller dan validator yang sesuai. MySQL tetap dicatat sebagai acceptance gate tersendiri. Jangan menyatakan keseluruhan ready/GO hanya karena semua unit/characterization tests hijau.
