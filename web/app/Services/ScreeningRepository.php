<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Membaca jadwal tayang dari RDF melalui Apache Jena Fuseki.
 * Data jadwal tidak diambil dari tabel relasional atau JSON statis.
 */
class ScreeningRepository
{
    public function __construct(private SparqlClient $sparql) {}

    /**
     * Film yang memiliki setidaknya satu jadwal mulai dari sekarang sampai $days hari ke depan.
     * Hasil dikelompokkan per film agar satu film hanya tampil sekali.
     *
     * @return array<int, array<string, mixed>>
     */
    public function nowShowing(int $days = 7, ?string $city = null, ?int $genreId = null): array
    {
        $days = max(1, min($days, 14));
        $now = Carbon::now('UTC');
        $until = $now->copy()->addDays($days);
        $city = $city !== null && $city !== '' ? $city : null;
        $cacheKey = 'cinelog.screenings.now.v3.' . $now->format('YmdH') . '.' . $days . '.' . ($city ?? 'all') . '.' . ($genreId ?? 'all');

        return Cache::remember($cacheKey, 60, function () use ($now, $until, $city, $genreId) {
            $fromLiteral = $this->sparql->lit($now->format('Y-m-d\TH:i:sP'));
            $untilLiteral = $this->sparql->lit($until->format('Y-m-d\TH:i:sP'));
            $cityFilter = $city === null
                ? ''
                : 'FILTER(STR(?city) = ' . $this->sparql->lit($city) . ')';
            $genreFilter = $genreId === null
                ? ''
                : '?movie schema:genre ' . $this->sparql->iri($this->sparql->resource('genre', $genreId)) . ' .';

            $query = <<<SPARQL
            PREFIX xsd: <http://www.w3.org/2001/XMLSchema#>
            SELECT DISTINCT ?movie ?title ?movieUrl ?poster ?date ?vote WHERE {
              ?event a cin:ScreeningEvent ;
                     schema:workPresented ?movie ;
                     cin:heldAtCinema ?cinema ;
                     schema:startDate ?start ;
                     cin:screeningStatus "scheduled" .
              OPTIONAL { ?event schema:endDate ?end }
              FILTER (
                ((?start <= {$fromLiteral}^^xsd:dateTime) && BOUND(?end) && (?end >= {$fromLiteral}^^xsd:dateTime))
                || (?start >= {$fromLiteral}^^xsd:dateTime)
              )
              FILTER (?start <= {$untilLiteral}^^xsd:dateTime)

              ?cinema a cin:Cinema ; cin:city ?city .
              {$cityFilter}
              ?movie a cin:Movie ;
                    schema:name ?title ;
                    schema:url ?movieUrl ;
                    schema:datePublished ?date .
              {$genreFilter}
              OPTIONAL { ?movie schema:image ?poster }
              OPTIONAL { ?movie cin:tmdbVoteAverage ?vote }
            }
            ORDER BY ?title
            SPARQL;

            $rows = $this->sparql->select($this->sparql->prefixes() . $query);
            $movies = [];

            foreach ($rows as $row) {
                $slug = Str::after($row['movieUrl'], '/film/');
                if ($slug === '' || $slug === $row['movieUrl']) {
                    continue;
                }

                if (! isset($movies[$slug])) {
                    $movies[$slug] = [
                        'iri' => $row['movie'],
                        'title' => $row['title'],
                        'slug' => $slug,
                        'poster' => $row['poster'] ?? null,
                        'date' => $row['date'],
                        'vote' => isset($row['vote'])
                            ? (float) $row['vote']
                            : null,
                        'screenings' => [],
                    ];
                }

            }

            return array_values($movies);
        });
    }
    /**
     * Resolve one future, scheduled screening from Fuseki for booking.
     * Never accept price, cinema, movie slug, or show time from the browser.
     *
     * @return array<string, mixed>
     */
    public function bookableScreening(string $screeningIri): array
    {
        $base = rtrim((string) config('cinelog.base_uri'), '/');
        $pattern = '~^' . preg_quote($base, '~') . '/resource/screening/([A-Za-z0-9][A-Za-z0-9._-]*)$~D';

        if (! preg_match($pattern, $screeningIri)) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Identitas jadwal tidak valid. Pilih jadwal dari halaman bioskop.',
            ]);
        }

        $event = $this->sparql->iri($screeningIri);
        $now = Carbon::now('UTC')->format('Y-m-d\\TH:i:sP');
        $nowLiteral = $this->sparql->lit($now);

        // No cache: availability, timetable, auditorium, and price are revalidated at checkout.
        $query = <<<SPARQL
        PREFIX xsd: <http://www.w3.org/2001/XMLSchema#>
        SELECT ?movieUrl ?movieTitle ?poster ?cinemaId ?cinemaName ?cinemaCity ?cinemaAddress ?cinemaRegion
               ?start ?end ?auditorium ?format ?subtitle ?price ?currency WHERE {
          {$event} a cin:ScreeningEvent ;
                   cin:screeningStatus "scheduled" ;
                   schema:workPresented ?movie ;
                   cin:heldAtCinema ?cinema ;
                   schema:startDate ?start ;
                   schema:offers ?offer .
          OPTIONAL { {$event} schema:endDate ?end }
          OPTIONAL { {$event} cin:screenedInAuditorium ?room . ?room schema:name ?auditorium }
          OPTIONAL { {$event} schema:videoFormat ?format }
          OPTIONAL { {$event} schema:subtitleLanguage ?subtitle }
          ?movie a cin:Movie ; schema:url ?movieUrl ; schema:name ?movieTitle .
          OPTIONAL { ?movie schema:image ?poster }
          ?cinema a cin:Cinema ; schema:identifier ?cinemaId ; schema:name ?cinemaName ; cin:city ?cinemaCity .
          OPTIONAL { ?cinema schema:address ?cinemaAddress }
          OPTIONAL { ?cinema schema:addressRegion ?cinemaRegion }
          ?offer a schema:Offer ; schema:price ?price ; schema:priceCurrency ?currency .
          FILTER (?start > {$nowLiteral}^^xsd:dateTime)
          FILTER (STR(?currency) = "IDR")
        }
        LIMIT 2
        SPARQL;

        $rows = $this->sparql->select($this->sparql->prefixes() . $query);

        // Fail closed when the resource is missing or RDF contains conflicting offers.
        if (count($rows) !== 1) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Jadwal tidak tersedia, sudah lewat, atau memiliki data harga yang ambigu.',
            ]);
        }

        $row = $rows[0];
        $moviePrefix = $base . '/film/';
        $movieUrl = (string) ($row['movieUrl'] ?? '');
        $slug = str_starts_with($movieUrl, $moviePrefix)
            ? substr($movieUrl, strlen($moviePrefix))
            : '';
        $cinemaId = (string) ($row['cinemaId'] ?? '');
        $priceText = trim((string) ($row['price'] ?? ''));

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $slug)
            || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $cinemaId)
            || ! preg_match('/^([0-9]+)(?:\\.0+)?$/D', $priceText, $priceParts)) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Metadata jadwal atau harga tiket pada knowledge graph tidak valid.',
            ]);
        }

        $price = (int) $priceParts[1];
        if ($price < 1 || $price > 10000000) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Harga tiket pada knowledge graph berada di luar batas yang diizinkan.',
            ]);
        }

        try {
            $startUtc = Carbon::parse((string) $row['start'])->setTimezone('UTC');
            $endUtc = isset($row['end']) && $row['end'] !== ''
                ? Carbon::parse((string) $row['end'])->setTimezone('UTC')
                : null;
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Waktu jadwal pada knowledge graph tidak valid.',
            ]);
        }

        if ($startUtc->lessThanOrEqualTo(Carbon::now('UTC'))
            || ($endUtc !== null && $endUtc->lessThanOrEqualTo($startUtc))) {
            throw ValidationException::withMessages([
                'screening_iri' => 'Jadwal sudah dimulai atau memiliki rentang waktu tidak valid.',
            ]);
        }

        return [
            'iri' => $screeningIri,
            'movie_slug' => $slug,
            'movie_title' => (string) ($row['movieTitle'] ?? $slug),
            'poster' => $row['poster'] ?? null,
            'cinema_id' => $cinemaId,
            'cinema_name' => (string) ($row['cinemaName'] ?? $cinemaId),
            'cinema_city' => (string) ($row['cinemaCity'] ?? ''),
            'cinema_address' => (string) ($row['cinemaAddress'] ?? ''),
            'cinema_region' => (string) ($row['cinemaRegion'] ?? ''),
            'auditorium_name' => (string) ($row['auditorium'] ?? ''),
            'show_start' => $startUtc->format('Y-m-d H:i:s'),
            'show_end' => $endUtc?->format('Y-m-d H:i:s'),
            'video_format' => (string) ($row['format'] ?? ''),
            'subtitle_language' => (string) ($row['subtitle'] ?? ''),
            'price' => $price,
            'currency' => 'IDR',
        ];
    }

    /**
     * Resolve display metadata for historical bookings in one SPARQL request.
     * Booking values are passed as validated IRIs and used only as VALUES entries.
     *
     * @param iterable<int, mixed> $bookings
     * @return array<string, array<string, string>> keyed by screening IRI
     */
    public function detailsForBookings(iterable $bookings): array
    {
        $iris = [];
        foreach ($bookings as $booking) {
            $iri = (string) ($booking->screening_iri ?? '');
            if ($iri === '') {
                continue;
            }
            try {
                $iris[$iri] = $this->sparql->iri($iri);
            } catch (\Throwable) {
                // Invalid or legacy IRIs are omitted; snapshot columns remain available.
            }
        }

        if ($iris === []) {
            return [];
        }

        $values = implode("\n", array_values($iris));
        $query = <<<SPARQL
        SELECT DISTINCT ?event ?movieTitle ?poster ?cinemaId ?cinemaName ?city ?address ?region
                        ?start ?end ?auditorium ?format ?subtitle WHERE {
          VALUES ?event { {$values} }
          ?event a cin:ScreeningEvent ;
                 cin:heldAtCinema ?cinema ;
                 schema:workPresented ?movie ;
                 schema:startDate ?start .
          OPTIONAL { ?event schema:endDate ?end }
          OPTIONAL { ?event cin:screenedInAuditorium ?room . ?room schema:name ?auditorium }
          OPTIONAL { ?event schema:videoFormat ?format }
          OPTIONAL { ?event schema:subtitleLanguage ?subtitle }
          ?movie schema:name ?movieTitle .
          OPTIONAL { ?movie schema:image ?poster }
          ?cinema schema:identifier ?cinemaId ; schema:name ?cinemaName ; cin:city ?city .
          OPTIONAL { ?cinema schema:address ?address }
          OPTIONAL { ?cinema schema:addressRegion ?region }
        }
        SPARQL;

        $details = [];
        foreach ($this->sparql->select($this->sparql->prefixes() . $query) as $row) {
            $event = (string) ($row['event'] ?? '');
            if ($event !== '') {
                $details[$event] = $row;
            }
        }

        return $details;
    }

    public function cities(): array
    {
        $query = <<<'SPARQL'
        SELECT DISTINCT ?city WHERE {
            ?cinema a cin:Cinema ;
                    cin:city ?city .
        }
        ORDER BY LCASE(STR(?city))
        SPARQL;

        return array_values(array_map(
            fn (array $row) => $row['city'],
            $this->sparql->select($this->sparql->prefixes() . $query)
        ));
    }

    /** @return array<int, array{id:int,label:string}> */
    public function genres(): array
    {
        $query = <<<'SPARQL'
        SELECT DISTINCT ?genre ?label WHERE {
          ?movie a cin:Movie ; schema:genre ?genre .
          ?genre rdfs:label ?label .
        }
        ORDER BY LCASE(STR(?label))
        SPARQL;

        return array_map(fn (array $row) => [
            'id' => (int) Str::afterLast($row['genre'], '/'),
            'label' => $row['label'],
        ], $this->sparql->select($this->sparql->prefixes() . $query));
    }

    /** @return array<int, array<string, mixed>> */
    public function scheduleForCinema(string $cinemaId, int $days = 7, ?string $movieSlug = null): array
    {
        $days = max(1, min($days, 14));
        $now = Carbon::now('UTC');
        $until = $now->copy()->addDays($days);
        $id = $this->sparql->lit($cinemaId);
        $from = $this->sparql->lit($now->format('Y-m-d\TH:i:sP'));
        $to = $this->sparql->lit($until->format('Y-m-d\TH:i:sP'));
        $movieFilter = $movieSlug === null ? '' : 'FILTER(?movieUrl = ' . $this->sparql->iri($this->sparql->filmUrl($movieSlug)) . ')';
        $query = <<<SPARQL
        PREFIX xsd: <http://www.w3.org/2001/XMLSchema#>
        SELECT ?event ?cinemaName ?city ?movie ?title ?movieUrl ?poster ?start ?end ?auditorium ?format ?subtitle ?price ?currency WHERE {
          ?cinema a cin:Cinema ; schema:identifier {$id} ; schema:name ?cinemaName ; cin:city ?city .
          ?event a cin:ScreeningEvent ; cin:heldAtCinema ?cinema ; schema:workPresented ?movie ;
                 schema:startDate ?start ; cin:screeningStatus "scheduled" .
          OPTIONAL { ?event schema:endDate ?end }
          FILTER (?start <= {$to}^^xsd:dateTime && ((?start >= {$from}^^xsd:dateTime) || (BOUND(?end) && ?end >= {$from}^^xsd:dateTime)))
          ?movie a cin:Movie ; schema:name ?title ; schema:url ?movieUrl .
          {$movieFilter}
          OPTIONAL { ?movie schema:image ?poster }
          OPTIONAL { ?event cin:screenedInAuditorium ?room . ?room schema:name ?auditorium }
          OPTIONAL { ?event schema:videoFormat ?format }
          OPTIONAL { ?event schema:subtitleLanguage ?subtitle }
          OPTIONAL { ?event schema:offers ?offer . ?offer schema:price ?price ; schema:priceCurrency ?currency }
        }
        ORDER BY ?start ?title
        SPARQL;

        return $this->sparql->select($this->sparql->prefixes() . $query);
    }

    /** @return array<int, array<string, string>> */
    public function cinemasForMovie(string $movieSlug, int $days = 7): array
    {
        $now = Carbon::now('UTC');
        $until = $now->copy()->addDays(max(1, min($days, 14)));
        $movie = $this->sparql->iri($this->sparql->filmUrl($movieSlug));
        $from = $this->sparql->lit($now->format('Y-m-d\TH:i:sP'));
        $to = $this->sparql->lit($until->format('Y-m-d\TH:i:sP'));
        $query = <<<SPARQL
        PREFIX xsd: <http://www.w3.org/2001/XMLSchema#>
        SELECT DISTINCT ?id ?name ?city WHERE {
          ?movie a cin:Movie ; schema:url {$movie} .
          ?event a cin:ScreeningEvent ; schema:workPresented ?movie ; cin:heldAtCinema ?cinema ; schema:startDate ?start ; cin:screeningStatus "scheduled" .
          OPTIONAL { ?event schema:endDate ?end }
          FILTER (?start <= {$to}^^xsd:dateTime && ((?start >= {$from}^^xsd:dateTime) || (BOUND(?end) && ?end >= {$from}^^xsd:dateTime)))
          ?cinema a cin:Cinema ; schema:identifier ?id ; schema:name ?name ; cin:city ?city .
        }
        ORDER BY LCASE(STR(?city)) LCASE(STR(?name))
        SPARQL;
        return $this->sparql->select($this->sparql->prefixes() . $query);
    }
}
