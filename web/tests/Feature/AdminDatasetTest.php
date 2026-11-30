<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AdminDataset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminDatasetTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $this->directory = sys_get_temp_dir().'/cinelog-dataset-'.bin2hex(random_bytes(6));
        mkdir($this->directory.'/clean', 0777, true);
        mkdir($this->directory.'/logs');
        mkdir($this->directory.'/raw');
        config(['cinelog.data_path' => $this->directory]);
        foreach (AdminDataset::TYPES as [$label, $file, $id]) {
            file_put_contents($this->directory.'/clean/'.$file, $id.",title\n1,\"Film\nbaris kedua\"\n1,Duplikat\n2,Film lain\n");
        }
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach (['clean', 'logs', 'raw'] as $folder) {
            foreach (glob($this->directory.'/'.$folder.'/*') as $file) unlink($file);
            rmdir($this->directory.'/'.$folder);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    private function admin(): void
    {
        $user = new User(['name' => 'Admin', 'email' => 'admin@example.test']);
        $user->forceFill(['id' => 1, 'role' => 'admin', 'last_seen_at' => now()]);
        $this->actingAs($user);
    }

    public function test_historical_dates_use_explicit_sources(): void
    {
        file_put_contents($this->directory.'/raw/movie_1.json', json_encode(['_fetched_at' => '2026-10-19T05:20:21Z']));
        file_put_contents($this->directory.'/raw/movie_2.json', json_encode(['_fetched_at' => '2026-10-20T05:20:21Z']));
        file_put_contents($this->directory.'/logs/fuseki.log', "07:42:28 [INFO] Triple lokal=586544 | triple di Fuseki=586544\n07:42:28 [INFO] Verifikasi berhasil: jumlah triple cocok.\n");
        $service = app(AdminDataset::class);
        $this->assertSame('raw', $service->metadata('tmdb_sync')['source']);
        $this->assertStringStartsWith('2026-10-20', $service->metadata('tmdb_sync')['completed_at']);
        $this->assertSame('log_mtime', $service->metadata('dataset_load')['source']);
        $this->admin();
        $this->counts();
        $this->get('/admin/dataset')->assertOk()->assertSee('Log pemuatan terakhir diperbarui')->assertSee('_fetched_at')->assertSee('bukan tanggal eksekusi');
    }

    private function counts(int $count = 2): void
    {
        Http::fake(['*' => Http::response(['results' => ['bindings' => [['n' => ['value' => (string) $count, 'type' => 'literal']]]]])]);
    }

    public function test_guests_and_non_admins_cannot_access_status(): void
    {
        $this->get('/admin/dataset')->assertRedirect(route('login'));
        $user = new User(['name' => 'User']);
        $user->forceFill(['role' => 'user', 'last_seen_at' => now()]);
        $this->actingAs($user)->get('/admin/dataset')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_counts_unique_csv_ids_and_renders_matching_counts(): void
    {
        $this->admin();
        $this->counts();
        $this->get('/admin/dataset')->assertOk()->assertSee('Cocok')->assertSee('Belum tercatat');
        foreach (app(AdminDataset::class)->status()['rows'] as $row) $this->assertSame(2, $row['csv']);
        Http::assertSentCount(6);
    }

    public function test_mismatches_and_missing_csv_are_distinct(): void
    {
        $this->admin();
        $this->counts(3);
        unlink($this->directory.'/clean/movies.csv');
        $this->get('/admin/dataset')->assertOk()->assertSee('Berbeda (+1)')->assertSee('Belum dapat dibandingkan');
    }

    public function test_unavailable_or_malformed_fuseki_is_not_reported_as_zero(): void
    {
        $this->admin();
        Http::fake(['*' => Http::response([], 503)]);
        $this->get('/admin/dataset')->assertOk()->assertSee('Belum dapat diperiksa')->assertDontSee('0 triple');
        Http::fake(['*' => Http::response([])]);
        $this->get('/admin/dataset')->assertOk()->assertSee('Belum dapat diperiksa');
    }

    public function test_metadata_and_read_only_requests(): void
    {
        $this->admin();
        $this->counts();
        file_put_contents($this->directory.'/logs/dataset_load.json', json_encode(['completed_at' => '2026-11-30T03:00:00+00:00', 'verified' => true]));
        $this->get('/admin/dataset')->assertOk()->assertSee('30/11/2026 10:00:00')->assertSee('06_validate_sparql.py');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sparql') && str_contains($request['query'], 'SELECT'));
        $this->post('/admin/dataset')->assertStatus(405);
    }
}
