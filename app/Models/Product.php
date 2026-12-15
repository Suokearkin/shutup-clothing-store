<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'handle',
        'price',
        'available',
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
    ];

    public function getRouteKeyName(): string
    {
        return 'handle';
    }
}
