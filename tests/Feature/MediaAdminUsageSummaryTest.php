<?php

namespace Tests\Feature;

use App\Models\ContentNode;
use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\Edition;
use App\Models\Law;
use App\Models\MediaAsset;
use App\Models\PendingMediaUpload;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaAdminUsageSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_admin_shows_node_and_published_node_usage_counts(): void
    {
        $this->actingAsSuperAdmin();

        $edition = Edition::create([
            'name' => 'Edition 2025/26',
            'code' => 'edition-2025-26',
            'year_start' => 2025,
            'year_end' => 2026,
            'status' => 'published',
            'is_active' => true,
        ]);

        $law = Law::create([
            'edition_id' => $edition->id,
            'law_number' => '1',
            'slug' => 'law-1',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $publishedNode = ContentNode::create([
            'law_id' => $law->id,
            'parent_id' => null,
            'node_type' => 'image',
            'sort_order' => 1,
            'is_published' => true,
        ]);

        $draftNode = ContentNode::create([
            'law_id' => $law->id,
            'parent_id' => null,
            'node_type' => 'image',
            'sort_order' => 2,
            'is_published' => false,
        ]);

        $document = Document::create([
            'edition_id' => $edition->id,
            'slug' => 'var-protocol',
            'title' => 'VAR Protocol',
            'type' => 'single',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $page = DocumentPage::create([
            'document_id' => $document->id,
            'slug' => 'overview',
            'title' => 'Overview',
            'body_html' => '<p>Overview</p>',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $media = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/example.png',
            'caption' => 'Example image',
            'credit' => 'IFAB',
        ]);

        MediaAsset::withoutTimestamps(function () use ($media): void {
            MediaAsset::query()
                ->whereKey($media->id)
                ->update([
                    'created_at' => Carbon::parse('2026-07-21 10:00:00'),
                    'updated_at' => Carbon::parse('2026-07-21 12:15:00'),
                ]);
        });

        $media->refresh();

        $publishedNode->mediaAssets()->sync([$media->id => ['sort_order' => 1]]);
        $draftNode->mediaAssets()->sync([$media->id => ['sort_order' => 1]]);
        $page->mediaAssets()->sync([$media->id => ['media_key' => 'example-image', 'sort_order' => 1]]);

        $this->get(route('admin.media.index'))
            ->assertOk()
            ->assertSee('Used in 2 nodes, 1 published')
            ->assertSee('Used in active edition')
            ->assertSee('Also used in 1 document page')
            ->assertSee('Added 21 Jul 2026 10:00 (updated 21 Jul 2026 12:15)');

        $this->get(route('admin.media.edit', ['media' => $media]))
            ->assertOk()
            ->assertSee('Usage: 2 nodes, 1 published')
            ->assertSee('Used in active edition')
            ->assertSee('Document pages: 1')
            ->assertSee('Added 21 Jul 2026 10:00 (updated 21 Jul 2026 12:15)');
    }

    public function test_media_admin_shows_draft_only_active_usage_with_muted_badge(): void
    {
        $this->actingAsSuperAdmin();

        $edition = Edition::create([
            'name' => 'Edition 2025/26',
            'code' => 'edition-2025-26',
            'year_start' => 2025,
            'year_end' => 2026,
            'status' => 'published',
            'is_active' => true,
        ]);

        $law = Law::create([
            'edition_id' => $edition->id,
            'law_number' => '1',
            'slug' => 'law-1',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $draftNode = ContentNode::create([
            'law_id' => $law->id,
            'parent_id' => null,
            'node_type' => 'image',
            'sort_order' => 1,
            'is_published' => false,
        ]);

        $media = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/draft-only.png',
            'caption' => 'Draft-only active media',
            'credit' => 'IFAB',
        ]);

        $draftNode->mediaAssets()->sync([$media->id => ['sort_order' => 1]]);

        $this->get(route('admin.media.index'))
            ->assertOk()
            ->assertSee('Draft-only active media')
            ->assertSee('status-badge status-badge-muted', false)
            ->assertSee('Used in active edition (draft only)');

        $this->get(route('admin.media.edit', ['media' => $media]))
            ->assertOk()
            ->assertSee('status-badge status-badge-muted', false)
            ->assertSee('Used in active edition (draft only)');
    }

    public function test_media_admin_can_filter_by_media_type(): void
    {
        $this->actingAsSuperAdmin();

        MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/filter-image.png',
            'caption' => 'Filter image',
            'credit' => 'IFAB',
        ]);

        MediaAsset::create([
            'asset_type' => 'video',
            'storage_type' => 'youtube',
            'storage_disk' => null,
            'is_library_item' => true,
            'file_path' => null,
            'external_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'caption' => 'Filter video',
            'credit' => 'YouTube',
        ]);

        $this->get(route('admin.media.index', ['media_type' => 'image']))
            ->assertOk()
            ->assertSee('Filter image')
            ->assertDontSee('Filter video');
    }

    public function test_media_admin_can_create_multiple_media_assets_in_one_submission(): void
    {
        $this->actingAsSuperAdmin();
        Storage::fake('public');

        $response = $this->post(route('admin.media.store'), [
            'items' => [
                [
                    'asset_type' => 'image',
                    'upload_disk' => 'public',
                    'caption' => 'Bulk image',
                    'credit' => 'IFAB',
                    'image_file' => UploadedFile::fake()->image('bulk-image.png'),
                ],
                [
                    'asset_type' => 'video',
                    'video_source' => 'youtube',
                    'external_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'caption' => 'Bulk video',
                    'credit' => 'IFAB',
                ],
            ],
        ]);

        $response
            ->assertRedirect(route('admin.media.index'))
            ->assertSessionHas('status', '2 media created.');

        $imageMedia = MediaAsset::query()->where('caption', 'Bulk image')->first();
        $videoMedia = MediaAsset::query()->where('caption', 'Bulk video')->first();

        $this->assertNotNull($imageMedia);
        $this->assertNotNull($videoMedia);
        $this->assertSame('image', $imageMedia->asset_type);
        $this->assertSame('upload', $imageMedia->storage_type);
        $this->assertSame('public', $imageMedia->storage_disk);
        $this->assertNotNull($imageMedia->file_path);
        Storage::disk('public')->assertExists($imageMedia->file_path);

        $this->assertSame('video', $videoMedia->asset_type);
        $this->assertSame('youtube', $videoMedia->storage_type);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $videoMedia->external_url);
    }

    public function test_media_admin_can_upload_pending_media_file(): void
    {
        $this->actingAsSuperAdmin();
        Storage::fake('public');

        $response = $this->post(
            route('admin.media.uploads.store'),
            [
                'upload_disk' => 'public',
                'file' => UploadedFile::fake()->image('pending-image.png'),
            ],
            [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $response
            ->assertOk()
            ->assertJsonPath('asset_type', 'image')
            ->assertJsonPath('storage_disk', 'public')
            ->assertJsonPath('original_name', 'pending-image.png');

        $token = (string) $response->json('token');
        $this->assertNotSame('', $token);

        $upload = PendingMediaUpload::query()->where('uuid', $token)->first();

        $this->assertNotNull($upload);
        Storage::disk('public')->assertExists($upload->temp_path);
    }

    public function test_media_admin_rejects_svg_pending_uploads(): void
    {
        $this->actingAsSuperAdmin();
        Storage::fake('public');

        $response = $this->post(
            route('admin.media.uploads.store'),
            [
                'upload_disk' => 'public',
                'file' => UploadedFile::fake()->create('unsafe.svg', 1, 'image/svg+xml'),
            ],
            [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_media_admin_can_create_media_from_pending_upload_token(): void
    {
        $this->actingAsSuperAdmin();
        Storage::fake('public');

        $uploadResponse = $this->post(
            route('admin.media.uploads.store'),
            [
                'upload_disk' => 'public',
                'file' => UploadedFile::fake()->image('deferred-image.png'),
            ],
            [
                'Accept' => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ]
        );

        $uploadResponse->assertOk();
        $token = (string) $uploadResponse->json('token');

        $response = $this->post(route('admin.media.store'), [
            'items' => [
                [
                    'asset_type' => 'image',
                    'upload_disk' => 'public',
                    'upload_token' => $token,
                    'caption' => 'Deferred image',
                    'credit' => 'IFAB',
                ],
            ],
        ]);

        $response
            ->assertRedirect(route('admin.media.index'))
            ->assertSessionHas('status', '1 media created.');

        $media = MediaAsset::query()->where('caption', 'Deferred image')->first();

        $this->assertNotNull($media);
        $this->assertSame('image', $media->asset_type);
        $this->assertSame('upload', $media->storage_type);
        $this->assertSame('public', $media->storage_disk);
        $this->assertNotNull($media->file_path);
        $this->assertStringStartsWith('lotg-media/images/', $media->file_path);
        Storage::disk('public')->assertExists($media->file_path);
        $this->assertDatabaseMissing('pending_media_uploads', [
            'uuid' => $token,
        ]);
    }

    public function test_media_admin_can_filter_by_usage_state(): void
    {
        $this->actingAsSuperAdmin();

        $activeEdition = Edition::create([
            'name' => 'Edition 2025/26',
            'code' => 'edition-2025-26',
            'year_start' => 2025,
            'year_end' => 2026,
            'status' => 'published',
            'is_active' => true,
        ]);

        $inactiveEdition = Edition::create([
            'name' => 'Edition 2024/25',
            'code' => 'edition-2024-25',
            'year_start' => 2024,
            'year_end' => 2025,
            'status' => 'published',
            'is_active' => false,
        ]);

        $activeLaw = Law::create([
            'edition_id' => $activeEdition->id,
            'law_number' => '1',
            'slug' => 'active-law-1',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $inactiveLaw = Law::create([
            'edition_id' => $inactiveEdition->id,
            'law_number' => '2',
            'slug' => 'inactive-law-2',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $publishedActiveNode = ContentNode::create([
            'law_id' => $activeLaw->id,
            'parent_id' => null,
            'node_type' => 'image',
            'sort_order' => 1,
            'is_published' => true,
        ]);

        $draftInactiveNode = ContentNode::create([
            'law_id' => $inactiveLaw->id,
            'parent_id' => null,
            'node_type' => 'image',
            'sort_order' => 1,
            'is_published' => false,
        ]);

        $document = Document::create([
            'edition_id' => $activeEdition->id,
            'slug' => 'usage-doc',
            'title' => 'Usage Document',
            'type' => 'single',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $page = DocumentPage::create([
            'document_id' => $document->id,
            'slug' => 'usage-overview',
            'title' => 'Overview',
            'body_html' => '<p>Overview</p>',
            'sort_order' => 1,
            'status' => 'published',
        ]);

        $activeMedia = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/active-filter-image.png',
            'caption' => 'Active media',
            'credit' => 'IFAB',
        ]);

        $draftMedia = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/draft-filter-image.png',
            'caption' => 'Draft media',
            'credit' => 'IFAB',
        ]);

        $documentOnlyMedia = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/document-filter-image.png',
            'caption' => 'Document-only media',
            'credit' => 'IFAB',
        ]);

        $unusedMedia = MediaAsset::create([
            'asset_type' => 'image',
            'storage_type' => 'upload',
            'storage_disk' => 'public',
            'is_library_item' => true,
            'file_path' => 'lotg-media/images/unused-filter-image.png',
            'caption' => 'Unused media',
            'credit' => 'IFAB',
        ]);

        $publishedActiveNode->mediaAssets()->sync([$activeMedia->id => ['sort_order' => 1]]);
        $draftInactiveNode->mediaAssets()->sync([$draftMedia->id => ['sort_order' => 1]]);
        $page->mediaAssets()->sync([$documentOnlyMedia->id => ['media_key' => 'document-only-media', 'sort_order' => 1]]);

        $this->get(route('admin.media.index', ['usage_filter' => 'any']))
            ->assertOk()
            ->assertSee('Active media')
            ->assertSee('Draft media')
            ->assertSee('Document-only media')
            ->assertDontSee('Unused media');

        $this->get(route('admin.media.index', ['usage_filter' => 'published']))
            ->assertOk()
            ->assertSee('Active media')
            ->assertDontSee('Draft media')
            ->assertDontSee('Document-only media')
            ->assertDontSee('Unused media');

        $this->get(route('admin.media.index', ['usage_filter' => 'active']))
            ->assertOk()
            ->assertSee('Active media')
            ->assertDontSee('Draft media')
            ->assertDontSee('Document-only media')
            ->assertDontSee('Unused media');

        $this->get(route('admin.media.index', ['usage_filter' => 'no']))
            ->assertOk()
            ->assertDontSee('Active media')
            ->assertDontSee('Draft media')
            ->assertDontSee('Document-only media')
            ->assertSee('Unused media');
    }

    protected function actingAsSuperAdmin(): User
    {
        $this->seed(RbacSeeder::class);

        $user = User::factory()->create();
        $role = Role::query()->where('code', Role::SUPER_ADMIN)->firstOrFail();
        $user->roles()->attach($role);

        $this->actingAs($user);

        return $user;
    }
}
