<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Office;
use App\Models\Service;
use Illuminate\Database\Seeder;

/** Loads barangays, offices, and services. Safe to run again: it never overwrites edits made by an administrator. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = json_decode(file_get_contents(database_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($catalog['barangays'] as $name) {
            Barangay::firstOrCreate(['name' => $name]);
        }
        foreach ($catalog['offices'] as $name) {
            Office::firstOrCreate(['name' => $name]);
        }
        $offices = Office::pluck('id', 'name');
        foreach ($catalog['services'] as $service) {
            $office = $offices[$service['office']];
            unset($service['office']);
            Service::firstOrCreate(['slug' => $service['slug']], $service + ['office_id' => $office]);
        }
    }
}
