<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Produkte haben eine Liste von Größen mit Preis statt der festen Felder
 * size, price, size2 und price2.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('menus')->pluck('products', 'id') as $id => $products) {
            $converted = array_map($this->convert(...), (array) json_decode((string) $products, true));
            DB::table('menus')->where('id', $id)->update(['products' => json_encode($converted)]);
        }
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    private function convert(array $product): array
    {
        if (isset($product['sizes'])) {
            return $product;
        }

        $sizes = [];

        foreach (['size' => 'price', 'size2' => 'price2'] as $size => $price) {
            if (isset($product[$price])) {
                $sizes[] = array_filter(['size' => $product[$size] ?? null, 'price' => $product[$price]], fn ($value) => $value !== null);
            }
        }

        return [
            'name' => $product['name'],
            'sizes' => $sizes,
            ...array_intersect_key($product, ['special' => true, 'disabled' => true]),
        ];
    }
};
