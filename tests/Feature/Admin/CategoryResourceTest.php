<?php

declare(strict_types=1);

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->actingAs($this->admin);
});

it('lists categories in sort order', function () {
    $second = Category::factory()->create(['name' => 'Seconda', 'sort_order' => 20]);
    $first = Category::factory()->create(['name' => 'Prima', 'sort_order' => 10]);

    Livewire::test(ListCategories::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$first, $second], inOrder: true);
});

it('creates a category and audits it', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Tatuatore',
            'slug' => 'tatuatore',
            'icon' => null,
            'sort_order' => 110,
            'is_health' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $category = Category::query()->where('slug', 'tatuatore')->sole();
    $log = AuditLog::query()->where('action', 'category.created')->sole();

    expect($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->subject_type)->toBe($category->getMorphClass())
        ->and($log->subject_id)->toBe($category->id)
        ->and($log->changes)->toMatchArray(['name' => 'Tatuatore', 'slug' => 'tatuatore', 'is_health' => false])
        ->and($log->ip)->toBe('127.0.0.1');
});

it('fills the slug from the name', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => 'Centro Benessere'])
        ->assertSchemaStateSet(['slug' => 'centro-benessere']);
});

it('validates required fields and slug format', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => '', 'slug' => 'Not A Slug'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'slug' => 'regex']);

    expect(AuditLog::query()->count())->toBe(0);
});

it('rejects a duplicate slug', function () {
    Category::factory()->create(['slug' => 'barbiere']);

    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => 'Barbiere', 'slug' => 'barbiere', 'sort_order' => 0])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique']);

    expect(Category::query()->count())->toBe(1)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('updates a category and audits only the changed fields', function () {
    $category = Category::factory()->create(['name' => 'Medico', 'slug' => 'medico', 'is_health' => false, 'sort_order' => 50]);

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm(['is_health' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($category->refresh()->is_health)->toBeTrue();

    $log = AuditLog::query()->where('action', 'category.updated')->sole();

    expect($log->changes)->toBe(['is_health' => [false, true]])
        ->and($log->subject_id)->toBe($category->id);
});

it('keeps its own slug when editing (unique ignores the record)', function () {
    $category = Category::factory()->create(['slug' => 'dentista']);

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->fillForm(['name' => 'Studio dentistico'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('does not audit a save without changes', function () {
    $category = Category::factory()->create();

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(AuditLog::query()->count())->toBe(0);
});

it('deletes a category from the edit page and audits it', function () {
    $category = Category::factory()->create(['name' => 'Da eliminare']);

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(Category::query()->find($category->id))->toBeNull();

    $log = AuditLog::query()->where('action', 'category.deleted')->sole();
    expect($log->subject_id)->toBe($category->id)
        ->and($log->changes)->toMatchArray(['name' => 'Da eliminare']);
});

it('deletes a category from the table and audits it', function () {
    $category = Category::factory()->create();

    Livewire::test(ListCategories::class)
        ->callTableAction(DeleteAction::class, $category);

    expect(Category::query()->find($category->id))->toBeNull()
        ->and(AuditLog::query()->where('action', 'category.deleted')->count())->toBe(1);
});

it('audits reordering', function () {
    $a = Category::factory()->create(['sort_order' => 1]);
    $b = Category::factory()->create(['sort_order' => 2]);

    Livewire::test(ListCategories::class)
        ->call('reorderTable', [(string) $b->id, (string) $a->id]);

    expect($b->refresh()->sort_order)->toBeLessThan($a->refresh()->sort_order)
        ->and(AuditLog::query()->where('action', 'category.reordered')->sole()->changes)
        ->toBe(['order' => [$b->id, $a->id]]);
});

it('seeds categories idempotently', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(CategorySeeder::class);

    expect(Category::query()->count())->toBe(10)
        ->and(Category::query()->where('is_health', true)->orderBy('slug')->pluck('slug')->all())
        ->toBe(['dentista', 'fisioterapista', 'medico', 'psicologo'])
        ->and(AuditLog::query()->count())->toBe(0);
});

it('refuses to delete a category used by a shop, from the edit page and the table', function () {
    $category = Category::factory()->create();
    Shop::factory()->for($category)->create();

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->callAction(DeleteAction::class)
        ->assertNotified(__('admin.categories.delete_blocked'));

    Livewire::test(ListCategories::class)
        ->callTableAction(DeleteAction::class, $category)
        ->assertNotified(__('admin.categories.delete_blocked'));

    expect(Category::query()->whereKey($category->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'category.deleted')->count())->toBe(0);
});

it('refuses to delete a category used only by a soft-deleted shop', function () {
    $category = Category::factory()->create();
    Shop::factory()->for($category)->create()->delete();

    Livewire::test(ListCategories::class)
        ->callTableAction(DeleteAction::class, $category)
        ->assertNotified(__('admin.categories.delete_blocked'));

    expect(Category::query()->whereKey($category->id)->exists())->toBeTrue();
});
