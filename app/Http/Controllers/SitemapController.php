<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentPage;
use App\Models\Edition;
use App\Models\Law;
use App\Services\LotgFeatureVisibility;
use App\Services\LotgPublicCache;
use App\Support\LotgCategory;
use App\Support\LotgLanguage;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class SitemapController extends Controller
{
    public function __construct(
        protected LotgFeatureVisibility $featureVisibility,
        protected LotgPublicCache $publicCache
    ) {
    }

    public function __invoke(): Response
    {
        $urls = collect();

        foreach (LotgCategory::cases() as $category) {
            $this->addCategoryUrls($urls, $category);
        }

        return response()
            ->view('sitemap', ['urls' => $urls->unique('loc')->values()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    protected function addCategoryUrls(Collection $urls, LotgCategory $category): void
    {
        $languages = array_keys(LotgLanguage::supported());
        $publishedEditions = $this->publicCache->publishedEditions($category);
        $activeEdition = Edition::current($category);
        $activeEditionId = $activeEdition?->id;

        foreach ($languages as $language) {
            $parameters = ['lang' => $language];
            $urls->push($this->url($category->route('laws.index', $parameters), 'daily', '1.0'));
            $urls->push($this->url($category->route('editions.index', $parameters), 'weekly', '0.5'));

            if ($this->featureVisibility->availableForAnyPublishedEdition(LotgFeatureVisibility::FEATURE_LEGACY_UPDATES, $category)) {
                $urls->push($this->url($category->route('updates.index', $parameters), 'weekly', '0.5'));
            }

            if ($this->featureVisibility->enabled(LotgFeatureVisibility::FEATURE_QAS, $activeEdition)) {
                $urls->push($this->url($category->route('qas.index', $parameters), 'weekly', '0.5'));
            }
        }

        foreach ($publishedEditions as $edition) {
            foreach ($languages as $language) {
                if ((int) $edition->id !== (int) $activeEditionId) {
                    $urls->push($this->url($category->route('laws.index', [
                        'edition' => $edition->id,
                        'lang' => $language,
                    ]), 'weekly', '0.6'));
                }

                $this->publicCache->orderedPublishedLaws($edition->id)
                    ->each(function (Law $law) use ($urls, $category, $edition, $activeEditionId, $language): void {
                        $urls->push($this->url($category->route('laws.show', array_filter([
                            'law' => $law,
                            'edition' => (int) $edition->id !== (int) $activeEditionId ? $edition->id : null,
                            'lang' => $language,
                        ], fn ($value) => $value !== null && $value !== '')), 'weekly', '0.8', $law->updated_at));
                    });

                if ($this->featureVisibility->enabled(LotgFeatureVisibility::FEATURE_DOCUMENTS, $edition)) {
                    $this->publicCache->orderedPublishedDocuments($edition->id, ['publishedPages'])
                        ->each(function (Document $document) use ($urls, $category, $edition, $activeEditionId, $language): void {
                            if ($document->isCollection()) {
                                $document->publishedPages->each(function (DocumentPage $page) use ($urls, $category, $document, $edition, $activeEditionId, $language): void {
                                    $urls->push($this->url($category->route('documents.page', array_filter([
                                        'document' => $document,
                                        'page' => $page->slug,
                                        'edition' => (int) $edition->id !== (int) $activeEditionId ? $edition->id : null,
                                        'lang' => $language,
                                    ], fn ($value) => $value !== null && $value !== '')), 'weekly', '0.7', $page->updated_at));
                                });

                                return;
                            }

                            $urls->push($this->url($category->route('documents.show', array_filter([
                                'document' => $document,
                                'edition' => (int) $edition->id !== (int) $activeEditionId ? $edition->id : null,
                                'lang' => $language,
                            ], fn ($value) => $value !== null && $value !== '')), 'weekly', '0.7', $document->updated_at));
                        });
                }
            }
        }

    }

    protected function url(string $loc, string $changefreq, string $priority, mixed $lastmod = null): array
    {
        return [
            'loc' => $loc,
            'lastmod' => $lastmod?->toAtomString(),
            'changefreq' => $changefreq,
            'priority' => $priority,
        ];
    }
}
