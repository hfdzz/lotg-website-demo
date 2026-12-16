<?php

namespace App\Services;

use App\Models\Edition;
use App\Models\Law;
use App\Support\LotgLanguage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LawContentEditor
{
    public function __construct(private LawBlockMediaEditor $mediaEditor) {}

    public function loadNodes(Law $law, bool $lock = false): Collection
    {
        return $law->contentNodes()
            ->with(['translations', 'mediaAssets' => fn ($query) => $query->withCount(['contentNodes', 'documentPages'])])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy(fn ($node) => 'node-'.$node->id);
    }

    public function outline(Collection $nodes, Edition $edition, ?Law $law): array
    {
        return $nodes->map(function ($node, $key) use ($edition, $law) {
            $item = [
                'key' => $key,
                'parent' => $node->parent_id ? 'node-'.$node->parent_id : null,
                'type' => $node->node_type,
                'manage_url' => route('admin.nodes.edit', ['edition' => $edition, 'law' => $law, 'node' => $node]),
            ];

            if (in_array($node->node_type, LawBlockMediaEditor::BLOCK_TYPES, true)) {
                $item['media'] = $node->mediaAssets->map(fn ($asset) => ['asset_id' => $asset->id])->all();
            }

            foreach (array_keys(LotgLanguage::supported()) as $language) {
                $translation = $node->translations->firstWhere('language_code', $language);
                $item[$language.'_title'] = $translation?->title ?? '';
                $item[$language.'_body'] = $translation?->body_html ?? '';
                $item[$language.'_format'] = $translation?->body_html ? 'html' : 'markdown';
            }

            return $item;
        })->values()->all();
    }

    public function availableMedia(): Collection
    {
        return $this->mediaEditor->library();
    }

    public function attachedMedia(Collection $nodes): Collection
    {
        return $nodes->flatMap(fn ($node) => $node->mediaAssets)
            ->unique('id')->mapWithKeys(fn ($asset) => [$asset->id => $this->mediaEditor->describe($asset)]);
    }

    public function revision(Edition $edition, Law $law, Collection $nodes): string
    {
        return hash('sha256', serialize([
            $edition->status,
            $law->only(['id', 'law_number', 'slug', 'sort_order', 'status']),
            $law->translations->map(fn ($translation) => $translation->only(['language_code', 'title', 'subtitle', 'description_text']))->all(),
            $nodes->map(fn ($node) => [
                $node->only(['id', 'parent_id', 'node_type', 'sort_order', 'is_published']),
                $node->translations->map(fn ($translation) => $translation->only(['language_code', 'title', 'body_html', 'status']))->all(),
                $node->mediaAssets->map(fn ($asset) => $asset->only(['id', 'caption', 'credit']))->all(),
            ])->all(),
        ]));
    }

    public function validateOutline(mixed $outline, Collection $nodes, array $files): array
    {
        $rules = [
            'outline' => ['present', 'array', 'list'],
            'outline.*' => ['required', 'array'],
            'outline.*.key' => ['required', 'string', 'regex:/\A(?:node|new)-[1-9][0-9]*\z/', 'distinct:strict'],
            'outline.*.parent' => ['present', 'nullable', 'string'],
            'outline.*.type' => ['required', 'string', 'max:64'],
            'outline.*.media' => ['sometimes', 'array', 'list'],
            'outline.*.media.*' => ['required', 'array:asset_id,file_key,url,caption,credit,metadata'],
            'outline.*.media.*.asset_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'outline.*.media.*.file_key' => ['sometimes', 'required', 'string', 'regex:/\Aupload-[1-9][0-9]*\z/'],
            'outline.*.media.*.url' => ['sometimes', 'required', 'url:http,https', 'max:255'],
            'outline.*.media.*.caption' => ['nullable', 'string', 'max:500'],
            'outline.*.media.*.credit' => ['nullable', 'string', 'max:255'],
            'outline.*.media.*.metadata' => ['sometimes', 'required', 'array:caption,credit', 'required_array_keys:caption,credit'],
            'outline.*.media.*.metadata.caption' => ['nullable', 'string', 'max:500'],
            'outline.*.media.*.metadata.credit' => ['nullable', 'string', 'max:255'],
        ];

        foreach (array_keys(LotgLanguage::supported()) as $language) {
            $rules['outline.*.'.$language.'_title'] = ['present', 'nullable', 'string', 'max:255'];
            $rules['outline.*.'.$language.'_body'] = ['present', 'nullable', 'string'];
            $rules['outline.*.'.$language.'_format'] = ['required', 'in:html,markdown'];
        }

        $items = collect(Validator::make(['outline' => $outline], $rules)->validate()['outline'])->keyBy('key');

        if ($nodes->diffKeys($items)->isNotEmpty()) {
            throw ValidationException::withMessages(['outline' => 'An existing block is missing. Use its block settings to remove it.']);
        }

        foreach ($items as $key => $item) {
            $existing = $nodes->get($key);
            $validType = $existing
                ? $item['type'] === $existing->node_type
                : in_array($item['type'], ['section', 'rich_text', ...LawBlockMediaEditor::BLOCK_TYPES], true);

            if (! $validType || (! $existing && str_starts_with($key, 'node-'))) {
                throw ValidationException::withMessages(['outline' => 'The outline contains a block that cannot be edited here.']);
            }

            if ($item['parent'] !== null && ! $items->has($item['parent'])) {
                throw ValidationException::withMessages(['outline' => 'Every nested block must have a parent in this law.']);
            }

            if (! $existing && ($item['id_format'] === 'html' || $item['en_format'] === 'html')) {
                throw ValidationException::withMessages(['outline' => 'Use Markdown for the text in new blocks.']);
            }
        }

        $siblings = $items->groupBy('parent');
        $queue = ($siblings->get('') ?? collect())->values()->all();

        // Visit parents before their children, retaining the submitted order within each group.
        for ($index = 0; $index < count($queue); $index++) {
            foreach ($siblings->get($queue[$index]['key'], []) as $child) {
                $queue[] = $child;
            }
        }

        if (count($queue) !== $items->count()) {
            throw ValidationException::withMessages(['outline' => 'A block cannot be nested inside itself or one of its descendants.']);
        }

        $this->mediaEditor->validate($queue, $nodes, $files);

        return $queue;
    }

    public function saveOutline(Law $law, array $outline, Collection $nodes, array $files, array &$storedPaths): void
    {
        $ids = [];
        $positions = [];

        foreach ($outline as $item) {
            $parent = $item['parent'] ?? '';
            $positions[$parent] = ($positions[$parent] ?? 0) + 1;
            $node = $nodes->get($item['key']) ?? $law->contentNodes()->make([
                'node_type' => $item['type'],
                'is_published' => true,
            ]);
            $node->fill([
                'parent_id' => $ids[$parent] ?? null,
                'sort_order' => $positions[$parent],
            ])->save();
            $ids[$item['key']] = $node->id;

            if (array_key_exists('media', $item) && in_array($node->node_type, LawBlockMediaEditor::BLOCK_TYPES, true)) {
                $original = $node->mediaAssets->map(fn ($asset) => ['asset_id' => $asset->id])->all();
                if ($item['media'] !== $original) {
                    $this->mediaEditor->save($node, $item['media'], $files, $storedPaths);
                }
            }

            foreach (array_keys(LotgLanguage::supported()) as $language) {
                $translation = $node->translations->firstWhere('language_code', $language);
                $title = $item[$language.'_title'] === '' ? null : $item[$language.'_title'];
                $body = $item[$language.'_body'] === '' ? null : $item[$language.'_body'];

                if (! $translation && $title === null && $body === null) {
                    continue;
                }

                if ($body !== null && $item[$language.'_format'] === 'markdown') {
                    $body = Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
                }

                $translation ??= $node->translations()->make(['language_code' => $language, 'status' => 'published']);
                $translation->fill(['title' => $title, 'body_html' => $body])->save();
            }
        }
    }
}
