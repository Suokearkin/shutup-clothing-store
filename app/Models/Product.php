<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'handle',
        'price',
        'available',
        'stock',
        'sizes',
        'images',
        'description',
        'collection',
        'sort_order',
    ];

    protected $casts = [
        'sizes' => 'array',
        'images' => 'array',
        'available' => 'boolean',
        'price' => 'decimal:2',
        'stock' => 'integer',
    ];

    /**
     * Products shown in the storefront, in display order.
     */
    public function scopeStorefront(Builder $query): Builder
    {
        return $query->where('available', true)->orderBy('sort_order');
    }

    /**
     * @param  string|null  $availability  'in_stock' or 'sold_out' (stock based, like isSoldOut()); anything else = all
     */
    public function scopeWithAvailability(Builder $query, ?string $availability): Builder
    {
        return match ($availability) {
            'in_stock' => $query->where('stock', '>', 0),
            'sold_out' => $query->where('stock', '<=', 0),
            default => $query,
        };
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        $like = Like::contains($term);

        return $query->where(function (Builder $q) use ($like) {
            $q->whereRaw("title like ? escape '!'", [$like])
                ->orWhereRaw("handle like ? escape '!'", [$like]);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'handle';
    }

    public function sizeStocks(): HasMany
    {
        return $this->hasMany(ProductSizeStock::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function hasSizes(): bool
    {
        return ! empty($this->sizes);
    }

    /**
     * Whether stock is tracked per size. A product with sizes but no per-size
     * rows (not set up yet) still shares one pool, products.stock, across sizes.
     */
    public function usesSizeStock(): bool
    {
        return $this->hasSizes() && $this->sizeStocks->isNotEmpty();
    }

    /**
     * Units available of one size (or of the whole product when stock isn't per size).
     */
    public function stockFor(?string $size): int
    {
        if (! $this->usesSizeStock()) {
            return max(0, (int) $this->stock);
        }

        return max(0, (int) ($this->sizeStocks->firstWhere('size', $size)?->stock ?? 0));
    }

    /**
     * Re-read the size rows with a row lock. Call inside a transaction, after
     * locking this product's own row, before reading or changing stock.
     */
    public function lockSizeStocks(): static
    {
        $this->setRelation('sizeStocks', $this->sizeStocks()->lockForUpdate()->get());

        return $this;
    }

    /**
     * Add (or, with a negative $delta, remove) stock for a size, keep products.stock
     * equal to the total, and log it. Run inside a transaction after lockSizeStocks().
     */
    public function changeStock(?string $size, int $delta, string $reason, ?int $orderId = null, ?int $userId = null): void
    {
        if ($this->usesSizeStock()) {
            $row = $this->sizeStocks->firstWhere('size', $size);

            // A size that has since been removed from the product has nowhere to go back to.
            if (! $row) {
                return;
            }

            $row->update(['stock' => max(0, $row->stock + $delta)]);
            $this->update(['stock' => (int) $this->sizeStocks->sum('stock')]);
            $after = $row->stock;
        } else {
            $this->update(['stock' => max(0, $this->stock + $delta)]);
            $after = $this->stock;
        }

        StockMovement::create([
            'product_id' => $this->id,
            'size' => $size,
            'change' => $delta,
            'stock_after' => $after,
            'reason' => $reason,
            'order_id' => $orderId,
            'user_id' => $userId,
        ]);
    }

    /**
     * Set the stock of every size at once (the admin form). Sizes not in the map
     * are dropped; products.stock becomes the total. Each change is logged.
     *
     * @param  array<string, int>  $stocks  size => units, in display order
     */
    public function replaceSizeStocks(array $stocks, ?int $userId = null): void
    {
        $this->lockSizeStocks();
        $existing = $this->sizeStocks->keyBy('size');

        foreach ($existing as $size => $row) {
            if (! array_key_exists($size, $stocks)) {
                if ($row->stock > 0) {
                    $this->logMovement($size, -$row->stock, 0, StockMovement::ADMIN, $userId);
                }
                $row->delete();
            }
        }

        foreach ($stocks as $size => $units) {
            $size = (string) $size;
            $before = $existing->get($size)?->stock ?? 0;

            $this->sizeStocks()->updateOrCreate(['size' => $size], ['stock' => $units]);

            if ($units !== $before) {
                $this->logMovement($size, $units - $before, $units, StockMovement::ADMIN, $userId);
            }
        }

        $this->unsetRelation('sizeStocks');
        $this->update(['stock' => $stocks ? array_sum($stocks) : $this->stock]);
    }

    private function logMovement(?string $size, int $change, int $after, string $reason, ?int $userId): void
    {
        StockMovement::create([
            'product_id' => $this->id, 'size' => $size, 'change' => $change,
            'stock_after' => $after, 'reason' => $reason, 'user_id' => $userId,
        ]);
    }

    public function handleRedirects(): HasMany
    {
        return $this->hasMany(ProductHandleRedirect::class);
    }

    /**
     * Route binding by handle, falling back to a former handle so links and
     * forms that still use an old address keep working after a rename.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $product = parent::resolveRouteBinding($value, $field);

        if ($product === null && ($field === null || $field === 'handle')) {
            $product = ProductHandleRedirect::where('handle', $value)->first()?->product;
        }

        return $product;
    }

    /**
     * Products for a list of handles (current or former), keyed by the handle asked for.
     *
     * @param  iterable<int, string>  $handles
     * @return Collection<string, Product>
     */
    public static function byHandles(iterable $handles): Collection
    {
        $handles = collect($handles)->unique()->values();
        $found = static::whereIn('handle', $handles)->get()->keyBy('handle');

        $missing = $handles->reject(fn ($handle) => $found->has($handle));
        if ($missing->isNotEmpty()) {
            ProductHandleRedirect::with('product')->whereIn('handle', $missing)->get()
                ->each(function (ProductHandleRedirect $redirect) use ($found) {
                    if ($redirect->product) {
                        $found->put($redirect->handle, $redirect->product);
                    }
                });
        }

        return $found;
    }

    /**
     * Resolve one raw images[] entry into a renderable URL: an external CDN URL
     * is returned unchanged, anything else is treated as a local storage path.
     */
    public function imageUrl(string $value): string
    {
        if (static::isExternalUrl($value)) {
            return $value;
        }

        return Storage::url($value);
    }

    /**
     * All of this product's images, resolved to renderable URLs.
     *
     * @return array<int, string>
     */
    public function getResolvedImagesAttribute(): array
    {
        return collect($this->images ?? [])
            ->map(fn (string $value) => $this->imageUrl($value))
            ->all();
    }

    public static function isExternalUrl(string $value): bool
    {
        return Str::startsWith($value, ['http://', 'https://']);
    }

    /**
     * Out of stock, regardless of the "available" (shown in storefront) flag.
     */
    public function isSoldOut(): bool
    {
        return $this->stock <= 0;
    }

    /**
     * Shown in the storefront AND has stock to sell.
     */
    public function isPurchasable(): bool
    {
        return $this->available && ! $this->isSoldOut();
    }
}
