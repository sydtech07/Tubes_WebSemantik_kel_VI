<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class AdminDataQuality
{
    private const ISSUES = [
        'wikidata' => ['label' => 'Belum tertaut ke Wikidata', 'pattern' => 'FILTER NOT EXISTS { ?m owl:sameAs ?wd . FILTER(STRSTARTS(STR(?wd), "http://www.wikidata.org/entity/Q")) }'],
        'poster' => ['label' => 'Tanpa poster', 'pattern' => 'FILTER NOT EXISTS { ?m schema:image ?poster }'],
        'genre' => ['label' => 'Tanpa genre', 'pattern' => 'FILTER NOT EXISTS { ?m schema:genre ?genre }'],
        'sinopsis' => ['label' => 'Tanpa sinopsis Bahasa Indonesia', 'pattern' => 'FILTER NOT EXISTS { ?m schema:description ?desc . FILTER(LANG(?desc) = "id" && STRLEN(STR(?desc)) > 0) }'],
    ];

    public function __construct(private SparqlClient $sparql) {}

    public function report(): array
    {
        $counts = [];
        foreach (self::ISSUES as $key => $issue) {
            $rows = $this->sparql->select($this->sparql->prefixes()."SELECT (COUNT(DISTINCT ?m) AS ?n) WHERE { ?m a cin:Movie . {$issue['pattern']} }");
            $counts[$key] = ['label' => $issue['label'], 'count' => (int) ($rows[0]['n'] ?? 0)];
        }
        return $counts;
    }

    public function missing(string $issue, int $limit = 100): array
    {
        abort_unless(isset(self::ISSUES[$issue]), 404);
        $limit = max(1, min($limit, 200));
        $pattern = self::ISSUES[$issue]['pattern'];
        $query = $this->sparql->prefixes()."SELECT DISTINCT ?m ?title ?url WHERE { ?m a cin:Movie ; schema:name ?title ; schema:url ?url . {$pattern} } ORDER BY LCASE(STR(?title)) LIMIT {$limit}";
        return $this->sparql->select($query);
    }

    public function candidates(string $title): array
    {
        $response = Http::acceptJson()->withUserAgent('Cinelog/1.0 (academic film catalog)')
            ->connectTimeout(4)->timeout(12)
            ->get('https://www.wikidata.org/w/api.php', [
                'action' => 'wbsearchentities', 'search' => mb_substr($title, 0, 150),
                'language' => 'en', 'uselang' => 'en', 'type' => 'item', 'limit' => 8, 'format' => 'json',
            ])->throw();
        return collect($response->json('search', []))->map(fn ($item) => [
            'id' => $item['id'] ?? '', 'label' => $item['label'] ?? '',
            'description' => $item['description'] ?? '', 'url' => $item['url'] ?? '',
        ])->filter(fn ($item) => preg_match('/^Q[1-9][0-9]*$/D', $item['id']))->values()->all();
    }

    public function reconcile(string $movieIri, int $tmdbId, string $qid): void
    {
        abort_unless(preg_match('/^Q[1-9][0-9]*$/D', $qid), 422);
        $entity = 'http://www.wikidata.org/entity/'.$qid;
        $subject = $this->sparql->iri($movieIri);
        // Replace an existing Wikidata link only after the admin explicitly selects a candidate.
        $update = "DELETE { {$subject} <http://www.w3.org/2002/07/owl#sameAs> ?old } WHERE { OPTIONAL { {$subject} <http://www.w3.org/2002/07/owl#sameAs> ?old . FILTER(STRSTARTS(STR(?old), \"http://www.wikidata.org/entity/Q\")) } }; INSERT DATA { {$subject} <http://www.w3.org/2002/07/owl#sameAs> <{$entity}> }";
        $this->sparql->update($update);
        \App\Models\Movie::where('tmdb_id', $tmdbId)->update(['wikidata_id' => $qid]);
        \Illuminate\Support\Facades\Cache::forget('cinelog.detail.v1.'.\App\Models\Movie::where('tmdb_id', $tmdbId)->value('slug'));
    }
}
