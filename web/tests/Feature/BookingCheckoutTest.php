<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\ScreeningRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingCheckoutTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_11_19_000001_create_bookings_tables.php'))->up();
        (require database_path('migrations/2026_11_21_020659_add_midtrans_fields_to_bookings_table.php'))->up();
        (require database_path('migrations/2026_11_29_200000_harden_booking_payments_and_seat_holds.php'))->up();
        (require database_path('migrations/2026_11_30_090000_add_booking_display_snapshots.php'))->up();

        Schema::create('movies', function (Blueprint $table) {
            $table->string('slug')->primary();
            $table->string('title');
        });
        DB::table('movies')->insert(['slug' => 'film-contoh-2026', 'title' => 'Film Contoh']);

        $this->user = User::create([
            'name' => 'Penonton',
            'email' => 'viewer@example.test',
            'password' => 'password',
        ]);
    }

    public function test_checkout_ignores_browser_price_and_screening_metadata(): void
    {
        $screeningIri = 'http://localhost:8000/resource/screening/scr-abc123';
        $this->mock(ScreeningRepository::class)
            ->shouldReceive('bookableScreening')
            ->once()
            ->with($screeningIri)
            ->andReturn([
                'iri' => $screeningIri,
                'movie_slug' => 'film-contoh-2026',
                'movie_title' => 'Film Contoh',
                'cinema_id' => 'cgv-007',
                'cinema_name' => 'CGV Contoh',
                'cinema_city' => 'Bandung',
                'cinema_address' => 'Alamat Contoh',
                'cinema_region' => 'Jawa Barat',
                'auditorium_name' => 'Studio 1',
                'show_start' => now()->addDay()->utc()->format('Y-m-d H:i:s'),
                'show_end' => now()->addDay()->addHours(2)->utc()->format('Y-m-d H:i:s'),
                'video_format' => '2D',
                'subtitle_language' => 'id',
                'price' => 45000,
                'currency' => 'IDR',
            ]);

        $this->actingAs($this->user)->post(route('bookings.store'), [
            'screening_iri' => $screeningIri,
            'seats' => ['A01', 'A02'],
            // These attacker-controlled fields must be ignored.
            'price' => 0,
            'cinema_id' => 'fake-cinema',
            'show_start' => '2000-01-01 00:00:00',
            'movie_slug' => 'fake-movie',
        ])->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame(90000, (int) $booking->total_amount);
        $this->assertSame('cgv-007', $booking->cinema_id);
        $this->assertSame('film-contoh-2026', $booking->movie_slug);
        $this->assertSame('Film Contoh', $booking->movie_title);
        $this->assertSame('CGV Contoh', $booking->cinema_name);
        $this->assertSame('Studio 1', $booking->auditorium_name);
        $this->assertSame(45000, (int) $booking->ticket_price);
        $this->assertSame('2D', $booking->video_format);
        $this->assertSame(2, $booking->seat_count);
        $this->assertSame(2, $booking->seats()->count());
        $this->assertSame(2, DB::table('booking_seat_locks')->where('booking_id', $booking->id)->count());
        $this->assertTrue($booking->hold_expires_at->isFuture());
    }
}
