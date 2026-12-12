<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            RoomSeeder::class,
            ExpenseSeeder::class,
            ActualReservationsSeeder::class, // Mengimpor dataset reservasi sintetis terkalibrasi (synthetic_reservations.csv)
        ]);
    }
}
