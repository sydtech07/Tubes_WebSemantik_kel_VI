<?php

namespace App\Http\Controllers;

use App\Services\BookingStatusRefresher;
use App\Services\ScreeningRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class ProfileController extends Controller
{
    public function show(
        Request $request,
        BookingStatusRefresher $statusRefresher,
        ScreeningRepository $screenings
    ) {
        $user = $request->user();

        $bookings = $user->bookings()
            ->with('seats')
            ->latest()
            ->paginate(10, ['*'], 'bookings_page');

        // Refresh up to five visible pending bookings per request. This keeps the
        // profile responsive while still reconciling the bookings the user sees.
        // Do not trust a browser-side countdown for payment or seat release.
        $checked = 0;
        foreach ($bookings->getCollection() as $booking) {
            if ($booking->status !== 'pending') {
                continue;
            }

            $expired = $booking->hold_expires_at !== null && $booking->hold_expires_at->lte(now());
            $needsProviderCheck = $booking->midtrans_order_id !== null
                && ($booking->midtrans_snap_token !== null || $expired);
            $needsLocalExpiry = $booking->midtrans_order_id === null && $expired;
            if (! $needsProviderCheck && ! $needsLocalExpiry) {
                continue;
            }
            if ($checked >= 5) {
                break;
            }
            $checked++;

            $fresh = $statusRefresher->refresh($booking);
            $booking->status = $fresh->status;
            $booking->status_reason = $fresh->status_reason;
            $booking->paid_at = $fresh->paid_at;
            $booking->hold_expires_at = $fresh->hold_expires_at;
        }

        // Resolve historical RDF metadata in one Fuseki query. Newer bookings use
        // immutable MariaDB snapshots, so their display is stable if RDF changes.
        try {
            $rdfDetails = $screenings->detailsForBookings($bookings->getCollection());
        } catch (Throwable $e) {
            Log::warning('Could not load RDF metadata for profile bookings; using stored snapshots.', [
                'user_id' => $user->id,
                'message' => mb_substr($e->getMessage(), 0, 250),
            ]);
            $rdfDetails = [];
        }

        foreach ($bookings->getCollection() as $booking) {
            $rdf = $rdfDetails[$booking->screening_iri] ?? [];
            $booking->screening_details = $booking->displayDetails($rdf);
        }

        return view('profile', [
            'user' => $user,
            'watchlist' => $user->watchlistMovies()->orderByPivot('added_at', 'desc')->paginate(12, ['movies.*'], 'watchlist_page'),
            'cinemaReviewCount' => $user->cinemaReviews()->count(),
            'averageCinemaRating' => $user->cinemaReviews()->avg('rating'),
            'watchlistCount' => $user->watchlistMovies()->count(),
            'bookings' => $bookings,
            'bookingCount' => $user->bookings()->count(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($request->user()->id)],
        ]);
        $request->user()->update($data);

        return redirect()->route('profile')->with('status', 'Profil berhasil diperbarui.');
    }
}
