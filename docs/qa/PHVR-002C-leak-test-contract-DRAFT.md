> Historical draft — superseded for PHVR-002B on 2026-09-25. User explicitly scoped leak_test to the performed/check action, with no invented numeric acceptance limit. The proposed scientific-method approval gate below is not a prerequisite for that action-only implementation. Retained for provenance; it is not an approved protocol or runtime contract.

# PHVR-002C — Leak Test Contract & Evidence Closure

Status: **DRAFT FOR PM / DOMAIN REVIEW — NOT APPROVED — NOT IMPLEMENTED**.

Dokumen ini mengikat keputusan yang perlu diambil sebelum implementasi `blistering/leak_test`. Ini bukan SOP laboratorium/produksi, bukan perubahan instrumen penelitian, bukan persetujuan metode, dan bukan kontrak API yang sudah tersedia. Tidak ada nilai parameter atau hasil eksperimen yang dibuat di sini.

## Fakta yang ditemukan

| Sumber | Fakta | Batas informasi |
|---|---|---|
| Laravel `database/seeders/SceneSeeder.php::canonicalSceneData`, scene blistering | Empat required steps: film_foil_setup, run_blistering, leak_test, record_blistering | Hanya judul/deskripsi singkat “Uji kebocoran blister.”; tidak menentukan metode atau kriteria hasil |
| WebXR `docs/pharmvr-master-storyboard.md`, baris scene blistering | Mencantumkan cek kebocoran, Leak Test Procedure, event konseptual leak_test_done | Tidak memuat prosedur; event storyboard bukan slug evidence resmi |
| WebXR `src/components/blistering/props/BlisteringComplianceProps.tsx` | Kartu/visual defect LEAK dan seal integrity cue | Tidak ada alat, tahapan pengujian, parameter, atau observasi leak test yang bisa dieksekusi |
| WebXR `src/stores/useBlisterStore.ts` | Ambil dan sortir sampel, catat pengemasan; leakTest=not_recorded | QC visual dan BMR bukan leak test |
| Laravel `VrSessionIntegrityService::step`, `::evidenceFacts`, `::finish` | Ownership, snapshot/membership, accepted row, required count, finalization | Endpoint generic step-complete belum memvalidasi bukti prosedur/metode. Slug yang valid dapat diajukan langsung oleh client. Tidak boleh disamakan dengan validasi metode ilmiah |

Dokumen PM kebutuhan instrumen v2.0 dan Scientific QA Addendum v2.0-r1 yang tersedia berkaitan dengan survei/needs analysis; tidak memberikan SOP leak test. Dokumen tersebut hanya dibaca sebagai konteks, tidak diterapkan sebagai instruksi perubahan Research Mode. Tidak ditemukan acuan prosedur yang cukup dalam sumber yang diperiksa; ini bukan klaim bahwa SOP tidak ada di tempat lain.

## Keputusan minimum PM/domain owner

Isi kolom keputusan berikut atau sebutkan dokumen terkontrol yang memuatnya. Semua tetap UNRESOLVED sampai ditetapkan oleh pemilik materi/instrumen. Persetujuan umum “lanjut” bukan bukti versi SOP, nilai parameter, atau hasil uji yang disahkan.

| ID | Keputusan yang diperlukan | Nilai saat ini |
|---|---|---|
| D1 | Dokumen/sumber acuan, bagian/halaman, versi, pemilik persetujuan | UNRESOLVED |
| D2 | Metode dan ruang lingkup simulasi, bentuk kemasan/sampel yang digunakan | UNRESOLVED |
| D3 | Urutan tindakan peserta dan interaksi yang benar-benar harus dilakukan | UNRESOLVED |
| D4 | Parameter, unit, batas dan aturan waktu yang harus diterapkan; atau keputusan bahwa parameter tertentu tidak dimodelkan | UNRESOLVED — tidak ada angka default |
| D5 | Observasi/hasil sintetis skenario, sumber hasil, serta cara peserta mencatatnya | UNRESOLVED — tidak selalu PASS |
| D6 | Kondisi aktivitas dianggap selesai, termasuk ketika hasil menunjukkan kebocoran | UNRESOLVED — hasil sampel gagal tidak otomatis berarti peserta gagal |
| D7 | Kondisi invalid/abort, tindakan koreksi, dan perilaku pengulangan sesuai kebijakan existing | UNRESOLVED — tidak membuat kebijakan retake baru |
| D8 | Record minimum yang diperlukan dan hubungannya dengan BMR; penanggung jawab review materi | UNRESOLVED |

