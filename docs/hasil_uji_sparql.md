# Hasil Uji Validasi SPARQL CINÉLOG

Dokumen ini mencatat hasil validasi dataset pada Apache Jena Fuseki setelah pembaruan dataset bioskop, auditorium, dan jadwal tayang.

- Endpoint SPARQL: `http://localhost:3030/cinelog/sparql`
- Dataset Fuseki: `cinelog`
- Namespace CINÉLOG: `http://localhost:8000/ontology#`
- Namespace Schema.org: `https://schema.org/`
- Snapshot pengujian: 26 November 2026

## Tabel A. Hasil pengujian kasus SPARQL

| No. | Uji kasus | Statement kueri SPARQL (ringkas) | Hasil yang diharapkan | Hasil aktual | Status |
|---:|---|---|---:|---:|---|
| 1 | Hitung seluruh film | `SELECT (COUNT(DISTINCT ?m) AS ?n) WHERE { ?m a cin:Movie }` | 500 | 500 | Valid |
| 2 | Hitung seluruh genre | `SELECT (COUNT(DISTINCT ?g) AS ?n) WHERE { ?g a cin:Genre }` | 19 | 19 | Valid |
| 3 | Hitung film bergenre Drama | `?m schema:genre ?g . ?g rdfs:label "Drama"@en` | 189 | 189 | Valid |
| 4 | Distribusi film untuk seluruh genre | `SELECT ?genre (COUNT(DISTINCT ?m) AS ?n) ... GROUP BY ?genre` | 19 genre | 19 baris hasil | Valid |
| 5 | Distribusi film berdasarkan bulan rilis | `SELECT ?bulan (COUNT(DISTINCT ?m) AS ?n) ... GROUP BY ?bulan` | 7 bulan | 7 baris hasil | Valid |
| 6 | Hitung film yang rilis pada September 2026 | Filter `schema:datePublished` antara 2026-09-01 dan 2026-09-30 | 94 | 94 | Valid |
| 7 | Hitung film berdurasi lebih dari 150 menit | `?m cin:runtimeMinutes ?r . FILTER(?r > 150)` | 45 | 45 | Valid |
| 8 | Hitung film yang disutradarai Tyler Perry | `?m schema:director ?p . ?p schema:name "Tyler Perry"` | 3 | 3 | Valid |
| 9 | Film dengan popularitas tertinggi | Urutkan `cin:popularity` menurun, `LIMIT 1` | Heart of the Beast | Heart of the Beast | Valid |
| 10 | Hitung pemeran Heart of the Beast | `?m schema:name "Heart of the Beast" ; schema:actor ?a` | 5 | 5 | Valid |
| 11 | Hitung peran/karakter pada Heart of the Beast | `?m cin:hasCastRole ?r` untuk film tersebut | 5 | 5 | Valid |
| 12 | Aktor yang tampil di film terbanyak | Kelompokkan aktor dan hitung film unik, urut menurun | Giancarlo Esposito (6 film) | Giancarlo Esposito (6 film) | Valid |
| 13 | Film dengan genre Comedy sekaligus Drama | Dua pola `schema:genre` dengan label Comedy dan Drama | 50 | 50 | Valid |
| 14 | Hitung film yang tertaut ke Wikidata | `?m a cin:Movie ; owl:sameAs ?w` dengan URI Wikidata | 417 | 417 | Valid |
| 15 | Hitung film yang belum tertaut ke Wikidata | `FILTER NOT EXISTS { ?m owl:sameAs ?w }` | 83 | 83 | Valid |
| 16 | Hitung seluruh bioskop | `SELECT (COUNT(DISTINCT ?c) AS ?n) WHERE { ?c a cin:Cinema }` | 89 | 89 | Valid |
| 17 | Hitung bioskop dengan koordinat lengkap | Bioskop memiliki `schema:geo`, latitude, dan longitude | 89 | 89 | Valid |
| 18 | Distribusi bioskop berdasarkan jaringan | Kelompokkan `cin:cinemaChain` | CGV 77; XXI 8; Cinépolis 4 | CGV 77; XXI 8; Cinépolis 4 | Valid |
| 19 | Hitung seluruh auditorium | `SELECT (COUNT(DISTINCT ?a) AS ?n) WHERE { ?a a cin:Auditorium }` | 560 | 560 | Valid |
| 20 | Hitung auditorium yang terhubung ke bioskop induk | `?a a cin:Auditorium ; cin:partOfCinema ?cinema` | 560 | 560 | Valid |
| 21 | Hitung seluruh jadwal tayang | `SELECT (COUNT(DISTINCT ?s) AS ?n) WHERE { ?s a cin:ScreeningEvent }` | 26.333 | 26.333 | Valid |
| 22 | Hitung jadwal dengan relasi film, bioskop, dan waktu mulai | `?s a cin:ScreeningEvent ; schema:workPresented ?movie ; cin:heldAtCinema ?cinema ; schema:startDate ?start` | 26.333 | 26.333 | Valid |

### Distribusi jaringan bioskop

| Jaringan | Jumlah bioskop |
|---|---:|
| CGV | 77 |
| XXI | 8 |
| Cinépolis | 4 |
| **Total** | **89** |

### Validasi integritas auditorium dan jadwal

Hasil pemeriksaan CSV dan SPARQL menunjukkan:

- 560 ID auditorium unik.
- Seluruh 560 auditorium direferensikan oleh setidaknya satu jadwal.
- Tidak ditemukan referensi jadwal ke auditorium yang tidak tersedia.
- Tidak ada auditorium yang tidak digunakan oleh jadwal.
- Seluruh 26.333 jadwal memiliki `start_datetime`.
- Seluruh 26.333 jadwal memiliki relasi ke film, bioskop, dan waktu mulai pada query SPARQL.

## Tabel B. Hasil pengujian prototipe Apache Jena Fuseki

| No. | Aspek pengujian | Test case | Status | Keterangan |
|---:|---|---|---|---|
| 1 | Infrastruktur | Menjalankan dan mengakses server Fuseki | Berhasil | Dataset `cinelog` dapat diakses |
| 2 | Operasi triple store | Penambahan triple | Berhasil | Operasi diuji pada endpoint Fuseki |
| 3 | Operasi triple store | Penghapusan triple | Berhasil | Operasi diuji pada endpoint Fuseki |
| 4 | Operasi query | Menghitung seluruh triple pada Fuseki | Berhasil | 586.544 triple |
| 5 | Validasi pemuatan | Membandingkan gabungan RDF data dan ontologi lokal dengan Fuseki | Berhasil | Lokal 586.377 + ontologi 167 = 586.544; Fuseki 586.544 |

## Komposisi triple RDF

Jumlah triple perlu dibaca dengan membedakan berkas data dan berkas ontologi:

| Komponen | Jumlah triple |
|---|---:|
| `data/rdf/cinelog-data.ttl` | 586.377 |
| `ontology/cinelog.ttl` | 167 |
| **Gabungan lokal** | **586.544** |
| **Fuseki** | **586.544** |
| **Selisih** | **0** |

Dengan demikian, angka `jumlah_triple: 586377` pada `data/rdf/rdf_report.json` merepresentasikan triple data hasil pembentukan RDF, bukan jumlah keseluruhan setelah ontologi dimuat. Fuseki memuat data RDF dan ontologi sehingga jumlah keseluruhannya 586.544 triple.

## Ringkasan dataset yang divalidasi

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

Sumber angka entitas adalah laporan RDF dan hasil query pada endpoint Fuseki. Pengujian pada Tabel A memvalidasi jumlah entitas dan relasi utama, bukan hanya keberadaan berkas RDF.
