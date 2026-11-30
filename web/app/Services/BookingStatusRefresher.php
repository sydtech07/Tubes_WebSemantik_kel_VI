<?php

namespace App\Services;

use App\Models\Booking;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refresh a booking only when there is useful provider information to check.
 * This is shared by the profile and booking detail pages so both show the same state.
 */
class BookingStatusRefresher
{
    public function __construct(
        private MidtransPayment $midtrans,
        private PaymentStatus $statuses,
    ) {}

    public function refresh(Booking $booking): Booking
    {
        $booking = $booking->fresh() ?? $booking;

        if ($booking->status !== 'pending') {
            return $booking;
        }

        $expired = $booking->hold_expires_at !== null
            && $booking->hold_expires_at->lte(now());

        try {
            if ($booking->midtrans_order_id !== null && $booking->midtrans_order_id !== '') {
                // A token means the user may already have attempted a payment; poll it even
                // before the local hold expires so deny/cancel/expire appears on /profil.
                // A failed token request has no token; poll that order only after the hold ends.
                if ($booking->midtrans_snap_token !== null || $expired) {
                    return $this->midtrans->sync($booking)->fresh() ?? $booking->fresh() ?? $booking;
                }

                return $booking;
            }

            if ($expired) {
                return $this->statuses->expireWithoutTransaction($booking->id);
            }
        } catch (Throwable $e) {
            // A temporary provider/network failure must not mark a booking as failed or
            // release a seat that may still have a live transaction.
            Log::warning('Booking status refresh deferred; current status retained.', [
                'booking_id' => $booking->id,
                'exception' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 250),
            ]);
        }

        return $booking->fresh() ?? $booking;
    }
}
