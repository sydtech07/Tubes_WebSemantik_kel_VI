<?php

namespace App\Http\Controllers;

use App\Services\AdminDataQuality;
use App\Services\SparqlClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminDataQualityController extends Controller
{
    public function index(AdminDataQuality $quality, Request $request)
    {
        $issue = $request->query('issue', 'wikidata');
        abort_unless(in_array($issue, ['wikidata', 'poster', 'genre', 'sinopsis'], true), 404);
        return view('admin.data-quality', [
            'counts' => $quality->report(), 'issue' => $issue,
            'movies' => $quality->missing($issue),
        ]);
    }

    public function candidates(string $tmdbId, AdminDataQuality $quality, SparqlClient $sparql)
    {
        $iri = $sparql->resource('movie', $tmdbId);
        $rows = $sparql->select($sparql->prefixes().'SELECT ?title WHERE { '.$sparql->iri($iri).' schema:name ?title } LIMIT 1');
        abort_if(!$rows, 404, 'Film tidak ditemukan di Fuseki.');
        return view('admin.wikidata-candidates', [
            'tmdbId' => (int) $tmdbId, 'title' => $rows[0]['title'],
            'candidates' => $quality->candidates($rows[0]['title']),
        ]);
    }

    public function reconcile(Request $request, int $tmdbId, AdminDataQuality $quality, SparqlClient $sparql)
    {
        $data = $request->validate(['wikidata_id' => ['required', 'regex:/^Q[1-9][0-9]*$/']]);
        $movie = \App\Models\Movie::where('tmdb_id', $tmdbId)->firstOrFail();
        $quality->reconcile($movie->rdf_iri, $movie->tmdb_id, $data['wikidata_id']);
        return redirect()->route('admin.data-quality', ['issue' => 'wikidata'])->with('status', "Tautan {$movie->title} ke {$data['wikidata_id']} disimpan.");
    }
}
