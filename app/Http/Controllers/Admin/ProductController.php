<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ReadsListFilters;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductHandleRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    use ReadsListFilters;

    public function index(Request $request): View
    {
        $availability = $this->choice($request, 'availability', ['in_stock', 'sold_out']);
        $q = $this->searchTerm($request);

        $products = Product::with('sizeStocks')
            ->withAvailability($availability)
            ->search($q)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', compact('products', 'availability', 'q'));
    }

    public function create(): View
    {
        $product = new Product;
        $collections = $this->collectionOptions();

        return view('admin.products.create', compact('product', 'collections'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);

        $request->validate([
            'new_images' => ['required', 'array', 'min:1'],
            'new_images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ]);

        $data['images'] = $this->storeUploadedImages($request);

        $sizeStocks = $this->resolveSizeStocks($data, null);
        unset($data['size_stocks']);

        try {
            DB::transaction(function () use ($data, $sizeStocks) {
                $product = Product::create($data);
                $this->saveSizeStocks($product, $sizeStocks);
            });
        } catch (\Throwable $e) {
            $this->deleteStoredFiles($data['images']);

            throw $e;
        }

        return redirect()->route('admin.products.index')->with('status', 'Product created.');
    }

    public function edit(Product $product): View
    {
        $collections = $this->collectionOptions();

        return view('admin.products.edit', compact('product', 'collections'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validateData($request, $product);

        $request->validate([
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['string'],
            'new_images' => ['nullable', 'array'],
            'new_images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
        ]);

        $toRemove = $request->input('remove_images', []);

        $remaining = collect($product->images ?? [])
            ->reject(fn ($image) => in_array($image, $toRemove, true))
            ->values()
            ->all();

        // Validate before storing anything, so a failure leaves no orphaned files.
        if (empty($remaining) && ! $request->hasFile('new_images')) {
            throw ValidationException::withMessages([
                'new_images' => 'A product must have at least one image.',
            ]);
        }

        $newImages = $this->storeUploadedImages($request);

        $data['images'] = array_merge($remaining, $newImages);

        // Only ever delete files that actually belonged to this product, so a
        // crafted remove_images[] value can't be used to delete arbitrary
        // files on the public disk.
        $deletable = array_intersect($toRemove, $product->images ?? []);

        $oldHandle = $product->handle;

        try {
            $saved = DB::transaction(function () use ($product, $data, $oldHandle) {
                // Lock the product row first, like checkout does, so an admin edit
                // can't interleave with an order being placed.
                $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

                // Sizes left without a quantity keep their stock. Read it only now,
                // under the lock: a value read earlier could miss a sale made since
                // and put those units back on the shelf.
                $sizeStocks = $this->resolveSizeStocks($data, $locked->lockSizeStocks());
                unset($data['size_stocks']);

                if (! $product->update($data)) {
                    return false;
                }

                $this->saveSizeStocks($product, $sizeStocks);

                $this->syncHandleRedirects($product, $oldHandle);

                return true;
            });
        } catch (\Throwable $e) {
            $this->deleteStoredFiles($newImages);

            throw $e;
        }

        if (! $saved) {
            $this->deleteStoredFiles($newImages);

            return back()->withInput()->with('error', 'The product could not be saved.');
        }

        // Delete only after the DB update succeeds, so a failure never loses images.
        foreach ($deletable as $image) {
            if (! Product::isExternalUrl($image) && Storage::disk('public')->exists($image)) {
                Storage::disk('public')->delete($image);
            }
        }

        return redirect()->route('admin.products.index')->with('status', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $images = $product->images ?? [];

        $product->delete();

        foreach ($images as $image) {
            if (! Product::isExternalUrl($image) && Storage::disk('public')->exists($image)) {
                Storage::disk('public')->delete($image);
            }
        }

        return redirect()->route('admin.products.index')->with('status', 'Product deleted.');
    }

    /**
     * Write the per-size stock from the form and keep products.stock as the total.
     *
     * @param  array<string, int>  $sizeStocks
     */
    private function saveSizeStocks(Product $product, array $sizeStocks): void
    {
        $product->replaceSizeStocks($sizeStocks, auth()->id());
    }

    /**
     * On create the stock is split evenly over sizes that were given no quantity.
     * (On update the existing size rows are used as the default; see validateData().)
     */
    private function resolveSizeStocks(array &$data, ?Product $product): array
    {
        $map = [];
        $missing = [];
        $existing = $product ? $product->sizeStocks->pluck('stock', 'size') : collect();

        foreach ($data['sizes'] as $size) {
            $given = $data['size_stocks'][$size] ?? null;

            if ($given !== null) {
                $map[$size] = $given;
            } elseif ($existing->has($size)) {
                $map[$size] = (int) $existing[$size];
            } else {
                $map[$size] = null;
                $missing[] = $size;
            }
        }

        // New sizes with no quantity share the "stock" field between them.
        if ($missing) {
            $base = intdiv((int) $data['stock'], count($missing));
            $extra = (int) $data['stock'] % count($missing);
            foreach ($missing as $i => $size) {
                $map[$size] = $base + ($i < $extra ? 1 : 0);
            }
        }

        $data['size_stocks'] = $map;

        return $map;
    }

    /**
     * After a rename, keep the old handle pointing at the product. If the
     * product takes one of its own old handles back, that redirect is retired.
     */
    private function syncHandleRedirects(Product $product, string $oldHandle): void
    {
        if ($product->handle === $oldHandle) {
            return;
        }

        $product->handleRedirects()->where('handle', $product->handle)->delete();

        ProductHandleRedirect::updateOrCreate(
            ['handle' => $oldHandle],
            ['product_id' => $product->id]
        );
    }

    /**
     * Remove files we just stored when the database write that was meant to
     * reference them failed, so they aren't left orphaned on disk.
     *
     * @param  array<int, string>  $paths
     */
    private function deleteStoredFiles(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * @return array<int, string> storage paths of the newly stored files
     */
    private function storeUploadedImages(Request $request): array
    {
        return collect($request->file('new_images', []))
            ->filter()
            ->map(fn ($file) => $file->store('products', 'public'))
            ->values()
            ->all();
    }

    private function validateData(Request $request, ?Product $product = null): array
    {
        // Slug first, so uniqueness is checked against the value actually stored.
        $request->merge([
            'handle' => Str::slug((string) ($request->input('handle') ?: $request->input('title', ''))),
        ]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'handle' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'handle')->ignore($product?->id),
                // Another product's old address is still in use as a redirect.
                function (string $attribute, mixed $value, \Closure $fail) use ($product) {
                    $taken = ProductHandleRedirect::where('handle', $value)
                        ->when($product, fn ($q) => $q->where('product_id', '!=', $product->id))
                        ->exists();

                    if ($taken) {
                        $fail('That handle is the old address of another product and still redirects to it.');
                    }
                },
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'sizes' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'collection' => ['nullable', 'string', Rule::in($this->collectionOptions())],
            'available' => ['sometimes', 'boolean'],
        ]);

        // "S, M:3, L:0": each size may carry its own stock after a colon.
        $sizes = [];
        $stocks = [];
        foreach (explode(',', $validated['sizes']) as $token) {
            [$name, $qty] = array_pad(explode(':', $token, 2), 2, null);
            $name = trim($name);
            if ($name === '') {
                continue;
            }

            if (mb_strlen($name) > 20) {
                throw ValidationException::withMessages(['sizes' => "The size \"{$name}\" is too long (20 characters at most)."]);
            }

            if ($qty !== null) {
                if (! ctype_digit(trim($qty)) || (int) trim($qty) > 1000000) {
                    throw ValidationException::withMessages(['sizes' => "Stock for size {$name} must be a whole number, like {$name}:5."]);
                }
                $stocks[$name] = (int) trim($qty);
            }

            $sizes[$name] = $name;
        }

        if ($sizes === []) {
            throw ValidationException::withMessages(['sizes' => 'Add at least one size.']);
        }

        $validated['sizes'] = array_values($sizes);
        $validated['size_stocks'] = $stocks;

        $validated['sort_order'] = $validated['sort_order'] ?? ($product?->sort_order ?? 0);
        $validated['available'] = $request->boolean('available');
        $validated['description'] = $validated['description'] ?? '';

        return $validated;
    }

    private function collectionOptions(): array
    {
        return Product::whereNotNull('collection')
            ->where('collection', '!=', '')
            ->distinct()
            ->orderBy('collection')
            ->pluck('collection')
            ->all();
    }
}
