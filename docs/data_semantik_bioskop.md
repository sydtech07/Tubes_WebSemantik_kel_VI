# Dataset Semantik Bioskop CINÉLOG

Dokumen ini menjelaskan data bioskop, auditorium, dan jadwal tayang yang dimodelkan ke dalam knowledge graph CINÉLOG. Dataset menggabungkan data direktori bioskop, sebagian data auditorium hasil pengumpulan dari situs resmi, dan data simulasi untuk kebutuhan demonstrasi Web Semantik.

## 1. Ringkasan dataset

Snapshot dataset yang divalidasi pada 26 November 2026:

| Komponen | Jumlah |
|---|---:|
| Bioskop | 89 |
| Koordinat bioskop lengkap | 89 |
| Jaringan bioskop | 3 |
| Kota/kabupaten pada data direktori | 38 |
| Auditorium | 560 |
| Jadwal tayang | 26.333 |
| Film yang digunakan dalam generator jadwal | 8 |

Distribusi bioskop berdasarkan jaringan:

| Jaringan | Jumlah |
|---|---:|
| CGV | 77 |
| XXI | 8 |
| Cinépolis | 4 |
| **Total** | **89** |

## 2. Sumber dan status data

### 2.1 Direktori bioskop

Dataset direktori memuat 89 bioskop dari CGV, XXI, dan Cinépolis, termasuk nama, jaringan, alamat, kota, wilayah, koordinat geografis, serta alamat situs bioskop.

Data CGV dikumpulkan melalui proses scraping dari situs resmi oleh anggota tim. Data direktori juga memuat 8 bioskop XXI dan 4 bioskop Cinépolis. Asal pengumpulan setiap kolom untuk kedua jaringan tersebut perlu mengikuti catatan pengumpulan data tim; dokumen ini tidak mengasumsikan bahwa seluruh atributnya diperoleh dengan metode yang sama.

Dalam `cinemas.csv`, 12 dari 89 baris memiliki nilai `source_url`, sedangkan 77 baris belum memiliki URL sumber yang tercatat. Kolom `website` berisi alamat situs/jadwal bioskop dan tidak selalu merupakan URL halaman sumber scraping. Karena itu, `source_url` yang kosong tidak boleh diganti dengan klaim bahwa URL sumber telah terdokumentasi.

Seluruh 89 bioskop memiliki koordinat lintang dan bujur yang terhubung dalam RDF melalui `schema:geo` dan properti koordinat. Koordinat merupakan data lokasi pada dataset proyek; tingkat presisinya mengikuti sumber dan proses pengumpulan masing-masing record.

### 2.2 Auditorium: gabungan data terperinci dan data sintetis

Dataset memuat 560 auditorium dengan ID unik. Komposisinya:

| Kelompok data | Jaringan | Jumlah auditorium | Keterangan |
|---|---|---:|---|
| Data terperinci hasil scraping | CGV | 382 | Nama dan format spesifik, misalnya Audi, 4DX, Velvet, Satin, Gold Class, dan Starium |
| Data sintetis berpola generator | CGV | 154 | Dua record `Studio 1` dan `Studio 2` untuk masing-masing dari 77 bioskop CGV |
| Data sintetis berpola generator | XXI | 16 | Dua record studio untuk masing-masing dari 8 bioskop XXI |
| Data sintetis berpola generator | Cinépolis | 8 | Dua record studio untuk masing-masing dari 4 bioskop Cinépolis |
| **Total** | **Semua jaringan** | **560** | **382 terperinci + 178 sintetis** |

Sebanyak 382 auditorium CGV terperinci dikumpulkan dari informasi auditorium CGV di web oleh anggota tim. Data tersebut tersebar pada 71 dari 77 bioskop CGV.

Sebanyak 178 record lainnya mengikuti pola yang dibuat oleh `make_auditoriums()` pada `pipeline/09_seed_cinema_schedule.py`. Generator membuat dua auditorium untuk setiap bioskop dengan atribut sintetis:

- `Studio 1`, kapasitas 120, format `Regular 2D`.
- `Studio 2`, kapasitas 150, format `Regular 2D`.

