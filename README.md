# jovian/venusian-pixman

[pixman](https://www.pixman.org) for Venusian Topside, through [ext-pixman](https://github.com/php-io-extensions/pixman): the `pixman` drawing middleware, a format converter. It gives a frame's pixel memory in the format a request asks for, converted by pixman in one call.

## Requirements

- Linux or macOS, PHP 8.4+.
- [ext-pixman](https://github.com/php-io-extensions/pixman) 0.11, which builds the pixman it ships with.
- venusian/topside 0.11.

## Install

```bash
composer require jovian/venusian-pixman
```

The provider registers the converter under the alias `pixman` on topside's drawing kernel. Nothing runs until a pipeline names it, or until the package's config adds it to every pipeline:

```bash
php computer vendor:publish --tag=pixman-config
```

```php
// config/pixman.php
return ['every_pipeline' => true];
```

## Usage

```php
use Surface\Engines\Gfx;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\OffscreenSurface;
use Surface\NutsAndBolts\FormatSpec;

$frame = Gfx::engine()->frame(new OffscreenSurface(100, 100));
$response = Gfx::pipeline(null, ['pixman'])->draw(
    new FrameRequest($frame, [$list], [PixelMemory::class], [FormatSpec::rgba8Premultiplied()]),
);
$memory = $response->frame->give(PixelMemory::class);   // R, G, B, A premultiplied, in an image pixman allocated
```

## Behavior

- **Stage.** `CONVERSION`; it takes and gives `PixelMemory`, and works after the drawing. `writes()` is false: it answers with a frame of its own and never writes into the frame it is handed. `keeps()` is true: it keeps its frames from one draw to the next, and because it converts the whole frame on every draw, each is up to date whole, so the regions the driver answers can stand behind it.
- **Converts** when the request asks for formats, is answered in `PixelMemory`, and the frame's memory is in none of them: into the first wanted format pixman has a format for, the whole frame in one `pixman_image_composite32()` into an image pixman allocates. It answers with a frame of its own that gives that memory.
- **Passes the response on untouched** when it was dropped, when no formats are asked for, when a form listed before `PixelMemory` in `$accepts` is given, when the frame's memory cannot be had or is not `PixelMemory`, when pixman cannot read it (a stride that is not a positive multiple of four or is shorter than a row, checked first; or a source image pixman will not make), when the memory is already in a wanted format, or when pixman has none for the memory's format or for any wanted one. Formats are compared with `equals()`. It never throws for what it lacks or for a frame's fault, and stays in the pipeline; topside's kernel judges a frame nobody converted.
- **Formats.** pixman's formats are 32-bit words in the host's byte order, all premultiplied. On a little-endian host:

| Format | pixman format |
|---|---|
| `FormatSpec::bgra8Premultiplied()` | `PIXMAN_a8r8g8b8` |
| `FormatSpec::rgba8Premultiplied()` | `PIXMAN_a8b8g8r8` |
| any other | none |

- **One image for each source frame and format**, whichever pipeline asks, refilled on each redraw, so its address does not move. It is let go as soon as the source frame is gone. `release()` on the converter's frame lets go of its image and nothing else.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The tests need ext-pixman.

## License

MIT. See [LICENSE](LICENSE).
