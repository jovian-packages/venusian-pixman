<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Contracts\Engines\Frame;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Painter;

/*
| What the tests share: a frame of the suite's engine with a 10 x 10 square at (20, 20) in a color whose red and blue
| differ, and one pixel read at its address by pixman.
*/

/** Red 1, green 0, blue 0.25, opaque: premultiplied 8-bit red 255, blue 64. */
function color(): Color
{
    return new Color(1.0, 0.0, 0.25);
}

/** A list with the square, from the recorder the application gives. */
function square(): DrawList
{
    $recorder = app('graphics.recorders')->driver();
    $root = $recorder->group()->add($recorder->record(
        fn (Painter $p) => $p->fill($p->path()->moveTo(20, 20)->lineTo(30, 20)->lineTo(30, 30)->lineTo(20, 30)->close(), color()),
    ));

    return $recorder->list($root);
}

/** A new 100 x 100 frame of the engine named $engine. */
function frame(string $engine = 'suite'): Frame
{
    return Gfx::engine($engine)->frame(new OffscreenSurface(100, 100));
}

/**
 * A request for $frame with the square, accepting pixel memory in $formats.
 *
 * @param list<\Surface\NutsAndBolts\FormatSpec> $formats
 */
function request(Frame $frame, array $formats, array $accepts = [PixelMemory::class]): FrameRequest
{
    return new FrameRequest($frame, [square()], $accepts, $formats);
}

/**
 * The four bytes of one pixel, in the order they are in memory, read by pixman through a 1 x 1 image over that
 * pixel's address.
 *
 * @return list<int>
 */
function bytesAt(PixelMemory $memory, int $x, int $y): array
{
    $pixel = pixman_image_create_bits_no_clear(PIXMAN_a8r8g8b8, 1, 1, $memory->address + $y * $memory->stride + $x * 4, 4);

    return array_map(ord(...), str_split(pixman_image_get_data($pixel, true)));
}