Karena generator diterapkan pada seluruh 89 bioskop, 178 record sintetis tersebut mencakup CGV, XXI, dan Cinépolis. Dengan demikian, data auditorium CGV dalam knowledge graph merupakan gabungan 382 record terperinci hasil scraping dan 154 record sintetis. Jangan menyebut seluruh 560 auditorium sebagai hasil scraping.

Hasil validasi integritas menunjukkan 560 ID auditorium unik. Seluruhnya direferensikan oleh setidaknya satu jadwal; tidak ditemukan jadwal dengan referensi auditorium yang hilang maupun auditorium yang tidak digunakan.

### 2.3 Jadwal tayang, harga, dan format

Dataset memuat 26.333 jadwal dengan periode:

- Jadwal paling awal: 18 November 2026.
- Jadwal paling akhir: 8 Desember 2026.
- Jumlah tanggal kalender: 21 hari.
- Seluruh 26.333 baris memiliki `start_datetime`.

Distribusi status:

| Status | Jumlah |
|---|---:|
| `completed` | 888 |
| `scheduled` | 25.445 |
| **Total** | **26.333** |

Jadwal, harga tiket, dan format tayang merupakan data simulasi buatan proyek, bukan jadwal maupun harga resmi yang sedang berlaku di bioskop. Dataset disiapkan untuk demonstrasi relasi semantik antara film, bioskop, auditorium, waktu pemutaran, dan penawaran tiket.

Generator pada `pipeline/09_seed_cinema_schedule.py` saat ini memiliki aturan berikut:

- Menggunakan delapan film terpopuler berdasarkan `tmdb_popularity` dari `data/clean/movies.csv`.
- Membuat dua auditorium sintetis untuk setiap bioskop jika fungsi pembentukan auditorium dijalankan.
- Membuat delapan jadwal per bioskop per hari: empat slot untuk masing-masing dari dua studio.
- Slot waktu dasar: 10:00, 13:00, 16:00, dan 19:00.
- Menggunakan runtime film dan buffer 15 menit untuk menghitung waktu selesai.
- Menggunakan harga simulasi IDR 45.000 pada hari kerja dan IDR 55.000 pada akhir pekan.
- Menggunakan format tayang `2D` dan bahasa subtitle `id`.
- Menetapkan status awal jadwal yang dibuat generator sebagai `scheduled`.
- Mengosongkan `ticket_url` dan `source_url` karena data tersebut bukan jadwal resmi.

Untuk 89 bioskop, konfigurasi generator saat ini menghasilkan 89 × 8 = 712 jadwal per hari. Distribusi CSV menunjukkan 712 jadwal per hari untuk periode 25 November–8 Desember 2026. Dataset keseluruhan juga mempertahankan baris dari periode sebelumnya; oleh sebab itu 26.333 jadwal tidak boleh diklaim sebagai hasil satu kali eksekusi konfigurasi generator saat ini.

Jadwal paling awal hingga paling akhir, status, dan jumlah per hari merupakan snapshot CSV ketika dokumen ini diperbarui. Jika CSV diperbarui, angka dalam dokumen ini perlu divalidasi kembali.

## 3. Pipeline data

Berkas utama yang digunakan dalam pipeline:

| Berkas | Fungsi |
|---|---|
| `data/clean/cinemas.csv` | Direktori bioskop dan koordinat |
| `data/clean/auditoriums.csv` | Data auditorium hasil scraping dan data sintetis |
| `data/clean/screenings.csv` | Jadwal tayang simulasi |
| `data/clean/movies.csv` | Data film bersih yang digunakan untuk jadwal |
| `pipeline/09_seed_cinema_schedule.py` | Membuat/menambahkan data auditorium sintetis dan jadwal simulasi |
| `pipeline/04_build_rdf.py` | Membentuk graph RDF dari data bersih |
| `pipeline/05_load_fuseki.py` | Memuat data RDF dan ontologi ke Fuseki |
| `pipeline/rdfcommon.py` | Namespace, pembacaan CSV, dan pemuatan ontologi |

Alur konseptual:

1. Data direktori bioskop dan auditorium terperinci dikumpulkan dari sumber web yang digunakan tim.
2. Data auditorium sintetis dan jadwal simulasi dibuat menggunakan generator.
3. `pipeline/04_build_rdf.py` membaca CSV bersih dan membangun `data/rdf/cinelog-data.ttl`.
4. `pipeline/05_load_fuseki.py` memuat graph data serta ontologi ke dataset `cinelog` pada Fuseki.
5. Dataset divalidasi dengan query SPARQL pada `http://localhost:3030/cinelog/sparql`.

