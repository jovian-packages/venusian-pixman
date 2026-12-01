<?php

namespace Jovian\Rendering\Pixman\Middleware;

use Closure;
use WeakMap;
use Throwable;
use pixman_image;
use WeakReference;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\PixelLayout;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\DrawingMiddleware;

/**
 * Gives a frame's pixel memory in the layout a request wants, converted by pixman: the whole frame in one composite
 * into an image pixman allocates. What it has nothing for, it passes on untouched, and it never throws for a lack.
 * It does not trust the frame: one whose memory cannot be had, is not pixel memory, or is memory pixman cannot read
 * is passed on as it came, for the kernel's own check to judge.
 *
 * pixman's 32-bit formats are words in the host's byte order, all premultiplied, so on a little-endian host
 * PIXMAN_a8r8g8b8 lies as B, G, R, A and PIXMAN_a8b8g8r8 as R, G, B, A. pixman has no straight format.
 */
class PixmanLayoutConverter implements DrawingMiddleware
{
    /** @var WeakMap<Frame, array<string, PixmanConvertedFrame>> the converted frames of each source frame, by layout */
    protected readonly WeakMap $converted;

    public function __construct()
    {
        $this->validateInstallation();
        $this->converted = new WeakMap();
    }

    public function stage(): MiddlewareStage
    {
        return MiddlewareStage::CONVERSION;
    }

    public function takes(): array
    {
        return [PixelMemory::class];
    }

    public function gives(): array
    {
        return [PixelMemory::class];
    }

    /** It reads the frame it is handed and answers with a frame of its own; it never writes into the one it is handed. */
    public function writes(): bool
    {
        return false;
    }

    public function handle(FrameRequest $request, Closure $next): FrameResponse
    {
        $response = $next($request);
        if($response->outcome === FrameOutcome::DROPPED || $request->layouts === [])
        {
            return $response;
        }
        $source = $response->frame;
        if(! $this->answeredInMemory($request->accepts, $source->gives()))
        {
            return $response;
        }
        try {
            $memory = $source->give(PixelMemory::class);
        } catch (Throwable) {
            return $response;
        }
        if(! $memory instanceof PixelMemory || ! $this->readable($memory) || in_array($memory->layout, $request->layouts, true))
        {
            return $response;
        }
        $from = static::format($memory->layout);
        $layout = $this->wanted($request->layouts);
        if(is_null($from) || is_null($layout))
        {
            return $response;
        }
        try {
            $image = pixman_image_create_bits_no_clear($from, $memory->width, $memory->height, $memory->address, $memory->stride);
        } catch (Throwable) {
            $image = null;
        }
        if(is_null($image))
        {
            return $response;
        }
        $frame = $this->convert($source, $memory, $image, $layout);
        pixman_image_unref($image);

        return $response->withFrame($frame);
    }

    /** A converted frame is no longer kept for its source. */
    public function forget(?Frame $source, PixelLayout $layout): void
    {
        if(! is_null($source) && isset($this->converted[$source]))
        {
            $kept = $this->converted[$source];
            unset($kept[$layout->value]);
            $this->converted[$source] = $kept;
        }
    }

    /**
     * The pixman format of $layout, or null when pixman has none: its two 32-bit premultiplied word orders on a
     * little-endian host, and nothing for a straight layout or on a host of the other byte order.
     */
    public static function format(PixelLayout $layout): ?int
    {
        if(pack('S', 1) !== "\x01\x00")
        {
            return null;
        }

        return match ($layout) {
            PixelLayout::BGRA_PREMULTIPLIED => PIXMAN_a8r8g8b8,
            PixelLayout::RGBA_PREMULTIPLIED => PIXMAN_a8b8g8r8,
            PixelLayout::BGRA_STRAIGHT, PixelLayout::RGBA_STRAIGHT => null,
        };
    }

    protected function validateInstallation(): void
    {
        if(! function_exists('pixman_image_composite32'))
        {
            throw new EngineException("Missing ext-pixman: install it using 'pie install php-io-extensions/pixman'");
        }
    }

    /** Whether pixman can read $memory as it is: whole 4-byte pixels in rows no shorter than its width. */
    protected function readable(PixelMemory $memory): bool
    {
        return $memory->stride > 0 && $memory->stride % 4 === 0 && $memory->stride >= $memory->width * 4;
    }

    /**
     * The first of $layouts pixman has a format for, or null.
     *
     * @param list<PixelLayout> $layouts
     */
    protected function wanted(array $layouts): ?PixelLayout
    {
        foreach($layouts as $layout)
        {
            if(! is_null(static::format($layout)))
            {
                return $layout;
            }
        }

        return null;
    }

    /** Whether the request is answered in pixel memory: the first form it accepts that the frame gives. */
    protected function answeredInMemory(array $accepts, array $gives): bool
    {
        foreach($accepts as $form)
        {
            if(in_array($form, $gives, true))
            {
                return $form === PixelMemory::class;
            }
        }

        return false;
    }

    /** $source's memory, read by pixman as $image, converted into the frame kept for it and $layout, made the first time. */
    protected function convert(Frame $source, PixelMemory $memory, pixman_image $image, PixelLayout $layout): PixmanConvertedFrame
    {
        $kept = $this->converted[$source] ?? [];
        $frame = $kept[$layout->value] ?? null;
        if(! is_null($frame) && $frame->size() !== [$memory->width, $memory->height])
        {
            $frame->release();
            $frame = null;
            $kept = $this->converted[$source] ?? [];
        }
        if(is_null($frame))
        {
            $frame = new PixmanConvertedFrame($this, WeakReference::create($source), $layout, static::format($layout), $memory->width, $memory->height, $source->scale());
            $kept[$layout->value] = $frame;
            $this->converted[$source] = $kept;
        }
        $frame->convert($image);

        return $frame;
    }
}
