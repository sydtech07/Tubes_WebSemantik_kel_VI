# Laporan Implementasi Basis Data CINÉLOG

## 1. Pendahuluan

CINÉLOG adalah aplikasi katalog dan komunitas film yang menggabungkan data semantik film dengan fitur interaksi pengguna. Sistem mengolah metadata film dari TMDB menjadi RDF, menghubungkannya dengan data bioskop, lalu menyajikannya melalui aplikasi web Laravel. Masalah yang ditangani adalah penyediaan katalog film yang dapat ditelusuri menurut metadata dan relasi semantik, sekaligus menyediakan tempat bagi pengguna untuk memberi ulasan, menyimpan daftar tontonan, melihat bioskop dan jadwal, serta memesan kursi.

Pengguna utama CINÉLOG adalah penonton yang mencari informasi film dan jadwal bioskop. Pengguna terdaftar dapat mengelola ulasan, watchlist, rating bioskop, dan booking. Admin mengelola ulasan melalui dashboard. Data bioskop berasal dari direktori proyek; jadwal dan auditorium untuk demonstrasi merupakan data sintetis.

Fitur utama:

1. Katalog, pencarian, dan halaman detail film dengan data semantik.
2. Akun pengguna, profil, ulasan, rating, dan watchlist.
3. Direktori bioskop, peta/koordinat, dan rating komunitas bioskop.
4. Penelusuran jadwal tayang berdasarkan film/bioskop.
5. Pemilihan kursi, booking, dan konfirmasi pembayaran Midtrans.
6. Chatbot rekomendasi film dengan riwayat percakapan.

## 2. Desain Basis Data

### 2.1 Arsitektur penyimpanan data

CINÉLOG memakai penyimpanan multi-model. MariaDB 10.11 menyimpan data relasional dan transaksional seperti akun, ulasan, watchlist, booking, dan rating bioskop. Apache Jena Fuseki menyimpan knowledge graph RDF untuk film, genre, orang/kru, bioskop, koordinat, auditorium, dan jadwal; aplikasi menanyakannya melalui SPARQL. MongoDB 7 menyimpan sesi dan pesan chatbot. Tidak ada Redis yang dikonfigurasi sebagai layanan pada Docker Compose.

Aplikasi web menggunakan Laravel 13 dan PHP 8.3. Eloquent ORM mengakses tabel relasional melalui koneksi MariaDB/MySQL PDO; kelas repository dan service mengakses Fuseki melalui HTTP/SPARQL. Pipeline Python mengambil dan membersihkan data, menyusun RDF, memuatnya ke Fuseki, serta menjalankan validasi.

### 2.2 ERD relasional

```mermaid
erDiagram
    USERS ||--o{ REVIEWS : menulis
    MOVIES ||--o{ REVIEWS : menerima
    USERS ||--o{ WATCHLISTS : memiliki
    MOVIES ||--o{ WATCHLISTS : disimpan
    MOVIES ||--o{ MOVIE_GENRES : diklasifikasikan
    GENRES ||--o{ MOVIE_GENRES : mengelompokkan
    MOVIES ||--o{ MOVIE_CREDITS : memiliki
    PEOPLE ||--o{ MOVIE_CREDITS : terlibat
    USERS ||--o{ BOOKINGS : membuat
    BOOKINGS ||--|{ BOOKING_SEATS : mencakup
    USERS ||--o{ CINEMA_REVIEWS : memberi
```

Film, genre, orang, bioskop dan jadwal tayang terutama berada di Fuseki sebagai relasi RDF, bukan seluruhnya sebagai tabel MariaDB. ERD di atas merangkum relasi transaksional utama. Tabel `review_audit` mencatat perubahan/penghapusan ulasan. Tabel `external_reviews` menyimpan ulasan eksternal secara terpisah dari ulasan pengguna.

### 2.3 Kamus data ringkas

