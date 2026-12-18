<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['name' => 'Haircut & Style', 'price' => 35.00, 'duration' => 30],
            ['name' => 'Full Beard Trim', 'price' => 25.00, 'duration' => 20],
            ['name' => 'Coloring Service', 'price' => 65.00, 'duration' => 60],
            ['name' => 'Massage Therapy', 'price' => 80.00, 'duration' => 45],
        ];

        foreach ($services as $service) {
            Service::updateOrCreate(['name' => $service['name']], $service);
        }
    }
}
