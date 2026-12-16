<?php

namespace Tests\Feature;

use App\Models\Edition;
use App\Models\MediaAsset;
use App\Models\Role;
use App\Models\User;
use App\Services\LawContentEditor;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WholeLawEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_whole_law_saves_nested_content_as_a_draft(): void
    {
        $this->withoutVite();
        $edition = $this->workingEdition();
        $this->get(route('admin.laws.create-whole', $edition))->assertOk()->assertSee('Paste from ChatGPT');

        $response = $this->post(route('admin.laws.store-whole', $edition), [
            'law_number' => '12',
            'title_en' => 'Fouls and misconduct',
            'save_action' => 'draft',
            'outline' => json_encode([
                $this->block('new-2', 'new-1', 'A nested section', '**Official text**'),
                $this->block('new-1', null, 'Direct free kick'),
            ], JSON_THROW_ON_ERROR),
        ]);

        $law = $edition->laws()->with('translations')->firstOrFail();
        $response->assertRedirect(route('admin.laws.edit-whole', [$edition, $law]));
        $this->assertSame('draft', $law->status);
        $this->assertSame(['en'], $law->translations->pluck('language_code')->all());
        $parent = $law->contentNodes()->whereNull('parent_id')->firstOrFail();
        $child = $parent->children()->with('translations')->firstOrFail();
        $this->assertSame(1, $child->sort_order);
        $this->assertSame("<p><strong>Official text</strong></p>\n", $child->translations->sole()->body_html);
        $this->get(route('admin.laws.edit-whole', [$edition, $law]))->assertOk()->assertSee('A nested section');
    }

    public function test_live_save_keeps_block_ids_and_media_and_rejects_a_stale_revision(): void
    {
        $edition = $this->workingEdition('published');
        $law = $edition->laws()->create(['law_number' => '12', 'slug' => 'law-12', 'sort_order' => 1, 'status' => 'published']);
        $section = $law->contentNodes()->create(['node_type' => 'section', 'sort_order' => 1, 'is_published' => true]);
        $figure = $law->contentNodes()->create(['node_type' => 'image', 'sort_order' => 2, 'is_published' => true]);
        $media = MediaAsset::create(['asset_type' => 'image', 'storage_type' => 'external', 'external_url' => 'https://example.test/image.png']);
        $figure->mediaAssets()->attach($media, ['sort_order' => 1]);

        $editor = app(LawContentEditor::class);
        $nodes = $editor->loadNodes($law);
        $outline = $editor->outline($nodes, $edition, $law);
        $outline[0]['en_title'] = 'Updated section';
        $outline[1]['parent'] = $outline[0]['key'];
        $route = route('admin.laws.save-whole', [$edition, $law]);
        $payload = [
            'law_number' => '12', 'slug' => 'law-12', 'sort_order' => 1, 'title_en' => 'Law 12',
            'outline' => json_encode($outline, JSON_THROW_ON_ERROR),
            'revision' => $editor->revision($edition, $law, $nodes),
        ];

        $this->patch($route, $payload + ['save_action' => 'draft'])->assertSessionHasErrors('save_action');
        $this->assertNull($figure->fresh()->parent_id);
        $this->patch($route, $payload + ['save_action' => 'live'])->assertSessionHasNoErrors();
        $this->assertSame('published', $law->fresh()->status);
        $this->assertSame($section->id, $figure->fresh()->parent_id);
        $this->assertSame($media->id, $figure->mediaAssets()->sole()->id);
        $this->assertSame('Updated section', $section->translations()->sole()->title);

        $this->patch($route, $payload + ['save_action' => 'live'])->assertSessionHasErrors('revision');
    }

    public function test_a_cyclic_outline_does_not_create_a_partial_law(): void
    {
        $edition = $this->workingEdition();
        $this->post(route('admin.laws.store-whole', $edition), [
            'title_id' => 'Judul',
            'save_action' => 'draft',
            'outline' => json_encode([
                $this->block('new-1', 'new-2', 'First'),
                $this->block('new-2', 'new-1', 'Second'),
            ], JSON_THROW_ON_ERROR),
        ])->assertSessionHasErrors('outline');

        $this->assertDatabaseCount('laws', 0);
    }

    public function test_one_save_creates_media_blocks_and_attachments_with_the_law(): void
    {
        Storage::fake('public');
        $edition = $this->workingEdition();
        $libraryVideo = MediaAsset::create([
            'asset_type' => 'video', 'storage_type' => 'youtube', 'external_url' => 'https://youtu.be/ABCDEFGHIJK',
        ]);
        $image = UploadedFile::fake()->createWithContent('pitch.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+X1ZkAAAAASUVORK5CYII='));

        $response = $this->post(route('admin.laws.store-whole', $edition), [
            'title_en' => 'The field of play',
            'save_action' => 'draft',
            'outline' => json_encode([
                $this->block('new-1', null, 'Dimensions'),
                $this->mediaBlock('new-2', 'new-1', 'image', [['file_key' => 'upload-1', 'caption' => 'Pitch diagram']]),
                $this->mediaBlock('new-3', 'new-1', 'video_group', [
                    ['url' => 'https://www.youtube.com/watch?v=LMNOPQRSTUV', 'caption' => 'Demonstration'],
                    ['asset_id' => $libraryVideo->id],
                ]),
                $this->mediaBlock('new-4', 'new-1', 'resource_list', [['url' => 'https://example.test/diagram.pdf']]),
            ], JSON_THROW_ON_ERROR),
            'media_files' => ['upload-1' => $image],
        ]);

        $law = $edition->laws()->sole();
        $response->assertRedirect(route('admin.laws.edit-whole', [$edition, $law]));
        $blocks = $law->contentNodes()->with('mediaAssets')->get()->keyBy('node_type');
        $figure = $blocks['image']->mediaAssets->sole();
        $this->assertSame($blocks['section']->id, $blocks['image']->parent_id);
        $this->assertSame('Pitch diagram', $figure->caption);
        Storage::disk('public')->assertExists($figure->file_path);
        $this->assertSame(['Demonstration', null], $blocks['video_group']->mediaAssets->pluck('caption')->all());
        $this->assertSame($libraryVideo->id, $blocks['video_group']->mediaAssets->last()->id);
        $this->assertSame('document', $blocks['resource_list']->mediaAssets->sole()->asset_type);
    }

    public function test_media_edit_reorders_and_detaches_without_changing_shared_asset_metadata(): void
    {
        $edition = $this->workingEdition();
        $law = $edition->laws()->create(['law_number' => '12', 'slug' => 'law-12', 'sort_order' => 1, 'status' => 'draft']);
        $first = $law->contentNodes()->create(['node_type' => 'video_group', 'sort_order' => 1]);
        $second = $law->contentNodes()->create(['node_type' => 'video_group', 'sort_order' => 2]);
        $shared = MediaAsset::create(['asset_type' => 'video', 'storage_type' => 'youtube', 'caption' => 'Shared']);
        $single = MediaAsset::create(['asset_type' => 'video', 'storage_type' => 'youtube', 'caption' => 'Single']);
        $removed = MediaAsset::create(['asset_type' => 'video', 'storage_type' => 'youtube']);
        $first->mediaAssets()->attach([$shared->id => ['sort_order' => 1], $single->id => ['sort_order' => 2], $removed->id => ['sort_order' => 3]]);
        $second->mediaAssets()->attach($shared);

        $editor = app(LawContentEditor::class);
        $nodes = $editor->loadNodes($law);
        $outline = $editor->outline($nodes, $edition, $law);
        $payload = [
            'law_number' => '12', 'slug' => 'law-12', 'sort_order' => 1, 'title_en' => 'Law 12', 'save_action' => 'draft',
            'revision' => $editor->revision($edition, $law, $nodes),
        ];
        $route = route('admin.laws.save-whole', [$edition, $law]);
        $outline[0]['media'][0]['metadata'] = ['caption' => 'Changed shared caption', 'credit' => null];
        $this->patch($route, $payload + ['outline' => json_encode($outline, JSON_THROW_ON_ERROR)])->assertSessionHasErrors('outline');
        $this->assertSame('Shared', $shared->fresh()->caption);

        $outline[0]['media'] = [
            ['asset_id' => $single->id, 'metadata' => ['caption' => 'Updated caption', 'credit' => 'Referee team']],
            ['asset_id' => $shared->id],
        ];
        $this->patch($route, $payload + ['outline' => json_encode($outline, JSON_THROW_ON_ERROR)])->assertSessionHasNoErrors();
        $this->assertSame([$single->id, $shared->id], $first->mediaAssets()->get()->modelKeys());
        $this->assertSame('Updated caption', $single->fresh()->caption);
        $this->assertSame($shared->id, $second->mediaAssets()->sole()->id);
        $this->assertModelExists($removed);
    }

    private function workingEdition(string $status = 'draft'): Edition
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('code', Role::SUPER_ADMIN)->sole());
        $this->actingAs($user);

        return Edition::create([
            'name' => 'Test Edition', 'code' => 'test', 'year_start' => 2026, 'year_end' => 2027,
            'status' => $status, 'is_active' => false,
        ]);
    }

    private function block(string $key, ?string $parent, string $title, string $body = ''): array
    {
        return [
            'key' => $key, 'parent' => $parent, 'type' => 'section',
            'id_title' => '', 'id_body' => '', 'id_format' => 'markdown',
            'en_title' => $title, 'en_body' => $body, 'en_format' => 'markdown',
        ];
    }

    private function mediaBlock(string $key, string $parent, string $type, array $media): array
    {
        return array_replace($this->block($key, $parent, ''), ['type' => $type, 'media' => $media]);
    }
}
