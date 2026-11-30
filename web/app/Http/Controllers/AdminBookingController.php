<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\MidtransPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminBookingController extends Controller
{
    public function index(Request $request)
    {
        $bookings = Booking::with(['user:id,name,email', 'seats'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()->paginate(20)->withQueryString();
        return view('admin.bookings', compact('bookings'));
    }

    public function sync(Booking $booking, MidtransPayment $midtrans)
    {
        abort_unless($booking->midtrans_order_id, 422, 'Booking ini belum memiliki order Midtrans.');
        $midtrans->sync($booking);
        return back()->with('status', "Status booking #{$booking->id} disinkronkan dari Midtrans.");
    }

    public function release(Booking $booking, MidtransPayment $midtrans)
    {
        if ($booking->midtrans_order_id) {
            $booking = $midtrans->sync($booking);
            if ($booking->status !== 'pending') {
                return back()->with('status', "Status booking #{$booking->id} diperbarui dari Midtrans menjadi {$booking->status}; lock kursi mengikuti hasil tersebut.");
            }
        }
        $released = DB::transaction(function () use ($booking) {
            $current = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->status === 'pending', 422, 'Hanya booking pending yang dapat dilepas.');
            abort_if($current->midtrans_order_id || $current->midtrans_snap_token, 422,
                'Transaksi Midtrans belum diverifikasi sebagai gagal/kedaluwarsa; kursi tidak dilepas. Sinkronkan ulang nanti.');
            $current->update(['status' => 'failed', 'status_reason' => 'admin_manual_release', 'hold_expires_at' => null]);
            DB::table('booking_seat_locks')->where('booking_id', $current->id)->delete();
            return $current->fresh();
        });
        return back()->with('status', "Kursi booking #{$released->id} dilepas dan riwayat booking dipertahankan.");
    }
}
