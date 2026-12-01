---
type: Runbook
title: Testing
description: The converter through topside's kernel with the suite's own engine; pixels read at chosen points before and after; a workbench with path repositories to topside and the framework; zhp and CI.
resource: tests/
tags: [pixman, pest]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-01T06:14:26Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: support
    resource: tests/Support/
    title: tests/Support
  - id: ci
    resource: .github/workflows/tests.yml
    title: tests.yml
---

# Steps

* The suite needs ext-pixman and stops loudly without it. Each test gets a framework core with topside's providers and this package's, and the suite's own engine on topside's engine manager: `suite`, and `suite-canvas`, whose frames give a form before `PixelMemory`.[^pest]
* The suite's engine extends topside's `RenderingEngineAdapter`; its frames are `PIXMAN_a8r8g8b8` images, and it draws each solid fill as pixman's `pixman_image_fill_rectangles` over the outline's box. A frame that holds nothing is cleared and answered wholly changed; over a backdrop or its last draw it is drawn over and answered changed in the boxes it filled. Requests run through `Gfx::pipeline()`, so the kernel judges what the converter answers. A suite frame can be told to fail as a frame may (`$fault`: its memory throws, is a look-alike object, has a stride shorter than a row, or is at address 0), and the suite binds `SuiteConverter`, the converter with what it keeps open to the tests. Lists come from the recorder the application gives.[^support]
* A pixel is read at a chosen point, before (the source frame) and after (the converted frame), by a 1 × 1 pixman image over that pixel's address, as the four bytes in memory order. The color has red 255 and blue 64, so a swap shows. Every expected value is written in the test.
* Workbench, never the repo root: copy the package without `vendor/`, `.git` and lock files to `<scratch>/jovian/venusian-pixman` beside `<scratch>/venusian/topside` (a `git archive` of a committed topside) and a link `<scratch>/venusian/framework`; there add each as a path repository and run `composer update`.
* Mac: `php84 -d memory_limit=128M vendor/bin/pest`, then `zhp -d memory_limit=128M -d pcov.enabled=0 vendor/bin/pest`.
* After: delete the workbench. The repo keeps no `vendor/` and no lock file.
* CI: `tests.yml` builds ext-pixman from `php-io-extensions` (branch `0.11.x`), clones `VenusianPHP/topside` beside the checkout as a path repository, and runs the suite on PHP 8.4 and 8.5, Ubuntu 24.04.[^ci]
* A test names the behavior it protects. Break that logic once before trusting the test.

[^pest]: tests/Pest.php
[^support]: tests/Support
[^ci]: tests.yml
