# Log

## 2026-12-01

* The package description, the config comment and the measured row name the format converter and the format asked for. [converter](architecture/converter.md)
* The converter is `PixmanFormatConverter`, and works in topside's `FormatSpec`: formats asked for in place of layouts, compared with `equals()`, its frames kept by the format's `key()`. `keeps()` answers true; it still converts the whole frame on every draw, which is how it meets that duty, so the driver's regions stand behind it. The suite's engine answers `draws()` and `makes()`, and the boxes it filled when it draws over a frame. 24 tests on PHP 8.4.27 NTS and ZTS, with topside 3cf9c72. [converter](architecture/converter.md) [testing](runbooks/testing.md)

## 2026-11-30

* AGENTS.md rules 3 and 4 say what the package is now: pixman's answer, not another library's; topside and ext-pixman only.
* `writes()` on the converter answers false: it answers with a frame of its own and never writes into the one it is handed. The suite's own engine reads `$holds` in place of `$clear`: it draws over the frame under `BACKDROP` and clears it otherwise. [converter](architecture/converter.md)
* Measured again, on commit 978caf3 with topside 15baadc: 0.054 ms a draw without the converter, 0.056 ms with it passing on, 0.231 ms with it converting to `RGBA_PREMULTIPLIED`; a first converting draw 1.693 ms. [converter](architecture/converter.md)
* The converter does not trust the frame: a `give()` that throws or answers something other than `PixelMemory`, a stride shorter than a row, or a source image pixman will not make is passed on untouched, the converter staying in the pipeline. `$converted` is protected; the suite reads it through `SuiteConverter`. 22 tests. [converter](architecture/converter.md) [testing](runbooks/testing.md)
* Measured, on commit e51edde: a 1024 × 768 frame of the suite's own engine through a pipeline, 0.052 ms a draw without the converter, 0.057 ms with it passing on, 0.231 ms with it converting to `RGBA_PREMULTIPLIED`. [converter](architecture/converter.md)
* Rewritten as the layout converter, the drawing middleware `pixman` (stage `CONVERSION`): a frame's pixel memory in the layout a request asks for, in one `pixman_image_composite32`, into an image kept for the source frame and let go with it. `BGRA_PREMULTIPLIED` is `PIXMAN_a8r8g8b8` and `RGBA_PREMULTIPLIED` `PIXMAN_a8b8g8r8`, bytes measured; pixman has no straight format. `every_pipeline` in config adds it to every pipeline. The old drawer, frame provider, config and tests, written for contracts that are gone, are removed; `deprecated/` is kept. 17 tests. [converter](architecture/converter.md) [testing](runbooks/testing.md)

## 2026-11-17

* The tests stand alone: they held pixman to lustrous-php and called a helper from venusian-velvet's tests. They now hold it to the framebuffer contract with every expected value worked out in the test (`tests/Support/FrameChecks.php`, its own copy of `WatchedFrame`), and gradients to the ramp entry `GradientFramebuffer` defines. 54 tests. [testing](runbooks/testing.md)
* Created the bundle; README and AGENTS.md rewritten in the house style, SECURITY.md, `phpunit.xml`, `tests/Pest.php`, `.github/workflows/tests.yml`. [framebuffer](architecture/framebuffer.md)
