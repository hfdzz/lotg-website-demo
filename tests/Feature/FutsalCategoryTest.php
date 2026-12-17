<?php

namespace Tests\Feature;

use App\Models\Edition;
use App\Models\Law;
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

    public function test_homepage_promotes_futsal_and_public_laws_stay_in_their_category(): void
    {
        $this->withoutVite();
        $football = $this->edition('football-2026', LotgCategory::Football, true);
        $futsal = $this->edition('futsal-2026', LotgCategory::Futsal, true);
        $footballLaw = $this->law($football, 'Football field');
        $futsalLaw = $this->law($futsal, 'Futsal pitch');
        $document = $futsal->documents()->create(['title' => 'Competition guide', 'slug' => 'competition-guide', 'type' => 'single', 'status' => 'published', 'sort_order' => 1]);

        $this->get('/?lang=en')->assertOk()
            ->assertSee(route('futsal.laws.index', ['lang' => 'en']))
            ->assertSeeInOrder([
                'class="lotg-hub-main"',
                'class="futsal-promo"',
                'class="futsal-promo-image"',
                '<svg class="futsal-promo-arrow"',
                '<h1>Football Laws of the Game</h1>',
                'class="law-grid"',
            ], false)
            ->assertSee('Football field')->assertDontSee('Futsal pitch');
        $this->get('/futsal?lang=en')->assertOk()
            ->assertSee('Futsal Laws of the Game')
            ->assertSee(route('futsal.laws.show', ['law' => $futsalLaw, 'lang' => 'en']))
            ->assertSee('Futsal pitch')->assertDontSee('Football field');
        $this->get('/futsal/laws/playing-area?lang=en')->assertOk()->assertSee('Futsal pitch');
        $this->get('/laws/playing-area?lang=en')->assertOk()->assertSee('Football field');
        $this->get('/futsal/laws/playing-area?edition='.$football->id)->assertNotFound();
        $this->get('/laws/playing-area?edition='.$futsal->id)->assertNotFound();
        $this->get('/futsal/laws/jump?lang=en&law='.$footballLaw->id)->assertRedirect(route('futsal.laws.index', ['lang' => 'en']));
        $this->get('/futsal/laws/jump?lang=en&law='.$futsalLaw->id)->assertRedirect(route('futsal.laws.show', ['law' => $futsalLaw, 'lang' => 'en']));
        $this->get('/futsal/search?lang=en&q=1')->assertOk()->assertSee('Futsal pitch')->assertDontSee('Football field');
        $this->get('/futsal/editions?lang=en')->assertOk()->assertSee($futsal->name)->assertDontSee($football->name);
        $this->get('/futsal/documents/'.$document->slug)->assertOk();
        $this->get('/'.$document->slug.'?edition='.$futsal->id)->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertSee('/futsal/laws/playing-area?lang=en');
    }

    public function test_futsal_can_start_empty_and_activate_an_edition_independently(): void
    {
        $this->withoutVite();
        $football = $this->edition('football-current', LotgCategory::Football, true);
        $this->law($football, 'Football field');
        $this->get('/futsal?lang=en')->assertOk()->assertSee('Futsal laws will appear here')->assertDontSee('Football field');
        $this->get('/futsal/search?lang=en&q=1')->assertOk()->assertDontSee('Football field');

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

    private function law(Edition $edition, string $title): Law
    {
        $law = $edition->laws()->create(['law_number' => '1', 'slug' => 'playing-area', 'sort_order' => 1, 'status' => 'published']);
        $law->translations()->create(['language_code' => 'en', 'title' => $title]);

        return $law;
    }
}
