# PHVR-002 — spesifikasi validasi MySQL disposable (BELUM DIJALANKAN)

Tambahan PHVR-002A: gunakan juga `PHVR-002A-mysql-disposable-spec.md` untuk rule snapshot, repeated/concurrent START dan race/locking terbaru. Spesifikasi ini bukan bukti eksekusi.

Status saat pekerjaan: **BLOCKED**. Docker CLI ditemukan, tetapi daemon local named pipe tidak dapat dihubungi. Tidak ada MySQL testing disposable yang sudah dibuktikan. PHVR-001C tetap acceptance terpisah. SQLite dan Promise test klien bukan bukti row-lock MySQL atau concurrency dua proses.

## Prasyarat sebelum operator menjalankan

Gunakan container MySQL 8+ baru milik pengujian ini, database bernama `phvr002_testing_<random>`, kredensial sintetis baru, volume ephemeral khusus, dan bind localhost. Tidak boleh ada mount data/kredensial PharmVR, koneksi staging/dev/production, atau file `.env` nyata. Catat image digest, versi server, container ID, label purpose=testing, database name, dan bukti volume baru. Jangan merekam nilai kredensial.

Runner MySQL harus terpisah dari `tools/phvr-test.php`, yang secara sengaja hanya mengizinkan SQLite `:memory:`. Jangan menonaktifkan guard tersebut atau mengganti `.env` aplikasi. Buktikan target/connection sebelum DDL. Gunakan konfigurasi testing dari runner serta dua koneksi/proses independen ke container yang sama. Instrumentasi barrier boleh hanya berada di harness testing.

## Rehearsal migration aditif

1. Bangun schema baseline Laravel `941a033c55152e219b9dfdcf6c7327a2fa08c7a4` di container itu. Seed hanya user/module/scene/step/device sintetis.
2. Buat sesi legacy completed dengan score 0, sesi legacy active dengan dua duplicate step rows, dan sesi tanpa scene. Simpan primary key, jumlah baris, seluruh kolom lama dan hash representasi kanonisnya.
3. Terapkan hanya migration PHVR-002 `2026_09_10_000001_add_vr_completion_integrity_facts.php` melalui konfigurasi testing runner. Tiga kolom nullable ditambahkan; tidak ada UPDATE backfill, drop, reset, atau unique constraint baru.
4. Bandingkan semua fakta lama dan duplicate rows byte/field-equivalent. Kolom baru legacy harus NULL. Jangan menghitung ulang historical completion.
5. Buat sesi fresh untuk scene dengan dua required steps. POST satu step; finish payload 999/100 harus 422, sesi active, posttest locked. Kirim step kedua; finish harus completed dengan fakta 2/2, official score NULL, telemetry 0 tetap 0.
6. Buktikan perubahan session, completion_facts_json, dan semua journey relevan atomik. Inject kegagalan setelah journey pertama ditulis: semuanya rollback, evidence awal tetap ada.

## Dua proses: repeated step

- Kedua worker memakai endpoint/service resmi, session sama, step sama; barrier setelah connection siap, sebelum write. Release bersamaan; rekam PID, connection ID, waktu mulai/selesai dan response.
- Harus satu evidence baru dan satu event step_completed. Kedua response memiliki completion_id yang sama. Score/progress tidak terakumulasi dua kali. Payload kedua yang konflik tidak mengganti evidence pertama.
- Sertakan fixture duplicate legacy: baris lama tidak dihapus, required count tetap berdasarkan step ID unik milik scene.

## Dua proses: finish identik dan konflik

- Lengkapi evidence. Release dua finish identik secara bersamaan. Satu official result persisten, response final sama, timestamp/fakta tidak berubah pada retry; tidak ada analytic/award/AI duplikat.
- Ulangi dengan client score/summary berbeda (0 versus 100/999). Hanya telemetry pemenang pertama disimpan, result backend sama dan score resmi NULL. Tidak boleh overwrite hasil final.
- Jalankan race final step vs finish: hasil yang sah adalah finish 422 bila memperoleh lock sebelum step, lalu retry berhasil; atau langsung completed jika step tersimpan dahulu. Tidak boleh completed dengan bukti kurang.
- Jalankan race finish vs mistake/hint/progress/interruption. Semua evidence write harus mengambil lock session yang sama; tidak ada write setelah final. Jika interruption menang, finish ditolak; jika finish menang, interruption ditolak.
- Jalankan race dua sesi berbeda dari user/module sama untuk sinkronisasi journey; verifikasi tidak menurunkan posttest yang sudah passed. Catat kemungkinan deadlock dan respons retry tanpa partial finalization.

## Bukti minimum dan keputusan

Simpan versi, identitas target disposable (tanpa secrets), log worker/barrier, hasil assertion, hitungan SQL read-only, completion facts, bukti rollback, dan hash fixture legacy sebelum/sesudah. Serial calls, mock lock, atau dua promises di proses klien tidak memenuhi acceptance concurrency ini. Tidak ada skenario di atas yang dinyatakan PASS dalam PHVR-002 sekarang.
