<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            [
                'title' => 'Life is Hard White',
                'handle' => 'life-is-hard-white',
                'price' => 30,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://placehold.co/800x1000/111111/FFFFFF?text=Life+is+Hard+White+1',
                    'https://placehold.co/800x1000/111111/FFFFFF?text=Life+is+Hard+White+2',
                ],
                'description' => 'White slub tee with a ribbed crew neck. Graphic across the chest: HARVARD scratched down to HARD under a hand-written Life Is, over a crest and two worn-out characters.',
                'collection' => 'tees',
            ],
            [
                'title' => 'Life is Hard Black',
                'handle' => 'life-is-hard-black',
                'price' => 30,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://placehold.co/800x1000/222222/FFFFFF?text=Life+is+Hard+Black+1',
                    'https://placehold.co/800x1000/222222/FFFFFF?text=Life+is+Hard+Black+2',
                ],
                'description' => 'Black slub tee with a ribbed crew neck. Graphic across the chest: HARVARD scratched down to HARD under a hand-written Life Is, over a crest and two worn-out characters.',
                'collection' => 'tees',
            ],
            [
                'title' => 'HD Shorts Black',
                'handle' => 'hd-shorts-black',
                'price' => 38,
                'sizes' => ['S', 'M', 'L'],
                'images' => [
                    'https://placehold.co/800x1000/2b2b2b/FFFFFF?text=HD+Shorts+Black+1',
                    'https://placehold.co/800x1000/2b2b2b/FFFFFF?text=HD+Shorts+Black+2',
                ],
                'description' => 'High definition twill cotton built with no outseam, shaped instead by curved side panels, and eight pockets in total. Tonal butterfly embroidery at the thigh.',
                'collection' => 'bottoms',
            ],
            [
                'title' => 'HD Shorts Khaki',
                'handle' => 'hd-shorts-khaki',
                'price' => 38,
                'sizes' => ['S', 'M', 'L'],
                'images' => [
                    'https://placehold.co/800x1000/8a7a5c/FFFFFF?text=HD+Shorts+Khaki+1',
                    'https://placehold.co/800x1000/8a7a5c/FFFFFF?text=HD+Shorts+Khaki+2',
                ],
                'description' => 'High definition twill cotton built with no outseam, shaped instead by curved side panels, and eight pockets in total. Tonal butterfly embroidery at the thigh.',
                'collection' => 'bottoms',
            ],
            [
                'title' => 'Smoker Flannel',
                'handle' => 'smoker-flannel',
                'price' => 42,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://placehold.co/800x1000/1c1c1c/FFFFFF?text=Smoker+Flannel+1',
                    'https://placehold.co/800x1000/1c1c1c/FFFFFF?text=Smoker+Flannel+2',
                ],
                'description' => 'Shadow plaid in black and grey, printed with a soldier smoking through wartime across the back and sleeves. Fireman clasps run down the chest, over a custom kbach yoke panel at the back.',
                'collection' => 'flannels',
            ],
            [
                'title' => 'Static Flannel',
                'handle' => 'static-flannel',
                'price' => 42,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://placehold.co/800x1000/7a2b2b/FFFFFF?text=Static+Flannel+1',
                    'https://placehold.co/800x1000/7a2b2b/FFFFFF?text=Static+Flannel+2',
                ],
                'description' => 'Heavyweight shadow plaid in rust and faded blue, named for the Apsara embroidered at the chest pocket. Cut boxy with a dropped shoulder and a custom kbach yoke panel across the back.',
                'collection' => 'flannels',
            ],
            [
                'title' => 'Mute Denim',
                'handle' => 'mute-denim',
                'price' => 50,
                'sizes' => ['S', 'M', 'L'],
                'images' => [
                    'https://placehold.co/800x1000/5a5f4a/FFFFFF?text=Mute+Denim+1',
                    'https://placehold.co/800x1000/5a5f4a/FFFFFF?text=Mute+Denim+2',
                ],
                'description' => 'Named for the denim Kurt Cobain wore, with an H for where we are from. Every pair is repaired by hand in mismatched thread, down to the heel bite, patched in the same denim it is cut from.',
                'collection' => 'bottoms',
            ],
            [
                'title' => 'SHUT.UP Studded Belt - Cowhide',
                'handle' => 'shutup-studded-belt-cowhide',
                'price' => 40,
                'sizes' => ['28-33', '33-38'],
                'images' => [
                    'https://placehold.co/800x1000/6b4a2f/FFFFFF?text=Studded+Belt+Cowhide+1',
                    'https://placehold.co/800x1000/6b4a2f/FFFFFF?text=Studded+Belt+Cowhide+2',
                ],
                'description' => 'Genuine hair-on cowhide, studded after the vintage belts it takes from, with SHUT.UP detailing through the tail. Every hide marks differently, so no two pieces are the same.',
                'collection' => 'accessories',
            ],
            [
                'title' => 'SHUT.UP Studded Belt - Black',
                'handle' => 'shutup-studded-belt-black',
                'price' => 40,
                'sizes' => ['28-33', '33-38'],
                'images' => [
                    'https://placehold.co/800x1000/111111/FFFFFF?text=Studded+Belt+Black+1',
                    'https://placehold.co/800x1000/111111/FFFFFF?text=Studded+Belt+Black+2',
                ],
                'description' => 'Genuine leather set with studded SHUT.UP detailing, built after the vintage studded belts it takes from. Finished with a metal buckle and burnished edges.',
                'collection' => 'accessories',
            ],
        ];

        foreach ($products as $index => $data) {
            $product = Product::updateOrCreate(
                ['handle' => $data['handle']],
                [
                    'title' => $data['title'],
                    'price' => $data['price'],
                    'available' => true,
                    'stock' => $data['stock'] ?? 50,
                    'sizes' => $data['sizes'],
                    'images' => $data['images'],
                    'description' => $data['description'],
                    'collection' => $data['collection'],
                    'sort_order' => $index,
                ]
            );

            // Spread the stock over the sizes, once; a re-seed keeps any per-size edits.
            if (! $product->sizeStocks()->exists()) {
                $perSize = intdiv((int) $product->stock, max(1, count($data['sizes'])));
                $product->replaceSizeStocks(array_fill_keys($data['sizes'], $perSize));
            }
        }
    }
}
