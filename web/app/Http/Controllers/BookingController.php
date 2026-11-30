<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Movie;
use App\Services\MidtransPayment;
use App\Services\BookingStatusRefresher;
use App\Services\ScreeningRepository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function create(Request $request, ScreeningRepository $screenings)
    {
        $data = $request->validate([
            'screening_iri' => ['required', 'string', 'max:500'],
        ]);

        $screening = $screenings->bookableScreening($data['screening_iri']);
        $reservedSeats = DB::table('booking_seat_locks')
            ->where('screening_iri', $screening['iri'])
            ->pluck('seat_code')
            ->all();

        return view('booking.seats', compact('screening', 'reservedSeats'));
    }

    public function store(Request $request, ScreeningRepository $screenings)
    {
        $data = $request->validate([
            'screening_iri' => ['required', 'string', 'max:500'],
            'seats' => ['required', 'array', 'min:1', 'max:8'],
            'seats.*' => ['required', 'string', 'regex:/^[A-H](0[1-9]|1[0-2])$/'],
        ]);

        $seats = array_values(array_unique($data['seats']));
        if (count($seats) !== count($data['seats'])) {
            throw ValidationException::withMessages(['seats' => 'Kursi duplikat dipilih.']);
        }
        sort($seats, SORT_STRING); // Urutan konsisten mengurangi risiko deadlock saat beberapa kursi dikunci bersamaan.

        // Harga, identitas film/bioskop, dan waktu berasal dari RDF, bukan hidden input browser.
        $screening = $screenings->bookableScreening($data['screening_iri']);
        if (! Movie::where('slug', $screening['movie_slug'])->exists()) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Film pada jadwal tidak ditemukan di katalog CINÉLOG.',
            ]);
        }

        $now = now();
        $holdExpiresAt = $now->copy()->addMinutes(MidtransPayment::HOLD_MINUTES);

        try {
            $booking = DB::transaction(function () use ($request, $screening, $seats, $now, $holdExpiresAt) {
                $booking = Booking::create([
                    'user_id' => $request->user()->id,
                    'screening_iri' => $screening['iri'],
                    'movie_slug' => $screening['movie_slug'],
                    'movie_title' => $screening['movie_title'],
                    'cinema_id' => $screening['cinema_id'],
                    'cinema_name' => $screening['cinema_name'],
                    'cinema_city' => $screening['cinema_city'],
                    'cinema_address' => $screening['cinema_address'],
                    'cinema_region' => $screening['cinema_region'],
                    'auditorium_name' => $screening['auditorium_name'],
                    'show_start' => $screening['show_start'],
                    'show_end' => $screening['show_end'],
                    'video_format' => $screening['video_format'],
                    'subtitle_language' => $screening['subtitle_language'],
                    'seat_count' => count($seats),
                    'ticket_price' => $screening['price'],
                    'total_amount' => $screening['price'] * count($seats),
                    'status' => 'pending',
                    'status_reason' => null,
                    'hold_expires_at' => $holdExpiresAt,
                ]);

                // Riwayat kursi tetap disimpan meski reservasi kelak gagal/kedaluwarsa.
                $booking->seats()->createMany(array_map(fn (string $seat) => [
                    'screening_iri' => $screening['iri'],
                    'seat_code' => $seat,
                ], $seats));

                // Unique constraint pada tabel lock aktif menangani race condition antarpembeli.
                DB::table('booking_seat_locks')->insert(array_map(fn (string $seat) => [
                    'booking_id' => $booking->id,
                    'screening_iri' => $screening['iri'],
                    'seat_code' => $seat,
                    'expires_at' => $holdExpiresAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $seats));

                return $booking;
            });
        } catch (QueryException $e) {
            $message = strtolower($e->getMessage());
            $duplicate = (string) ($e->errorInfo[1] ?? '') === '1062'
                || str_contains($message, 'duplicate')
                || str_contains($message, 'unique constraint');

            if ($duplicate) {
                return back()->withInput()->withErrors([
                    'seats' => 'Salah satu kursi baru saja ditahan pengguna lain. Pilih kursi yang berbeda.',
                ]);
            }

            throw $e;
        }

        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Kursi berhasil ditahan selama '.MidtransPayment::HOLD_MINUTES.' menit.');
    }

    public function show(
        Booking $booking,
        BookingStatusRefresher $statusRefresher,
        ScreeningRepository $screenings
    ) {
        abort_unless($booking->user_id === request()->user()->id, 403);
        $booking = $statusRefresher->refresh($booking);
        $booking->load('seats');

        try {
            $rdfDetails = $screenings->detailsForBookings([$booking])[$booking->screening_iri] ?? [];
        } catch (Throwable $e) {
            Log::warning('Could not load RDF display details for booking.', [
                'booking_id' => $booking->id,
                'message' => mb_substr($e->getMessage(), 0, 250),
            ]);
            $rdfDetails = [];
        }
        $booking->screening_details = $booking->displayDetails($rdfDetails);

        $holdExpired = $booking->status === 'pending'
            && $booking->hold_expires_at !== null
            && $booking->hold_expires_at->lte(now());

        return view('booking.show', compact('booking', 'holdExpired'));
    }

    public function receipt(Booking $booking)
    {
        abort_unless($booking->user_id === request()->user()->id, 403);
        abort_unless(in_array($booking->status, ['paid', 'completed'], true), 404);
        $movie = Movie::where('slug', $booking->movie_slug)->first();

        return view('booking.receipt', ['booking' => $booking->load('seats'), 'movie' => $movie]);
    }

    public function syncPayment(Booking $booking, BookingStatusRefresher $statusRefresher)
    {
        abort_unless($booking->user_id === request()->user()->id, 403);
        $booking = $statusRefresher->refresh($booking);

        return response()->json([
            'status' => $booking->status,
            'message' => match ($booking->status) {
                'paid', 'completed' => 'Pembayaran sudah dikonfirmasi oleh Midtrans.',
                'failed' => 'Pembayaran dibatalkan, ditolak, atau kedaluwarsa. Kursi telah dilepas.',
                default => 'Pembayaran masih menunggu penyelesaian di Midtrans.',
            },
        ]);
    }

    public function pay(Request $request, Booking $booking, MidtransPayment $payment)
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        abort_if($booking->status !== 'pending', 422, 'Booking ini tidak menunggu pembayaran.');
        abort_if(
            $booking->hold_expires_at === null || $booking->hold_expires_at->lte(now()),
            422,
            'Masa tahan kursi telah berakhir. Periksa status Midtrans atau buat booking baru.'
        );
        abort_if(
            ! config('services.midtrans.client_key') || ! config('services.midtrans.server_key'),
            503,
            'Konfigurasi Client Key atau Server Key Midtrans belum lengkap.'
        );
        abort_if($booking->total_amount < 1, 422, 'Total pembayaran tidak valid. Booking tidak dapat dibayar.');

        $token = $payment->snapToken($booking);
        $booking->refresh();

        return response()->json([
            'token' => $token,
            'hold_expires_at' => $booking->hold_expires_at?->toIso8601String(),
        ]);
    }
}
