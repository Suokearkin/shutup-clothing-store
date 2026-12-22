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
        @if ($product->exists)
            <p class="text-[11px] text-[#8c8c8c] mt-1">If you change the handle, the old address keeps working: it redirects to the new one automatically.</p>
        @endif
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Price</label>
        <input type="number" step="0.01" min="0" name="price" value="{{ old('price', $product->price) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Starting stock</label>
        <input type="number" step="1" min="0" name="stock" value="{{ old('stock', $product->stock ?? 0) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
        <p class="text-[11px] text-[#8c8c8c] mt-1">Shared between sizes that have no quantity below. Once sizes have a quantity, the total is worked out from them.</p>
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Sort order (lower shows first)</label>
        <input type="number" step="1" min="0" name="sort_order" value="{{ old('sort_order', $product->sort_order ?? 0) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Sizes and stock per size, e.g. S:10, M:5, L:0</label>
        @php
            $sizesValue = is_array($product->sizes)
                ? collect($product->sizes)->map(fn ($size) => $product->usesSizeStock() ? $size.':'.$product->stockFor($size) : $size)->implode(', ')
                : '';
        @endphp
        <input type="text" name="sizes" value="{{ old('sizes', $sizesValue) }}" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
        <p class="text-[11px] text-[#8c8c8c] mt-1">A size with 0 shows as sold out; the others can still be bought. Leave off the number to use the starting stock.</p>
    </div>

    <div class="mb-4">
        <label class="block text-[11px] uppercase tracking-[0.1em] text-[#8c8c8c] mb-1">Images</label>

        @if ($product->exists && ! empty($product->images))
            <div class="grid grid-cols-4 gap-3 mb-3">
                @foreach ($product->images as $image)
                    <label class="relative block border border-[#ddd] cursor-pointer">
                        <img src="{{ $product->imageUrl($image) }}" alt="" class="w-full aspect-square object-cover">
                        <span class="absolute top-1 right-1 bg-white/90 rounded px-1 flex items-center gap-1 text-[10px] uppercase tracking-[0.05em]">
                            <input type="checkbox" name="remove_images[]" value="{{ $image }}">
                            Remove
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="text-[11px] text-[#8c8c8c] mb-2">Check an image above to remove it when you save.</p>
        @endif

        <input type="file" name="new_images[]" multiple accept="image/jpeg,image/png,image/webp" class="w-full border border-[#ddd] px-3 py-2 text-[13px]">
        <p class="text-[11px] text-[#8c8c8c] mt-1">
            {{ $product->exists ? 'Upload additional images (JPEG, PNG or WebP, max 4MB each).' : 'Upload at least one image (JPEG, PNG or WebP, max 4MB each).' }}
        </p>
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
