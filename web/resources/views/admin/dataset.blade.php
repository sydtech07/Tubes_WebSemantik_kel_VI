@extends('layouts.app')
@section('title', 'Status dataset - CINÉLOG')
@section('content')
<header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div><span class="cl-kicker mb-2">Admin</span><h1 class="h3 mb-1">Status dataset</h1><p class="cl-sub mb-0">Pantau data semantik dan kecocokannya dengan sumber CSV.</p></div>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-ghost">Kembali ke dashboard</a>
</header>
<div class="row g-3 mb-4">
    <div class="col-md-6"><section class="cl-panel h-100"><h2>Kesehatan Fuseki</h2>
        @if($status)
            <p class="text-success fw-bold">Terhubung · query berhasil</p>
            <p class="mb-1">{{ number_format($status['triples']) }} triple pada graph default</p>
            <p class="cl-sub small mb-0">Diperiksa {{ \Carbon\Carbon::parse($status['checked'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB. Hasil disimpan maksimal 60 detik.</p>
        @else
            <p class="text-warning fw-bold">Belum dapat diperiksa</p><p class="cl-sub mb-0">Fuseki tidak dapat dihubungi atau respons query tidak valid. Periksa layanan dan konfigurasi koneksinya, lalu muat ulang halaman.</p>
        @endif
    </section></div>
    <div class="col-md-6"><section class="cl-panel h-100"><h2>Riwayat pemutakhiran</h2>
        <dl class="mb-0"><dt>{{ ($loaded['source'] ?? '') === 'log_mtime' ? 'Log pemuatan terakhir diperbarui' : 'Data terakhir dimuat' }}</dt><dd>{{ isset($loaded['completed_at']) ? \Carbon\Carbon::parse($loaded['completed_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum tercatat' }}
        @if($loaded)<span class="d-block cl-sub small">Verifikasi triple saat pemuatan: {{ ($loaded['verified'] ?? false) ? 'cocok' : 'berbeda' }}.</span>@endif</dd>
        <dt>Unduhan TMDB terakhir</dt><dd>{{ isset($synced['completed_at']) ? \Carbon\Carbon::parse($synced['completed_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB' : 'Belum tercatat' }}
        @if(($synced['source'] ?? '') === 'raw')<span class="d-block cl-sub small">Berdasarkan waktu unduhan terbaru (_fetched_at) di berkas film TMDB yang tersimpan.</span>
        @elseif($synced)<span class="d-block cl-sub small">{{ $synced['downloaded'] ?? 0 }} film diunduh; {{ $synced['skipped'] ?? 0 }} dilewati; {{ $synced['failed'] ?? 0 }} gagal.</span>@endif</dd></dl>
        @if(($loaded['source'] ?? '') === 'log_mtime')<p class="cl-sub small">Log lama mencatat pemuatan dan verifikasi berhasil untuk {{ number_format($loaded['triples']) }} triple. Tanggal di atas adalah waktu perubahan berkas log, bukan tanggal eksekusi yang terverifikasi; log lama hanya mencatat jam.</p>@endif
        <p class="cl-sub small mb-0">Unduhan TMDB belum berarti data sudah dimuat ke Fuseki. Pemuatan berikutnya melalui pipeline akan mencatat waktu selesai secara langsung.</p>
    </section></div>
</div>
<section class="cl-panel mb-4"><h2>Jumlah entitas Fuseki dan CSV</h2>
    <p class="cl-sub small">Perbandingan otomatis menghitung entitas unik di Fuseki dan ID unik tidak kosong pada CSV. Jumlah triple berbeda dari jumlah baris CSV.</p>
    <div class="table-responsive"><table class="table align-middle cl-admin-table"><thead><tr><th>Entitas</th><th>Fuseki</th><th>CSV</th><th>Pemeriksaan</th></tr></thead><tbody>
    @if($status)
        @foreach($status['rows'] as $row)<tr><td>{{ $row['label'] }}</td><td>{{ number_format($row['actual']) }}</td><td>{{ $row['csv'] === null ? 'Tidak tersedia' : number_format($row['csv']) }}</td><td>
        @if($row['csv'] === null)<span class="text-warning">Belum dapat dibandingkan</span>
        @elseif($row['csv'] === $row['actual'])<span class="text-success">Cocok</span>
        @else<span class="text-warning">Berbeda ({{ $row['actual'] - $row['csv'] > 0 ? '+' : '' }}{{ $row['actual'] - $row['csv'] }})</span>@endif
        </td></tr>@endforeach
    @else<tr><td colspan="4" class="cl-sub">Hitungan tidak tersedia; nilai nol tidak diasumsikan ketika koneksi gagal.</td></tr>@endif
    </tbody></table></div>
    <p class="cl-sub small mb-0">Jumlah yang cocok belum menjamin seluruh atribut sama. Gunakan validasi lengkap untuk memeriksa relasi dan isi data.</p>
</section>
<section class="cl-panel"><h2>Perintah pemeliharaan</h2><p class="cl-sub">Jalankan dari terminal di folder utama proyek dengan environment Python pipeline yang sudah disiapkan. Halaman ini tidak menjalankan skrip.</p>
    <h3 class="h6">Periksa layanan dan validasi lengkap</h3>
    <pre class="overflow-auto p-3"><code>docker compose ps
python pipeline/06_validate_sparql.py --endpoint http://localhost:3030/cinelog</code></pre>
    <h3 class="h6">Perbarui dataset bila diperlukan</h3>
    <p class="cl-sub small">Unduhan memakai konfigurasi TMDB pada environment pipeline. Langkah pemuatan mengganti graph default dengan RDF yang dibangun dari CSV.</p>
    <pre class="overflow-auto p-3"><code>python pipeline/01_fetch_tmdb.py
python pipeline/02_clean.py
python pipeline/04_build_rdf.py
python pipeline/05_load_fuseki.py --url http://localhost:3030/cinelog</code></pre>
    <p class="cl-sub small mb-0">Log pipeline tersedia di data/logs. Pemuatan langsung melalui antarmuka Fuseki tidak tercatat dalam riwayat pipeline di atas.</p>
</section>
@endsection
