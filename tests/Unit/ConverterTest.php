<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\PixelLayout;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\EngineException;
use Jovian\Rendering\Pixman\Tests\Support\SuiteCanvas;
use Jovian\Rendering\Pixman\Tests\Support\SuiteConverter;
use Jovian\Rendering\Pixman\Middleware\PixmanConvertedFrame;
use Jovian\Rendering\Pixman\Middleware\PixmanLayoutConverter;

function converter(): SuiteConverter
{
    return app(PixmanLayoutConverter::class);
}

/** The converter handed $response as what the rest of the pipeline answered. */
function handled(FrameRequest $request, FrameResponse $response): FrameResponse
{
    return converter()->handle($request, fn () => $response);
}

/** A frame that gives PixelMemory with $stride and draws nothing. */
function strided(int $stride): Frame
{
    return new class($stride) implements Frame
    {
        public function __construct(private readonly int $stride) {}

        public function size(): array
        {
            return [100, 100];
        }

        public function scale(): float
        {
            return 1.0;
        }

        public function gives(): array
        {
            return [PixelMemory::class];
        }

        public function give(string $form): PixelMemory
        {
            return new PixelMemory(4096, 100, 100, $this->stride, PixelLayout::BGRA_PREMULTIPLIED, $this);
        }

        public function release(): void {}
    };
}

it('converts at the end, taking and giving pixel memory and writing into no frame it is handed, under the alias pixman', function (): void {
    expect(converter()->stage())->toBe(MiddlewareStage::CONVERSION)
        ->and(converter()->takes())->toBe([PixelMemory::class])
        ->and(converter()->gives())->toBe([PixelMemory::class])
        ->and(converter()->writes())->toBeFalse()
        ->and(app(PixmanLayoutConverter::class))->toBe(converter());
});

it('converts a frame through the kernel into the layout asked for, whole', function (): void {
    $source = frame();
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]));
    $before = $source->give(PixelMemory::class);
    $after = $response->frame->give(PixelMemory::class);

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->frame)->toBeInstanceOf(PixmanConvertedFrame::class)
        ->and($response->frame->size())->toBe([100, 100])
        ->and($after->layout)->toBe(PixelLayout::RGBA_PREMULTIPLIED)
        ->and($before->layout)->toBe(PixelLayout::BGRA_PREMULTIPLIED)
        ->and(bytesAt($before, 25, 25))->toBe([64, 0, 255, 255])
        ->and(bytesAt($after, 25, 25))->toBe([255, 0, 64, 255])
        ->and(bytesAt($before, 5, 5))->toBe([0, 0, 0, 0])
        ->and(bytesAt($after, 5, 5))->toBe([0, 0, 0, 0]);
});

it('takes the first wanted layout pixman has', function (): void {
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request(frame(), [PixelLayout::RGBA_STRAIGHT, PixelLayout::RGBA_PREMULTIPLIED]));

    expect($response->frame->give(PixelMemory::class)->layout)->toBe(PixelLayout::RGBA_PREMULTIPLIED)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN);
});

it('answers each redraw with the same frame at the same address, whichever pipeline asks', function (): void {
    $source = frame();
    $first = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]))->frame;
    $address = $first->give(PixelMemory::class)->address;
    $second = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]))->frame;

    expect($second)->toBe($first)
        ->and($second->give(PixelMemory::class)->address)->toBe($address);
});

it('passes the response on untouched when it has nothing to do', function (Closure $request): void {
    $source = frame('suite-canvas');
    $response = new FrameResponse($source, FrameOutcome::DRAWN, [[0, 0, 100, 100]], []);

    expect(handled($request($source), $response))->toBe($response);
})->with([
    'no layouts asked for' => [fn (Frame $f) => request($f, [])],
    'a form before pixel memory in accepts' => [fn (Frame $f) => request($f, [PixelLayout::RGBA_PREMULTIPLIED], [SuiteCanvas::class, PixelMemory::class])],
    'the layout already wanted' => [fn (Frame $f) => request($f, [PixelLayout::RGBA_STRAIGHT, PixelLayout::BGRA_PREMULTIPLIED])],
    'only layouts pixman has no format for' => [fn (Frame $f) => request($f, [PixelLayout::BGRA_STRAIGHT, PixelLayout::RGBA_STRAIGHT])],
]);

