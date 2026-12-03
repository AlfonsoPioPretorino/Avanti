<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(CategorySeeder::class);

        User::factory()->superAdmin()->create([
            'first_name' => 'Fonzi',
            'last_name' => 'Admin',
            'email' => 'admin@avanti.test',
        ]);

        User::factory()->create([
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'email' => 'cliente@avanti.test',
        ]);

        // Plain customer (no shop): searches, books, manages "my appointments".
        User::factory()->create([
            'first_name' => 'Giulia',
            'last_name' => 'Bianchi',
            'email' => 'utente@avanti.test',
        ]);
    }
}
