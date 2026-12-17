@extends('layouts.app')

@section('title', $page?->displayTitle($language) ? $page->displayTitle($language).' | '.$document->displayTitle($language) : $document->displayTitle($language))
@section('meta_description', __('site.seo.documents_description', ['title' => $page?->displayTitle($language) ?: $document->displayTitle($language)]))
@section('og_type', 'article')
@section('mobile_header_title', $document->displayTitle($language))

@section('content')
    <a class="back-link" href="{{ $lotgCategory->route('laws.index', ['lang' => $language]) }}">{{ __('site.laws.back') }}</a>

    <div class="lotg-hub-layout">
        @include('laws.partials.hub-nav', [
            'hubDocuments' => $hubDocuments,
            'hubLaws' => $hubLaws ?? collect(),
            'language' => $language,
            'lawsEditionQueryId' => $editionQueryId ?? null,
            'documentEditionQueryId' => $editionQueryId ?? null,
            'currentKey' => 'document-'.$document->slug,
            'currentDocumentPageSlug' => $page?->slug,
        ])

        <div class="lotg-hub-main">
            <section class="hero">
                <p class="eyebrow">{{ __('site.documents.eyebrow') }}</p>
                <h1>{{ $document->displayTitle($language) }}</h1>
                @if ($document->isCollection() && $page)
                    <p>{{ $page->displayTitle($language) }}</p>
                @else
                    <p>{{ __('site.documents.intro') }}</p>
                @endif
            </section>

            @if ($pages->isNotEmpty())
                <nav class="document-page-nav card">
                    <h2>{{ __('site.documents.pages') }}</h2>
                    <div class="document-page-links">
                        @foreach ($pages as $documentPage)
                            <a class="document-page-link @if ($page && $page->id === $documentPage->id) is-active @endif" href="{{ $lotgCategory->route('documents.page', array_filter(['document' => $document, 'page' => $documentPage->slug, 'lang' => $language, 'edition' => $editionQueryId ?? null], fn ($value) => $value !== null && $value !== '')) }}">
                                {{ $documentPage->displayTitle($language) }}
                            </a>
                        @endforeach
                    </div>
                </nav>
            @endif

            <article class="document-article">
                @if ($page?->displayBody($language))
                    <div class="node-body">{!! $page->renderBodyWithMedia($language) !!}</div>
                @else
                    <p class="law-meta">{{ __('site.documents.empty') }}</p>
                @endif
            </article>
        </div>
    </div>
@endsection
