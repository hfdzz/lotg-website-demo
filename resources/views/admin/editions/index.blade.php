@extends('layouts.app')

@section('title', 'Admin | Editions')

@section('content')
    @php
        $defaultYearStart = (int) now()->format('Y');
        $defaultYearEnd = $defaultYearStart + 1;
        $copyEditionDefault = old('copy_from_edition_id', $editions->first()?->id);
        $editionFeatureOverrides = collect($editionFeatureRows)->filter(fn (array $row) => $row['edition_state'] !== null)->count();
        $editionFeaturesEnabled = collect($editionFeatureRows)->filter(fn (array $row) => $row['effective_state'])->count();
        $transferReport = session('edition_transfer_report');
        $importTargetDefault = old('target_edition_id', $selectedEdition?->id);
        $exportDiskOptions = collect(config('lotg.export_disks', ['local', 's3']))
            ->map(fn ($disk) => trim((string) $disk))
            ->filter(fn (string $disk) => $disk !== '' && config('filesystems.disks.'.$disk))
            ->values();
        $exportDiskDefault = old('export_disk', $exportDiskOptions->contains('s3') ? 's3' : $exportDiskOptions->first());
        $exportPathPlaceholder = $selectedEdition
            ? trim((string) config('lotg.export_default_disk_prefix', 'lotg-exports'), '/\\').'/'.
                'lotg-edition-'.$selectedEdition->code.'-YYYYMMDD_HHMMSS.json'
            : trim((string) config('lotg.export_default_disk_prefix', 'lotg-exports'), '/\\').'/lotg-edition-YYYYMMDD_HHMMSS.json';
    @endphp

    <section class="hero">
        <p class="eyebrow">{{ $category->label() }}</p>
        <h1>Manage editions</h1>
        <p>{{ $activeEdition ? 'Active public edition · '.$activeEdition->name : 'No active public edition' }}</p>
        <p>Use <strong>Set as active</strong> on a published edition to make it the public default for {{ $category->label() }}.</p>
        <p><a class="result-link" href="{{ route('admin.home', array_filter(['category' => $category->value, 'edition' => $selectedEdition?->id])) }}">Back to {{ $category->label() }} admin</a></p>
    </section>

    @if (session('status'))
        <div class="card surface-note flash-message flash-message-success">
            <strong>{{ session('status') }}</strong>
        </div>
    @endif

    @if ($errors->any())
        <div class="flash-message-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if ($transferReport)
        <section class="card surface-note">
            <h2>{{ $transferReport['title'] ?? 'Import summary' }}</h2>
            @if (! empty($transferReport['edition_label']))
                <p class="law-meta">Edition: {{ $transferReport['edition_label'] }}</p>
            @endif
            @if (! empty($transferReport['destination']))
                <p class="law-meta">Destination: {{ $transferReport['destination'] }}</p>
            @endif
            <p class="law-meta">
                Laws: {{ $transferReport['counts']['laws'] ?? 0 }}
                | Nodes: {{ $transferReport['counts']['nodes'] ?? 0 }}
                | Q&amp;A: {{ $transferReport['counts']['qas'] ?? 0 }}
                | Q&amp;A options: {{ $transferReport['counts']['qa_options'] ?? 0 }}
                | Documents: {{ $transferReport['counts']['documents'] ?? 0 }}
                | Pages: {{ $transferReport['counts']['document_pages'] ?? 0 }}
                | Law changes: {{ $transferReport['counts']['changelog_entries'] ?? 0 }}
                | Media: {{ $transferReport['counts']['media_assets'] ?? 0 }}
            </p>
            @if (($transferReport['mode'] ?? null) === 'dry-run')
                <p class="law-meta">
                    @if (($transferReport['can_import'] ?? true) && empty($transferReport['errors']))
                        Dry run passed. No changes were saved.
                    @else
                        Dry run found blocking issues. No changes were saved.
                    @endif
                </p>
            @endif
            @if (! empty($transferReport['warnings']))
                <div class="stack-top">
                    <strong>Warnings</strong>
                    <ul class="edition-readiness-details">
                        @foreach ($transferReport['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if (! empty($transferReport['errors']))
                <div class="stack-top">
                    <strong>Blocking issues</strong>
                    <ul class="edition-readiness-details">
                        @foreach ($transferReport['errors'] as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    <details class="card collapse-card" open>
        <summary class="collapse-summary">
            <h2>All editions</h2>
        </summary>
        <div class="collapse-body">
            <div class="result-list">
                @forelse ($editions as $edition)
                    <article class="result-card @if ($edition->is_active) active-edition @endif">
                        <h3>{{ $edition->name }}</h3>
                        <p class="law-meta">{{ $edition->category->label() }} | Code: {{ $edition->code }} | Years: {{ $edition->year_start }}/{{ $edition->year_end }} | Publication: {{ $edition->status }} | Active: {{ $edition->is_active ? 'yes' : 'no' }}</p>
                        <p class="law-meta">
                            <a class="result-link" href="{{ route('admin.laws.index', ['edition' => $edition]) }}">Manage laws in this edition</a>
                            | <a class="result-link" href="{{ route('admin.editions.index', ['edition' => $edition->id]) }}">Edit this edition</a>
                        </p>
                        @php
                            $readiness = $readinessReports[$edition->id] ?? null;
                            $readinessStatus = match ($readiness['overall_status'] ?? 'fail') {
                                'pass' => 'ready',
                                'warn' => 'warn',
                                default => 'blocked',
                            };
                        @endphp
                        @if ($readiness)
                            <details class="edition-readiness">
                                <summary class="edition-readiness-summary edition-readiness-summary-{{ $readinessStatus }}">
                                    <span class="edition-readiness-heading">Edition Completeness</span>
                                    <span class="edition-readiness-pill edition-readiness-pill-{{ $readinessStatus }}">
                                        @if (($readiness['overall_status'] ?? null) === 'pass')
                                            Complete
                                        @elseif (($readiness['overall_status'] ?? null) === 'warn')
                                            {{ $readiness['warning_count'] }} warning{{ $readiness['warning_count'] === 1 ? '' : 's' }}
                                        @else
                                            {{ $readiness['blocking_count'] }} missing / blocking
                                        @endif
                                    </span>
                                    <span class="edition-readiness-copy">{{ $readiness['summary'] }}</span>
                                </summary>
                                <div class="edition-readiness-body">
                                    <p class="law-meta">{{ $readiness['readiness_note'] }}</p>
                                    <div class="edition-readiness-checks">
                                        @foreach ($readiness['checks'] as $check)
                                            <article class="edition-readiness-check" data-status="{{ $check['status'] }}">
                                                <div class="edition-readiness-check-header">
                                                    <strong>{{ $check['label'] }}</strong>
                                                    <span class="edition-readiness-check-status">{{ strtoupper($check['status']) }}</span>
                                                </div>
                                                <p class="law-meta">{{ $check['summary'] }}</p>
                                                @if (! empty($check['details']))
                                                    <ul class="edition-readiness-details">
                                                        @foreach ($check['details'] as $detail)
                                                            <li>{{ $detail }}</li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            </details>
                        @endif
                        @if (! $edition->is_active && $edition->status === 'published')
                            <form action="{{ route('admin.editions.activate', $edition) }}" method="post" class="inline-form">
                                @csrf
                                <button type="submit">Set as active</button>
                            </form>
                            @if (($readiness['blocking_count'] ?? 0) > 0)
                                @can('forceActivate', $edition)
                                    <form action="{{ route('admin.editions.force-activate', $edition) }}" method="post" class="inline-form" data-confirm-message="Force activate this edition and bypass blocking completeness checks?">
                                        @csrf
                                        <button type="submit" class="button-secondary">Force set as active</button>
                                    </form>
                                @endcan
                            @endif
                        @endif
                    </article>
                @empty
                    <p class="empty-state">No editions yet.</p>
                @endforelse
            </div>
        </div>
    </details>

    <details class="card collapse-card" @if ($editions->isEmpty() || old('name') !== null) open @endif>
        <summary class="collapse-summary">
            <h2>Create edition</h2>
        </summary>
        <div class="collapse-body">
            <form action="{{ route('admin.editions.store') }}" method="post" class="stack-form">
                @csrf
                <input type="hidden" name="category" value="{{ $category->value }}">
                <label>
                    <div class="law-meta">Name</div>
                    <input type="text" name="name" value="{{ old('name') }}" data-edition-name-input>
                </label>
                <label>
                    <div class="law-meta">Code</div>
                    <input type="text" name="code" value="{{ old('code') }}" placeholder="Auto: edition-name" data-edition-code-input>
                </label>
                <label>
                    <div class="law-meta">Year start</div>
                    <input type="number" name="year_start" value="{{ old('year_start', $defaultYearStart) }}">
                </label>
                <label>
                    <div class="law-meta">Year end</div>
                    <input type="number" name="year_end" value="{{ old('year_end', $defaultYearEnd) }}">
                </label>
                <label>
                    <div class="law-meta">Status</div>
                    <select name="status">
                        <option value="draft" @selected(old('status', 'draft') === 'draft')>Draft</option>
                        <option value="published" @selected(old('status') === 'published')>Published</option>
                    </select>
                </label>
                <label>
                    <div class="law-meta">Copy content from edition</div>
                    <select name="copy_from_edition_id">
                        <option value="">Do not copy</option>
                        @foreach ($editions as $edition)
                            <option value="{{ $edition->id }}" @selected((string) $copyEditionDefault === (string) $edition->id)>{{ $edition->category->label() }} · {{ $edition->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit">Create edition</button>
            </form>
        </div>
    </details>

    <details class="card collapse-card" @if(old('import_mode') || old('export_disk') || $transferReport) open @endif>
        <summary class="collapse-summary">
            <h2>Import / export JSON</h2>
        </summary>
        <div class="collapse-body">
            @if ($selectedEdition)
                <div class="stack-top">
                    <h3>Export selected edition</h3>
                    <p class="law-meta">Current export target: {{ $selectedEdition->name }} ({{ $selectedEdition->code }})</p>
                    <p class="law-meta">This can either download the JSON in your browser or save it directly to a Laravel storage disk such as <code>s3</code>.</p>
                    <p><a class="result-link" href="{{ route('admin.editions.export', $selectedEdition) }}">Download JSON export</a></p>

                    @if ($exportDiskOptions->isNotEmpty())
                        <form action="{{ route('admin.editions.export.store', $selectedEdition) }}" method="post" class="stack-form stack-top">
                            @csrf

                            <label>
                                <div class="law-meta">Export disk</div>
                                <select name="export_disk">
                                    @foreach ($exportDiskOptions as $exportDisk)
                                        <option value="{{ $exportDisk }}" @selected((string) $exportDiskDefault === (string) $exportDisk)>{{ $exportDisk }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <label>
                                <div class="law-meta">Object key / path</div>
                                <input type="text" name="export_path" value="{{ old('export_path') }}" placeholder="{{ $exportPathPlaceholder }}">
                            </label>

                            <button type="submit">Save export to disk</button>
                        </form>
                    @endif
                </div>
            @else
                <p class="empty-state">Create or select an edition first to export it.</p>
            @endif

            <div class="stack-top">
                <h3>Import JSON</h3>
                <p class="law-meta">Upload an edition export file, choose an optional target edition, and run a dry run before saving if needed.</p>
                <p class="law-meta">Large JSON files with embedded media still depend on the server PHP upload and post size limits.</p>

                <form action="{{ route('admin.editions.import') }}" method="post" enctype="multipart/form-data" class="stack-form">
                    @csrf
                    <input type="hidden" name="category" value="{{ $category->value }}">
                    <input type="hidden" name="import_mode" value="upload">

                    <label>
                        <div class="law-meta">JSON file</div>
                        <input type="file" name="import_file" accept=".json,application/json,text/json">
                    </label>

                    <label>
                        <div class="law-meta">Target edition</div>
                        <select name="target_edition_id">
                            <option value="">Use or create from JSON edition code</option>
                            @foreach ($editions as $edition)
                                <option value="{{ $edition->id }}" @selected((string) $importTargetDefault === (string) $edition->id)>{{ $edition->category->label() }} · {{ $edition->name }} ({{ $edition->code }})</option>
                            @endforeach
                        </select>
                    </label>

                    <label>
                        <input type="checkbox" name="dry_run" value="1" @checked(old('dry_run'))>
                        <span>Dry run only</span>
                    </label>

                    <label>
                        <input type="checkbox" name="replace" value="1" @checked(old('replace'))>
                        <span>Replace existing target edition content before import</span>
                    </label>

                    <button type="submit">Run import</button>
                </form>
            </div>
        </div>
    </details>

    <details class="card collapse-card">
        <summary class="collapse-summary">
            <h2>
                @if ($selectedEdition)
                    Edit edition: {{ $selectedEdition->name }} (code: {{ $selectedEdition->code }})
                @else
                    Edit edition
                @endif
            </h2>
        </summary>
        <div class="collapse-body">
            @if ($selectedEdition)
                <form action="{{ route('admin.editions.index') }}" method="get" class="stack-form">
                    <input type="hidden" name="category" value="{{ $category->value }}">
                    <label>
                        <div class="law-meta">Edition</div>
                        <select name="edition" onchange="this.form.submit()">
                            @foreach ($editions as $edition)
                                <option value="{{ $edition->id }}" @selected($selectedEdition?->id === $edition->id)>{{ $edition->category->label() }} · {{ $edition->name }}@if ($edition->is_active) (active) @endif</option>
                            @endforeach
                        </select>
                    </label>
                </form>

                <form action="{{ route('admin.editions.update', $selectedEdition) }}" method="post" class="stack-form">
                    @csrf
                    @method('patch')
                    <label>
                        <div class="law-meta">Name</div>
                        <input type="text" name="name" value="{{ old('name', $selectedEdition->name) }}" data-edition-name-input>
                    </label>
                    <label>
                        <div class="law-meta">Code</div>
                        <input type="text" name="code" value="{{ old('code', $selectedEdition->code) }}" placeholder="Auto: {{ \Illuminate\Support\Str::slug($selectedEdition->name) ?: 'edition' }}" data-edition-code-input>
                    </label>
                    <label>
                        <div class="law-meta">Year start</div>
                        <input type="number" name="year_start" value="{{ old('year_start', $selectedEdition->year_start) }}">
                    </label>
                    <label>
                        <div class="law-meta">Year end</div>
                        <input type="number" name="year_end" value="{{ old('year_end', $selectedEdition->year_end) }}">
                    </label>
                    <label>
                        <div class="law-meta">Status</div>
                        <select name="status">
                            <option value="draft" @selected(old('status', $selectedEdition->status) === 'draft')>Draft</option>
                            <option value="published" @selected(old('status', $selectedEdition->status) === 'published')>Published</option>
                        </select>
                    </label>
                    @if ($selectedEdition->is_active)
                        <p class="law-meta">This is the active edition.</p>
                    @else
                        <button type="submit" name="set_active" value="1">Save and set as active</button>
                    @endif
                    <button type="submit">Save edition</button>
                </form>

                @if (! $selectedEdition->is_active)
                    <form action="{{ route('admin.editions.destroy', $selectedEdition) }}" method="post" class="stack-top" data-confirm-message="Delete this edition? This only works for empty editions.">
                        @csrf
                        @method('delete')
                        <button type="submit" class="button-danger">Delete edition</button>
                    </form>
                @endif

                <div class="stack-top">
                    <details class="card collapse-card">
                        <summary class="collapse-summary">
                            <h3>Edition feature overrides</h3>
                            <p class="law-meta">{{ $editionFeatureOverrides }} override{{ $editionFeatureOverrides === 1 ? '' : 's' }} | {{ $editionFeaturesEnabled }} enabled effective</p>
                        </summary>
                        <div class="collapse-body">
                            <p class="law-meta">Edition rules win over global rules. Choose inherit to use the global public setting for this edition.</p>
                            <p class="law-meta"><a class="result-link" href="{{ route('admin.public-features.index', ['edition' => $selectedEdition->id]) }}">Manage global public feature visibility</a></p>

                            <form action="{{ route('admin.editions.public-features.update-edition', $selectedEdition) }}" method="post" class="stack-form">
                                @csrf
                                @method('patch')

                                @foreach ($editionFeatureRows as $featureRow)
                                    @php
                                        $globalStateLabel = $featureRow['global_state'] === null
                                            ? 'Default ('.($featureRow['default_state'] ? 'enabled' : 'disabled').')'
                                            : ($featureRow['global_state'] ? 'Enabled' : 'Disabled');
                                    @endphp
                                    <article class="card surface-note">
                                        <div>
                                            <strong>{{ $featureRow['label'] }}</strong>
                                            <p class="law-meta">{{ $featureRow['description'] }}</p>
                                            <p class="law-meta">Global state: {{ $globalStateLabel }}</p>
                                            <p class="law-meta">
                                                Effective public state for this edition: {{ $featureRow['effective_state'] ? 'Enabled' : 'Disabled' }}
                                                @if ($featureRow['effective_redirect_url'])
                                                    | Redirects to {{ $featureRow['effective_redirect_url'] }}
                                                @endif
                                            </p>
                                        </div>
                                        <select name="features[{{ $featureRow['key'] }}]">
                                            <option value="inherit" @selected($featureRow['edition_state'] === null)>Inherit global</option>
                                            <option value="enabled" @selected($featureRow['edition_state'] === true)>Enabled</option>
                                            <option value="disabled" @selected($featureRow['edition_state'] === false)>Disabled</option>
                                            @if ($featureRow['supports_redirect'])
                                                <option value="redirect" @selected($featureRow['edition_state'] === true && filled($featureRow['edition_redirect_url']))>Redirect</option>
                                            @endif
                                        </select>
                                        @if ($featureRow['supports_redirect'])
                                            <label>
                                                <div class="law-meta">Redirect path</div>
                                                <input
                                                    type="text"
                                                    name="redirect_urls[{{ $featureRow['key'] }}]"
                                                    value="{{ old('redirect_urls.'.$featureRow['key'], $featureRow['edition_redirect_url']) }}"
                                                    placeholder="/perubahan-peraturan-permainan"
                                                >
                                                <p class="law-meta">Use an internal public path. Leave empty unless the selected state is Redirect.</p>
                                            </label>
                                        @endif
                                    </article>
                                @endforeach

                                <button type="submit">Save edition feature overrides</button>
                            </form>
                        </div>
                    </details>
                </div>
            @else
                <p class="empty-state">No edition selected yet.</p>
            @endif
        </div>
    </details>
@endsection