| Tabel | Kolom penting dan tipe | Constraint utama |
|---|---|---|
| `users` | `id BIGINT`, `name VARCHAR(100)`, `email VARCHAR(190)`, `password VARCHAR(255)`, `role ENUM` | PK `id`, email unik, role `user/admin` |
| `movies` | `id BIGINT`, `tmdb_id INT`, `title VARCHAR(255)`, `slug VARCHAR(300)`, `release_date DATE`, `runtime SMALLINT`, `reviews_count INT`, `avg_rating DECIMAL(4,2)` | TMDB ID dan slug unik; runtime positif bila terisi; agregat 0–10 |
| `reviews` | `id BIGINT`, `user_id BIGINT`, `movie_id BIGINT`, `rating TINYINT`, `title VARCHAR(150)`, `body TEXT`, `contains_spoiler TINYINT` | Satu ulasan per pengguna-film; rating 1–10; FK ke user dan film |
| `genres` / `movie_genres` | ID genre, nama; `movie_id`, `genre_id` | ID/nama genre unik; PK gabungan penghubung; FK cascade |
| `people` / `movie_credits` | ID TMDB/nama; film, orang, jenis kredit, peran | ID TMDB unik; kredit unik per film-orang-jenis-peran; FK |
| `watchlists` | `user_id BIGINT`, `movie_id BIGINT`, `added_at TIMESTAMP` | PK gabungan user-film; FK cascade |
| `bookings` | `id`, `user_id`, `screening_iri`, `show_start`, `seat_count`, `total_amount`, `status`, ID/token Midtrans | FK user; status booking; ID order Midtrans unik bila terisi |
| `booking_seats` | `id`, `booking_id`, `screening_iri`, `seat_code` | Unik gabungan screening-kursi; FK booking cascade |
| `cinema_reviews` | `id`, `user_id`, `cinema_id`, `rating TINYINT` | Unik per user-bioskop; FK user; rating divalidasi 1–5 oleh aplikasi |

### 2.4 Normalisasi dan denormalisasi

Genre dan film dipisah melalui `genres` dan tabel penghubung `movie_genres`, sedangkan orang dan kredit film dipisah ke `people` dan `movie_credits`. Pemisahan ini menghindari pengulangan genre atau data orang pada setiap film dan mendukung relasi banyak-ke-banyak.

Pada `movies`, `reviews_count` dan `avg_rating` disimpan sebagai agregat terdenormalisasi agar ringkasan rating dapat dibaca langsung. Trigger insert/update/delete ulasan memanggil `sp_refresh_movie_rating` untuk menjaga agregat. Penghapusan user ditangani trigger khusus yang menghapus ulasan secara eksplisit agar trigger agregat tetap berjalan. View `v_top_movies` menggunakan fungsi rating berbobot Bayesian untuk mengurangi dominasi film dengan jumlah ulasan yang sangat sedikit.

## 3. Implementasi

### 3.1 Komponen aplikasi dan basis data

Laravel 13 (PHP 8.3) memakai Eloquent dan PDO MariaDB/MySQL untuk tabel transaksional. Data semantik diakses melalui `SparqlClient`, `MovieRepository`, `CinemaRepository`, dan `ScreeningRepository`. Fuseki menjadi endpoint SPARQL; MongoDB menjadi penyimpanan dokumen untuk riwayat chatbot. Docker Compose mengorkestrasi MariaDB 10.11, Fuseki, MongoDB 7, dan aplikasi.

Data direktori bioskop dibaca dari berkas CSV/JSON proyek dan dimasukkan ke knowledge graph. Dataset bioskop yang didokumentasikan mencakup 13 bioskop, koordinat untuk 13 lokasi, 26 auditorium sintetis, dan 728 jadwal sintetis untuk 17–23 November 2026. Harga, kapasitas, format, subtitle, dan jadwal tersebut adalah data simulasi akademik, bukan jadwal resmi bioskop. Halaman bioskop menampilkan direktori dan rating komunitas; halaman jadwal mengambil event RDF melalui SPARQL.

### 3.2 Objek basis data

