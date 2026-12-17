@extends('layouts.app')

@php($categoryTitle = __($lotgCategory === \App\Support\LotgCategory::Futsal ? 'site.futsal.title' : 'site.laws.index_title'))

@section('title', $selectedEdition?->name ? $selectedEdition->name.' | '.$categoryTitle : $categoryTitle)
@section('meta_description', __('site.seo.archive_description', ['edition' => $selectedEdition?->name ?? __('site.editions.title')]))

@section('content')
    <div class="lotg-hub-layout">
        @include('laws.partials.hub-nav', [
            'hubDocuments' => $hubDocuments,
            'hubLaws' => $laws,
            'language' => $language,
            'lawsEditionQueryId' => $selectedEdition?->id,
            'documentEditionQueryId' => $documentEditionQueryId ?? null,
            'currentKey' => 'laws',
        ])

        <div class="lotg-hub-main">
            <section class="hero">
                <p class="eyebrow">{{ __('site.editions.archive_eyebrow') }}</p>
                <h1>{{ $selectedEdition?->name ?? __('site.editions.title') }}</h1>
                <p>{{ __('site.editions.archive_intro') }}</p>
                <p class="stack-top">
                    <a class="result-link" href="{{ $lotgCategory->route('editions.index', ['lang' => $language]) }}">{{ __('site.editions.back_to_editions') }}</a>
                </p>
            </section>

            <section class="law-list-compact">
                @if (! $hasActiveEdition && ! $selectedEdition)
                    <div class="card">
                        <h2>{{ __('site.laws.unavailable_title') }}</h2>
                        <p class="law-meta">{{ __('site.laws.unavailable_body') }}</p>
                    </div>
                @elseif (! $selectedEdition)
                    <div class="card">
                        <h2>{{ __('site.laws.no_laws_title') }}</h2>
                        <p class="law-meta">{{ __('site.laws.no_laws_body') }}</p>
                    </div>
                @else
                    @forelse ($laws as $law)
                        <article class="law-list-item">
                            <h2>
                                <a class="result-link" href="{{ $lotgCategory->route('laws.show', ['law' => $law, 'lang' => $language, 'edition' => $selectedEdition->id]) }}">
                                    {{ __('site.laws.law_number', ['number' => $law->law_number]) }}: {{ $law->displayTitle($language) }}
                                </a>
                            </h2>
                            @if ($law->displayDescription($language))
                                <p class="law-meta">{{ $law->displayDescription($language) }}</p>
                            @endif
                        </article>
                    @empty
                        <div class="card">
                            <h2>{{ __('site.laws.no_laws_title') }}</h2>
                            <p class="law-meta">{{ __('site.laws.no_laws_body') }}</p>
                        </div>
                    @endforelse
                @endif
            </section>
        </div>
    </div>
@endsection
