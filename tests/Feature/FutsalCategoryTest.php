<?php

namespace Tests\Feature;

use App\Models\Edition;
use App\Models\Role;
use App\Models\User;
use App\Services\EditionJsonExporter;
use App\Services\EditionJsonImporter;
use App\Support\LotgCategory;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FutsalCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_futsal_can_activate_an_edition_independently(): void
    {
        $this->withoutVite();
        $football = $this->edition('football-current', LotgCategory::Football, true);
        $this->seed(RbacSeeder::class);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->where('code', Role::SUPER_ADMIN)->sole());
        $this->actingAs($admin);
        $draftData = [
            'name' => 'Futsal draft', 'code' => 'futsal-draft', 'category' => 'futsal',
            'year_start' => 2026, 'year_end' => 2027, 'status' => 'draft',
        ];
        $this->post(route('admin.editions.store'), $draftData + ['copy_from_edition_id' => $football->id])
            ->assertSessionHasErrors('copy_from_edition_id');
        $this->post(route('admin.editions.store'), $draftData)->assertSessionHasNoErrors();
        $draft = Edition::query()->where('code', 'futsal-draft')->sole();
        $this->assertSame(LotgCategory::Futsal, $draft->category);
        $this->get(route('admin.laws.create-whole', $draft))->assertOk();

        $first = $this->edition('futsal-first', LotgCategory::Futsal, true);
        $next = $this->edition('futsal-next', LotgCategory::Futsal);
        $this->post(route('admin.editions.force-activate', $next))->assertSessionHasNoErrors();
        $this->assertFalse($first->fresh()->is_active);
        $this->assertTrue($next->fresh()->is_active);
        $this->assertTrue($football->fresh()->is_active);
    }

    public function test_edition_transfer_carries_category_and_rejects_a_mismatched_target(): void
    {
        $source = $this->edition('futsal-source', LotgCategory::Futsal);
        $target = $this->edition('football-target', LotgCategory::Football);
        $payload = app(EditionJsonExporter::class)->export($source);
        $this->assertSame('futsal', $payload['edition']['category']);
        $importer = app(EditionJsonImporter::class);
        $this->assertFalse($importer->dryRun($payload, $target)['can_import']);

        $payload['edition']['code'] = 'futsal-imported';
        $this->assertSame(LotgCategory::Futsal, $importer->import($payload)['edition']->category);
    }

    private function edition(string $code, LotgCategory $category, bool $active = false): Edition
    {
        return Edition::create([
            'name' => $code, 'code' => $code, 'category' => $category,
            'year_start' => 2026, 'year_end' => 2027, 'status' => 'published', 'is_active' => $active,
        ]);
    }
}
