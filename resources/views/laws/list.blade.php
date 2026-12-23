@extends('layouts.app')

@php($isFutsal = $lotgCategory === \App\Support\LotgCategory::Futsal)

@section('title', $isFutsal ? __('site.futsal.title') : __('site.hub.laws_entry'))
@section('meta_description', $isFutsal ? __('site.futsal.description') : __('site.seo.laws_description'))

@section('content')
    <div class="lotg-hub-layout">
        @include('laws.partials.hub-nav', [
            'hubDocuments' => $hubDocuments,
            'hubLaws' => $laws,
            'language' => $language,
            'lawsEditionQueryId' => null,
            'documentEditionQueryId' => $documentEditionQueryId ?? null,
            'currentKey' => 'laws',
        ])

        <div class="lotg-hub-main">
            @unless($isFutsal)
                <a class="futsal-promo" href="{{ route('futsal.laws.index', ['lang' => $language]) }}">
                    <img class="futsal-promo-image" src="{{ Vite::asset('resources/images/futsal-court-banner.webp') }}" alt="" width="1536" height="1024">
                    <span class="futsal-promo-copy">
                        <span class="futsal-promo-label">{{ __('site.futsal.promo_label') }}</span>
                        <strong class="futsal-promo-title">{{ __('site.futsal.title') }}</strong>
                    </span>
                    <span class="futsal-promo-action" aria-hidden="true">
                        <span class="futsal-promo-action-label">{{ __('site.futsal.cta') }}</span>
                        <svg class="futsal-promo-arrow" viewBox="0 0 24 24" fill="none" focusable="false">
                            <path d="M4 12h15m-6-6 6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </span>
                </a>
            @endunless
            <section @class(['hero', 'futsal-hero' => $isFutsal])>
                <h1>{{ $isFutsal ? __('site.futsal.title') : __('site.laws.football_index_title') }}</h1>
                @if ($hasActiveEdition && $activeEdition)
                    <h2 class="hero-edition-years">{{ $activeEdition->year_start }}/{{ $activeEdition->year_end }}</h2>
                    <p class="hero-edition-name">{{ __('site.laws.edition_label', ['name' => $activeEdition->name]) }}</p>
                @elseif (! $isFutsal)
                    <p>{{ __('site.laws.index_intro') }}</p>
                @endif
            </section>


            <section class="law-grid">
                @if (! $hasActiveEdition)
                    <div class="card">
                        <h2>{{ __($isFutsal ? 'site.futsal.unavailable_title' : 'site.laws.unavailable_title') }}</h2>
                        <p class="law-meta">{{ __($isFutsal ? 'site.futsal.unavailable_body' : 'site.laws.unavailable_body') }}</p>
                    </div>
                @else
                    @forelse ($laws as $law)
                        <a class="law-link law-row-card card @if ($isFutsal) futsal-law-card @endif" href="{{ $lotgCategory->route('laws.show', ['law' => $law, 'lang' => $language]) }}">
                            @unless($isFutsal)
                                <img class="law-row-card-image" src="{{ $law->cardBackgroundImageUrl() }}" alt="" loading="lazy" decoding="async">
                            @endunless
                            <div class="law-row-main">
                                <p class="law-number">{{ __('site.laws.law_number', ['number' => $law->law_number]) }}</p>
                                <h2>{{ $law->displayTitle($language) }}</h2>
                                @if ($law->displaySubtitle($language))
                                    <p class="law-row-subtitle">{{ $law->displaySubtitle($language) }}</p>
                                @endif
                            </div>

                            <div class="law-link-cta">
                                <div class="law-link-cta-inner">
                                    <span class="law-link-cta-label">{{ __('site.laws.view_law') }}</span>
                                    <div class="law-link-cta-arrow" aria-hidden="true">
                                        <svg viewBox="0 0 100 24" preserveAspectRatio="none">
                                            <path d="M0 12 H95 M75 6 L100 12 L75 18"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="2"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"/>
                                        </svg>
                                    </div>
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="card">
                            <h2>{{ __('site.laws.no_laws_title') }}</h2>
                            <p class="law-meta">{{ __('site.laws.no_laws_body') }}</p>
                        </div>
                    @endforelse
                @endif
            </section>

            @if ($otherPublishedEditions->isNotEmpty())
                <div class="card edition-browser">
                    <h2>{{ __('site.editions.more_title') }}</h2>
                    <p class="law-meta">{{ __('site.editions.more_body') }}</p>
                    <p class="stack-top">
                        <a class="result-link" href="{{ $lotgCategory->route('editions.index', ['lang' => $language]) }}">{{ __('site.editions.browse_link') }}</a>
                    </p>
                </div>
            @endif
        </div>
    </div>
@endsection
