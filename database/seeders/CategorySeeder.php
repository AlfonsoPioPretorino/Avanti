<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Initial categories from docs/03-DATA-MODEL.md. Idempotent (upsert by slug), safe to run in production.
 * Names are data (editable in /admin), not UI copy, so they are not translation keys.
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Barbiere', false],
            ['Parrucchiere', false],
            ['Centro estetico', false],
            ['Unghie', false],
            ['Medico', true],
            ['Dentista', true],
            ['Fisioterapista', true],
            ['Psicologo', true],
            ['Veterinario', false],
            ['Altro', false],
        ];

        foreach ($categories as $index => [$name, $isHealth]) {
            Category::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'is_health' => $isHealth, 'sort_order' => ($index + 1) * 10],
            );
        }
    }
}
