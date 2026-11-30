<?php

namespace App\Services;

use App\Models\Booking;
use Midtrans\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class MidtransPayment
{
    public const HOLD_MINUTES = 15;

    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
        Config::$overrideNotifUrl = config('services.midtrans.notification_url') ?: null;
    }

    public function snapToken(Booking $booking): string
    {
        DB::transaction(function () use ($booking) {
            $current = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->status === 'pending', 422, 'Booking ini tidak menunggu pembayaran.');
            abort_if($current->hold_expires_at === null || $current->hold_expires_at->lte(now()), 422, 'Masa tahan kursi telah berakhir. Buat booking baru.');
            abort_if($current->total_amount < 1, 422, 'Total booking tidak valid.');
            if (! $current->midtrans_order_id) {
                $current->update(['midtrans_order_id' => 'CINELOG-'.$current->id]);
            }
        });

        return DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($booking->status === 'pending', 422, 'Booking ini tidak menunggu pembayaran.');
            abort_if($booking->hold_expires_at === null || $booking->hold_expires_at->lte(now()), 422, 'Masa tahan kursi telah berakhir. Buat booking baru.');
            abort_if($booking->total_amount < 1, 422, 'Total booking tidak valid.');
            return $this->tokenForLockedBooking($booking);
        });
    }

    private function tokenForLockedBooking(Booking $booking): string
    {
        $lockedSeats = DB::table('booking_seat_locks')
            ->where('booking_id', $booking->id)
            ->count();
        abort_unless(
            $lockedSeats === (int) $booking->seat_count,
            409,
            'Lock kursi booking tidak lengkap. Periksa ketersediaan kursi sebelum mencoba membayar.'
        );

        if ($booking->midtrans_snap_token) {
            return $booking->midtrans_snap_token;
        }

        // The initial seat hold allows checkout to be prepared. Once payment starts,
        // align a fresh 15-minute local hold with the provider's Snap transaction expiry.
        $paymentStartsAt = now();
        $paymentExpiresAt = $paymentStartsAt->copy()->addMinutes(self::HOLD_MINUTES);
        $booking->update(['hold_expires_at' => $paymentExpiresAt]);
        DB::table('booking_seat_locks')
            ->where('booking_id', $booking->id)
            ->update(['expires_at' => $paymentExpiresAt, 'updated_at' => $paymentStartsAt]);

        $token = $this->createToken([
            'transaction_details' => [
                'order_id' => $booking->midtrans_order_id,
                'gross_amount' => (int) $booking->total_amount,
            ],
            'customer_details' => [
                'first_name' => $booking->user->name,
                'email' => $booking->user->email,
            ],
            'item_details' => [[
                'id' => 'booking-'.$booking->id,
                'price' => (int) $booking->total_amount,
                'quantity' => 1,
                'name' => 'Tiket CINÉLOG #'.$booking->id,
            ]],
            'expiry' => [
                'start_time' => $paymentStartsAt->copy()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => self::HOLD_MINUTES,
            ],
        ]);

        $booking->update(['midtrans_snap_token' => $token]);

        return $token;
    }

    protected function createToken(array $payload): string
    {
        $base = config('services.midtrans.is_production') ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $client = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()->connectTimeout(5)->timeout(15);
        if ($url = config('services.midtrans.notification_url')) {
            $client = $client->withHeaders(['X-Override-Notification' => $url]);
        }
        try {
            $response = $client->post($base.'/snap/v1/transactions', $payload);
        } catch (Throwable $e) {
            Log::warning('Midtrans Snap token request failed before an HTTP response was received.', [
                'order_id' => $payload['transaction_details']['order_id'] ?? null,
                'environment' => config('services.midtrans.is_production') ? 'production' : 'sandbox',
                'exception' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 300),
            ]);
            throw ValidationException::withMessages(['payment' => 'Koneksi ke Midtrans gagal sebelum token diterima. Periksa log aplikasi; jangan membuat booking ulang.']);
        }

        $token = $response->json('token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            $body = $response->json();
            $body = is_array($body) ? $body : [];
            $providerMessage = is_string($body['status_message'] ?? null)
                ? $body['status_message']
                : null;
            $providerErrors = is_array($body['error_messages'] ?? null)
                ? array_values(array_filter(array_map(
                    static fn ($value) => is_scalar($value) ? mb_substr((string) $value, 0, 200) : null,
                    $body['error_messages']
                )))
                : [];

            Log::warning('Midtrans Snap token request was rejected.', [
                'order_id' => $payload['transaction_details']['order_id'] ?? null,
                'gross_amount' => $payload['transaction_details']['gross_amount'] ?? null,
                'environment' => config('services.midtrans.is_production') ? 'production' : 'sandbox',
                'endpoint_host' => parse_url($base, PHP_URL_HOST),
                'http_status' => $response->status(),
                'provider_status_code' => $body['status_code'] ?? null,
                'provider_status_message' => $providerMessage ? mb_substr($providerMessage, 0, 300) : null,
                'provider_error_messages' => array_slice($providerErrors, 0, 5),
            ]);

            $detail = $providerMessage ?: implode('; ', $providerErrors);
            $detail = $detail !== '' ? ' Detail: '.mb_substr(strip_tags($detail), 0, 200) : '';
            $message = match ($response->status()) {
                400 => 'Midtrans menolak parameter transaksi (HTTP 400). Periksa detail request pada log aplikasi.'.$detail,
                401 => 'Autentikasi Midtrans ditolak (HTTP 401). Server Key dan mode Sandbox/Production kemungkinan tidak cocok.'.$detail,
                402 => 'Akun Midtrans tidak memiliki akses ke metode pembayaran yang diminta (HTTP 402).'.$detail,
                406 => 'Order ID ini sudah pernah digunakan di Midtrans (HTTP 406). Jangan membuat booking baru; perlu rekonsiliasi order ID.'.$detail,
                default => 'Midtrans menolak pembuatan token (HTTP '.$response->status().'). Periksa detail aman pada log aplikasi.'.$detail,
            };

            throw ValidationException::withMessages(['payment' => $message]);
        }

        return $token;
    }

    public function sync(Booking $booking): Booking
    {
        if (! $booking->midtrans_order_id) {
            throw ValidationException::withMessages(['payment' => 'Belum ada transaksi Midtrans. Klik Bayar sekarang terlebih dahulu.']);
        }

        $key = (string) config('services.midtrans.server_key');
        if ($key === '') {
            throw ValidationException::withMessages(['payment' => 'Server Key Midtrans belum dikonfigurasi.']);
        }

        $base = config('services.midtrans.is_production')
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';

        try {
            $response = Http::withBasicAuth($key, '')
                ->acceptJson()
                ->connectTimeout(4)
                ->timeout(5)
                ->get($base.'/v2/'.rawurlencode($booking->midtrans_order_id).'/status');
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['payment' => 'Midtrans belum dapat dihubungi. Coba lagi sebentar.']);
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $providerStatusCode = (string) ($data['status_code'] ?? '');

        // Midtrans Status API can answer HTTP 200 while the JSON payload says
        // status_code=404 and status_message="Transaction doesn't exist.".
        // Treat both wire-level 404 and provider-level 404 as confirmed missing.
        if ($response->status() === 404 || ($response->successful() && $providerStatusCode === '404')) {
            $fresh = $booking->fresh() ?? $booking;
            if ($fresh->hold_expires_at !== null && $fresh->hold_expires_at->lte(now())) {
                return app(PaymentStatus::class)->expireWithoutTransaction($fresh->id, true);
            }

            // A Snap token may exist before the customer chooses a payment method.
            // Before the agreed deadline, keep the booking and its seat lock pending.
            return $fresh;
        }

        if ($response->status() === 403 || $providerStatusCode === '403') {
            throw ValidationException::withMessages(['payment' => 'Midtrans menolak akses cek status. Periksa izin Core API Read pada Server Key di dashboard Midtrans.']);
        }

        if ($response->status() === 401 || $providerStatusCode === '401') {
            throw ValidationException::withMessages(['payment' => 'Autentikasi Status API Midtrans ditolak (401). Periksa Server Key dan mode Sandbox/Production.']);
        }

        if (! $response->successful() || ! in_array($providerStatusCode, ['200', '201', '202'], true)) {
            Log::warning('Midtrans status lookup returned an unexpected response.', [
                'booking_id' => $booking->id,
                'order_id' => $booking->midtrans_order_id,
                'http_status' => $response->status(),
                'provider_status_code' => $data['status_code'] ?? null,
                'provider_status_message' => isset($data['status_message'])
                    ? mb_substr((string) $data['status_message'], 0, 250)
                    : null,
            ]);
            throw ValidationException::withMessages(['payment' => 'Status transaksi belum dapat diverifikasi. Periksa log aplikasi dan coba lagi.']);
        }

        abort_unless(
            ($data['order_id'] ?? null) === $booking->midtrans_order_id,
            502,
            'Respons transaksi tidak sesuai dengan booking.'
        );

        return app(PaymentStatus::class)->apply($data);
    }

}
