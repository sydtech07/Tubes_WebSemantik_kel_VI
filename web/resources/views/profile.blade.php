@extends('layouts.app')
@section('title', 'Profil saya - CINÉLOG')
@section('content')
<header class="cl-profile-header mb-4">
    <span class="cl-user-avatar cl-user-avatar-lg">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
    <div><span class="cl-sub small">RUANG FILMMU</span><h1 class="h3 mt-1 mb-1">{{ $user->name }}</h1><p class="cl-sub mb-0">Bergabung {{ $user->created_at->locale('id')->translatedFormat('F Y') }}</p></div>
    <a href="#edit-profil" class="btn btn-ghost ms-sm-auto">Edit profil</a>
</header>
<div class="cl-stats mb-4">
    <div class="cl-panel"><i class="bi bi-star"></i><strong>{{ $cinemaReviewCount }}</strong><span>Bioskop diberi rating</span></div>
    <div class="cl-panel"><i class="bi bi-bookmark"></i><strong>{{ $watchlistCount }}</strong><span>Dalam watchlist</span></div>
    <div class="cl-panel"><i class="bi bi-heart"></i><strong>{{ $averageCinemaRating ? number_format($averageCinemaRating, 1) : '—' }}</strong><span>Rata-rata bioskop / 5</span></div>
</div>
<nav class="cl-chips mb-4" aria-label="Bagian profil">
    <a href="#booking-saya" class="cl-chip"><i class="bi bi-ticket-perforated"></i> Booking</a>
    <a href="#watchlist" class="cl-chip"><i class="bi bi-bookmark"></i> Watchlist</a>
    <a href="{{ route('cinemas') }}" class="cl-chip"><i class="bi bi-star"></i> Beri rating bioskop</a>
