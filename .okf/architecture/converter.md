---
type: Module
title: Converter
description: The pixman layout converter - when it converts and when it passes on, the pixman formats of each layout with the bytes measured, the calls, and the image it keeps for a source frame.
resource: src/Middleware/
tags: [pixman, engines, middleware]
status: draft
generated: { by: claude-opus/5.5, at: 2026-11-30T22:47:57Z }
sources:
  - id: middleware
    resource: src/Middleware/
    title: PixmanLayoutConverter, PixmanConvertedFrame
  - id: header
    resource: ../../../php-io-extensions/pixman/lib/pixman/pixman/pixman.h
    title: pixman.h, pixman 0.46.4
  - id: ext
    resource: ../../../php-io-extensions/pixman/src/image.c
    title: ext-pixman's image bindings
---

# Pieces

| Class | What it is |
|---|---|
| `PixmanLayoutConverter` | topside's `DrawingMiddleware`, stage `CONVERSION`, takes and gives `PixelMemory`, `writes()` false (it answers with a frame of its own and never writes into the one it is handed); registered as `pixman` on topside's drawing kernel and bound once in the container, so every pipeline shares it; what it keeps is protected[^middleware] |
| `PixmanConvertedFrame` | the converter's frame for one source frame and one layout: an image pixman allocates, giving `PixelMemory` in that layout |

# What it does

After the rest of the pipeline answers, it passes the response on untouched, in this order, when: the response was dropped; the request asks for no layouts; the request is not answered in `PixelMemory` (a form listed before it in `$accepts` is given); the frame's `give(PixelMemory::class)` throws or answers an object that is not `PixelMemory`, checked before anything is read from it; the memory's stride is not a positive multiple of four or is shorter than a row, checked before pixman is handed it; the memory is already in a wanted layout; pixman has no format for the memory's layout or for any wanted one; or `pixman_image_create_bits_no_clear` will not make the source image (it throws or answers null; that one call is caught, and the composite and the kept image are not). Otherwise it converts into the first wanted layout pixman has a format for and answers with its own frame. It never throws for a lack or for a frame's fault, so the kernel never switches it off for one; the kernel's own check asks the same frame and judges it.

# Layouts and pixman formats

pixman's formats are 32-bit words in the host's byte order (`PIXMAN_FORMAT(32, type, a, r, g, b)`, pixman.h:1066-1072), and every one is premultiplied: its format types (pixman.h:1035-1046) have no unpremultiplied type, and its compositing has no division (`combine_over_u` is s + d·(1 − αs), pixman-combine32.c:190-215; "cr, cs, and cb are premultiplied colors", pixman-combine32.c:464-469).[^header]

| Layout | pixman format | Bytes of a red pixel, measured |
|---|---|---|
| `BGRA_PREMULTIPLIED` | `PIXMAN_a8r8g8b8` | 00 00 ff ff: B, G, R, A |
| `RGBA_PREMULTIPLIED` | `PIXMAN_a8b8g8r8` | ff 00 00 ff: R, G, B, A |
| `BGRA_STRAIGHT` | none | |
| `RGBA_STRAIGHT` | none | |

Measured on macOS arm64 (little-endian), PHP 8.4.27 ZTS: a 1 × 1 image of each format filled with red by `pixman_image_fill_rectangles` and read back with `pixman_image_get_data($image, true)`. `PIXMAN_b8g8r8a8` and `PIXMAN_r8g8b8a8` read ff ff 00 00 and ff 00 00 ff (A, R, G, B and A, B, G, R) and are none of the four. One `pixman_image_composite32` with `PIXMAN_OP_SRC` from a8r8g8b8 bytes 00 00 ff 80 gave a8b8g8r8 bytes ff 00 00 80: the channels swapped, the alpha kept. On a host of the other byte order the words lie the other way, so there the converter has no format and passes on.

# The calls

* The source, read in place: `pixman_image_create_bits_no_clear($from, $width, $height, $address, $stride)`. ext-pixman's int branch trusts the address and keeps no owner, and refuses address 0 and a stride that is not a positive multiple of four of at least a row (image.c:143-150, 163-191).[^ext] The source `PixelMemory` is held for the call, and the image is unreffed after it.
* The converter's image, allocated by pixman: `pixman_image_create_bits($to, $width, $height, null, 0)`; pixman sets the stride.
* The conversion: one `pixman_image_composite32(PIXMAN_OP_SRC, $source, null, $image, 0, 0, 0, 0, 0, 0, $width, $height)`.
* What the frame gives: `pixman_image_get_data($image)`, the address with nothing copied (image.c:569-581), and `pixman_image_get_stride`. No pixel is a PHP value.

# What is kept

One converted frame for each source frame and layout, in a `WeakMap` keyed by the source frame, whichever pipeline asks. A redraw composites into the same image and answers with the same frame, so its address does not move and nothing is allocated. The converted frame holds its source only through a `WeakReference` and copies its size and scale, so the entry goes as soon as the source frame is gone, with no cycle to collect. If the source's memory changes size, the kept frame is released and a new one made.

`release()` on a converted frame drops its image and its entry, and nothing else: the source frame belongs to whoever made it. The image's memory lives on only while a `PixelMemory` it gave is held. A later request makes a new frame.

# Measured

Measured on commit 978caf3, with topside 15baadc. PHP 8.4.27 ZTS with `pcov.enabled=0`, macOS arm64. The driver is the suite's own engine (`tests/Support/SuiteEngine`), not a library's: a 1024 × 768 `PIXMAN_a8r8g8b8` frame, cleared each draw with one `pixman_image_fill_rectangles` (the request's `$holds` is `NOTHING`) and one 10 × 10 solid fill drawn the same way, from one list of one picture made by the application's recorder. Each row is the same request drawn 200 times through `Gfx::pipeline()`, best of seven runs, per draw. So the first row is the kernel and the suite engine, the second adds the converter passing on, and the third adds the converter's whole-frame composite into its kept image.

| Pipeline | Request | Per draw |
|---|---|---|
| `suite` | `PixelMemory`, no layout asked | 0.054 ms |
| `suite`, `pixman` | `PixelMemory`, no layout asked | 0.056 ms |
| `suite`, `pixman` | `PixelMemory`, `RGBA_PREMULTIPLIED` asked | 0.231 ms |

The first draw with a layout asked, which also allocates the converter's image, took 1.693 ms once. A request asking for a layout through `suite` alone is dropped by the kernel's layout rule, and the kernel reports each drop, so it is not a fair row and is not given.

[^middleware]: src/Middleware
[^header]: pixman.h
[^ext]: ext-pixman image.c
