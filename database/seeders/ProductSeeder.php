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
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/life-is-hard-white-1.jpg?v=1793819542',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/life-is-hard-white-2.jpg?v=1793819542',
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
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/life-is-hard-black-1.jpg?v=1793819541',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/life-is-hard-black-2.jpg?v=1793819541',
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
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/cargo-shorts-black-1.jpg?v=1793161668',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/cargo-shorts-black-2.jpg?v=1793161668',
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
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/cargo-shorts-khaki-1.jpg?v=1793161668',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/cargo-shorts-khaki-2.jpg?v=1793161668',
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
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/flannel-shirt-black-plaid-1.jpg?v=1793161668',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/flannel-shirt-black-plaid-2.jpg?v=1793161668',
                ],
                'description' => 'Shadow plaid in black and grey, printed with a soldier smoking through wartime across the back and sleeves. Fireman clasps run down the chest, over a custom kbach yoke panel at the back.',
                'collection' => 'flannels',
            ],
            [
                'title' => 'Apsara Flannel',
                'handle' => 'apsara-flannel',
                'price' => 42,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/flannel-shirt-red-plaid-1.jpg?v=1793161668',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/flannel-shirt-red-plaid-2.jpg?v=1793161668',
                ],
                'description' => 'Heavyweight shadow plaid in rust and faded blue, named for the Apsara embroidered at the chest pocket. Cut boxy with a dropped shoulder and a custom kbach yoke panel across the back.',
                'collection' => 'flannels',
            ],
            [
                'title' => 'Khobain Denim',
                'handle' => 'khobain-denim',
                'price' => 50,
                'sizes' => ['S', 'M', 'L'],
                'images' => [
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/distressed-denim-olive-wash-1.jpg?v=1793161640',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/distressed-denim-olive-wash-2.jpg?v=1793161641',
                ],
                'description' => 'Named for the denim Kurt Cobain wore, with an H for where we are from. Every pair is repaired by hand in mismatched thread, down to the heel bite, patched in the same denim it is cut from.',
                'collection' => 'bottoms',
            ],
            [
                'title' => 'PCMKR Studded Belt - Cowhide',
                'handle' => 'pcmkr-studded-belt-cowhide',
                'price' => 40,
                'sizes' => ['28-33', '33-38'],
                'images' => [
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/studded-belt-cowhide-4.jpg?v=1793161640',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/studded-belt-cowhide-5.jpg?v=1793161640',
                ],
                'description' => 'Genuine hair-on cowhide, studded after the vintage belts it takes from, with PEACEMAKER detailing through the tail. Every hide marks differently, so no two pieces are the same.',
                'collection' => 'accessories',
            ],
            [
                'title' => 'PCMKR Studded Belt - Black',
                'handle' => 'pcmkr-studded-belt-black',
                'price' => 40,
                'sizes' => ['28-33', '33-38'],
                'images' => [
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/studded-belt-black-4.jpg?v=1793161640',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/studded-belt-black-5.jpg?v=1793161640',
                ],
                'description' => 'Genuine leather set with studded PEACEMAKER detailing, built after the vintage studded belts it takes from. Finished with a metal buckle and burnished edges.',
                'collection' => 'accessories',
            ],
            [
                'title' => 'Motherland Zipup Chest Crest',
                'handle' => 'motherland-zipup-chest-crest',
                'price' => 55,
                'sizes' => ['S', 'M', 'L', 'XL'],
                'images' => [
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/division-aop-zip-hoodie-3.jpg?v=1793161640',
                    'https://cdn.shopify.com/s/files/1/0875/4679/0081/files/division-aop-zip-hoodie-2_12ac4138-9f8d-4d3c-82b8-063f66c74ae9.jpg?v=1793161640',
                ],
                'description' => 'A full-zip carrying original artwork by minothegenerator, printed edge to edge across the hood, body and sleeves with no repeat. 11 oz french terry with a brushed loopback interior.',
                'collection' => 'outerwear',
            ],
        ];

        foreach ($products as $index => $data) {
            Product::updateOrCreate(
                ['handle' => $data['handle']],
                [
                    'title' => $data['title'],
                    'price' => $data['price'],
                    'available' => true,
                    'sizes' => $data['sizes'],
                    'images' => $data['images'],
                    'description' => $data['description'],
                    'collection' => $data['collection'],
                    'sort_order' => $index,
                ]
            );
        }
    }
}
