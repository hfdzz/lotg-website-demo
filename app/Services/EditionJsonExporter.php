<?php

namespace App\Services;

use App\Models\ChangelogEntry;
use App\Models\ContentNode;
use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\Edition;
use App\Models\Law;
use App\Models\LawQa;
use App\Models\LawQaOption;
use App\Models\MediaAsset;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class EditionJsonExporter
{
    public const SCHEMA_VERSION = 1;

    /**
     * @var array<int, string>
     */
    protected array $warnings = [];

    public function export(Edition $edition): array
    {
        $this->warnings = [];

        $documents = Document::query()
            ->forEdition($edition->id)
            ->with(['translations', 'pages.translations', 'pages.mediaAssets'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $laws = Law::query()
            ->forEdition($edition->id)
            ->with([
                'translations',
                'contentNodes.translations',
                'contentNodes.mediaAssets',
                'qas.translations',
                'qas.options.translations',
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $lawMediaAssets = $laws
            ->flatMap(fn (Law $law) => $law->contentNodes->flatMap(fn (ContentNode $node) => $node->mediaAssets))
            ->values();

        $documentMediaAssets = $documents
            ->flatMap(fn (Document $document) => $document->pages->flatMap(fn (DocumentPage $page) => $page->mediaAssets))
            ->values();

        $mediaAssets = $lawMediaAssets
            ->merge($documentMediaAssets)
            ->unique('id')
            ->sortBy('id')
            ->values();

        $changelogEntries = ChangelogEntry::query()
            ->where('edition_id', $edition->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $mediaKeyById = $mediaAssets
            ->mapWithKeys(fn (MediaAsset $mediaAsset) => [$mediaAsset->id => $this->mediaKey($mediaAsset)])
            ->all();

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at' => now()->toIso8601String(),
            'edition' => [
                'name' => $edition->name,
                'code' => $edition->code,
                'year_start' => $edition->year_start,
                'year_end' => $edition->year_end,
                'status' => $edition->status,
                'is_active' => $edition->is_active,
                'category' => $edition->category->value,
            ],
            'media_assets' => $mediaAssets
                ->map(fn (MediaAsset $mediaAsset) => $this->exportMediaAsset($mediaAsset))
                ->values()
                ->all(),
            'changelog_entries' => $changelogEntries
                ->map(fn (ChangelogEntry $entry) => [
                    'language_code' => $entry->language_code,
                    'title' => $entry->title,
                    'body' => $entry->body,
                    'sort_order' => $entry->sort_order,
                    'published_at' => $entry->published_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'laws' => $laws
                ->map(fn (Law $law) => $this->exportLaw($law, $mediaKeyById))
                ->values()
                ->all(),
            'documents' => $documents
                ->map(fn (Document $document) => $this->exportDocument($document, $mediaKeyById))
                ->values()
                ->all(),
        ];
    }

    public function defaultFilename(Edition $edition): string
    {
        return 'lotg-edition-'.$edition->code.'-'.now()->format('Ymd_His').'.json';
    }

    public function defaultDiskPath(Edition $edition): string
    {
        $prefix = trim((string) config('lotg.export_default_disk_prefix', 'lotg-exports'), "/\\ \t\n\r\0\x0B");
        $filename = $this->defaultFilename($edition);

        return $prefix !== ''
            ? $prefix.'/'.$filename
            : $filename;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function encodePayload(array $payload): string
    {
        return json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    protected function exportLaw(Law $law, array $mediaKeyById): array
    {
        $nodesByParent = $law->contentNodes
            ->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])
            ->groupBy('parent_id');

        return [
            'law_number' => $law->law_number,
            'slug' => $law->slug,
            'sort_order' => $law->sort_order,
            'status' => $law->status,
            'translations' => $this->exportTranslations($law->translations, [
                'title',
                'subtitle',
                'description_text',
            ]),
            'nodes' => $this->exportNodeBranch($nodesByParent, null, $mediaKeyById),
            'qas' => $law->qas
                ->sortBy([
                    ['sort_order', 'asc'],
                    ['id', 'asc'],
                ])
                ->map(fn (LawQa $qa) => [
                    'qa_type' => $qa->qa_type,
                    'sort_order' => $qa->sort_order,
                    'is_published' => $qa->is_published,
                    'uses_custom_answer' => $qa->uses_custom_answer,
                    'translations' => $this->exportQaTranslations($qa),
                    'options' => $qa->options
                        ->sortBy([
                            ['sort_order', 'asc'],
                            ['id', 'asc'],
                        ])
                        ->map(fn (LawQaOption $option) => [
                            'sort_order' => $option->sort_order,
                            'is_correct' => $option->is_correct,
                            'translations' => $this->exportTranslations($option->translations, [
                                'text',
                            ]),
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    protected function exportDocument(Document $document, array $mediaKeyById): array
    {
        return [
            'slug' => $document->slug,
            'type' => $document->type,
            'sort_order' => $document->sort_order,
            'status' => $document->status,
            'base_title' => $document->title,
            'translations' => $this->exportTranslations($document->translations, [
                'title',
            ]),
            'pages' => $document->pages
                ->sortBy([
                    ['sort_order', 'asc'],
                    ['id', 'asc'],
                ])
                ->map(fn (DocumentPage $page) => [
                    'slug' => $page->slug,
                    'sort_order' => $page->sort_order,
                    'status' => $page->status,
                    'base_title' => $page->title,
                    'base_body_html' => $page->body_html,
                    'translations' => $this->exportTranslations($page->translations, [
                        'title',
                        'body_html',
                    ]),
                    'media' => $page->mediaAssets
                        ->sortBy(fn (MediaAsset $mediaAsset) => (int) ($mediaAsset->pivot->sort_order ?? 1))
                        ->map(fn (MediaAsset $mediaAsset) => [
                            'media_key' => $mediaAsset->pivot->media_key,
                            'asset_key' => $mediaKeyById[$mediaAsset->id] ?? $this->mediaKey($mediaAsset),
                            'sort_order' => (int) ($mediaAsset->pivot->sort_order ?? 1),
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }

    protected function exportNodeBranch(Collection $nodesByParent, ?int $parentId, array $mediaKeyById): array
    {
        return (($nodesByParent->get($parentId) ?? collect())->sortBy([
            ['sort_order', 'asc'],
            ['id', 'asc'],
        ]))
            ->map(function (ContentNode $node) use ($nodesByParent, $mediaKeyById) {
                return [
                    'node_type' => $node->node_type,
                    'sort_order' => $node->sort_order,
                    'is_published' => $node->is_published,
                    'settings_json' => $node->settings_json,
                    'translations' => $this->exportTranslations($node->translations, [
                        'title',
                        'body_html',
                        'status',
                    ]),
                    'media' => $node->mediaAssets
                        ->sortBy(fn (MediaAsset $mediaAsset) => (int) ($mediaAsset->pivot->sort_order ?? 1))
                        ->map(fn (MediaAsset $mediaAsset) => [
                            'media_key' => $mediaKeyById[$mediaAsset->id] ?? $this->mediaKey($mediaAsset),
                            'sort_order' => (int) ($mediaAsset->pivot->sort_order ?? 1),
                        ])
                        ->values()
                        ->all(),
                    'children' => $this->exportNodeBranch($nodesByParent, $node->id, $mediaKeyById),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function exportWarnings(): array
    {
        return $this->warnings;
    }

    protected function exportTranslations(iterable $translations, array $fields): array
    {
        return collect($translations)
            ->mapWithKeys(function ($translation) use ($fields) {
                $payload = [];

                foreach ($fields as $field) {
                    $payload[$field] = $translation->{$field};
                }

                return [$translation->language_code => $payload];
            })
            ->all();
    }

    protected function exportQaTranslations(LawQa $qa): array
    {
        return collect($qa->translations)
            ->mapWithKeys(function ($translation) use ($qa) {
                return [$translation->language_code => [
                    'question' => $translation->question,
                    'answer_html' => $qa->isMultipleChoice() && ! $qa->uses_custom_answer
                        ? null
                        : $translation->answer_html,
                    'status' => $translation->status,
                ]];
            })
            ->all();
    }

    protected function exportMediaAsset(MediaAsset $mediaAsset): array
    {
        $mediaKey = $this->mediaKey($mediaAsset);

        return [
            'key' => $mediaKey,
            'asset_type' => $mediaAsset->asset_type,
            'storage_type' => $mediaAsset->storage_type,
            'storage_disk' => $mediaAsset->storage_disk,
            'is_library_item' => $mediaAsset->is_library_item,
            'file_path' => $mediaAsset->file_path,
            'external_url' => $mediaAsset->external_url,
            'thumbnail_path' => $mediaAsset->thumbnail_path,
            'caption' => $mediaAsset->caption,
            'credit' => $mediaAsset->credit,
            'file' => $this->exportStoredFile(
                $mediaAsset->file_path,
                $mediaAsset->storage_type === 'upload',
                $mediaAsset->storageDiskName(),
                'media asset '.$mediaKey.' file'
            ),
            'thumbnail_file' => $this->exportStoredFile(
                $mediaAsset->thumbnail_path,
                filled($mediaAsset->thumbnail_path),
                $mediaAsset->storageDiskName(),
                'media asset '.$mediaKey.' thumbnail'
            ),
        ];
    }

    protected function exportStoredFile(?string $path, bool $shouldEmbed, string $disk, string $label): ?array
    {
        if (! $path) {
            return null;
        }

        $payload = ['path' => $path];

        if (! $shouldEmbed || str_starts_with($path, 'demo/')) {
            return $payload;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $payload;
        }

        if (! Storage::disk($disk)->exists($path)) {
            return $payload;
        }

        $maxInlineBytes = $this->maxInlineMediaBytes();

        if ($maxInlineBytes !== null) {
            try {
                $size = Storage::disk($disk)->size($path);
            } catch (\Throwable $exception) {
                $this->warnings[] = 'Skipped embedding '.$label.' at '.$path.' because its size could not be determined: '.$exception->getMessage();

                return $payload;
            }

            if ($size > $maxInlineBytes) {
                $this->warnings[] = 'Skipped embedding '.$label.' at '.$path.' because it is '.$this->formatBytes($size).' and exceeds the inline export limit of '.$this->formatBytes($maxInlineBytes).'.';

                return $payload;
            }
        }

        $payload['contents_base64'] = $this->base64EncodeStoredFile($disk, $path);

        return $payload;
    }

    protected function base64EncodeStoredFile(string $disk, string $path): string
    {
        $stream = Storage::disk($disk)->readStream($path);

        if (! is_resource($stream)) {
            return base64_encode(Storage::disk($disk)->get($path));
        }

        $encodedStream = fopen('php://temp', 'w+b');

        if (! is_resource($encodedStream)) {
            fclose($stream);

            return base64_encode(Storage::disk($disk)->get($path));
        }

        stream_filter_append($encodedStream, 'convert.base64-encode', STREAM_FILTER_WRITE, [
            'line-length' => 0,
            'line-break-chars' => '',
        ]);
        stream_copy_to_stream($stream, $encodedStream);
        rewind($encodedStream);

        $contents = stream_get_contents($encodedStream);

        fclose($stream);
        fclose($encodedStream);

        return $contents !== false ? $contents : '';
    }

    protected function mediaKey(MediaAsset $mediaAsset): string
    {
        return 'media_'.$mediaAsset->id;
    }

    protected function maxInlineMediaBytes(): ?int
    {
        $maxKb = (int) config('lotg.export_inline_media_max_kb', 8192);

        return $maxKb > 0 ? $maxKb * 1024 : null;
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / 1024 / 1024, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
