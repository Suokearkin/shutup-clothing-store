<div class="max-w-[640px]">
    @if ($errors->any())
        <div class="bg-red-50 text-red-700 text-[13px] p-4 mb-6">
            <ul class="list-disc pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Title</label>
        <input type="text" name="title" value="{{ old('title', $product->title) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Handle (slug, leave blank to auto-generate from title)</label>
        <input type="text" name="handle" value="{{ old('handle', $product->handle) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Price</label>
        <input type="number" step="0.01" min="0" name="price" value="{{ old('price', $product->price) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Sizes (comma-separated, e.g. S, M, L, XL)</label>
        <input type="text" name="sizes" value="{{ old('sizes', is_array($product->sizes) ? implode(', ', $product->sizes) : '') }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Images (one URL per line)</label>
        <textarea name="images" rows="4" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">{{ old('images', is_array($product->images) ? implode("\n", $product->images) : '') }}</textarea>
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Collection</label>
        <select name="collection" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
            <option value="">— None —</option>
            @foreach ($collections as $collection)
                <option value="{{ $collection }}" {{ old('collection', $product->collection) === $collection ? 'selected' : '' }}>{{ $collection }}</option>
            @endforeach
        </select>
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Description</label>
        <textarea name="description" rows="4" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">{{ old('description', $product->description) }}</textarea>
    </div>

    <div class="mb-6">
        <label class="flex items-center gap-2 text-[13px]">
            <input type="checkbox" name="available" value="1" {{ old('available', $product->available ?? true) ? 'checked' : '' }}>
            Available (shown in storefront)
        </label>
    </div>

    <button type="submit" class="inline-block bg-[#111] text-white text-[11px] uppercase tracking-[0.1em] px-5 py-2.5 hover:opacity-80 transition-opacity">
        Save product
    </button>
</div>
