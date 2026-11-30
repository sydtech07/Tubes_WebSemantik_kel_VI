@extends('layouts.app')
@section('title', 'Booking '.$booking->id.' - CINÉLOG')
@section('content')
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
        'pending' => $holdExpired ? 'Menunggu verifikasi' : 'Menunggu pembayaran',
        default => ucfirst($booking->status),
    };
    $statusClass = match ($booking->status) {
        'paid', 'completed' => 'text-bg-success',
        'failed' => 'text-bg-danger',
        default => 'text-bg-warning',
    };
@endphp
<h1 class="cl-section-title">Detail booking #{{ $booking->id }}</h1>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
<div class="cl-panel mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
        <div>
            <span class="cl-sub small">FILM</span>
            <h2 class="h4 mt-1 mb-1">{{ $movieTitle }}</h2>
            <div class="cl-sub small">Booking #{{ $booking->id }}
                @if ($booking->midtrans_order_id) · Ref. {{ $booking->midtrans_order_id }} @endif
            </div>
        </div>
        <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
    </div>
    <hr>
    <div class="row g-3">
        <div class="col-12 col-md-6">
            <h3 class="h6"><i class="bi bi-building me-1"></i> Bioskop</h3>
            <div class="fw-semibold">{{ $cinemaName }}</div>
            <div class="cl-sub small">
                @if ($city){{ $city }}@endif
                @if ($region) · {{ $region }}@endif
                @if ($address)<br>{{ $address }}@endif
            </div>
            <div class="mt-3">
                <div class="cl-sub small">Auditorium</div>
                <div class="fw-semibold">{{ $auditorium }}</div>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <h3 class="h6"><i class="bi bi-calendar-event me-1"></i> Jadwal tayang</h3>
            <div class="fw-semibold">{{ $booking->show_start?->timezone('Asia/Jakarta')->translatedFormat('l, d F Y') }}</div>
            <div>{{ $booking->show_start?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                @if ($booking->show_end) – {{ $booking->show_end->timezone('Asia/Jakarta')->format('H:i') }} WIB @endif
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                @if ($format)<span class="cl-chip">{{ $format }}</span>@endif
                @if ($subtitle)<span class="cl-chip">Subtitle: {{ strtoupper($subtitle) }}</span>@endif
            </div>
        </div>
    </div>
    <hr>
    <div class="row g-3">
        <div class="col-12 col-md-6">
            <div class="cl-sub small mb-1">Kursi yang dipesan</div>
            <div class="d-flex flex-wrap gap-2">
                @forelse ($booking->seats as $seat)
                    <span class="cl-chip">{{ $seat->seat_code }}</span>
                @empty
                    <span class="cl-sub">Detail kursi tidak tersedia</span>
                @endforelse
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="d-flex justify-content-between small">
                <span>{{ $booking->seat_count }} tiket × Rp {{ number_format($unitPrice, 0, ',', '.') }}</span>
                <span>Rp {{ number_format($booking->total_amount, 0, ',', '.') }}</span>
            </div>
            <hr class="my-2">
            <div class="d-flex justify-content-between fw-semibold">
                <span>Total pembayaran</span>
                <span>Rp {{ number_format($booking->total_amount, 0, ',', '.') }}</span>
            </div>
        </div>
    </div>
    <hr>
    <div class="row g-2 cl-sub small">
        <div class="col-12 col-md-6">Dibuat: {{ $booking->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
        <div class="col-12 col-md-6">Dibayar: {{ $booking->paid_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') ?? '—' }}</div>
        @if ($booking->hold_expires_at && $booking->status === 'pending')
            <div class="col-12" id="hold-expiry">Batas tahan/pembayaran: {{ $booking->hold_expires_at->timezone('Asia/Jakarta')->format('d-m-Y H:i:s') }} WIB</div>
        @endif
    </div>
</div>
@if (in_array($booking->status, ['paid', 'completed'], true))
    <a href="{{ route('bookings.receipt', $booking) }}" class="btn btn-cl">Lihat receipt</a>
@endif
@if ($booking->status === 'failed')
    <div class="alert alert-danger" role="status">
        Pembayaran tidak berhasil atau masa reservasi berakhir. Kursi pada booking ini sudah dilepas; riwayat transaksi tetap tersimpan.
    </div>
@endif
@if ($booking->status === 'pending')
    @if (! $holdExpired)
        <button type="button" id="pay-midtrans" class="btn btn-cl">Bayar sekarang</button>
    @else
        <div class="alert alert-warning mt-3" role="status">
            Masa tahan kursi telah berakhir. Sistem sedang memastikan status transaksi sebelum melepas kursi.
        </div>
    @endif
    <button type="button" id="check-midtrans" class="btn btn-ghost"
            {{ $booking->midtrans_order_id ? '' : 'disabled' }}>Cek status pembayaran</button>
    <p id="payment-message" class="cl-sub mt-3" role="status" aria-live="polite">
        @if ($holdExpired)
            Status transaksi akan diperiksa ke Midtrans. Jangan membuat pembayaran baru untuk booking ini.
        @else
            Selesaikan pembayaran pada jendela Midtrans sebelum masa tahan kursi berakhir.
        @endif
    </p>

    @unless ($holdExpired)
        <script src="{{ config('services.midtrans.is_production') ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js' }}"
                data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    @endunless

    <script>
    (function () {
        'use strict';

        function initializeBookingPayment() {
            const payButton = document.getElementById('pay-midtrans');
            const checkButton = document.getElementById('check-midtrans');
            const message = document.getElementById('payment-message');
            let requesting = false;

            if (!message) return;

            async function postJson(url) {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'X-CSRF-TOKEN': @json(csrf_token()),
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                });

                const body = await response.text();
                let data = {};
                try { data = body ? JSON.parse(body) : {}; } catch (_) {}

                if (!response.ok) {
                    const validationMessage = data.errors
                        ? Object.values(data.errors).flat().join(' ')
                        : null;
                    throw new Error(data.message || validationMessage || ('Permintaan gagal (HTTP ' + response.status + '). Muat ulang halaman dan periksa log aplikasi.'));
                }
                return data;
            }

            async function checkPayment() {
                if (!checkButton || checkButton.disabled) return;
                checkButton.disabled = true;
                message.textContent = 'Memeriksa status transaksi ke Midtrans…';
                try {
                    const data = await postJson(@json(route('bookings.payment-status', $booking)));
                    message.textContent = data.message || 'Status pembayaran diperbarui.';
                    if (data.status !== 'pending') window.location.reload();
                } catch (error) {
                    message.textContent = error.message || 'Gagal memeriksa pembayaran.';
                } finally {
                    checkButton.disabled = false;
                }
            }

            if (checkButton) checkButton.addEventListener('click', checkPayment);

            if (payButton) {
                payButton.addEventListener('click', async function (event) {
                    event.preventDefault();
                    if (requesting) return;
                    requesting = true;
                    payButton.disabled = true;
                    message.textContent = 'Menyiapkan transaksi pembayaran…';

                    try {
                        if (!window.snap || typeof window.snap.pay !== 'function') {
                            throw new Error('Skrip Midtrans Snap tidak berhasil dimuat. Periksa koneksi, Client Key, dan pemblokir konten browser, lalu muat ulang halaman.');
                        }

                        const data = await postJson(@json(route('bookings.pay', $booking)));
                        if (!data.token || typeof data.token !== 'string') {
                            throw new Error('Server tidak mengembalikan token pembayaran yang valid.');
                        }

                        if (data.hold_expires_at) {
                            const expiry = new Date(data.hold_expires_at);
                            const expiryLabel = document.getElementById('hold-expiry');
                            if (expiryLabel && !Number.isNaN(expiry.getTime())) {
                                expiryLabel.textContent = 'Batas pembayaran: ' + expiry.toLocaleString('id-ID', {
                                    timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'medium'
                                }) + ' WIB';
                            }
                        }
                        message.textContent = 'Transaksi siap. Selesaikan pembayaran sebelum masa berlaku berakhir.';
                        if (checkButton) checkButton.disabled = false;
                        window.snap.pay(data.token, {
                            onSuccess: async function () {
                                message.textContent = 'Pembayaran diterima. Memverifikasi status…';
                                await checkPayment();
                            },
                            onPending: async function () {
                                message.textContent = 'Pembayaran sedang diproses. Memeriksa status…';
                                await checkPayment();
                            },
                            onClose: async function () {
                                message.textContent = 'Jendela pembayaran ditutup. Memeriksa status transaksi…';
                                requesting = false;
                                payButton.disabled = false;
                                await checkPayment();
                            },
                            onError: async function (result) {
                                message.textContent = (result && result.status_message)
                                    ? result.status_message
                                    : 'Midtrans melaporkan kegagalan pembayaran. Memeriksa status transaksi…';
                                requesting = false;
                                payButton.disabled = false;
                                await checkPayment();
                            }
                        });
                    } catch (error) {
                        message.textContent = error.message || 'Tidak dapat memulai pembayaran.';
                        requesting = false;
                        payButton.disabled = false;
                    }
                });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initializeBookingPayment, { once: true });
        } else {
            initializeBookingPayment();
        }
    })();
    </script>
@endif
@endsection
