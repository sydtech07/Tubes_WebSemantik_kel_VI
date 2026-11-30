@extends('layouts.app')
@section('title', 'Kualitas data - Admin CINÉLOG')
@section('content')
<header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4"><div><span class="cl-kicker">Admin</span><h1 class="h3 mb-1">Kualitas data film</h1><p class="cl-sub mb-0">Kekosongan metadata diperiksa langsung dari knowledge graph Fuseki.</p></div><a class="btn btn-ghost" href="{{ route('admin.dashboard') }}">Dashboard</a></header>
<div class="row g-3 mb-4">
@foreach($counts as $key => $item)<div class="col-6 col-xl-3"><a class="cl-panel d-block h-100 text-decoration-none {{ $issue === $key ? 'border border-info' : '' }}" href="{{ route('admin.data-quality', ['issue' => $key]) }}"><span class="cl-sub small">{{ $item['label'] }}</span><strong class="d-block fs-3">{{ number_format($item['count']) }}</strong></a></div>@endforeach
</div>
<section class="cl-panel"><h2 class="h5">{{ $counts[$issue]['label'] }}</h2><p class="cl-sub small">Daftar maksimal 100 film untuk ditinjau. Jumlah di atas dihitung untuk seluruh dataset.</p>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Film</th><th>IRI</th>@if($issue === 'wikidata')<th>Aksi</th>@endif</tr></thead><tbody>
@forelse($movies as $movie)<tr><td>{{ $movie['title'] }}</td><td class="small text-break">{{ $movie['m'] }}</td>@if($issue === 'wikidata')<td><a class="btn btn-sm btn-cl" href="{{ route('admin.data-quality.candidates', ['tmdbId' => \Illuminate\Support\Str::afterLast($movie['m'], '/')]) }}">Cari kandidat</a></td>@endif</tr>
@empty<tr><td colspan="3" class="text-center cl-sub py-4">Tidak ada film pada kategori ini.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
