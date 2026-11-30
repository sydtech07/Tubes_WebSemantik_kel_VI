<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('hold_expires_at')->nullable()->after('status');
        });

        // Keep booking_seats as history; active exclusivity moves to booking_seat_locks.
        Schema::table('booking_seats', function (Blueprint $table) {
            $table->dropUnique('booking_seats_screening_iri_seat_code_unique');
        });

        Schema::create('booking_seat_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('screening_iri', 500);
            $table->string('seat_code', 10);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['screening_iri', 'seat_code'], 'uq_active_screening_seat');
            $table->index('booking_id', 'idx_booking_seat_locks_booking');
        });

        // Existing pending holds get a bounded 15-minute lifetime from their original creation.
        foreach (DB::table('bookings')->where('status', 'pending')->get(['id', 'created_at']) as $booking) {
            if ($booking->created_at) {
                DB::table('bookings')->where('id', $booking->id)->update([
                    'hold_expires_at' => Carbon::parse($booking->created_at)->addMinutes(15),
                ]);
            }
        }

        // Backfill permanent locks for paid bookings and pending holds that are live or have an external Midtrans reference.
        $now = now();
        $rows = DB::table('booking_seats as bs')
            ->join('bookings as b', 'b.id', '=', 'bs.booking_id')
            ->where(function ($query) use ($now) {
                $query->whereIn('b.status', ['paid', 'completed'])
                    ->orWhere(function ($pending) use ($now) {
                        $pending->where('b.status', 'pending')
                            ->where(function ($liveOrExternal) use ($now) {
                                $liveOrExternal->where('b.hold_expires_at', '>', $now)
                                    // Existing external references may represent a live provider transaction.
                                    // Keep these seats locked until the scheduler verifies the provider state.
                                    ->orWhereNotNull('b.midtrans_order_id')
                                    ->orWhereNotNull('b.midtrans_snap_token');
                            });
                    });
            })
            ->get(['bs.booking_id', 'bs.screening_iri', 'bs.seat_code', 'b.status', 'b.hold_expires_at']);

        foreach ($rows->chunk(500) as $chunk) {
            DB::table('booking_seat_locks')->insertOrIgnore($chunk->map(fn ($row) => [
                'booking_id' => $row->booking_id,
                'screening_iri' => $row->screening_iri,
                'seat_code' => $row->seat_code,
                'expires_at' => in_array($row->status, ['paid', 'completed'], true) ? null : $row->hold_expires_at,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_seat_locks');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('hold_expires_at');
        });

        // Recreate the old unique index only when historical rows still satisfy it.
        $duplicates = DB::table('booking_seats')
            ->select('screening_iri', 'seat_code')
            ->groupBy('screening_iri', 'seat_code')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $duplicates) {
            Schema::table('booking_seats', function (Blueprint $table) {
                $table->unique(['screening_iri', 'seat_code']);
            });
        }
    }
};
