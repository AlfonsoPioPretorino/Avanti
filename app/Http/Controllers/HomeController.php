<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Contracts\View\View;

/** `/` (route `home`): search box, category tiles, how it works, CTA for businesses. */
final class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'categories' => Category::query()->ordered()->get(['id', 'name', 'slug', 'is_health']),
        ]);
    }
}
