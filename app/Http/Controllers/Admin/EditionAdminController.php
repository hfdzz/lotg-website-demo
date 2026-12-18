<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChangelogEntry;
use App\Models\Edition;
use App\Services\EditionContentCopier;
use App\Services\EditionReadinessChecker;
use App\Services\LotgFeatureVisibility;
use App\Services\LotgPublicCache;
use App\Support\AdminEditionContext;
use App\Support\LotgCategory;
use App\Support\UniqueSlugSuffixer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EditionAdminController extends Controller
{
    public function __construct(
        protected EditionContentCopier $contentCopier,
        protected EditionReadinessChecker $readinessChecker,
        protected LotgFeatureVisibility $featureVisibility,
        protected LotgPublicCache $publicCache
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        $this->authorize('viewAny', Edition::class);

        $category = AdminEditionContext::category($request);
        $selectedEdition = AdminEditionContext::requestedEdition($request, $category);
        $category ??= $selectedEdition?->category;

        if (! $category) {
            return redirect()->route('admin.home');
        }

        $editions = AdminEditionContext::editions($category)
            ->with([
                'laws.translations',
                'laws.contentNodes.translations',
            ])
            ->get();
        $activeEdition = Edition::current($category);
        $selectedEdition ??= $activeEdition ?? $editions->first();

        return view('admin.editions.index', [
            'category' => $category,
            'activeEdition' => $activeEdition,
            'editions' => $editions,
            'selectedEdition' => $selectedEdition,
            'editionFeatureRows' => $selectedEdition ? $this->featureVisibility->adminRows($selectedEdition) : [],
            'readinessReports' => $editions->mapWithKeys(
                fn (Edition $edition) => [$edition->id => $this->readinessChecker->check($edition)]
            ),
        ]);
    }

    public function go(Request $request): RedirectResponse
    {
        $edition = AdminEditionContext::requestedEdition($request, AdminEditionContext::category($request));
        abort_unless($edition, 404);
        $target = (string) $request->query('target', 'laws');

        $route = match ($target) {
            'dashboard' => 'admin.home',
            'documents' => 'admin.documents.index',
            'editions' => 'admin.editions.index',
            'qas' => 'admin.qas.index',
            'changelog' => 'admin.changelog.index',
            default => 'admin.laws.index',
        };

        return redirect()->route($route, ['edition' => $edition]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Edition::class);

        $category = LotgCategory::from($request->validate([
            'category' => ['sometimes', 'required', Rule::enum(LotgCategory::class)],
        ])['category'] ?? LotgCategory::Football->value);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('editions')->where('category', $category->value)],
            'code' => ['nullable', 'string', 'max:255', 'unique:editions,code'],
            'year_start' => ['required', 'integer', 'min:1900', 'max:9999'],
            'year_end' => ['required', 'integer', 'min:1900', 'max:9999', 'gte:year_start'],
            'status' => ['required', 'in:draft,published'],
            'copy_from_edition_id' => ['nullable', 'integer', Rule::exists('editions', 'id')->where('category', $category->value)],
        ]);

        $edition = DB::transaction(function () use ($validated, $category) {
            $editions = Edition::query()->forCategory($category);
            (clone $editions)->orderBy('id')->lockForUpdate()->get(['id']);
            $shouldBeActive = $validated['status'] === 'published' && ! (clone $editions)->active()->published()->exists();

            if ($shouldBeActive) {
                (clone $editions)->active()->update(['is_active' => false]);
            }

            $edition = Edition::create([
                'name' => $validated['name'],
                'code' => $this->makeCode($validated['code'] ?? null, $validated['name']),
                'year_start' => $validated['year_start'],
                'year_end' => $validated['year_end'],
                'status' => $validated['status'],
                'is_active' => $shouldBeActive,
                'category' => $category,
            ]);

            if (! empty($validated['copy_from_edition_id'])) {
                $sourceEdition = $editions->find($validated['copy_from_edition_id']);

                if ($sourceEdition) {
                    $this->contentCopier->copy($sourceEdition, $edition);
                }
            }

            if ($validated['status'] === 'published') {
                $this->assertReadyForPublication($edition);
            }

            return $edition;
        });

        $this->publicCache->touchGlobal();
        $this->publicCache->touchEdition($edition->id);

        return redirect()
            ->route('admin.editions.index', ['edition' => $edition->id])
            ->with('status', 'Edition created.');
    }

    public function update(Request $request, Edition $edition): RedirectResponse
    {
        $this->authorize('update', $edition);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('editions')->where('category', $edition->category->value)->ignore($edition)],
            'code' => ['nullable', 'string', 'max:255', 'unique:editions,code,'.$edition->id],
            'year_start' => ['required', 'integer', 'min:1900', 'max:9999'],
            'year_end' => ['required', 'integer', 'min:1900', 'max:9999', 'gte:year_start'],
            'status' => ['required', 'in:draft,published'],
        ]);

        DB::transaction(function () use ($request, $edition, $validated) {
            $editions = Edition::query()->forCategory($edition->category);
            (clone $editions)->orderBy('id')->lockForUpdate()->get(['id']);
            $edition->refresh();
            $otherEditions = $editions->whereKeyNot($edition->id);
            $shouldBeActive = $request->boolean('set_active')
                || ($edition->is_active && ! (clone $otherEditions)->active()->exists());

            $requiresReadiness = ($edition->status !== 'published' && $validated['status'] === 'published')
                || (! $edition->is_active && $shouldBeActive);

            if ($shouldBeActive && $validated['status'] !== 'published') {
                throw ValidationException::withMessages(['status' => 'Only a published edition can be active.']);
            }

            if ($requiresReadiness) {
                $this->assertReadyForPublication($edition);
            }

            if ($shouldBeActive) {
                $otherEditions->active()->update(['is_active' => false]);
            }

            $edition->update([
                'name' => $validated['name'],
                'code' => $this->makeCode($validated['code'] ?? null, $validated['name'], $edition),
                'year_start' => $validated['year_start'],
                'year_end' => $validated['year_end'],
                'status' => $validated['status'],
                'is_active' => $shouldBeActive,
            ]);
        });

        $this->publicCache->touchGlobal();
        $this->publicCache->touchEdition($edition->id);

        return redirect()
            ->route('admin.editions.index', ['edition' => $edition->id])
            ->with('status', 'Edition updated.');
    }

    public function updateEditionFeatures(Request $request, Edition $edition): RedirectResponse
    {
        $this->authorize('update', $edition);

        $validated = $request->validate($this->featureVisibilityRules([
            'inherit',
            'enabled',
            'disabled',
            'redirect',
        ]));
        $this->assertRedirectPathsPresent($validated['features'] ?? [], $validated['redirect_urls'] ?? []);

        $this->featureVisibility->storeEditionOverrideStates(
            $edition,
            $validated['features'] ?? [],
            $validated['redirect_urls'] ?? []
        );

        return redirect()
            ->route('admin.editions.index', ['edition' => $edition->id])
            ->with('status', 'Edition feature overrides updated.');
    }

    public function activate(Edition $edition): RedirectResponse
    {
        $this->authorize('activate', $edition);

        if ($edition->status !== 'published') {
            return back()->withErrors(['status' => 'Only a published edition can be active.']);
        }

        $report = $this->readinessChecker->check($edition);

        if (! $report['is_ready']) {
            return redirect()
                ->route('admin.editions.index', ['edition' => $edition->id])
                ->withErrors(['edition' => $this->readinessFailureMessage($report)]);
        }

        $this->setActive($edition);

        return redirect()
            ->route('admin.editions.index', ['edition' => $edition->id])
            ->with('status', 'Edition activated.');
    }

    public function forceActivate(Edition $edition): RedirectResponse
    {
        $this->authorize('forceActivate', $edition);

        if ($edition->status !== 'published') {
            return back()->withErrors(['status' => 'Only a published edition can be active.']);
        }

        $this->setActive($edition);

        return redirect()
            ->route('admin.editions.index', ['edition' => $edition->id])
            ->with('status', 'Edition force-activated. Blocking completeness checks were bypassed.');
    }

    protected function setActive(Edition $edition): void
    {
        DB::transaction(function () use ($edition) {
            $editions = Edition::query()->forCategory($edition->category);
            (clone $editions)->orderBy('id')->lockForUpdate()->get(['id']);
            $edition->refresh();

            if ($edition->status !== 'published') {
                throw ValidationException::withMessages(['status' => 'Only a published edition can be active.']);
            }

            $editions->whereKeyNot($edition->id)->active()->update(['is_active' => false]);
            $edition->update(['is_active' => true]);
        });
        $this->publicCache->touchGlobal();
        $this->publicCache->touchEdition($edition->id);
    }

    public function destroy(Edition $edition): RedirectResponse
    {
        $this->authorize('delete', $edition);

        if ($edition->is_active) {
            return back()->withErrors(['edition' => 'The active edition cannot be deleted.']);
        }

        if (
            $edition->laws()->exists()
            || $edition->documents()->exists()
            || ChangelogEntry::query()->where('edition_id', $edition->id)->exists()
        ) {
            return back()->withErrors(['edition' => 'Only an empty edition can be deleted. Remove its laws, documents, and law changes first.']);
        }

        $this->publicCache->touchGlobal();
        $this->publicCache->touchEdition($edition->id);
        $edition->delete();

        return redirect()
            ->route('admin.editions.index', ['category' => $edition->category->value])
            ->with('status', 'Edition deleted.');
    }

    protected function makeCode(?string $code, string $name, ?Edition $edition = null): string
    {
        if (filled($code)) {
            return Str::slug($code);
        }

        return UniqueSlugSuffixer::ensureUnique($name, function (string $candidate) use ($edition) {
            return Edition::query()
                ->when($edition, fn ($query) => $query->whereKeyNot($edition->id))
                ->where('code', $candidate)
                ->exists();
        });
    }

    protected function assertReadyForPublication(Edition $edition): void
    {
        $report = $this->readinessChecker->check($edition);

        if (! $report['is_ready']) {
            throw ValidationException::withMessages([
                'status' => $this->readinessFailureMessage($report),
            ]);
        }
    }

    /**
     * @param array{summary: string} $report
     */
    protected function readinessFailureMessage(array $report): string
    {
        return 'Edition is not ready to publish or activate yet. '.$report['summary'];
    }

    /**
     * @param array<int, string> $values
     * @return array<string, array<int, string>>
     */
    protected function featureVisibilityRules(array $values): array
    {
        $rules = [
            'features' => ['required', 'array'],
            'redirect_urls' => ['nullable', 'array'],
        ];

        foreach ($this->featureVisibility->keys() as $featureKey) {
            $rules['features.'.$featureKey] = ['nullable', 'in:'.implode(',', $values)];
            $rules['redirect_urls.'.$featureKey] = [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) use ($featureKey) {
                    if (! filled($value)) {
                        return;
                    }

                    $url = trim((string) $value);

                    if ($featureKey !== LotgFeatureVisibility::FEATURE_LEGACY_UPDATES) {
                        $fail('Redirects are only supported for Law Changes.');
                    }

                    if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
                        $fail('Redirect paths must be internal paths starting with /.');
                    }

                    if (rtrim(parse_url($url, PHP_URL_PATH) ?: '', '/') === '/updates') {
                        $fail('Law Changes cannot redirect to itself.');
                    }
                },
            ];
        }

        return $rules;
    }

    protected function assertRedirectPathsPresent(array $states, array $redirectUrls): void
    {
        if (($states[LotgFeatureVisibility::FEATURE_LEGACY_UPDATES] ?? null) !== 'redirect') {
            return;
        }

        if (filled($redirectUrls[LotgFeatureVisibility::FEATURE_LEGACY_UPDATES] ?? null)) {
            return;
        }

        throw ValidationException::withMessages([
            'redirect_urls.'.LotgFeatureVisibility::FEATURE_LEGACY_UPDATES => 'Enter a redirect path for Law Changes.',
        ]);
    }
}
