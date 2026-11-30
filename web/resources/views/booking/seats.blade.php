@extends('layouts.app')
@section('title', 'Pilih Kursi - CINÉLOG')
@section('content')
<h1 class="cl-section-title">Pilih Kursi</h1>
<div class="cl-panel mb-3">
    <p class="mb-1"><strong>{{ $screening['movie_title'] }}</strong></p>
    <p class="mb-1">{{ $screening['cinema_name'] }}</p>
    <p class="mb-1">{{ \Illuminate\Support\Carbon::parse($screening['show_start'])->timezone('Asia/Jakarta')->locale('id')->translatedFormat('D, d M Y · H:i') }} WIB</p>
    <p class="mb-0">Harga per kursi: Rp {{ number_format($screening['price'], 0, ',', '.') }}</p>
</div>
<form method="POST" action="{{ route('bookings.store') }}">
    @csrf
    <input type="hidden" name="screening_iri" value="{{ $screening['iri'] }}">
    <div class="cl-panel mb-3"><div class="text-center mb-3">LAYAR</div>
        <div class="row row-cols-4 g-2">
            @foreach (range('A', 'H') as $row)
                @foreach (range(1, 12) as $number)
                    @php($seat = $row . str_pad($number, 2, '0', STR_PAD_LEFT))
                    <label class="btn btn-ghost {{ in_array($seat, $reservedSeats, true) ? 'disabled opacity-50' : '' }}">
                        <input type="checkbox" name="seats[]" value="{{ $seat }}" class="me-1"
                               {{ in_array($seat, $reservedSeats, true) ? 'disabled' : '' }}>
                        {{ $seat }}
                        @if (in_array($seat, $reservedSeats, true)) <small>(terisi)</small> @endif
                    </label>
                @endforeach
            @endforeach
        </div>
    </div>
    @error('seats')<div class="alert alert-danger">{{ $message }}</div>@enderror
    @error('screening_iri')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <button class="btn btn-cl" type="submit">Tahan Kursi</button>
</form>
@endsection