it('passes on memory whose stride pixman cannot read, before reading it', function (int $stride): void {
    $source = strided($stride);
    $response = new FrameResponse($source, FrameOutcome::DRAWN, [[0, 0, 100, 100]], []);

    expect(handled(request($source, [PixelLayout::RGBA_PREMULTIPLIED]), $response))->toBe($response);
})->with([
    'not a multiple of four' => [402],
    'zero' => [0],
    'negative' => [-400],
]);

it('passes on a response already dropped, asking its frame nothing', function (): void {
    $source = frame();
    $response = new FrameResponse($source, FrameOutcome::DROPPED, [], []);

    expect(handled(request($source, [PixelLayout::RGBA_PREMULTIPLIED]), $response))->toBe($response)
        ->and(isset(converter()->kept()[$source]))->toBeFalse();
});

it('leaves a straight layout to the kernel, which drops the frame, and throws nothing', function (): void {
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request(frame(), [PixelLayout::RGBA_STRAIGHT]));

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame->give(PixelMemory::class)->layout)->toBe(PixelLayout::BGRA_PREMULTIPLIED);
});

it('frees only its own image on release, and makes a new one when asked again', function (): void {
    $source = frame();
    $first = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]))->frame;
    $first->release();

    expect(fn () => $first->give(PixelMemory::class))->toThrow(EngineException::class, 'released')
        ->and(bytesAt($source->give(PixelMemory::class), 25, 25))->toBe([64, 0, 255, 255])
        ->and(converter()->kept()[$source])->toBe([]);

    $again = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]))->frame;

    expect($again)->not->toBe($first)
        ->and(bytesAt($again->give(PixelMemory::class), 25, 25))->toBe([255, 0, 64, 255]);
});

it('lets its frame go as soon as the source frame is gone', function (): void {
    $source = frame();
    Gfx::pipeline('suite', ['pixman'])->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]));

    expect(count(converter()->kept()))->toBe(1);

    unset($source);

    expect(count(converter()->kept()))->toBe(0);
});

it('joins every pipeline only when its config says so', function (bool $every, PixelLayout $answered): void {
    $this->app = core(['pixman' => ['every_pipeline' => $every]]);
    $response = Gfx::pipeline('suite')->draw(request(frame(), [PixelLayout::RGBA_PREMULTIPLIED]));

    expect($response->frame->give(PixelMemory::class)->layout)->toBe($answered);
})->with([
    'every pipeline' => [true, PixelLayout::RGBA_PREMULTIPLIED],
    'not unless named' => [false, PixelLayout::BGRA_PREMULTIPLIED],
]);

it('keeps what it converted to itself', function (): void {
    expect((new ReflectionProperty(PixmanLayoutConverter::class, 'converted'))->isProtected())->toBeTrue();
});

it('passes on a frame it cannot read, leaves it to the kernel, and converts the next draw', function (string $fault): void {
    $source = frame();
    $source->fault = $fault;
    $pipeline = Gfx::pipeline('suite', ['pixman']);
    $dropped = $pipeline->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]));
    $source->fault = null;
    $next = $pipeline->draw(request($source, [PixelLayout::RGBA_PREMULTIPLIED]));

    expect($dropped->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($dropped->frame)->toBe($source)
        ->and($next->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($next->frame)->toBeInstanceOf(PixmanConvertedFrame::class)
        ->and(bytesAt($next->frame->give(PixelMemory::class), 25, 25))->toBe([255, 0, 64, 255]);
})->with([
    'its memory cannot be had' => ['throws'],
    'it answers another object' => ['other'],
    'a stride shorter than a row' => ['short'],
    'memory pixman will not make an image over' => ['nowhere'],
]);