**Peringatan saat regenerasi:** eksekusi `09_seed_cinema_schedule.py` tanpa opsi tambahan menulis ulang `auditoriums.csv` dan `screenings.csv` berdasarkan data yang dihasilkan fungsi generator. Hal ini dapat menggantikan 382 record auditorium CGV terperinci yang sudah dikumpulkan. Untuk mempertahankan data yang sudah ada, pahami dan gunakan opsi `--extend` atau `--only-missing` sesuai tujuan; selalu buat salinan cadangan CSV sebelum menjalankan generator.

Setelah perubahan CSV, bangun ulang RDF dan muat ulang Fuseki hanya bila memang diperlukan:

```powershell
.\pipeline\venv\Scripts\python.exe pipeline/04_build_rdf.py
.\pipeline\venv\Scripts\python.exe pipeline/05_load_fuseki.py
```

## 4. Model RDF dan relasi utama

Namespace utama:

```turtle
@prefix cin: <http://localhost:8000/ontology#> .
@prefix schema: <https://schema.org/> .
```

Model semantik utama:

- `cin:Cinema` merupakan subclass `schema:MovieTheater`.
- `cin:Auditorium` merupakan subclass `schema:Place` dan terhubung ke bioskop induk melalui `cin:partOfCinema`; relasi dari bioskop ke auditorium menggunakan `cin:hasAuditorium`.
- `cin:ScreeningEvent` merupakan subclass `schema:ScreeningEvent`, terhubung ke film melalui `schema:workPresented`, ke bioskop melalui `cin:heldAtCinema` dan `schema:location`, serta ke auditorium melalui `cin:screenedInAuditorium`.
- Waktu mulai dan selesai direpresentasikan dengan `schema:startDate` dan `schema:endDate`.
- `cin:GeoCoordinates` merupakan subclass `schema:GeoCoordinates` dan terhubung dari bioskop melalui `schema:geo` serta `cin:hasGeoCoordinates`.
- Penawaran harga dimodelkan menggunakan `schema:offers` dan `schema:Offer`.

## 5. Hasil validasi RDF dan Fuseki

Snapshot laporan RDF:

| Entitas | Jumlah |
|---|---:|
| Film | 500 |
| Orang | 7.594 |
| Genre | 19 |
| Keyword | 1.934 |
| Relasi peran pemeran | 6.717 |
| Bioskop | 89 |
| Koordinat bioskop | 89 |
| Auditorium | 560 |
| Jadwal tayang | 26.333 |
| Film tertaut Wikidata | 417 |
| Data dilewati saat pembentukan RDF | 0 |

Jumlah triple:

| Komponen | Jumlah |
|---|---:|
| `data/rdf/cinelog-data.ttl` | 586.377 |
| `ontology/cinelog.ttl` | 167 |
| **Gabungan yang dimuat ke Fuseki** | **586.544** |

Jumlah 586.377 pada `data/rdf/rdf_report.json` adalah triple data hasil konversi CSV. Ontologi dimuat secara terpisah dengan 167 triple. Query total triple pada Fuseki menghasilkan 586.544, sama dengan jumlah gabungan kedua berkas lokal.

Validasi SPARQL memastikan:

- 89 dari 89 bioskop memiliki koordinat lengkap.
- 560 dari 560 auditorium terhubung ke bioskop induk.
- 26.333 dari 26.333 jadwal memiliki relasi ke film, bioskop, dan waktu mulai.
- 417 film memiliki tautan Wikidata melalui `owl:sameAs`.

## 6. Query SPARQL

Contoh query disimpan pada folder `sparql/`, termasuk `screenings.rq` untuk mengambil jadwal, film, bioskop, auditorium, format, status, serta harga simulasi.

Endpoint query Fuseki:

```text
http://localhost:3030/cinelog/sparql
```

**Catatan penggunaan data:** jadwal, harga, dan format tayang pada dataset ini ditujukan untuk demonstrasi akademik. Jangan menampilkannya sebagai informasi operasional atau jadwal resmi bioskop.
