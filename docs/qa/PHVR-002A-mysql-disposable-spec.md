# PHVR-002A — Disposable MySQL specification (BLOCKED, belum dijalankan)

Melengkapi `PHVR-002-mysql-disposable-spec.md`. PHVR-001C tetap acceptance terpisah. Tidak ada hasil concurrency MySQL PASS pada paket ini. Probe lokal 10 September 2026 gagal karena akses Docker config/named pipe ditolak; keberadaan daemon/container testing tidak dapat dibuktikan. Tidak dicoba koneksi ke database lain.

## Isolasi wajib

Hanya container MySQL 8+ baru, purpose=testing, schema unik `phvr002a_testing_<random>`, volume ephemeral baru tanpa mount host/data PharmVR, localhost-only, credential sintetis baru. Rekam container ID, image digest, versi MySQL, nama schema, volume dan label disposable; jangan simpan credential. Tunjukkan bahwa schema kosong sebelum membuat fixture. Jangan gunakan production, staging, development, akun/credential nyata, atau mengganti `.env` aplikasi.

Runner harus terpisah dari guard SQLite `tools/phvr-test.php`. Jangan menonaktifkan guard untuk membuat pengujian MySQL tampak lulus. Semua DDL hanya melalui konfigurasi testing yang sudah terbukti. Gunakan dua worker/PID dan dua `CONNECTION_ID()` nyata dengan barrier bersama sebelum request/service; catat interval overlap. Promise di proses JS dan request serial tidak memenuhi skenario ini.

## Migration rehearsal dan snapshot

1. Buat schema sintetis dari checkpoint Laravel `941a033c55152e219b9dfdcf6c7327a2fa08c7a4`; tidak memakai dump pengguna. Buat legacy completed score=0, interrupted, starting/playing, duplicate step rows dan orphan/missing-scene fixture sejauh schema mengizinkan. Kolom completed_at pada baseline NOT NULL; fixture NULL harus di schema legacy testing khusus yang mendokumentasikan perbedaannya.
2. Hash representasi kanonis semua kolom lama, IDs, timestamp dan jumlah record. Terapkan migration PHVR-002 `000001_add_vr_completion_integrity_facts` dan PHVR-002A `000002_add_vr_session_rule_snapshot`. Assert seluruh nilai lama identik, tidak ada backfill, kolom baru pada legacy NULL. Down sengaja menolak kehilangan fakta; tidak perlu menjalankan rollback DDL.
3. Legacy active tanpa rule: start/step/finish ditolak 409/422 sesuai jenis invaliditas; current memberi `resumable=false` untuk snapshot missing. Explicit interruption lalu fresh start menghasilkan ID baru/rule baru; record lama dan evidence tidak hilang, completed_at tetap NULL, bukan failed/completed buatan.
4. Fresh session A+B required: assert snapshot ID/slug/versi/timestamp/hash tersimpan dan dapat dibaca ulang pada connection lain. Ubah B live optional; finish hanya A ditolak, kemudian B diterima dan finish verified. Ulangi kebalikan: B awal optional lalu required, sesi lama hanya butuh A dan sesi baru memerlukan A+B. MySQL JSON dapat mengurutkan ulang object keys; hash canonical harus tetap valid setelah reload.
5. Hapus/pindahkan step dari scene secara sintetis: snapshot tidak diganti, foreign/missing live membership tidak dianggap evidence accepted. Jangan membuat completion dari live flag/summary klien.

## Repeated/concurrent START

Lakukan untuk WebXR bearer user, mobile dengan device owned-online, dan headset memakai device token sintetis serta user owner yang telah menyelesaikan pretest (passed=false). Gunakan pasangan user/scene/device/platform sama.

- Serial repeated start: satu session ID, satu vr_sessions row, snapshot/hash/started_at identik dan evidence awal tetap.
- Dua proses pada kondisi belum ada sesi: satu session official, kedua response ID sama (WebXR create 201, resume 200); tidak ada double active atau snapshot kedua. Parent user row harus mengunci kasus empty-session sebelum query active.
- Dua proses saat sesi sudah starting/playing: ID/timestamp/rule/evidence tidak berubah; pretest score tetap 0/failed tanpa retake assessment.
- Konflik scene/device/platform tanpa `replace_session_id`: hanya sesi awal bertahan; request lain 409. Transition dengan ID active eksplisit menginterrupt lama dan membuat fresh secara atomik setelah eligibility dan rule baru valid. Inject failure saat insert fresh: sesi lama tidak boleh terinterrupt sebagian.
- Dua proses scene transition memakai replace ID yang sama: satu replacement; request kalah 409 atau retry idempotent jika key baru sama. Tidak boleh menginterrupt replacement milik request pemenang secara diam-diam.
- Multiple active legacy: 409, tidak memilih yang terbaru diam-diam. Final facts dengan status active juga 409. Setelah final/explicit interruption, fresh start boleh menghasilkan sesi baru sesuai eligibility.
- Race START vs finish/interrupt pada sesi lama: hasil harus konsisten dengan urutan lock (resume sah sebelum finish, atau fresh setelah final); tidak boleh ada partial state. Bila MySQL melaporkan deadlock, catat SQLSTATE dan buktikan rollback utuh serta retry eksplisit konsisten, jangan klaim retry otomatis bila belum diimplementasikan.

## Evidence, finish dan journey

- Duplicate step dua proses: satu completion baru dan satu event resmi; response ID sama; payload berbeda tidak menimpa evidence pertama. Legacy duplicate tetap ada, accepted IDs/slugs unik dan scene-owned, completed_at nonnull.
- Final step vs finish: finish yang menang lock sebelum step harus gagal incomplete (kemudian retry berhasil); jika step menang, finish verified dengan seluruh required snapshot. Jangan terjadi completed dengan bukti kurang.
- Finish identik/conflicting dua proses: satu official result persisten, verified timestamp/facts/hash sama pada retry. Official score tetap NULL karena belum ada rule scoring tervalidasi. Telemetry pemenang pertama tidak diganti payload kalah.
- Finish vs mistake/hint/progress/interrupt: mutasi evidence mengunci session row yang sama. Setelah final tidak ada mutasi; interruption menang berarti finish ditolak. Simpan bukti rollback bila ada exception.
- Journey locking: dua sesi/scene user sama menyentuh canonical module dan umbrella module. Gunakan barrier sebelum syncJourney dan inject kegagalan setelah progress pertama. Verifikasi session/final facts/progress commit bersama, tidak ada duplicate progress row, status posttest passed tidak turun. Catat deadlock/unique race pada firstOrCreate dan verifikasi retry yang benar; jangan menyimpulkan aman hanya dari SQLite.

## Bukti acceptance

Simpan log PID/connection/barrier/timing, response tiap worker, query counts read-only, snapshot/final facts kanonis, legacy hashes sebelum/sesudah, rollback evidence dan hasil assertion. Tidak ada data nyata atau secrets. Gate tetap BLOCKED sampai seluruh bukti pada disposable MySQL tersedia dan direview.