</nav>
<section id="booking-saya" class="mb-5">
    <h2 class="cl-section-title mb-4">Film yang saya booking</h2>

    @forelse ($bookings as $booking)
        @php
            $details = $booking->screening_details ?? [];
            $movieTitle = $details['movieTitle'] ?? str_replace('-', ' ', ucfirst($booking->movie_slug));
            $cinemaName = $details['cinemaName'] ?? $booking->cinema_id;
            $city = $details['city'] ?? '';
            $address = $details['address'] ?? '';
            $region = $details['region'] ?? '';
            $auditorium = $details['auditorium'] ?? 'Belum tersedia';
            $format = $details['format'] ?? '';
            $subtitle = $details['subtitle'] ?? '';
            $unitPrice = (int) ($details['ticketPrice'] ?? 0);
            $isHoldExpired = $booking->status === 'pending'
                && $booking->hold_expires_at !== null
                && $booking->hold_expires_at->lte(now());
            $statusLabel = match ($booking->status) {
                'paid' => 'Sudah dibayar',
                'completed' => 'Selesai',
                'failed' => match ($booking->status_reason) {
                    'payment_denied' => 'Pembayaran ditolak',
                    'payment_cancelled' => 'Pembayaran dibatalkan',
                    'payment_expired' => 'Pembayaran kedaluwarsa',
                    'hold_expired_no_transaction' => 'Reservasi kedaluwarsa',
                    default => 'Gagal',
                },
                'pending' => $isHoldExpired ? 'Menunggu verifikasi' : 'Menunggu pembayaran',
                default => ucfirst($booking->status),
            };
            $statusClass = match ($booking->status) {
                'paid', 'completed' => 'text-bg-success',
                'failed' => 'text-bg-danger',
                default => 'text-bg-warning',
            };
        @endphp
        <article class="cl-panel mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div class="flex-grow-1" style="min-width: 240px;">
                    <a class="h5 text-decoration-none"
                       href="{{ route('film.show', $booking->movie_slug) }}">
                        {{ $movieTitle }}
                    </a>
                    <div class="cl-sub small mt-1">
                        Booking #{{ $booking->id }}
                        @if ($booking->midtrans_order_id)
                            · Referensi {{ $booking->midtrans_order_id }}
                        @endif
                    </div>
                </div>
                <div class="text-end">
                    <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
                    <a class="btn btn-ghost btn-sm d-block mt-2"
                       href="{{ route('bookings.show', $booking) }}">
                        Detail booking
                    </a>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-12 col-lg-7">
                    <div class="fw-semibold"><i class="bi bi-building me-1"></i>{{ $cinemaName }}</div>
                    <div class="cl-sub small">
                        @if ($city){{ $city }}@endif
                        @if ($region) · {{ $region }}@endif
                        @if ($address)<br>{{ $address }}@endif
                    </div>
                    <div class="mt-2">
                        <span class="me-3"><i class="bi bi-door-open me-1"></i>{{ $auditorium }}</span>
                        @if ($format)<span class="cl-chip me-1">{{ $format }}</span>@endif
                        @if ($subtitle)<span class="cl-chip">Subtitle: {{ strtoupper($subtitle) }}</span>@endif
                    </div>
                    <div class="cl-sub small mt-2">
                        <i class="bi bi-calendar-event me-1"></i>
                        {{ $booking->show_start?->timezone('Asia/Jakarta')->translatedFormat('l, d F Y') }}
                        · {{ $booking->show_start?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                        @if ($booking->show_end)
                            – {{ $booking->show_end->timezone('Asia/Jakarta')->format('H:i') }} WIB
                        @endif
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <div class="cl-sub small mb-1">Kursi</div>
                    <div class="d-flex flex-wrap gap-1 mb-2">
                        @forelse ($booking->seats as $seat)
                            <span class="cl-chip">{{ $seat->seat_code }}</span>
                        @empty
                            <span class="cl-sub">Detail kursi tidak tersedia</span>
                        @endforelse
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span>{{ $booking->seat_count }} tiket × Rp {{ number_format($unitPrice, 0, ',', '.') }}</span>
                        <span>Rp {{ number_format($booking->total_amount, 0, ',', '.') }}</span>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fw-semibold">
                        <span>Total</span>
                        <span>Rp {{ number_format($booking->total_amount, 0, ',', '.') }}</span>
                    </div>
                    @if ($booking->paid_at)
                        <div class="cl-sub small mt-2">Dibayar {{ $booking->paid_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                    @elseif ($booking->status === 'pending' && $booking->hold_expires_at)
                        <div class="cl-sub small mt-2">Batas tahan {{ $booking->hold_expires_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                    @endif
                </div>
            </div>

            @if ($booking->status === 'pending' && $isHoldExpired)
                <div class="alert alert-warning mt-3 mb-0 py-2 small">
                    Masa tahan telah berakhir. Status sedang direkonsiliasi dengan Midtrans; kursi belum dilepas sampai status transaksi dapat dipastikan.
                </div>
            @elseif ($booking->status === 'failed')
                <div class="cl-sub small mt-3">Riwayat booking tetap tersimpan. Kursi aktif telah dilepas sehingga dapat dipesan kembali.</div>
            @endif
        </article>
    @empty
        <div class="cl-panel text-center py-4">
            <i class="bi bi-ticket-perforated cl-empty-icon"></i>
            <h3 class="h5 mt-3">Belum ada booking</h3>
            <p class="cl-sub mb-0">Pemesanan tiket yang kamu buat akan ditampilkan di sini.</p>
        </div>
    @endforelse

    {{ $bookings->withQueryString()->fragment('booking-saya')->links() }}
</section>
<section id="watchlist" class="mb-5">
    <h2 class="cl-section-title mb-4">Watchlist saya</h2>
    <div class="row g-3">
        @forelse ($watchlist as $saved)
            <div class="col-6 col-md-3 col-lg-2">
                <a class="cl-card d-block h-auto" href="{{ route('film.show', $saved) }}">
                    <div class="cl-poster">@if ($saved->poster_url)<img src="{{ $saved->poster_url }}" alt="Poster {{ $saved->title }}" loading="lazy">@else<div class="cl-saved-placeholder"><i class="bi bi-film"></i></div>@endif</div>
                    <div class="p-3"><h3 class="h6 mb-1">{{ $saved->title }}</h3><small class="cl-sub">{{ $saved->release_date->format('Y') }}</small></div>
                </a>
                <form class="mt-2" action="{{ route('watchlist.destroy', $saved) }}" method="post">
                    @csrf @method('delete')
                    <button class="btn btn-ghost btn-sm w-100" type="submit"><i class="bi bi-bookmark-dash"></i> Hapus</button>
                </form>
            </div>
        @empty
            <div class="col-12"><div class="cl-panel text-center py-5"><i class="bi bi-bookmark-plus cl-empty-icon"></i><h3 class="h5 mt-3">Daftar tontonanmu dimulai di sini</h3><p class="cl-sub">Simpan film dari halaman detail agar mudah ditemukan lagi.</p><a class="btn btn-cl" href="{{ route('home') }}">Jelajahi film</a></div></div>
        @endforelse
    </div>
    <div class="mt-3">{{ $watchlist->withQueryString()->fragment('watchlist')->links() }}</div>
</section>
<section id="edit-profil" class="cl-panel cl-profile-edit">
    <h2><i class="bi bi-person-gear"></i> Edit profil</h2>
    <form class="cl-account-form" action="{{ route('profile.update') }}" method="post">
        @csrf @method('patch')
        <label class="form-label" for="profile-name">Nama</label>
        <input class="form-control mb-3" id="profile-name" name="name" value="{{ old('name', $user->name) }}" maxlength="100" autocomplete="name" required>
        <label class="form-label" for="profile-email">Email</label>
        <input class="form-control mb-4" id="profile-email" type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="190" autocomplete="email" required>
        <button class="btn btn-cl" type="submit">Simpan profil</button>
    </form>
</section>
@endsection
