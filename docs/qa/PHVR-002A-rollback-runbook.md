# PHVR-002A — rollback aplikasi tanpa kehilangan fakta

Dokumen untuk review/operator; tidak ada deployment, migration non-test atau rollback yang dijalankan dalam tugas ini.

1. Hentikan penerimaan START/evidence/finish pada rilis yang bermasalah melalui prosedur operasional yang disetujui. Jangan mengubah nilai final, status historis, snapshot atau evidence untuk membuat rollback berhasil.
2. Simpan patch/raw source dan checksum paket, catat commit dasar serta daftar schema aditif yang sudah terpasang. Backup yang berwenang dilakukan operator; agent tidak mengakses database nyata.
3. Jangan menjalankan `migrate:rollback`, `migrate:fresh`, reset, drop, delete atau backfill snapshot historis. Migration 000001 dan 000002 memiliki down yang menolak penghapusan fakta. Kolom nullable aditif tetap dipertahankan.
4. Rollback kode sebelum PHVR-002A tidak kompatibel secara semantik dengan sesi snapshot-backed: verifier lama membaca live required flags. Jangan membuka kembali endpoint VR dengan verifier lama yang mengabaikan snapshot. Pilihan aman ialah mempertahankan verifier snapshot dan menonaktifkan entry/write sementara, atau memakai patch forward yang kompatibel setelah review. Keberhasilan revert kode bukan bukti integritas sesi.
5. Legacy active tanpa snapshot tidak dapat di-resume/di-finish. Peserta/operator yang berwenang dapat melakukan explicit interruption (WebXR POST `/api/v1/vr/webxr/sessions/{id}/interrupt` dengan reason; headset/mobile jalur interruption existing) lalu fresh start. Ini mencatat peristiwa interruption sekarang, bukan snapshot/failure/completion historis palsu. Jangan interrupt massal secara otomatis.
6. Untuk worktree review, simpan direktori ini utuh dan bandingkan patch dengan SHA dasar. Bila PM menghendaki varian tanpa patch, buat worktree baru; jangan reset working tree lama. Paket menyertakan full/tracked patches yang telah dicek secara read-only.
7. Sebelum membuka layanan lagi, jalankan guard dan targeted regression pada DB testing terisolasi, lalu acceptance MySQL disposable dan QA perangkat. Jangan memperbaiki lima baseline Web Admin failures sebagai bagian rollback ini.
