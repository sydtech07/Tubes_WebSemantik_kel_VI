# Fase 5 — Kualitas data dan operasi booking

## Kualitas data film

Dashboard admin `AdminDataQuality` menghitung film yang belum tertaut ke Wikidata, tidak memiliki poster, tidak memiliki genre, atau tidak memiliki sinopsis Bahasa Indonesia. Hitungan dan daftar berasal dari query SPARQL pada dataset Fuseki, sehingga nilainya mengikuti graph yang sedang dimuat. Daftar tabel menampilkan sampai 100 baris per kategori.

Untuk film tanpa tautan Wikidata, admin dapat membuka pencarian kandidat berdasarkan judul. Pencarian memakai Wikidata Entity Search API. Admin meninjau deskripsi dan halaman entitas, kemudian memilih kandidat. Aksi tersebut mengganti tautan Wikidata film di Fuseki menjadi `owl:sameAs` dan memperbarui `movies.wikidata_id` di MariaDB. Tindakan hanya tersedia pada route admin.

## Operasi booking dan pembayaran

Halaman admin booking menyediakan filter status, identitas pemesan, jadwal, kursi, nilai transaksi, masa tahan, dan alasan status. Admin dapat meminta sinkronisasi ulang dengan Status API Midtrans. Untuk booking pending tanpa order/token Midtrans, admin dapat melepas lock kursi secara manual; booking ditandai gagal dengan alasan `admin_manual_release` dan baris kursi historis tetap disimpan.

Jika booking mempunyai referensi transaksi Midtrans, pelepasan terlebih dahulu menjalankan sinkronisasi. Kursi hanya dilepas bila Status API mengonfirmasi status gagal/kedaluwarsa atau transaksi terkonfirmasi tidak ada sesuai aturan masa tahan. Jika transaksi masih pending atau status tidak dapat diverifikasi, lock tetap dipertahankan. Booking paid/completed tidak menyediakan aksi lepas kursi.

## Batasan operasional

Kandidat Wikidata adalah saran pencarian; kecocokan tetap diputuskan admin. SHACL tidak ditambahkan pada fase ini. Rekonsiliasi menulis ke graph Fuseki dan tabel MariaDB; proses pembangunan ulang graph dari CSV perlu mempertahankan hasil rekonsiliasi agar tautan tidak hilang pada pemuatan dataset selanjutnya.
