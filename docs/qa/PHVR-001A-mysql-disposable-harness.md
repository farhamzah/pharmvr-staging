# PHVR-001A — Harness MySQL disposable (belum dijalankan)

Status: **BLOCKED / NOT RUN**. Dokumen ini menentukan input dan urutan eksekusi; guard aktif tetap menolak seluruh MySQL sampai instance berikut tersedia dan identitasnya dapat diverifikasi.

## Bukti lingkungan yang wajib

Provisioner harus menyediakan satu instance MySQL 8+ khusus PHVR-001A dengan:

- instance/server UUID dan versi engine;
- origin/provisioning receipt yang dapat diverifikasi;
- host dan port instance khusus;
- satu nama schema sintetis khusus tugas;
- satu user sementara yang hanya mempunyai hak DDL/DML pada schema tersebut;
- waktu pembuatan dan kedaluwarsa;
- bukti bahwa schema tidak berisi data nyata.

Password hanya diberikan melalui secret environment sementara. Nilainya tidak boleh dicetak, dimasukkan JUnit, report, patch, atau ZIP.

## Preflight dan post-connect

Runner MySQL harus berhenti sebelum Laravel bootstrap bila receipt, masa berlaku, host/port, database, user, atau purpose tidak cocok. Setelah membuka satu koneksi verifikasi dan sebelum migration, runner harus membandingkan `@@server_uuid`, `VERSION()`, `DATABASE()`, `CURRENT_USER()`, dan `SHOW GRANTS` dengan receipt. Hak global selain `USAGE` harus ditolak; target di luar satu schema harus ditolak.

## Rehearsal migration

1. Bangun schema baseline SHA `2cd468f33f79155383d697596f534724d500d7f8` pada schema disposable.
2. Masukkan fixture sintetis: attempt selesai tanpa snapshot, attempt aktif tanpa snapshot, jawaban parsial, dan konfigurasi assessment sintetis.
3. Jalankan hanya migration PHVR-001 lalu PHVR-001A.
4. Verifikasi row count, ID, score, status, jawaban, timestamp, kolom/index baru, dan bahwa tidak ada backfill konteks/snapshot berdasarkan dugaan.
5. Catat durasi DDL/lock dan uji kegagalan serta retry migration.

## Uji overlap deterministik

Gunakan dua proses PHP, dua koneksi terpisah, satu schema, dan satu attempt yang sama. Barrier harus memastikan kedua proses sudah siap sebelum submit dilepas:

- payload sama: satu finalisasi, kedua respons merujuk hasil yang sama, satu set jawaban/progress;
- payload berbeda: satu finalisasi sah, lawan mendapat 409, tanpa data parsial;
- start versus perubahan struktur Admin: lock assessment yang sama harus membuat urutan deterministik; setelah attempt tercipta, perubahan module/type ditolak.

### Repeated/concurrent START (PHVR-001B.1)

Gunakan dua proses/koneksi dengan user dan assessment sintetis yang sama. Barrier harus melepas kedua `POST start` hampir bersamaan:

- kedua respons harus mengembalikan attempt ID yang sama;
- hanya satu row `assessment_attempts` aktif dan satu paket snapshot yang boleh terbentuk;
- `started_at`, urutan question snapshot, dan urutan option snapshot harus identik pada kedua respons/read-back;
- nomor attempt tetap satu;
- setelah attempt tersebut final, start berikutnya boleh membuat satu retake baru;
- fixture snapshot-backed aktif yang `captured_incomplete` harus membuat kedua proses fail closed dan tidak boleh menghasilkan attempt pengganti;
- fixture legacy aktif tanpa snapshot harus tetap dipertahankan dan baru diberi provenance supersession sesudah satu fresh snapshot-backed attempt berhasil terbentuk.

Catat ID respons, row/snapshot count, hash urutan snapshot, status domain, serta timestamp barrier. Jangan mencatat isi soal, jawaban, atau credential.

Log hanya boleh berisi process ID sintetis, timestamp/barrier, attempt fixture ID, status HTTP/domain, count, dan hash payload. Jangan log isi jawaban atau credential.

## Perintah yang baru boleh digunakan setelah bukti lolos

Perintah aktual harus melalui runner MySQL khusus yang memvalidasi receipt sebelum bootstrap. Runner tersebut belum diaktifkan karena belum ada target yang dapat digunakan untuk membuktikan jalur positif; `tools/phvr-test.php` saat ini sengaja hanya mengizinkan SQLite `:memory:`.
