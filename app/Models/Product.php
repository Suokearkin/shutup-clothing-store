<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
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
