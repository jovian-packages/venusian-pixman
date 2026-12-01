<?php

namespace Jovian\Rendering\Pixman\Middleware;

use pixman_image;
use WeakReference;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\EngineException;

/**
 * The converter's frame for one source frame and one format: an image pixman allocates, which each conversion fills
 * again, so its address does not move from one draw to the next. It holds its source only weakly: the size and scale
 * are copied, and when the source is gone the converter lets this frame go with it.
 */
class PixmanConvertedFrame implements Frame
{
    protected ?pixman_image $image;

    protected ?PixelMemory $memory;

    /** @param WeakReference<Frame> $source */
    public function __construct(
        protected readonly PixmanFormatConverter $converter,
        protected readonly WeakReference $source,
        protected readonly FormatSpec $format,
        protected readonly int $pixmanFormat,
        protected readonly int $width,
        protected readonly int $height,
        protected readonly float $scale,
    ) {
        $image = pixman_image_create_bits($pixmanFormat, $width, $height, null, 0);
        if(is_null($image))
        {
            throw new EngineException("pixman cannot make a {$width}x{$height} image to convert into.");
        }
        $this->image = $image;
        $this->memory = new PixelMemory(pixman_image_get_data($image), $width, $height, pixman_image_get_stride($image), $format, $image);
    }

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function scale(): float
    {
        return $this->scale;
    }

    public function gives(): array
    {
        return [PixelMemory::class];
    }

    public function give(string $form): PixelMemory
    {
        $this->kept();
        $form === PixelMemory::class || throw EngineException::formNotGiven($form, $this->gives());

        return $this->memory;
    }

    /** The whole of $source, an image over a source frame's memory, converted into this frame's image in one composite. */
    public function convert(pixman_image $source): void
    {
        pixman_image_composite32(PIXMAN_OP_SRC, $source, null, $this->kept(), 0, 0, 0, 0, 0, 0, $this->width, $this->height);
    }

    /**
     * Lets the image go, and leaves the converter's keeping. The source frame is not touched. The image's memory lives
     * on only while a PixelMemory that was given holds it.
     */
    public function release(): void
    {
        if(! is_null($this->image))
        {
            $this->image = null;
            $this->memory = null;
            $this->converter->forget($this->source->get(), $this->format);
        }
    }

    protected function kept(): pixman_image
    {
        return $this->image ?? throw new EngineException('This frame was released.');
    }
}
