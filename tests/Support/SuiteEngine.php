<?php

namespace Jovian\Rendering\Pixman\Tests\Support;

use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Engines\RenderingEngineAdapter;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;

/**
 * The suite's own engine: frames are BGRA_PREMULTIPLIED pixman images, and each fill of a solid color fills the box of
 * its outline with pixman_image_fill_rectangles. It is what the kernel runs a pipeline to; nothing it answers is faked.
 */
class SuiteEngine extends RenderingEngineAdapter
{
    /** @param list<class-string> $forms what its frames give, PixelMemory among them */
    public function __construct(
        protected readonly array $forms = [PixelMemory::class],
    ) {
        $this->validateInstallation();
    }

    public function name(): string
    {
        return 'suite';
    }

    public function supports(Capability $capability): bool
    {
        return false;
    }

    public function gives(): array
    {
        return $this->forms;
    }

    public function takes(): array
    {
        return [];
    }

    public function frame(DrawingSurface $surface): SuiteFrame
    {
        [$width, $height] = $surface->size();

        return new SuiteFrame($width, $height, $surface->scale(), $this->forms);
    }

    public function execute(FrameRequest $request): FrameResponse
    {
        $frame = $request->frame;
        $frame instanceof SuiteFrame || throw new EngineException('The suite engine draws only into its own frames.');
        $frame->draw($request->lists, $request->holds !== FrameHolds::BACKDROP);
        [$width, $height] = $frame->size();

        return new FrameResponse($frame, FrameOutcome::DRAWN, [[0, 0, $width, $height]], []);
    }

    protected function validateInstallation(): void
    {
        if(! function_exists('pixman_image_fill_rectangles'))
        {
            throw new EngineException("Missing ext-pixman: install it using 'pie install php-io-extensions/pixman'");
        }
    }
}
