<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class AdminDataset
{
    public const TYPES = ['Movie' => ['Film', 'movies.csv', 'tmdb_id'], 'Person' => ['Orang', 'people.csv', 'tmdb_id'], 'Genre' => ['Genre', 'genres.csv', 'tmdb_id'], 'Cinema' => ['Bioskop', 'cinemas.csv', 'cinema_id'], 'ScreeningEvent' => ['Jadwal', 'screenings.csv', 'screening_id']];

    public function __construct(private SparqlClient $sparql) {}

    public function status(): array
    {
        return Cache::remember('admin.dataset.status', 60, function () {
            $queries = ['triples' => 'SELECT (COUNT(*) AS ?n) WHERE { ?s ?p ?o }'];
            foreach (self::TYPES as $type => $_) {
                $queries[$type] = $this->sparql->prefixes()."SELECT (COUNT(DISTINCT ?s) AS ?n) WHERE { ?s a cin:{$type} }";
            }
            $results = $this->sparql->selectMany($queries);
            foreach (array_keys($queries) as $key) {
                if (! isset($results[$key][0]['n']) || ! ctype_digit((string) $results[$key][0]['n'])) {
                    throw new \RuntimeException('Respons hitungan Fuseki tidak valid.');
                }
            }
            $rows = [];
            foreach (self::TYPES as $type => [$label, $file, $id]) {
                $csv = $this->csvCount($file, $id);
                $actual = (int) $results[$type][0]['n'];
                $rows[] = compact('label', 'csv', 'actual');
            }
            return ['rows' => $rows, 'triples' => (int) $results['triples'][0]['n'], 'checked' => now()->toIso8601String()];
        });
    }

    public function metadata(string $name): ?array
    {
        $path = config('cinelog.data_path', dirname(base_path()).'/data').'/logs/'.$name.'.json';
        $data = is_readable($path) ? json_decode(file_get_contents($path), true) : null;
        if (! is_array($data) || ! is_string($data['completed_at'] ?? null)) return $this->historicalMetadata($name);
        try { \Carbon\Carbon::parse($data['completed_at']); } catch (\Throwable $e) { return null; }
        return $data;
    }

    private function historicalMetadata(string $name): ?array
    {
        $root = config('cinelog.data_path', dirname(base_path()).'/data');
        return Cache::remember('admin.dataset.history.'.md5($root).'.'.$name, 300, function () use ($root, $name) {
            if ($name === 'tmdb_sync') {
                $latest = null;
                foreach (glob($root.'/raw/movie_*.json') ?: [] as $file) {
                    $raw = json_decode(file_get_contents($file), true);
                    $date = $raw['_fetched_at'] ?? null;
                    if (! is_string($date)) continue;
                    try { $parsed = \Carbon\Carbon::parse($date); } catch (\Throwable $e) { continue; }
                    if ($latest === null || $parsed->gt($latest)) $latest = $parsed;
                }
                return $latest ? ['completed_at' => $latest->toIso8601String(), 'source' => 'raw'] : null;
            }
            $file = $root.'/logs/fuseki.log';
            if (! is_readable($file)) return null;
            $log = file_get_contents($file);
            if (! preg_match('/Triple lokal=(\d+) \| triple di Fuseki=(\d+)\s*\R[^\r\n]*Verifikasi berhasil: jumlah triple cocok\.\s*$/', $log, $matches)) return null;
            return ['completed_at' => \Carbon\Carbon::createFromTimestampUTC(filemtime($file))->toIso8601String(), 'source' => 'log_mtime', 'verified' => $matches[1] === $matches[2], 'triples' => (int) $matches[2]];
        });
    }

    private function csvCount(string $file, string $id): ?int
    {
        $path = config('cinelog.data_path', dirname(base_path()).'/data').'/clean/'.$file;
        if (! is_readable($path)) return null;
        $handle = fopen($path, 'r');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (! is_array($header)) return null;
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            $column = array_search($id, $header, true);
            if ($column === false) return null;
            $ids = [];
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $value = trim($row[$column] ?? '');
                if ($value !== '') $ids[$value] = true;
            }
            return count($ids);
        } finally { fclose($handle); }
    }

}
