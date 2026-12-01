<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\MiddlewareStage;
use Surface\Contracts\Engines\EngineException;
use Jovian\Rendering\Pixman\Tests\Support\SuiteCanvas;
use Jovian\Rendering\Pixman\Tests\Support\SuiteConverter;
use Jovian\Rendering\Pixman\Middleware\PixmanConvertedFrame;
use Jovian\Rendering\Pixman\Middleware\PixmanFormatConverter;

function converter(): SuiteConverter
{
    return app(PixmanFormatConverter::class);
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
            return new PixelMemory(4096, 100, 100, $this->stride, FormatSpec::bgra8Premultiplied(), $this);
        }

        public function release(): void {}
    };
}

it('converts at the end, taking and giving pixel memory and writing into no frame it is handed, keeping its frames, under the alias pixman', function (): void {
    expect(converter()->stage())->toBe(MiddlewareStage::CONVERSION)
        ->and(converter()->takes())->toBe([PixelMemory::class])
        ->and(converter()->gives())->toBe([PixelMemory::class])
        ->and(converter()->writes())->toBeFalse()
        ->and(converter()->keeps())->toBeTrue()
        ->and(app(PixmanFormatConverter::class))->toBe(converter());
});

it('converts a frame through the kernel into the format asked for, whole', function (): void {
    $source = frame();
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]));
    $before = $source->give(PixelMemory::class);
    $after = $response->frame->give(PixelMemory::class);

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->frame)->toBeInstanceOf(PixmanConvertedFrame::class)
        ->and($response->frame->size())->toBe([100, 100])
        ->and($after->format->key())->toBe(FormatSpec::rgba8Premultiplied()->key())
        ->and($before->format->key())->toBe(FormatSpec::bgra8Premultiplied()->key())
        ->and(bytesAt($before, 25, 25))->toBe([64, 0, 255, 255])
        ->and(bytesAt($after, 25, 25))->toBe([255, 0, 64, 255])
        ->and(bytesAt($before, 5, 5))->toBe([0, 0, 0, 0])
        ->and(bytesAt($after, 5, 5))->toBe([0, 0, 0, 0]);
});

it('takes the first wanted format pixman has', function (): void {
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request(frame(), [FormatSpec::rgba8Straight(), FormatSpec::rgba8Premultiplied()]));

    expect($response->frame->give(PixelMemory::class)->format->key())->toBe(FormatSpec::rgba8Premultiplied()->key())
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN);
});

it('answers each redraw with the same frame at the same address, whichever pipeline asks', function (): void {
    $source = frame();
    $first = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]))->frame;
    $address = $first->give(PixelMemory::class)->address;
    $second = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]))->frame;

    expect($second)->toBe($first)
        ->and($second->give(PixelMemory::class)->address)->toBe($address);
});

it('passes the response on untouched when it has nothing to do', function (Closure $request): void {
    $source = frame('suite-canvas');
    $response = new FrameResponse($source, FrameOutcome::DRAWN, [[0, 0, 100, 100]], []);

    expect(handled($request($source), $response))->toBe($response);
})->with([
    'no formats asked for' => [fn (Frame $f) => request($f, [])],
    'a form before pixel memory in accepts' => [fn (Frame $f) => request($f, [FormatSpec::rgba8Premultiplied()], [SuiteCanvas::class, PixelMemory::class])],
    'the format already wanted' => [fn (Frame $f) => request($f, [FormatSpec::rgba8Straight(), FormatSpec::bgra8Premultiplied()])],
    'only formats pixman has no format for' => [fn (Frame $f) => request($f, [FormatSpec::bgra8Straight(), FormatSpec::rgba8Straight()])],
]);

it('passes on memory whose stride pixman cannot read, before reading it', function (int $stride): void {
    $source = strided($stride);
    $response = new FrameResponse($source, FrameOutcome::DRAWN, [[0, 0, 100, 100]], []);

    expect(handled(request($source, [FormatSpec::rgba8Premultiplied()]), $response))->toBe($response);
})->with([
    'not a multiple of four' => [402],
    'zero' => [0],
    'negative' => [-400],
]);

it('passes on a response already dropped, asking its frame nothing', function (): void {
    $source = frame();
    $response = new FrameResponse($source, FrameOutcome::DROPPED, [], []);

    expect(handled(request($source, [FormatSpec::rgba8Premultiplied()]), $response))->toBe($response)
        ->and(isset(converter()->kept()[$source]))->toBeFalse();
});

