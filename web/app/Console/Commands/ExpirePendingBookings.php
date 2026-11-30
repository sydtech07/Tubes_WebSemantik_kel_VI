<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\MidtransPayment;
use App\Services\PaymentStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExpirePendingBookings extends Command
{
    protected $signature = 'cinelog:expire-pending-bookings {--limit=100}';

    protected $description = 'Expire abandoned booking holds and reconcile expired Midtrans transactions';

    public function handle(MidtransPayment $midtrans, PaymentStatus $statuses): int
    {
        $limit = max(1, min((int) $this->option('limit'), 1000));
        $bookings = Booking::query()
            ->where('status', 'pending')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->orderBy('hold_expires_at')
            ->limit($limit)
            ->get();

        foreach ($bookings as $booking) {
            try {
                if (! $booking->midtrans_order_id) {
                    $expired = $statuses->expireWithoutTransaction($booking->id);
                } else {
                    // If Midtrans still says pending or cannot be reached, keep the seat lock.
                    // Release only after a verified deny/cancel/expire or confirmed missing transaction.
                    $expired = $midtrans->sync($booking);
                }

                if ($expired->status === 'failed') {
                    $this->info("Booking #{$booking->id}: expired; active seat locks released.");
                }
            } catch (Throwable $e) {
                Log::warning('Could not reconcile expired CINÉLOG booking; seat lock retained.', [
                    'booking_id' => $booking->id,
                    'message' => $e->getMessage(),
                ]);
                $this->warn("Booking #{$booking->id}: status unverifiable; seat lock retained.");
            }
        }

        return self::SUCCESS;
    }
}
