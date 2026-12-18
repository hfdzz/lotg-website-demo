@extends('layouts.app')

@section('title', $law ? 'Admin | Edit Law '.$law->law_number : 'Admin | Create Law')

@section('content')
    <a class="back-link" href="{{ route('admin.laws.index', ['edition' => $selectedEdition]) }}">Back to admin laws</a>

    <section class="hero">
        <p class="eyebrow">{{ $selectedEdition->category->label() }} · {{ $selectedEdition->name }}</p>
        <h1>{{ $law ? 'Edit law '.$law->law_number : 'Create whole law' }}</h1>
        @if ($law)
            <p><a class="result-link" href="{{ route('admin.laws.edit', ['edition' => $selectedEdition, 'law' => $law]) }}">Publication and advanced settings</a></p>
        @endif
    </section>

    @if (session('status'))
        <div class="card surface-note flash-message flash-message-success" role="status">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="flash-message-error" role="alert">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <noscript><p>Enable JavaScript to edit the full law on this page.</p></noscript>

    <form class="stack-form" method="post" enctype="multipart/form-data" data-whole-law-editor
        data-live="{{ $live ? 'true' : 'false' }}"
        action="{{ $law ? route('admin.laws.save-whole', ['edition' => $selectedEdition, 'law' => $law]) : route('admin.laws.store-whole', ['edition' => $selectedEdition]) }}">
        @csrf
        @if ($law)
            @method('patch')
        @endif
        <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
        <input type="hidden" name="save_action" value="{{ $live ? 'live' : 'draft' }}">
        <input type="hidden" name="outline" value="{{ old('outline', json_encode($outline, JSON_THROW_ON_ERROR)) }}">
        <input type="hidden" data-whole-law-baseline value="{{ json_encode($outline, JSON_THROW_ON_ERROR) }}">
        <input type="hidden" data-law-media-library value="{{ $availableMedia->toJson(JSON_THROW_ON_ERROR) }}">
        <input type="hidden" data-law-attached-media value="{{ $attachedMedia->toJson(JSON_THROW_ON_ERROR) }}">

        <details class="card collapse-card" @if(!$law || $errors->any()) open @endif>
            <summary class="collapse-summary"><h2>Law details</h2></summary>
            <div class="collapse-body stack-form">
                @include('admin.partials.law-fields', ['wholeLaw' => true])
            </div>
        </details>

        <details class="card collapse-card">
            <summary class="collapse-summary"><h2>Paste from ChatGPT</h2></summary>
            <div class="collapse-body stack-form">
                <p>Copy the prompt into ChatGPT with your source or amendment. Paste the returned JSON to load the proposed edits.</p>
                <div><button type="button" class="button-secondary" data-law-copy-prompt>Copy ChatGPT prompt</button></div>
                <label>
                    <span class="law-meta">ChatGPT JSON</span>
                    <textarea rows="6" data-law-paste spellcheck="false"></textarea>
                </label>
                <div><button type="button" data-law-import>Load into editor</button></div>
                <p role="status" data-law-import-status></p>
            </div>
        </details>

        <section class="whole-law-layout">
            <aside class="card stack-form whole-law-sidebar">
                <h2>Outline</h2>
                <nav aria-label="Law outline" data-law-outline></nav>
                <div class="stack-form whole-law-insert">
                    <label>
                        <span class="law-meta">Block type</span>
                        <select data-law-add-type>
                            <option value="section">Section</option>
                            <option value="rich_text">Text</option>
                            <option value="image">Images</option>
                            <option value="video_group">Videos</option>
                            <option value="resource_list">Resources</option>
                        </select>
                    </label>
                    <div class="whole-law-actions">
                        <button type="button" class="button-secondary" data-law-add>Add at top level</button>
                        <button type="button" class="button-secondary" data-law-add-child hidden>Add inside section</button>
                    </div>
                </div>
            </aside>
            <div class="card stack-form whole-law-content">
                <p class="law-meta whole-law-path" data-law-path hidden></p>
                <h2 tabindex="-1" data-law-block-title>Content</h2>
                <p data-law-empty>Add a section or load a draft from ChatGPT.</p>
                <div class="stack-form" data-law-block-fields hidden>
                    <div class="whole-law-actions">
                        <button type="button" class="button-secondary" data-law-move="-1">Move up</button>
                        <button type="button" class="button-secondary" data-law-move="1">Move down</button>
                        <button type="button" class="button-danger" data-law-remove>Remove block</button>
                    </div>
                    <label>
                        <span class="law-meta">Nest under</span>
                        <select data-law-parent></select>
                    </label>
                    <section class="stack-form whole-law-media" data-law-media-panel hidden>
                        <h3 tabindex="-1" data-law-media-heading>Attachments</h3>
                        <ol class="whole-law-media-list" data-law-media-list></ol>
                        <p class="nav-meta" data-law-media-empty>No attachments yet.</p>
                        <div class="whole-law-media-library" data-law-media-picker>
                            <label>
                                <span class="law-meta">Media library</span>
                                <select data-law-media-select></select>
                            </label>
                            <button type="button" class="button-secondary" data-law-media-attach>Attach</button>
                        </div>
                        <div class="whole-law-actions">
                            <button type="button" class="button-secondary" data-law-media-upload>Choose files</button>
                            <button type="button" class="button-secondary" data-law-media-link>Add link</button>
                        </div>
                        <input type="file" data-law-media-file multiple hidden>
                        <p class="nav-meta" data-law-media-status role="status" hidden></p>
                    </section>
                    <div class="whole-law-languages">
                        @foreach ($languages as $code => $label)
                            <fieldset class="stack-form">
                                <legend>{{ $label }}</legend>
                                <label>
                                    <span class="law-meta">Title</span>
                                    <input type="text" maxlength="255" data-law-field="{{ $code }}_title">
                                </label>
                                <label>
                                    <span class="law-meta" data-law-body-label="{{ $code }}">Body (Markdown)</span>
                                    <textarea rows="9" data-law-field="{{ $code }}_body"></textarea>
                                </label>
                            </fieldset>
                        @endforeach
                    </div>
                    <p data-law-block-settings hidden><a class="result-link" target="_blank" rel="noopener" data-law-block-link>Advanced block settings</a></p>
                </div>
            </div>
        </section>

        <template data-law-media-template>
            <li class="whole-law-media-item">
                <div class="whole-law-media-summary">
                    <img alt="" data-law-media-image hidden>
                    <div>
                        <strong data-law-media-name></strong>
                        <p class="nav-meta" data-law-media-kind></p>
                    </div>
                </div>
                <div class="whole-law-actions">
                    <button type="button" class="button-secondary" data-law-media-up>Move up</button>
                    <button type="button" class="button-secondary" data-law-media-down>Move down</button>
                    <button type="button" class="button-secondary" data-law-media-reselect hidden>Choose file</button>
                    <button type="button" class="button-danger" data-law-media-remove>Remove</button>
                </div>
                <label data-law-media-url-field hidden>
                    <span class="law-meta" data-law-media-url-label>URL</span>
                    <input type="text" inputmode="url" placeholder="https://" maxlength="255" data-law-media-url>
                </label>
                <details data-law-media-metadata hidden>
                    <summary>Caption and credit</summary>
                    <div class="whole-law-media-fields">
                        <label><span class="law-meta">Caption</span><input type="text" maxlength="500" data-law-media-caption></label>
                        <label><span class="law-meta">Credit</span><input type="text" maxlength="255" data-law-media-credit></label>
                    </div>
                </details>
            </li>
        </template>

        <section class="card stack-form">
            @if ($live)
                <p>This law is public. Applying changes here updates the published law immediately.</p>
            @endif
            <div class="whole-law-actions">
                <button type="button" class="button-secondary" data-law-preview>Preview law</button>
                <button type="submit" data-law-save disabled>{{ $live ? 'Apply to published law' : 'Save law draft' }}</button>
            </div>
            <div class="whole-law-preview" data-law-preview-content hidden aria-live="polite"></div>
        </section>
    </form>
@endsection
