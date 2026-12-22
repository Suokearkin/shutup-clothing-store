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

        $products = Product::withAvailability($availability)
            ->search($q)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', compact('products', 'availability', 'q'));
    }

    public function create(): View
    {
        $product = new Product();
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

        try {
            Product::create($data);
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
                if (! $product->update($data)) {
                    return false;
                }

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
            'stock' => ['required', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'sizes' => ['required', 'string'],
            'description' => ['nullable', 'string'],
            'collection' => ['nullable', 'string', Rule::in($this->collectionOptions())],
            'available' => ['sometimes', 'boolean'],
        ]);

        $validated['sizes'] = collect(explode(',', $validated['sizes']))
            ->map(fn ($size) => trim($size))
            ->filter()
            ->values()
            ->all();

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
