<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $guarded = ['id'];
    protected $casts = [
        'show_start' => 'datetime',
        'show_end' => 'datetime',
        'paid_at' => 'datetime',
        'hold_expires_at' => 'datetime',
        'total_amount' => 'integer',
        'ticket_price' => 'integer',
        'seat_count' => 'integer',
    ];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function seats(): HasMany { return $this->hasMany(BookingSeat::class); }
    /**
     * Prefer the immutable values captured at checkout; use Fuseki data only
     * as a fallback for bookings created before display snapshots were added.
     */
    public function displayDetails(array $rdf = []): array
    {
        $unitPrice = $this->ticket_price;
        if ($unitPrice === null && (int) $this->seat_count > 0) {
            $unitPrice = (int) round(((int) $this->total_amount) / (int) $this->seat_count);
        }

        $snapshot = array_filter([
            'movieTitle' => $this->movie_title,
            'cinemaId' => $this->cinema_id,
            'cinemaName' => $this->cinema_name,
            'city' => $this->cinema_city,
            'address' => $this->cinema_address,
            'region' => $this->cinema_region,
            'auditorium' => $this->auditorium_name,
            'start' => $this->show_start?->toIso8601String(),
            'end' => $this->show_end?->toIso8601String(),
            'format' => $this->video_format,
            'subtitle' => $this->subtitle_language,
            'ticketPrice' => $unitPrice,
        ], static fn ($value) => $value !== null && $value !== '');

        return array_merge($rdf, $snapshot);
    }

}