| Nama | Jenis | Kegunaan |
|---|---|---|
| `v_movie_summary` | View | Ringkasan film dengan genre dan sutradara |
| `v_top_movies` | View | Daftar film yang memiliki ulasan beserta weighted rating |
| `fn_weighted_rating` | Function | Menghitung rating berbobot berdasarkan rata-rata global, jumlah ulasan, dan ambang minimum |
| `sp_refresh_movie_rating` | Procedure | Menghitung ulang jumlah dan rata-rata ulasan sebuah film |
| `sp_upsert_review` | Procedure | Menambah/memperbarui ulasan dalam transaksi dengan penanganan kesalahan |
| `trg_reviews_ai` | Trigger | Memperbarui agregat setelah ulasan dibuat |
| `trg_reviews_au` | Trigger | Menulis audit perubahan rating dan menyegarkan agregat |
| `trg_reviews_ad` | Trigger | Mencatat penghapusan ulasan dan menyegarkan agregat |
| `trg_users_bd` | Trigger | Menghapus ulasan secara eksplisit sebelum user dihapus |

### 3.3 Query lanjutan dan contoh hasil

Query berikut dipilih dari validasi SPARQL yang tercatat pada dataset lokal. Prefix `cin:` dan `schema:` mengikuti namespace pada berkas query proyek.

**1. Berapa film pada setiap genre?**

```sparql
SELECT ?genre (COUNT(DISTINCT ?m) AS ?n) WHERE {
  ?m schema:genre ?g . ?g rdfs:label ?genre
} GROUP BY ?genre ORDER BY DESC(?n)
```

Contoh hasil: Comedy 164 film; Thriller 144; Action 103. Query validasi menghasilkan 19 baris genre.

**2. Film mana yang paling populer menurut skor TMDB?**

```sparql
SELECT ?title WHERE {
  ?m a cin:Movie ; schema:name ?title ; cin:popularity ?p
} ORDER BY DESC(?p) LIMIT 1
```

Hasil uji: *Heart of the Beast*.

**3. Siapa aktor dengan jumlah film terbanyak di dataset?**

```sparql
SELECT ?name (COUNT(DISTINCT ?m) AS ?n) WHERE {
  ?m schema:actor ?a . ?a schema:name ?name
} GROUP BY ?a ?name ORDER BY DESC(?n) LIMIT 1
```

Hasil uji: Giancarlo Esposito, 6 film.

**4. Berapa film yang belum tertaut ke Wikidata?**

```sparql
SELECT (COUNT(DISTINCT ?m) AS ?n) WHERE {
  ?m a cin:Movie . FILTER NOT EXISTS { ?m owl:sameAs ?w }
}
```

Hasil uji: 83 film belum memiliki tautan `owl:sameAs` ke Wikidata.

**5. Bagaimana jadwal film terhubung ke bioskop dan harga tiket?**

```sparql
SELECT ?start ?movieTitle ?cinemaName ?auditoriumName ?format ?price ?currency
WHERE {
  ?screening a cin:ScreeningEvent ; schema:workPresented ?movie ;
             schema:startDate ?start ; cin:heldAtCinema ?cinema .
  ?movie schema:name ?movieTitle . ?cinema schema:name ?cinemaName .
  OPTIONAL { ?screening cin:screenedInAuditorium ?room . ?room schema:name ?auditoriumName }
  OPTIONAL { ?screening schema:videoFormat ?format }
  OPTIONAL { ?screening schema:offers ?offer .
             ?offer schema:price ?price ; schema:priceCurrency ?currency }
}
ORDER BY ?start
```

Query mengambil event, judul, bioskop, auditorium, format, dan harga. Validasi endpoint pada dataset yang diuji mencatat 16.221 jadwal terhubung ke film, bioskop, dan waktu mulai. Dataset demo bioskop yang lebih kecil didokumentasikan terpisah sebagai 728 jadwal sintetis.

## 4. Transaksi dan Keamanan

### 4.1 Race condition pemesanan kursi

Jika dua pengguna memesan kursi yang sama hampir bersamaan, pemeriksaan ketersediaan di aplikasi saja dapat membuat keduanya melihat kursi kosong dan sama-sama melanjutkan. CINÉLOG menyimpan booking dan kursi dalam transaksi database. Constraint unik `(screening_iri, seat_code)` pada `booking_seats` menjadi penentu akhir: hanya satu transaksi yang dapat menyimpan kursi tersebut. Transaksi yang gagal dibatalkan, dan aplikasi mengembalikan pesan bahwa kursi baru saja dipesan pengguna lain.

