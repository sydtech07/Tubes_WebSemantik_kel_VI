@extends('layouts.app')
@section('title', 'Rekonsiliasi Wikidata - Admin CINÉLOG')
@section('content')
<header class="mb-4"><span class="cl-kicker">Admin · Rekonsiliasi</span><h1 class="h3">{{ $title }}</h1><p class="cl-sub">Pilih entitas Wikidata yang benar-benar merujuk film ini. Tautan akan disimpan sebagai <code>owl:sameAs</code>.</p></header>
<section class="cl-panel"><h2 class="h5">Kandidat Wikidata</h2>
@forelse($candidates as $candidate)<form method="post" action="{{ route('admin.data-quality.reconcile', ['tmdbId' => $tmdbId]) }}" class="border rounded p-3 mb-3">@csrf<input type="hidden" name="wikidata_id" value="{{ $candidate['id'] }}"><div class="d-flex flex-wrap justify-content-between gap-3 align-items-center"><div><strong>{{ $candidate['label'] }}</strong> <code>{{ $candidate['id'] }}</code><p class="cl-sub small mb-1">{{ $candidate['description'] ?: 'Tidak ada deskripsi' }}</p><a href="{{ $candidate['url'] }}" target="_blank" rel="noopener">Tinjau di Wikidata</a></div><button class="btn btn-cl" type="submit">Simpan tautan ini</button></div></form>
@empty<p class="cl-sub">Tidak ditemukan kandidat. Periksa ejaan atau coba lagi nanti.</p>@endforelse
<a class="btn btn-ghost" href="{{ route('admin.data-quality', ['issue' => 'wikidata']) }}">Kembali ke antrean</a></section>
@endsection
