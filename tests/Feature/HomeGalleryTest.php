<?php

use Illuminate\Support\Facades\File;

test('home gallery falls back to the hero photo when the gallery folder has no images', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeText('Suasana Soho Coffee')
        ->assertSee('aria-label="Foto suasana Soho Coffee"', false)
        ->assertDontSee('aria-label="Foto berikutnya"', false);
});

test('home gallery shows every image placed in the gallery folder with carousel controls', function () {
    $directory = public_path('asset/galeri');
    $photos = ['zz-test-bar.jpg', 'zz-test-teras_depan.png'];

    foreach ($photos as $photo) {
        File::put("{$directory}/{$photo}", 'image');
    }

    try {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(asset('asset/galeri/zz-test-bar.jpg'), false)
            ->assertSee(asset('asset/galeri/zz-test-teras_depan.png'), false)
            ->assertSee('Suasana Soho Coffee &amp; Eatery: zz test teras depan', false)
            ->assertSee('aria-label="Foto berikutnya"', false);
    } finally {
        foreach ($photos as $photo) {
            File::delete("{$directory}/{$photo}");
        }
    }
});
