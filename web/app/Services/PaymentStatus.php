<?php

namespace App\Services;

use App\Models\Booking;
use App\Notifications\BookingPaid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentStatus
{
    public function apply(array $data): Booking
    {
        $becamePaid = false;

        $booking = DB::transaction(function () use ($data, &$becamePaid) {
            $booking = Booking::where('midtrans_order_id', $data['order_id'] ?? '')
                ->lockForUpdate()
                ->firstOrFail();

            $receivedAmount = $this->idrInteger($data['gross_amount'] ?? null);
            abort_unless(
                ($data['currency'] ?? null) === 'IDR'
                    && $booking->total_amount > 0
                    && $receivedAmount !== null
                    && $receivedAmount === (int) $booking->total_amount,
                422,
                'Nominal pembayaran tidak sesuai dengan total booking yang ditetapkan server.'
            );

            if (in_array($booking->status, ['paid', 'completed'], true)) {
                return $booking;
            }

            $transaction = $data['transaction_status'] ?? null;
            if ($booking->status === 'failed') {
                if ($transaction === 'settlement'
                    || ($transaction === 'capture' && ($data['fraud_status'] ?? null) === 'accept')) {
                    // A provider success arriving after a terminal failure may be late/out of order.
                    // Do not resurrect a booking whose seats may already have been sold to someone else.
                    Log::critical('Late successful Midtrans payment received after booking was failed; manual reconciliation/refund required.', [
                        'booking_id' => $booking->id,
                        'order_id' => $booking->midtrans_order_id,
                        'gross_amount' => $data['gross_amount'] ?? null,
                    ]);
                }

                return $booking;
            }
            if ($transaction === 'settlement' || ($transaction === 'capture' && ($data['fraud_status'] ?? null) === 'accept')) {
                $booking->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'hold_expires_at' => null,
                ]);
                DB::table('booking_seat_locks')
                    ->where('booking_id', $booking->id)
                    ->update(['expires_at' => null, 'updated_at' => now()]);
                $becamePaid = true;
            } elseif (in_array($transaction, ['deny', 'cancel', 'expire'], true)) {
                $reason = match ($transaction) {
                    'deny' => 'payment_denied',
                    'cancel' => 'payment_cancelled',
                    'expire' => 'payment_expired',
                };
                $booking->update([
                    'status' => 'failed',
                    'status_reason' => $reason,
                    'hold_expires_at' => null,
                ]);
                // Preserve booking_seats as transaction history; release only the unique active locks.
                DB::table('booking_seat_locks')->where('booking_id', $booking->id)->delete();
            }

            return $booking;
        });

        if ($becamePaid) {
            try {
                $booking->user->notify(new BookingPaid($booking));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $booking;
    }

    /**
     * Expire an abandoned booking only after its hold deadline has passed.
     * When an order ID exists, the caller must have verified that Midtrans reports
     * the transaction as missing before setting $providerConfirmedMissing=true.
     */
    public function expireWithoutTransaction(int $bookingId, bool $providerConfirmedMissing = false): Booking
    {
        return DB::transaction(function () use ($bookingId, $providerConfirmedMissing) {
            $booking = Booking::whereKey($bookingId)->lockForUpdate()->firstOrFail();

            if ($booking->status !== 'pending'
                || $booking->hold_expires_at === null
                || $booking->hold_expires_at->isFuture()) {
                return $booking;
            }

            if (($booking->midtrans_order_id !== null || $booking->midtrans_snap_token !== null)
                && ! $providerConfirmedMissing) {
                return $booking;
            }

            $booking->update([
                'status' => 'failed',
                'status_reason' => 'hold_expired_no_transaction',
                'hold_expires_at' => null,
            ]);
            // Preserve booking_seats as history and free only the active unique lock rows.
            DB::table('booking_seat_locks')->where('booking_id', $booking->id)->delete();

            Log::info('Expired pending booking and released active seat locks.', [
                'booking_id' => $booking->id,
                'provider_confirmed_missing' => $providerConfirmedMissing,
            ]);

            return $booking;
        });
    }

    private function idrInteger(mixed $amount): ?int
    {
        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            return null;
        }

        $value = trim((string) $amount);
        if (! preg_match('/^([0-9]+)(?:\\.0{1,2})?$/D', $value, $matches)) {
            return null;
        }

        $digits = ltrim($matches[1], '0');
        $digits = $digits === '' ? '0' : $digits;
        if (strlen($digits) > 18) {
            return null;
        }

        return (int) $digits;
    }
}
