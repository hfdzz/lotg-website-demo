<?php

namespace App\Services;

use App\Models\ContentNode;
use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LawBlockMediaEditor
{
    public const BLOCK_TYPES = ['image', 'video_group', 'resource_list'];

    public function library(): Collection
    {
        return MediaAsset::query()->libraryItems()
            ->whereIn('asset_type', ['image', 'video'])
            ->orderByDesc('updated_at')->orderByDesc('id')->get()
            ->map(fn (MediaAsset $asset) => ['asset_type' => $asset->asset_type, ...$this->describe($asset)]);
    }

    public function describe(MediaAsset $asset): array
    {
        return [
            'asset_id' => $asset->id,
            'label' => $asset->adminLabel(),
            'kind' => $asset->resourceKindLabel(),
            'image' => $asset->previewType() === 'image' ? $asset->previewUrl() : null,
            'caption' => $asset->caption,
            'credit' => $asset->credit,
            'editable' => (int) $asset->content_nodes_count === 1 && (int) $asset->document_pages_count === 0,
        ];
    }

    public function validate(array $outline, Collection $nodes, array $files): void
    {
        $libraryIds = collect($outline)->pluck('media')->filter()->collapse()->pluck('asset_id')->filter()->unique()->all();
        $library = MediaAsset::query()->libraryItems()->whereKey($libraryIds)->lockForUpdate()->get()->keyBy('id');
        $usedFiles = [];

        foreach ($outline as $block) {
            $items = $block['media'] ?? [];
            if ($items === []) {
                continue;
            }

            $type = $block['type'];
            $attached = $nodes->get($block['key'])?->mediaAssets->keyBy('id') ?? collect();
            $seen = [];

            foreach ($items as $item) {
                $assetId = $item['asset_id'] ?? null;
                $fileKey = $item['file_key'] ?? null;
                $url = $item['url'] ?? null;
                if (! in_array($type, self::BLOCK_TYPES, true) || count(array_filter([$assetId, $fileKey, $url])) !== 1) {
                    $this->invalid($block, 'Choose a single source for each attachment.');
                }

                if ($assetId) {
                    $asset = $attached->get($assetId) ?? $library->get($assetId);
                    $expected = ['image' => 'image', 'video_group' => 'video'][$type] ?? null;
                    if (isset($seen[$assetId]) || ! $asset || (! $attached->has($assetId) && $asset->asset_type !== $expected)) {
                        $this->invalid($block, 'An attachment is duplicated or unavailable for this block.');
                    }
                    if (isset($item['metadata']) && (! $attached->has($assetId) || ! $this->canEditMetadata($asset, $nodes->get($block['key'])))) {
                        $this->invalid($block, 'Caption and credit can be edited here for media used only by this block.');
                    }
                    $seen[$assetId] = true;
                } elseif ($fileKey) {
                    if ($type === 'video_group' || isset($usedFiles[$fileKey])) {
                        $this->invalid($block, 'Choose a separate file for each upload. For videos, use YouTube or the library.');
                    }

                    $file = $files[$fileKey] ?? null;
                    $rules = $type === 'image'
                        ? ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,bmp,webp,avif', 'max:5120']
                        : ['required', 'file', 'extensions:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,jpg,jpeg,png,gif,webp,avif', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,jpg,jpeg,png,gif,webp,avif', 'max:10240'];
                    $validator = Validator::make(['upload' => $file], ['upload' => $rules]);
                    if ($validator->fails()) {
                        $this->invalid($block, $file ? $validator->errors()->first() : 'Select the upload file again.');
                    }
                    $usedFiles[$fileKey] = true;
                } elseif ($type === 'image' || ($type === 'video_group' && ! $this->isYouTubeUrl($url))) {
                    $this->invalid($block, $type === 'image' ? 'Choose an image file or an image from the library.' : 'Enter a valid YouTube video URL.');
                }
            }
        }
    }

    public function save(ContentNode $node, array $items, array $files, array &$storedPaths): void
    {
        $sync = [];
        foreach ($items as $index => $item) {
            $assetId = $item['asset_id'] ?? null;
            if (! $assetId) {
                $file = $files[$item['file_key'] ?? ''] ?? null;
                $assetId = MediaAsset::create($this->newAsset($node, $item, $file, $storedPaths))->id;
            } elseif (isset($item['metadata'])) {
                $node->mediaAssets()->findOrFail($assetId)->update($item['metadata']);
            }
            $sync[$assetId] = ['sort_order' => $index + 1];
        }
        $node->mediaAssets()->sync($sync);
    }

    private function newAsset(ContentNode $node, array $item, ?UploadedFile $file, array &$storedPaths): array
    {
        $type = $node->node_type;
        $url = $item['url'] ?? null;
        $payload = [
            'caption' => ($item['caption'] ?? null) ?: $file?->getClientOriginalName(),
            'credit' => ($item['credit'] ?? null) ?: null,
        ];

        if ($file) {
            $path = $file->store($type === 'image' ? 'lotg-images' : 'lotg-resources', 'public');
            if (! $path) {
                throw new RuntimeException('Unable to store the law attachment.');
            }
            $storedPaths[] = $path;

            return $payload + [
                'asset_type' => $type === 'image' ? 'image' : $this->resourceType($file->getClientOriginalName()),
                'storage_type' => 'upload',
                'storage_disk' => 'public',
                'file_path' => $path,
            ];
        }

        return $payload + [
            'asset_type' => $type === 'video_group' ? 'video' : $this->resourceType($url, true),
            'storage_type' => $type === 'video_group' ? 'youtube' : 'external',
            'external_url' => $url,
        ];
    }

    private function canEditMetadata(MediaAsset $asset, ContentNode $node): bool
    {
        MediaAsset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();

        return ! $asset->contentNodes()->whereKeyNot($node->id)->exists() && ! $asset->documentPages()->exists();
    }

    private function resourceType(string $source, bool $link = false): string
    {
        if ($link && $this->isYouTubeUrl($source)) {
            return 'video_link';
        }

        $path = $link ? (string) parse_url($source, PHP_URL_PATH) : $source;

        return preg_match('/\.(pdf|docx?|xlsx?|pptx?)$/i', $path) ? 'document' : ($link ? 'external_link' : 'file');
    }

    private function isYouTubeUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['youtu.be', 'youtube.com', 'www.youtube.com', 'm.youtube.com'], true)
            && MediaAsset::parseYouTubeId($url) !== null;
    }

    private function invalid(array $block, string $message): never
    {
        $label = ($block['id_title'] ?: $block['en_title']) ?: ['image' => 'Images', 'video_group' => 'Videos', 'resource_list' => 'Resources'][$block['type']] ?? 'Content';

        throw ValidationException::withMessages(['outline' => $label.' — '.$message]);
    }
}
