@extends('layouts.app')

@section('title', 'Admin | Choose Category')

@section('content')
    <section class="hero">
        <p class="eyebrow">Admin</p>
        <h1>Choose a category</h1>
    </section>

    <section class="result-list admin-workspace-grid" aria-label="Laws of the Game categories">
        @foreach ($categories as $item)
            <a class="result-card result-link-block" href="{{ route('admin.home', ['category' => $item['category']->value]) }}">
                <h2>{{ $item['category']->label() }}</h2>
                <p class="law-meta">{{ $item['activeEdition'] ? 'Active edition · '.$item['activeEdition']->name : 'No active edition' }}</p>
            </a>
        @endforeach
    </section>

    @if ($canManageMedia || auth()->user()->can('viewAny', \App\Models\Edition::class))
        <section class="card stack-top">
            <h2>Shared settings</h2>
            @can('viewAny', \App\Models\Edition::class)
                <p><a class="result-link" href="{{ route('admin.public-features.index') }}">Public feature visibility</a></p>
            @endcan
            @if ($canManageMedia)
                <p><a class="result-link" href="{{ route('admin.media.index') }}">Media library</a></p>
            @endif
        </section>
    @endif
@endsection
