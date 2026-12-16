<?php

declare(strict_types=1);

/*
 * Defaults for the codes made through the QrCode facade, the container and
 * <x-qrcode::code>: each can still be changed per code. Out of the box,
 * they're simplesoftwareio/simple-qrcode's.
 */
return [

    // svg, png, webp or eps.
    'format' => env('QRCODE_FORMAT', 'svg'),

    // In pixels.
    'size' => 100,

    // The quiet zone around the code, in modules. Scanners like 4.
    'margin' => 0,

    // L, M, Q or H, or null: L, and H for codes with a logo.
    'error_correction' => null,

    // What draws PNG and WebP: auto (imagick when it's loaded, GD
    // otherwise), imagick or gd.
    'image_backend' => env('QRCODE_IMAGE_BACKEND', 'auto'),

];
