<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentNode;
use App\Models\Edition;
use App\Models\Law;
use App\Models\LawTranslation;
use App\Models\MediaAsset;
use App\Services\LawContentEditor;
use App\Services\LotgPublicCache;
use App\Support\LotgLanguage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LawAdminController extends Controller
{
    public function __construct(
        protected LotgPublicCache $publicCache
    ) {
    }

    public function home(): View|RedirectResponse
    {
        $this->authorize('access-admin');

        $activeEdition = Edition::current();

        if ($activeEdition) {
            return redirect()->route('admin.laws.index', ['edition' => $activeEdition]);
        }

        $fallbackEdition = Edition::query()->orderByDesc('year_start')->orderByDesc('year_end')->first();

        if ($fallbackEdition) {
            return redirect()->route('admin.laws.index', ['edition' => $fallbackEdition]);
        }

        return redirect()->route('admin.editions.index');
    }

    public function index(Edition $edition): View
    {
        $this->authorize('viewAny', Law::class);

        return view('admin.laws.index', [
            'laws' => Law::query()
                ->with(['edition', 'translations'])
                ->forEdition($edition->id)
                ->orderBy('sort_order')
                ->get(),
            'editions' => Edition::query()->orderByDesc('year_start')->get(),
            'selectedEdition' => $edition,
            'languages' => LotgLanguage::supported(),
            'editionManagementOnly' => false,
        ]);
    }

    public function store(Request $request, Edition $edition): RedirectResponse
    {
        $this->authorize('create', Law::class);

        $validated = $request->validate([
            'law_number' => ['nullable', 'string', 'max:20'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'in:draft,published'],
            'title_id' => ['required', 'string', 'max:255'],
            'subtitle_id' => ['nullable', 'string', 'max:255'],
            'description_text_id' => ['nullable', 'string'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'subtitle_en' => ['nullable', 'string', 'max:255'],
            'description_text_en' => ['nullable', 'string'],
        ]);

        $lawNumber = $validated['law_number'] ?: $this->nextLawNumber($edition);
        $slug = $this->normalizedLawSlug($validated['slug'] ?? null, $validated['title_id'] ?? null);

        if ($this->slugExistsInEdition($edition, $slug)) {
            return back()
                ->withErrors(['slug' => 'The slug has already been taken in this edition.'])
                ->withInput();
        }

        $law = Law::create([
            'edition_id' => $edition->id,
            'law_number' => $lawNumber,
            'slug' => $slug,
            'sort_order' => $validated['sort_order'] ?? $this->nextSortOrder($edition),
            'status' => $validated['status'],
        ]);

        $this->syncTranslations($law, $validated);
        $this->publicCache->touchEdition($edition->id);

        return redirect()
            ->route('admin.laws.index', ['edition' => $edition])
            ->with('status', 'Law created.');
    }

    public function createWhole(Edition $edition, LawContentEditor $editor): View
    {
        $this->authorize('create', Law::class);
        $this->authorize('create', ContentNode::class);

        return $this->wholeEditor($edition, $editor);
    }

    public function editWhole(Edition $edition, Law $law, LawContentEditor $editor): View
    {
        $this->authorize('update', $law);
        $this->authorize('create', ContentNode::class);
        abort_unless($law->edition_id === $edition->id, 404);

        return $this->wholeEditor($edition, $editor, $law);
    }

    public function saveWhole(Request $request, Edition $edition, LawContentEditor $editor, ?Law $law = null): RedirectResponse
    {
        $this->authorize($law ? 'update' : 'create', $law ?? Law::class);
        $this->authorize('create', ContentNode::class);
        abort_if($law && $law->edition_id !== $edition->id, 404);

        $validated = $request->validate([
            'law_number' => [$law ? 'required' : 'nullable', 'string', 'max:20'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sort_order' => [$law ? 'required' : 'nullable', 'integer', 'min:0'],
            'title_id' => ['required_without:title_en', 'nullable', 'string', 'max:255'],
            'subtitle_id' => ['nullable', 'string', 'max:255'],
            'description_text_id' => ['nullable', 'string'],
            'title_en' => ['required_without:title_id', 'nullable', 'string', 'max:255'],
            'subtitle_en' => ['nullable', 'string', 'max:255'],
            'description_text_en' => ['nullable', 'string'],
            'outline' => ['required', 'string', 'json'],
            'media_files' => ['sometimes', 'array'],
            'revision' => [$law ? 'required' : 'nullable', 'string', 'size:64'],
            'save_action' => ['required', 'in:draft,live'],
        ]);

        $files = $request->file('media_files', []);
        $storedPaths = [];

        try {
            $savedLaw = DB::transaction(function () use ($edition, $law, $validated, $editor, $files, &$storedPaths) {
                $edition = Edition::query()->lockForUpdate()->findOrFail($edition->id);
                $law = $law ? $edition->laws()->lockForUpdate()->findOrFail($law->id) : null;
                $nodes = $law ? $editor->loadNodes($law, lock: true) : collect();

                if ($law && $editor->revision($edition, $law, $nodes) !== $validated['revision']) {
                    throw ValidationException::withMessages(['revision' => 'This law or edition changed since you opened it. Open the latest version in a new tab before applying your edits.']);
                }

                $live = $edition->status === 'published' && $law?->status === 'published';

                if ($live !== ($validated['save_action'] === 'live')) {
                    throw ValidationException::withMessages(['save_action' => 'Reload the editor to use the current publication status.']);
                }

                $slug = $this->normalizedLawSlug($validated['slug'] ?? null, $validated['title_id'] ?? $validated['title_en']);

                if ($this->slugExistsInEdition($edition, $slug, $law?->id)) {
                    throw ValidationException::withMessages(['slug' => 'The slug has already been taken in this edition.']);
                }

                $outline = $editor->validateOutline(json_decode($validated['outline'], true), $nodes, $files);
                $law ??= $edition->laws()->make(['status' => 'draft']);
                $law->fill([
                    'law_number' => $validated['law_number'] ?? $this->nextLawNumber($edition),
                    'slug' => $slug,
                    'sort_order' => $validated['sort_order'] ?? $this->nextSortOrder($edition),
                ])->save();

                $this->syncTranslations($law, $validated, defaultRequired: false);
                $editor->saveOutline($law, $outline, $nodes, $files, $storedPaths);

                return $law;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('public')->delete($storedPaths);
            }

            throw $exception;
        }

        $this->publicCache->touchEdition($edition->id);
        $this->publicCache->touchLaw($savedLaw->id);

        return redirect()->route('admin.laws.edit-whole', ['edition' => $edition, 'law' => $savedLaw])
            ->with('status', $validated['save_action'] === 'live' ? 'Published law updated.' : 'Law draft saved.');
    }

    protected function wholeEditor(Edition $edition, LawContentEditor $editor, ?Law $law = null): View
    {
        $nodes = $law ? $editor->loadNodes($law) : collect();

        return view('admin.laws.whole', [
            'law' => $law,
            'selectedEdition' => $edition,
            'translationsByLanguage' => $law ? $law->translations->keyBy('language_code') : collect(),
            'languages' => LotgLanguage::supported(),
            'outline' => $editor->outline($nodes, $edition, $law),
            'availableMedia' => $editor->availableMedia(),
            'attachedMedia' => $editor->attachedMedia($nodes),
            'revision' => $law ? $editor->revision($edition, $law, $nodes) : null,
            'live' => $edition->status === 'published' && $law?->status === 'published',
        ]);
    }

    public function edit(Edition $edition, Law $law): View
    {
        $this->authorize('update', $law);
        abort_unless((int) $law->edition_id === (int) $edition->id, 404);

        $law->load([
            'edition',
            'translations',
            'contentNodes.translations',
            'contentNodes.mediaAssets',
            'qas.translations',
        ]);

        return view('admin.laws.edit', [
            'law' => $law,
            'editions' => Edition::query()->orderByDesc('year_start')->get(),
            'selectedEdition' => $edition,
            'translationsByLanguage' => $law->translations->keyBy('language_code'),
            'languages' => LotgLanguage::supported(),
            'nodeTree' => $this->buildNodeTree($law),
            'parentOptions' => $this->buildParentOptions($law),
            'availableImageAssets' => $this->availableMediaAssets('image'),
            'availableVideoAssets' => $this->availableMediaAssets('video'),
            'qas' => $law->qas->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])->values(),
        ]);
    }

    public function update(Request $request, Edition $edition, Law $law): RedirectResponse
    {
        $this->authorize('update', $law);
        abort_unless((int) $law->edition_id === (int) $edition->id, 404);

        $validated = $request->validate([
            'law_number' => ['required', 'string', 'max:20'],
            'slug' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:draft,published'],
            'title_id' => ['required', 'string', 'max:255'],
            'subtitle_id' => ['nullable', 'string', 'max:255'],
            'description_text_id' => ['nullable', 'string'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'subtitle_en' => ['nullable', 'string', 'max:255'],
            'description_text_en' => ['nullable', 'string'],
        ]);

        $slug = $this->normalizedLawSlug($validated['slug'] ?? null, $validated['title_id'] ?? null);

        if ($this->slugExistsInEdition($edition, $slug, $law->id)) {
            return back()
                ->withErrors(['slug' => 'The slug has already been taken in this edition.'])
                ->withInput();
        }

        $law->update([
            'law_number' => $validated['law_number'],
            'slug' => $slug,
            'sort_order' => $validated['sort_order'],
            'status' => $validated['status'],
        ]);
        $this->syncTranslations($law, $validated);
        $this->publicCache->touchEdition($edition->id);

        return redirect()
            ->route('admin.laws.edit', ['edition' => $edition, 'law' => $law])
            ->with('status', 'Law updated.');
    }

    public function destroy(Edition $edition, Law $law): RedirectResponse
    {
        $this->authorize('delete', $law);
        abort_unless((int) $law->edition_id === (int) $edition->id, 404);

        $lawLabel = 'Law '.$law->law_number;
        $law->delete();
        $this->publicCache->touchEdition($edition->id);
        $this->publicCache->touchLaw($law->id);

        return redirect()
            ->route('admin.laws.index', ['edition' => $edition])
            ->with('status', $lawLabel.' deleted.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildParentOptions(Law $law): array
    {
        $law->loadMissing('contentNodes.translations');

        $childrenByParent = $law->contentNodes
            ->sortBy('sort_order')
            ->groupBy('parent_id');

        return $this->flattenNodes($childrenByParent, null, 0);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildNodeTree(Law $law): array
    {
        $law->loadMissing('contentNodes.translations');

        $childrenByParent = $law->contentNodes
            ->sortBy('sort_order')
            ->groupBy('parent_id');

        return $this->buildNodeTreeBranch($childrenByParent, null, 0);
    }

    /**
     * @param \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, \App\Models\ContentNode>> $childrenByParent
     * @return array<int, array<string, mixed>>
     */
    protected function buildNodeTreeBranch($childrenByParent, ?int $parentId, int $depth): array
    {
        return (($childrenByParent->get($parentId) ?? collect())->sortBy('sort_order'))
            ->map(function ($node) use ($childrenByParent, $depth) {
                $translation = $node->translationFor(LotgLanguage::default());

                return [
                    'id' => $node->id,
                    'title' => $translation?->title ?: ucfirst(str_replace('_', ' ', $node->node_type)),
                    'node_type' => $node->node_type,
                    'sort_order' => $node->sort_order,
                    'is_published' => $node->is_published,
                    'depth' => $depth,
                    'child_count' => (($childrenByParent->get($node->id) ?? collect())->count()),
                    'children' => $this->buildNodeTreeBranch($childrenByParent, $node->id, $depth + 1),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, \App\Models\ContentNode>> $childrenByParent
     * @return array<int, array<string, mixed>>
     */
    protected function flattenNodes($childrenByParent, ?int $parentId, int $depth): array
    {
        $items = [];

        foreach (($childrenByParent->get($parentId) ?? collect())->sortBy('sort_order') as $node) {
            $translation = $node->translationFor(LotgLanguage::default());

            $items[] = [
                'id' => $node->id,
                'label' => str_repeat('-- ', $depth)
                    .'['.strtoupper($node->node_type).'] '
                    .($translation?->title ?: ucfirst(str_replace('_', ' ', $node->node_type)).' #'.$node->id)
                    .' (sort '.$node->sort_order.')',
            ];

            $items = array_merge($items, $this->flattenNodes($childrenByParent, $node->id, $depth + 1));
        }

        return $items;
    }

    protected function syncTranslations(Law $law, array $validated, bool $defaultRequired = true): void
    {
        foreach (array_keys(LotgLanguage::supported()) as $languageCode) {
            $title = $validated['title_'.$languageCode] ?? null;

            if (($languageCode === 'id' && $defaultRequired) || $title !== null) {
                LawTranslation::updateOrCreate(
                    [
                        'law_id' => $law->id,
                        'language_code' => $languageCode,
                    ],
                    [
                        'title' => $title ?? $validated['title_id'] ?? 'Law '.$law->law_number,
                        'subtitle' => $validated['subtitle_'.$languageCode] ?? null,
                        'description_text' => $validated['description_text_'.$languageCode] ?? null,
                    ]
                );
            } elseif (! $defaultRequired && array_key_exists('title_'.$languageCode, $validated)) {
                $law->translations()->where('language_code', $languageCode)->delete();
            }
        }
    }

    protected function nextSortOrder(Edition $edition): int
    {
        return Law::query()
            ->forEdition($edition->id)
            ->count() + 1;
    }

    protected function nextLawNumber(Edition $edition): string
    {
        $maxNumericLawNumber = Law::query()
            ->forEdition($edition->id)
            ->get(['law_number'])
            ->map(fn (Law $law) => is_numeric($law->law_number) ? (int) $law->law_number : null)
            ->filter()
            ->max();

        return (string) (($maxNumericLawNumber ?? 0) + 1);
    }

    protected function normalizedLawSlug(?string $slug, ?string $titleId): string
    {
        return Str::slug($slug ?: ($titleId ?: 'law'));
    }

    protected function slugExistsInEdition(Edition $edition, string $slug, ?int $ignoreLawId = null): bool
    {
        return Law::query()
            ->where('edition_id', $edition->id)
            ->where('slug', $slug)
            ->when($ignoreLawId, fn ($query) => $query->whereKeyNot($ignoreLawId))
            ->exists();
    }

    protected function availableMediaAssets(string $assetType)
    {
        return MediaAsset::query()
            ->libraryItems()
            ->ofAssetType($assetType)
            ->withCount('contentNodes')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();
    }
}
