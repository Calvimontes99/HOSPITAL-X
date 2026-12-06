<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->ensureNotProduction();
        $this->demoPassword();

        DB::transaction(function (): void {
            $this->call([
                ConfigurationSeeder::class,
                HospitalStructureSeeder::class,
                AuthorizationSeeder::class,
                DemoUsersSeeder::class,
                ClinicalCatalogSeeder::class,
                PatientJourneySeeder::class,
            ]);
        });
    }
}