it('leaves a straight format to the kernel, which drops the frame, and throws nothing', function (): void {
    $response = Gfx::pipeline('suite', ['pixman'])->draw(request(frame(), [FormatSpec::rgba8Straight()]));

    expect($response->outcome)->toBe(FrameOutcome::DROPPED)
        ->and($response->frame->give(PixelMemory::class)->format->key())->toBe(FormatSpec::bgra8Premultiplied()->key());
});

it('frees only its own image on release, and makes a new one when asked again', function (): void {
    $source = frame();
    $first = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]))->frame;
    $first->release();

    expect(fn () => $first->give(PixelMemory::class))->toThrow(EngineException::class, 'released')
        ->and(bytesAt($source->give(PixelMemory::class), 25, 25))->toBe([64, 0, 255, 255])
        ->and(converter()->kept()[$source])->toBe([]);

    $again = Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]))->frame;

    expect($again)->not->toBe($first)
        ->and(bytesAt($again->give(PixelMemory::class), 25, 25))->toBe([255, 0, 64, 255]);
});

it('lets its frame go as soon as the source frame is gone', function (): void {
    $source = frame();
    Gfx::pipeline('suite', ['pixman'])->draw(request($source, [FormatSpec::rgba8Premultiplied()]));

    expect(count(converter()->kept()))->toBe(1);

    unset($source);

    expect(count(converter()->kept()))->toBe(0);
});

it('joins every pipeline only when its config says so', function (bool $every, FormatSpec $answered): void {
    $this->app = core(['pixman' => ['every_pipeline' => $every]]);
    $response = Gfx::pipeline('suite')->draw(request(frame(), [FormatSpec::rgba8Premultiplied()]));

    expect($response->frame->give(PixelMemory::class)->format->key())->toBe($answered->key());
})->with([
    'every pipeline' => [true, FormatSpec::rgba8Premultiplied()],
    'not unless named' => [false, FormatSpec::bgra8Premultiplied()],
]);

it('keeps what it converted to itself', function (): void {
    expect((new ReflectionProperty(PixmanFormatConverter::class, 'converted'))->isProtected())->toBeTrue();
});

it('passes on a frame it cannot read, leaves it to the kernel, and converts the next draw', function (string $fault): void {
    $source = frame();
    $source->fault = $fault;
    $pipeline = Gfx::pipeline('suite', ['pixman']);
    $dropped = $pipeline->draw(request($source, [FormatSpec::rgba8Premultiplied()]));
    $source->fault = null;
    $next = $pipeline->draw(request($source, [FormatSpec::rgba8Premultiplied()]));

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

/** A request for $frame with the square in $format, saying the frame holds its last draw. */
function lastDraw(Frame $frame, FormatSpec $format): FrameRequest
{
    return new FrameRequest($frame, [square()], [PixelMemory::class], [$format], FrameHolds::LAST_DRAW);
}

it('carries the driver\'s regions through its kept frame under a vouched last draw, not the whole frame', function (): void {
    $source = frame();
    $pipeline = Gfx::pipeline('suite', ['pixman']);
    $first = $pipeline->draw(request($source, [FormatSpec::rgba8Premultiplied()]));
    $second = $pipeline->draw(lastDraw($source, FormatSpec::rgba8Premultiplied()));

    expect($first->changed)->toBe([[0, 0, 100, 100]])
        ->and($second->frame)->toBe($first->frame)
        ->and($second->changed)->toBe([[20, 20, 10, 10]])
        ->and(bytesAt($second->frame->give(PixelMemory::class), 25, 25))->toBe([255, 0, 64, 255]);
});

it('answers the whole frame when a request wants one format, then the other, then the first again', function (): void {
    $source = frame();
    $pipeline = Gfx::pipeline('suite', ['pixman']);
    $pipeline->draw(request($source, [FormatSpec::rgba8Premultiplied()]));
    $other = $pipeline->draw(lastDraw($source, FormatSpec::bgra8Premultiplied()));
    $again = $pipeline->draw(lastDraw($source, FormatSpec::rgba8Premultiplied()));

    expect($other->frame)->toBe($source)
        ->and($other->changed)->toBe([[20, 20, 10, 10]])
        ->and($again->frame)->toBeInstanceOf(PixmanConvertedFrame::class)
        ->and($again->changed)->toBe([[0, 0, 100, 100]]);
});
