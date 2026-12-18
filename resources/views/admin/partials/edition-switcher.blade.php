<section class="card edition-switcher">
    <form action="{{ route('admin.editions.go') }}" method="get" class="stack-form">
        <input type="hidden" name="target" value="{{ $editionSwitcherTarget ?? 'laws' }}">
        <input type="hidden" name="category" value="{{ $selectedEdition->category->value }}">
        <label>
            <div class="law-meta">{{ $selectedEdition->category->label() }} working edition</div>
            <select name="edition" onchange="this.form.submit()">
                @foreach ($editions as $edition)
                    <option value="{{ $edition->id }}" @selected($selectedEdition->id === $edition->id)>{{ $edition->name }} · {{ $edition->is_active ? 'Active' : ucfirst($edition->status) }}</option>
                @endforeach
            </select>
        </label>
    </form>
</section>
