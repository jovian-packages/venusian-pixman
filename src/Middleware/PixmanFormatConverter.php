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
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\DrawingMiddleware;

/**
 * Gives a frame's pixel memory in the format a request wants, converted by pixman: the whole frame in one composite
 * into an image pixman allocates. What it has nothing for, it passes on untouched, and it never throws for a lack.
 * It does not trust the frame: one whose memory cannot be had, is not pixel memory, or is memory pixman cannot read
 * is passed on as it came, for the kernel's own check to judge.
 *
 * pixman's 32-bit formats are words in the host's byte order, all premultiplied, so on a little-endian host
 * PIXMAN_a8r8g8b8 lies as B, G, R, A and PIXMAN_a8b8g8r8 as R, G, B, A. pixman has no straight format.
 */
class PixmanFormatConverter implements DrawingMiddleware
{
    /** @var WeakMap<Frame, array<string, PixmanConvertedFrame>> the converted frames of each source frame, by the key of their format */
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

    /**
     * It keeps one converted frame for each source frame and format from one draw to the next. It converts the whole
     * frame on every draw, so every frame it keeps is brought up to date whole, and the regions it answers with are the
     * ones it is handed.
     */
    public function keeps(): bool
    {
        return true;
    }

    public function handle(FrameRequest $request, Closure $next): FrameResponse
    {
        $response = $next($request);
        if($response->outcome === FrameOutcome::DROPPED || $request->formats === [])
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
        if(! $memory instanceof PixelMemory || ! $this->readable($memory) || $this->among($memory->format, $request->formats))
        {
            return $response;
        }
        $from = static::format($memory->format);
        $format = $this->wanted($request->formats);
        if(is_null($from) || is_null($format))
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
        $frame = $this->convert($source, $memory, $image, $format);
        pixman_image_unref($image);

        return $response->withFrame($frame);
    }

    /** A converted frame is no longer kept for its source. */
    public function forget(?Frame $source, FormatSpec $format): void
    {
        if(! is_null($source) && isset($this->converted[$source]))
        {
            $kept = $this->converted[$source];
            unset($kept[$format->key()]);
            $this->converted[$source] = $kept;
        }
    }

    /**
     * The pixman format of $format, or null when pixman has none: its two 32-bit premultiplied word orders on a
     * little-endian host, and nothing for any other format or on a host of the other byte order.
     */
    public static function format(FormatSpec $format): ?int
    {
        if(pack('S', 1) !== "\x01\x00")
        {
            return null;
        }
        if($format->equals(FormatSpec::bgra8Premultiplied()))
        {
            return PIXMAN_a8r8g8b8;
        }
        if($format->equals(FormatSpec::rgba8Premultiplied()))
        {
            return PIXMAN_a8b8g8r8;
        }

        return null;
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
     * The first of $formats pixman has a format for, or null.
     *
     * @param list<FormatSpec> $formats
     */
    protected function wanted(array $formats): ?FormatSpec
    {
        foreach($formats as $format)
        {
            if(! is_null(static::format($format)))
            {
                return $format;
            }
        }

        return null;
    }

    /**
     * Whether $format equals one of $formats.
     *
     * @param list<FormatSpec> $formats
     */
    protected function among(FormatSpec $format, array $formats): bool
    {
        foreach($formats as $wanted)
        {
            if($format->equals($wanted))
            {
                return true;
            }
        }

        return false;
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

    /** $source's memory, read by pixman as $image, converted into the frame kept for it and $format, made the first time. */
    protected function convert(Frame $source, PixelMemory $memory, pixman_image $image, FormatSpec $format): PixmanConvertedFrame
    {
        $kept = $this->converted[$source] ?? [];
        $frame = $kept[$format->key()] ?? null;
        if(! is_null($frame) && $frame->size() !== [$memory->width, $memory->height])
        {
            $frame->release();
            $frame = null;
            $kept = $this->converted[$source] ?? [];
        }
        if(is_null($frame))
        {
            $frame = new PixmanConvertedFrame($this, WeakReference::create($source), $format, static::format($format), $memory->width, $memory->height, $source->scale());
            $kept[$format->key()] = $frame;
            $this->converted[$source] = $kept;
        }
        $frame->convert($image);

        return $frame;
    }
}
