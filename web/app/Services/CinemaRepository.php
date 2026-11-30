<?php

namespace App\Services;

use RuntimeException;

class CinemaRepository
{
    /** @var array<int, array<string, mixed>>|null */
    private static ?array $rows = null;

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        $path = base_path('../data/clean/cinemas.csv');

        if (! is_file($path)) {
            throw new RuntimeException(
                'Berkas data/clean/cinemas.csv tidak ditemukan.'
            );
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Berkas data/clean/cinemas.csv tidak dapat dibuka.'
            );
        }

        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);
            throw new RuntimeException(
                'cinemas.csv tidak memiliki header.'
            );
        }

        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) !== count($header)) {
                continue;
            }

            $row = array_combine($header, $values);

            $rows[] = [
                'id' => trim((string) ($row['cinema_id'] ?? '')),
                'name' => trim((string) ($row['name'] ?? '')),
                'chain' => trim((string) ($row['brand'] ?? '')),
                'address' => $this->streetAddress((string) ($row['street_address'] ?? ''), (string) ($row['address_locality'] ?? '')),
                'city' => trim((string) ($row['address_locality'] ?? '')),
                'district' => trim((string) ($row['district'] ?? '')),
                'region' => trim((string) ($row['address_region'] ?? '')),
                'lat' => (float) ($row['latitude'] ?? 0),
                'lng' => (float) ($row['longitude'] ?? 0),
                'site' => trim((string) ($row['website'] ?? '')),
                'coord' => trim((string) ($row['coordinate_source'] ?? '')),
            ];
        }

        fclose($handle);

        return self::$rows = $rows;
    }

    private function streetAddress(string $address, string $city): string
    {
        $address = trim($address);
        $city = trim($city);
        if ($city !== '' && strcasecmp(mb_substr($address, -mb_strlen($city)), $city) === 0) {
            $address = rtrim(mb_substr($address, 0, -mb_strlen($city)), " ,.-\t\n\r\0\x0B");
        }
        return $address;
    }
}
