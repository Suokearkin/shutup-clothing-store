{{-- Props: $action, $placeholder, $q, $filterName, $filterValue, $filterLabel, $filterOptions (value => label) --}}
<form method="GET" action="{{ $action }}" class="flex flex-wrap items-end gap-3 mb-6" role="search">
    <div>
        <label for="filter-q" class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Search</label>
        <input id="filter-q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="{{ $placeholder }}"
               class="border border-[#ddd] px-3 py-2 text-[13px] w-[260px] outline-none focus:border-[#111]">
    </div>
    <div>
        <label for="filter-{{ $filterName }}" class="block text-[10px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">{{ $filterLabel }}</label>
        <select id="filter-{{ $filterName }}" name="{{ $filterName }}" class="border border-[#ddd] px-3 py-2 text-[13px] outline-none focus:border-[#111]">
            <option value="">All</option>
            @foreach ($filterOptions as $value => $label)
                <option value="{{ $value }}" @selected($filterValue === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <button type="submit" class="bg-[#111] text-white text-[11px] uppercase tracking-[0.1em] px-4 py-2 hover:opacity-80 transition-opacity">Filter</button>
    @if ($q !== '' || $filterValue)
        <a href="{{ $action }}" class="text-[11px] uppercase tracking-[0.1em] underline underline-offset-4 py-2">Clear</a>
    @endif
</form>
