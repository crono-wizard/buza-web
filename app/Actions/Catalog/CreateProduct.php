<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Support\UniqueSlug;

/**
 * CAT-01: creates an ice cream type with a unique slug for the public site.
 */
class CreateProduct
{
    /**
     * @param  array<string, mixed>  $data  validated ProductRequest data
     */
    public function handle(array $data): Product
    {
        $product = new Product($data);
        $product->forceFill(['slug' => UniqueSlug::for(Product::class, $data['name'], 'producto')])->save();

        return $product;
    }
}
