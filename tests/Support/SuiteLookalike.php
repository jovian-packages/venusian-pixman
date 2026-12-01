<?php

namespace Jovian\Rendering\Pixman\Tests\Support;

use Surface\NutsAndBolts\FormatSpec;

/** An object with the fields of pixel memory that is not PixelMemory. */
class SuiteLookalike
{
    public function __construct(
        public readonly int $address,
        public readonly int $width,
        public readonly int $height,
        public readonly int $stride,
        public readonly FormatSpec $format,
        public readonly object $owner,
    ) {}
}
