# PHVR-002 — review dan rollback yang mempertahankan fakta

Dokumen ini bukan otorisasi deploy atau tindakan database. Tidak ada deploy/migration non-test dijalankan pada pekerjaan ini.

## Review/replay lokal

- Laravel base `941a033c55152e219b9dfdcf6c7327a2fa08c7a4`; WebXR base `768d48740586233536c5797f71dc51994480bddd`.
- Buat checkout terisolasi baru dari masing-masing base. Verifikasi hash ZIP, `MANIFEST.json`, `MANIFEST.sha256`, dan setiap payload sebelum menerapkan patch.
- `patches/<repo>-full.patch` berisi delta tracked dan file baru. `patches/<repo>-tracked.patch` hanya delta tracked. Jangan menerapkan keduanya berturut-turut. Raw files di `laravel/` dan `webxr/` adalah alternatif inspeksi/replay; bukan salinan seluruh repository.
- Gunakan `git apply --check` dahulu. Jangan menerapkan ke working tree lama yang berstatus MUST PRESERVE.
- Dependency berasal dari lock baseline yang sama; tidak ada pembaruan. Jalankan Laravel hanya melalui guard testing. Jangan menyalin `.env`, cache konfigurasi, database, storage pengguna, atau secret.

## Bila regresi ditemukan sebelum acceptance

Biarkan worktree PHVR-002 dan bukti review tersimpan. Pakai checkout baru pada base untuk pembandingan. Tidak perlu reset/revert worktree lama, menimpa data, atau menghapus patch.

## Bila kelak pernah digunakan setelah release yang diotorisasi terpisah

Rollback aplikasi ke kode lama dapat mengembalikan jalur finish yang mempercayai payload klien. Karena itu hentikan/rutekan sementara endpoint mutasi VR pada lapisan operasional yang disetujui sebelum rollback; jangan sekadar menjalankan backend lama terhadap traffic completion aktif. Backend lama juga tidak mengembalikan `completion_verified`; WebXR PHVR-002 sengaja menahan sesi jika field itu belum ada. Versi klien/backend harus direview sebagai pasangan.

Pertahankan tiga kolom baru dan seluruh isi session/evidence/journey. `down()` migration sengaja menolak rollback schema agar ledger migration tidak berpura-pura menghapus kolom, dan agar provenance tidak hilang. Jangan menjalankan `migrate:rollback`, reset/fresh database, atau backfill untuk menyesuaikan hasil lama. Penghapusan schema, jika kelak diperlukan, membutuhkan rencana retensi dan persetujuan terpisah; tidak termasuk tugas ini.

Sesi yang sudah completed diverifikasi tidak boleh dihitung ulang atau dibuka untuk write. Legacy rows/duplicate rows tidak dihapus. Jika ada masalah kontrak headset/slug scene, pertahankan sesi active dan perbaiki integrasi pada tugas berikutnya menggunakan bukti server; jangan memalsukan evidence untuk meloloskan completion.
