@extends('layouts.app')

@section('title', 'Admin | '.$category->label())

@section('content')
    <a class="back-link" href="{{ route('admin.home') }}">Change category</a>

    <section class="hero">
        <p class="eyebrow">Admin</p>
        <h1>{{ $category->label() }}</h1>
        <p>{{ $activeEdition ? 'Active public edition · '.$activeEdition->name : 'No active public edition' }}</p>
    </section>

    @if ($selectedEdition)
        @include('admin.partials.edition-switcher', ['editionSwitcherTarget' => 'dashboard'])
    @endif

    <section class="result-list admin-workspace-grid stack-top" aria-label="{{ $category->label() }} content">
        @can('viewAny', \App\Models\Edition::class)
            <a class="result-card result-link-block" href="{{ route('admin.editions.index', array_filter(['category' => $category->value, 'edition' => $selectedEdition?->id])) }}">
                <h2>Manage editions</h2>
                <p class="law-meta">Create an edition, publish it, or set it as active for {{ $category->label() }}.</p>
            </a>
        @endcan

        @if ($selectedEdition)
            @can('viewAny', \App\Models\Law::class)
                <a class="result-card result-link-block" href="{{ route('admin.laws.index', ['edition' => $selectedEdition]) }}">
                    <h2>Manage laws</h2>
                    <p class="law-meta">Edit the laws and their content blocks.</p>
                </a>
            @endcan

            @can('viewAny', \App\Models\Document::class)
                <a class="result-card result-link-block" href="{{ route('admin.documents.index', ['edition' => $selectedEdition]) }}">
                    <h2>Manage documents</h2>
                    <p class="law-meta">Edit supporting documents and collections.</p>
                </a>
            @endcan

            @can('viewAny', \App\Models\LawQa::class)
                <a class="result-card result-link-block" href="{{ route('admin.qas.index', ['edition' => $selectedEdition]) }}">
                    <h2>Manage Q&amp;A</h2>
                    <p class="law-meta">Edit questions and answers for each law.</p>
                </a>
            @endcan

            @can('viewAny', \App\Models\ChangelogEntry::class)
                <a class="result-card result-link-block" href="{{ route('admin.changelog.index', ['edition' => $selectedEdition]) }}">
                    <h2>Manage law changes</h2>
                    <p class="law-meta">Edit law change entries for the working edition.</p>
                </a>
            @endcan
        @else
            <p class="law-meta">An edition is needed before you can manage {{ $category->label() }} content.</p>
        @endif
    </section>
@endsection