Pembayaran juga memakai transaksi dan `lockForUpdate()` untuk mengunci booking saat notifikasi diproses. Status paid/completed diperiksa agar notifikasi berulang tidak memproses pembayaran kembali. Validasi signature SHA-512, mata uang, dan jumlah pembayaran mendahului perubahan status. Mekanisme ini terdapat pada `BookingController`, `PaymentStatus`, serta `MidtransWebhookController`.

### 4.2 Role dan kontrol akses

| Role | Katalog dan jadwal | Ulasan/watchlist/rating | Booking sendiri | Administrasi ulasan |
|---|---|---|---|---|
| Pengunjung | Baca | Tidak | Tidak | Tidak |
| Pengguna terdaftar | Baca | Buat/ubah data milik sendiri | Buat dan lihat booking milik sendiri | Tidak |
| Admin | Baca | Sesuai akses akun | Tetap dibatasi berdasarkan pemilik booking | Kelola melalui dashboard admin |

Route admin dilindungi middleware `admin`; route fitur pengguna memakai autentikasi. Kontrol kepemilikan booking memeriksa `user_id` sebelum detail, receipt, atau pembayaran diakses. Kolom role tidak termasuk field yang dapat diisi melalui form profil. Validasi input, constraint unik dan foreign key melengkapi pemeriksaan aplikasi.

### 4.3 Data pribadi

Data akun yang disimpan mencakup nama, email, hash password, token sesi/remember token, dan waktu verifikasi email. Aktivitas pengguna mencakup ulasan, watchlist, rating bioskop, booking, serta riwayat chatbot yang dikaitkan dengan `user_id`. Laravel melakukan hashing password; model user menyembunyikan password dan remember token dari serialisasi. Akses booking dibatasi ke pemiliknya, dan koleksi pesan chatbot memiliki indeks TTL 90 hari. Kunci layanan dan kredensial berada di berkas `.env` yang dikecualikan dari Git.

## 5. Pencadangan dan Pemulihan

MariaDB, MongoDB, dan Fuseki menggunakan Docker volume agar data bertahan ketika container dihentikan. Volume bukan salinan backup; backup dan pemulihan harus dilakukan melalui ekspor database/dataset dan diuji pada lingkungan pemulihan terpisah. Hasil uji restore serta target RPO/RTO dicatat setelah prosedur tersebut dijalankan.

## 6. Penutup

CINÉLOG menggabungkan katalog film semantik dengan transaksi ulasan, rating bioskop, booking, dan pembayaran. Data RDF mendukung relasi film, orang, bioskop, auditorium, koordinat, dan jadwal dalam query SPARQL; MariaDB menjaga konsistensi data pengguna dan transaksi. Keterbatasan utama demo bioskop adalah data jadwal, kapasitas, dan harga yang sintetis, serta data direktori yang terbatas pada dataset proyek. Pengembangan berikutnya dapat memakai jadwal resmi, mengotomatisasi backup/restore, dan memperluas pengujian beban serta konkurensi.

## Lampiran

### A. Repositori dan commit

Repositori: https://github.com/sydtech07/Tubes_WebSemantik_kel_VI  
Commit yang ditinjau: `cae18d5ffe7de98102bc27f6a093624d1593f8b3` (`perbaikan UI & chatbot tipis - tipis`, 25 November 2026).

### B. Pembagian kerja

| Nama | NIM | Bagian yang dikerjakan | Kontribusi |
|---|---|---|---:|
| [Isi nama anggota] | [Isi NIM] | [Isi berdasarkan kontribusi aktual] | [ ]% |
| [Isi nama anggota] | [Isi NIM] | [Isi berdasarkan kontribusi aktual] | [ ]% |
| [Tambahkan baris sesuai jumlah anggota] | | | |

### C. Menjalankan aplikasi

Petunjuk persiapan lingkungan, menjalankan Docker Compose, migrasi Laravel, pemuatan RDF, dan validasi tersedia pada README repositori.
