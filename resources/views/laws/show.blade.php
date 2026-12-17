@extends('layouts.app')

@section('title', __('site.laws.law_number', ['number' => $law->law_number]).': '.$law->displayTitle($language))
@section('meta_description', __('site.seo.law_description', [
    'law' => __('site.laws.law_number', ['number' => $law->law_number]),
    'title' => $law->displayTitle($language),
]))
@section('og_type', 'article')
@if ($lotgCategory === \App\Support\LotgCategory::Football)
    @section('og_image', $law->cardBackgroundImageUrl())
@endif
@section('body_class', 'has-mobile-law-context')
@section('mobile_header_title', __('site.laws.law_number', ['number' => $law->law_number]).': '.$law->displayTitle($language))
@section('mobile_law_context', __('site.laws.law_number', ['number' => $law->law_number]).': '.$law->displayTitle($language))
@section('mobile_law_context_control')
    @if ($jumpLaws->count() > 1)
        @include('laws.partials.jump', ['class' => 'law-jump-mobile-context', 'compact' => true])
    @endif
@endsection

@section('content')
    @php
        $lawListRouteParameters = array_filter([
            'lang' => $language,
            'edition' => $editionQueryId ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    @endphp

    <a class="back-link" href="{{ $lotgCategory->route('laws.index', $lawListRouteParameters) }}">{{ __('site.laws.back') }}</a>

    @section('mobile_law_prev')
        @if ($previousLaw)
            {{ $lotgCategory->route('laws.show', array_filter(['law' => $previousLaw, 'lang' => $language, 'edition' => $editionQueryId ?? null], fn ($value) => $value !== null && $value !== '')) }}
        @endif
    @endsection

    @section('mobile_law_next')
        @if ($nextLaw)
            {{ $lotgCategory->route('laws.show', array_filter(['law' => $nextLaw, 'lang' => $language, 'edition' => $editionQueryId ?? null], fn ($value) => $value !== null && $value !== '')) }}
        @endif
    @endsection

    <div class="law-detail-shell">
        <section class="hero">
            <p class="eyebrow">{{ __('site.laws.law_number', ['number' => $law->law_number]) }}</p>
            <h1>{{ $law->displayTitle($language) }}</h1>
            @if ($law->displaySubtitle($language))
                <p class="law-hero-subtitle">{{ $law->displaySubtitle($language) }}</p>
            @endif
            <p>{{ $law->displayDescription($language) ?: __('site.laws.hero_intro') }}</p>
            <div class="law-hero-nav">
                @if ($previousLaw)
                    <a class="law-nav-link" href="{{ $lotgCategory->route('laws.show', array_filter(['law' => $previousLaw, 'lang' => $language, 'edition' => $editionQueryId ?? null], fn ($value) => $value !== null && $value !== '')) }}" data-nav-pending-link>
                        <div class="law-nav-label">{{ __('site.laws.previous_law') }}</div>
                        <div class="left">
                            <span class="law-nav-arrow" aria-hidden="true">&larr;</span>
                            <span>{{ __('site.laws.law_number', ['number' => $previousLaw->law_number]) }}</span>
                        </div>
                    </a>
                @endif

                @if ($nextLaw)
                    <a class="law-nav-link" href="{{ $lotgCategory->route('laws.show', array_filter(['law' => $nextLaw, 'lang' => $language, 'edition' => $editionQueryId ?? null], fn ($value) => $value !== null && $value !== '')) }}" data-nav-pending-link>
                        <div class="law-nav-label">{{ __('site.laws.next_law') }}</div>
                        <div class="right">
                            <span>{{ __('site.laws.law_number', ['number' => $nextLaw->law_number]) }}</span>
                            <span class="law-nav-arrow" aria-hidden="true">&rarr;</span>
                        </div>
                    </a>
                @endif
            </div>
        </section>

        @if (count($tableOfContents) > 0)
            <details class="law-detail-mobile-toc">
                <summary class="toc-summary">{{ __('site.laws.table_of_contents') }}</summary>
                <div class="stack-top">
                    @include('laws.partials.toc', ['items' => $tableOfContents])
                </div>
            </details>
        @endif

        <div class="law-detail-grid">
            @if (count($tableOfContents) > 0)
                <aside class="toc-card">
                    <div>
                        <p class="eyebrow">{{ __('site.laws.law_number', ['number' => $law->law_number]) }}</p>
                        <p class="toc-law-title">{{ $law->displayTitle($language) }}</p>
                        @if ($law->displaySubtitle($language))
                            <p class="toc-law-meta">{{ $law->displaySubtitle($language) }}</p>
                        @endif
                    </div>

                    @if ($jumpLaws->count() > 1)
                        @include('laws.partials.jump', ['class' => 'law-jump-desktop'])
                    @endif

                    <div>
                        <h2 class="toc-title">{{ __('site.laws.on_this_page') }}</h2>
                    </div>

                    @include('laws.partials.toc', ['items' => $tableOfContents])
                </aside>
            @endif

            <section class="law-content">
                @forelse ($tree as $node)
                    @include('laws.partials.node', ['node' => $node])
                @empty
                    <p class="law-meta law-content-empty">{{ __('site.laws.no_content') }}</p>
                @endforelse
            </section>
        </div>
    </div>
@endsection
