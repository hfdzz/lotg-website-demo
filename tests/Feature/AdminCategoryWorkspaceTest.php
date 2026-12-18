<?php

namespace Tests\Feature;

use App\Models\Edition;
use App\Models\Role;
use App\Models\User;
use App\Support\LotgCategory;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminCategoryWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RbacSeeder::class);
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::query()->where('code', Role::SUPER_ADMIN)->sole());
        $this->actingAs($admin);
    }

    public function test_the_admin_chooses_a_category_before_editing_and_can_work_on_a_draft(): void
    {
        $football = $this->edition(LotgCategory::Football, 'Football Current', true);
        $futsal = $this->edition(LotgCategory::Futsal, 'Futsal Current', true);
        $draft = $this->edition(LotgCategory::Futsal, 'Futsal Next', false, 'draft');

        $home = route('admin.home');
        $this->get($home)->assertOk()->assertSee('Choose a category')
            ->assertSee(route('admin.home', ['category' => 'football']))
            ->assertSee(route('admin.home', ['category' => 'futsal']))
            ->assertDontSee('Manage laws');

        foreach (['admin.editions.index', 'admin.laws.home', 'admin.documents.home', 'admin.qas.home'] as $route) {
            $this->get(route($route))->assertRedirect($home);
        }

        $this->get(route('admin.home', ['category' => 'futsal']))->assertOk()
            ->assertSee('Active public edition · Futsal Current')
            ->assertSee(route('admin.laws.index', ['edition' => $futsal]))
            ->assertDontSee($football->name);

        $this->get(route('admin.editions.go', ['category' => 'futsal', 'edition' => $draft->id, 'target' => 'dashboard']))
            ->assertRedirect(route('admin.home', ['edition' => $draft]));

        $workspace = $this->get(route('admin.home', ['category' => 'futsal', 'edition' => $draft->id]));
        $workspace->assertOk()->assertSee('Active public edition · Futsal Current')->assertSee('Futsal Next · Draft');

        foreach (['admin.laws.index', 'admin.documents.index', 'admin.qas.index', 'admin.changelog.index'] as $route) {
            $url = route($route, ['edition' => $draft]);
            $workspace->assertSee($url);
            $this->get($url)->assertOk()->assertSee('Futsal working edition')->assertDontSee($football->name);
        }

        $this->assertSame($futsal->id, Edition::current(LotgCategory::Futsal)?->id);
        $this->get(route('admin.laws.home', ['category' => 'football']))
            ->assertRedirect(route('admin.laws.index', ['edition' => $football]));
    }

    public function test_edition_management_and_transfers_stay_within_the_category(): void
    {
        $football = $this->edition(LotgCategory::Football, 'Football Only', true);
        $futsal = $this->edition(LotgCategory::Futsal, 'Futsal Only');

        $workspace = route('admin.editions.index', ['category' => 'futsal']);
        $this->get($workspace)->assertOk()->assertSee('No active public edition')
            ->assertSee($futsal->name)->assertDontSee($football->name)
            ->assertSee('name="category" value="futsal"', false);

        foreach (['admin.home', 'admin.editions.index', 'admin.editions.go', 'admin.laws.home'] as $route) {
            $this->get(route($route, ['category' => 'futsal', 'edition' => $football->id]))->assertNotFound();
        }

        $this->from($workspace)->post(route('admin.editions.import'), [
            'category' => 'futsal', 'target_edition_id' => $football->id,
            'import_file' => UploadedFile::fake()->createWithContent('football.json', '{}'),
        ])->assertSessionHasErrors('target_edition_id');

        $this->from($workspace)->post(route('admin.editions.import'), [
            'category' => 'futsal',
            'import_file' => UploadedFile::fake()->createWithContent('football.json', '{"edition":{"category":"football"}}'),
        ])->assertRedirect($workspace)->assertSessionHasErrors('edition_import');
    }

    private function edition(LotgCategory $category, string $name, bool $active = false, string $status = 'published'): Edition
    {
        return Edition::create([
            'category' => $category, 'name' => $name, 'code' => str($name)->slug()->value(),
            'year_start' => 2026, 'year_end' => 2027, 'is_active' => $active, 'status' => $status,
        ]);
    }
}