Scoring, passing grade, item soal, instrumen, dan Research Mode tetap mengikuti kebijakan existing. Bila keputusan domain memerlukan perubahannya, ajukan sebagai scope terpisah; tidak masuk implementasi ini.

## Usulan kontrak teknis untuk review

Identitas canonical tetap scene `blistering`, required step `leak_test`. `ipc`, `leak_test_done`, membaca kartu LEAK, status RUNNING, atau batchValidated tidak menjadi alias evidence resmi.

Sebelum aktivitas diterapkan, backend perlu memiliki referensi kontrak/metode yang disetujui dan versi yang ditangkap untuk sesi baru. Versi itu ditentukan backend, bukan client; jangan membuat snapshot historis palsu. Aturan sesi lama dan historical completion dipertahankan. Rincian perubahan snapshot atau schema aditif baru diputuskan sesudah kontrak disetujui; tidak ada migration dalam draft ini.

Alur perangkat lunak yang diusulkan (bukan urutan SOP):

`kontrak belum disetujui → aktivitas belum tersedia`

`konteks sesi/kontrak sah → aktivitas dimulai → aksi dan observasi dicatat → backend memvalidasi → step diterima → finish seluruh sesi diverifikasi backend`

Backend harus menghubungkan bukti dengan user, session, scene, step, versi kontrak, identitas aktivitas dan waktu server. Action IDs, skenario dan validasi isi baru dapat ditetapkan dari D1–D8. Client dapat mengirim aksi/observasi peserta, tetapi tidak menentukan `completion_verified`, score resmi, nilai passing, atau status QA release. Observasi client saja bukan bukti sensor fisik.

Untuk menutup risiko endpoint generic, request `step-complete` untuk leak_test harus bergantung pada bukti aktivitas yang telah divalidasi server. Nama field/envelope/endpoint tambahan **belum ditetapkan**. Jangan menganggap usulan ini sebagai API yang sudah berjalan. Evidence generic/telemetry/metadata tidak boleh dinaikkan menjadi accepted leak result hanya karena memuat kata “pass”, skor 100, contract_version, atau completed=true.

Retry request yang sama mengembalikan record resmi yang sama; konflik payload tidak mengubah hasil final. Evidence tidak boleh pindah ke sesi/percobaan lain. Abort, network failure atau kontrak belum tersedia tidak boleh otomatis mereklasifikasi peserta sebagai failed. Semua pencatatan historis dipertahankan.

## Kriteria penerimaan implementasi berikutnya

1. D1–D8 terselesaikan dengan provenance sumber/persetujuan yang jelas; materi tidak dibuat dari perkiraan programmer.
2. WebXR menjalankan aksi yang ditetapkan dan merekam observasi nyata dalam simulasi; tidak hanya tombol “selesai”. Hasil skenario positif/negatif mengikuti acuan.
3. Backend menolak bare leak slug, metadata “passed”, hasil tanpa versi/konteks sah, urutan tidak lengkap, foreign session, snapshot tidak sesuai, duplikasi/conflict yang mengubah hasil final. Status HTTP/error code ditetapkan pada implementasi, bukan diklaim sudah ada.
4. Backend menerima aktivitas yang sesuai kontrak, mempertahankan perbedaan hasil sampel vs completion pembelajaran, dan tetap memerlukan seluruh required steps saat finish.
5. Retry tidak menambah official result; semua hasil resmi, progress, current/resume, dan posttest readiness konsisten. Historical rows tidak dihapus/dihitung ulang.
6. Regression assessment/readiness/VR dan WebXR lulus sesuai cakupan; lima failure Admin baseline dilaporkan terpisah. Matrix baru boleh menjadi 67 MATCH setelah caller/validator aktual tersedia; itu tetap bukan PASS perangkat.
7. QA browser/mobile/headset memverifikasi objek/interaksi, feedback, resume dan penolakan finish; tidak menggunakan database nyata. Concurrency/migration MySQL hanya pada target disposable yang terbukti, tetap gate terpisah.

## Status saat draft dibuat

Kontrak metode: BLOCKED / menunggu acuan dan keputusan domain. Implementasi actual leak test: BLOCKED. Matrix produksi: tetap 66 MATCH / 1 MISSING. Jangan menghapus required flag atau menambahkan auto-complete agar jalur tampak selesai.

Tes karakterisasi endpoint generic (bila lulus) hanya membuktikan perilaku/risiko existing, **bukan PASS acceptance leak test**. Temuan itu harus dipisahkan dari tes penolakan telemetry dan dari implementasi validator yang belum tersedia.
