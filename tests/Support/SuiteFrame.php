<?php

namespace Jovian\Rendering\Pixman\Tests\Support;

use pixman_color;
use pixman_image;
use pixman_rectangle16;
use Surface\Graphics\DrawList;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\Graphics\SceneReader;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\SolidPaint;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\NutsAndBolts\StrokeStyle;

/** One PIXMAN_a8r8g8b8 image the suite engine draws into, and what reads its lists onto it. */
class SuiteFrame implements Frame, SceneReader, PictureReader
{
    protected pixman_image $image;

    protected PixelMemory $memory;

    /** @var list<array{int, int, int, int}> the boxes filled since the draw began */
    protected array $filled = [];

    /** How give() fails for PixelMemory: 'throws', 'other' (an object with pixel memory's fields that is not PixelMemory), 'short' (a stride shorter than a row), 'nowhere' (address 0); null gives it as it is. */
    public ?string $fault = null;

    /** @param list<class-string> $forms */
    public function __construct(
        protected readonly int $width,
        protected readonly int $height,
        protected readonly float $scale,
        protected readonly array $forms,
    ) {
        $this->image = pixman_image_create_bits(PIXMAN_a8r8g8b8, $width, $height, null, 0);
        $this->memory = new PixelMemory(pixman_image_get_data($this->image), $width, $height, pixman_image_get_stride($this->image), FormatSpec::bgra8Premultiplied(), $this->image);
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
        return $this->forms;
    }

    public function give(string $form): object
    {
        return match ($form) {
            PixelMemory::class => match ($this->fault) {
                'throws' => throw new EngineException('This frame was told to fail.'),
                'other' => new SuiteLookalike($this->memory->address, $this->width, $this->height, $this->memory->stride, FormatSpec::bgra8Premultiplied(), $this->image),
                'short' => new PixelMemory($this->memory->address, $this->width, $this->height, $this->width * 4 - 4, FormatSpec::bgra8Premultiplied(), $this->image),
                'nowhere' => new PixelMemory(0, $this->width, $this->height, $this->memory->stride, FormatSpec::bgra8Premultiplied(), $this->image),
                default => $this->memory,
            },
            SuiteCanvas::class => new SuiteCanvas(),
            default => throw EngineException::formNotGiven($form, $this->forms),
        };
    }

    public function release(): void {}

    /**
     * Draws $lists, cleared first when $clear says so.
     *
     * @param list<DrawList> $lists
     * @return list<array{int, int, int, int}> the boxes it filled
     */
    public function draw(array $lists, bool $clear): array
    {
        $this->filled = [];
        if($clear)
        {
            pixman_image_fill_rectangles(PIXMAN_OP_CLEAR, $this->image, new pixman_color(0, 0, 0, 0), 1, [new pixman_rectangle16(0, 0, $this->width, $this->height)]);
        }
        foreach($lists as $list)
        {
            $list->read($this);
        }

        return $this->filled;
    }

    public function enter(Group $group): void {}

    public function leave(Group $group): void {}

    public function picture(Picture $picture): void
    {
        $picture->replay($this);
    }

    /** The box of $outline filled with the paint's color, which must be solid. */
    public function fill(Outline $outline, Paint $paint, FillRule $rule): void
    {
        $paint instanceof SolidPaint || throw new EngineException('The suite engine fills with solid colors only.');
        [$x0, $y0, $x1, $y1] = $outline->bounds();
        [$red, $green, $blue, $alpha] = $paint->components();
        $color = new pixman_color((int) round($red * $alpha * 0xffff), (int) round($green * $alpha * 0xffff), (int) round($blue * $alpha * 0xffff), (int) round($alpha * 0xffff));
        $box = [(int) $x0, (int) $y0, (int) ($x1 - $x0), (int) ($y1 - $y0)];
        pixman_image_fill_rectangles(PIXMAN_OP_SRC, $this->image, $color, 1, [new pixman_rectangle16(...$box)]);
        $this->filled[] = $box;
    }

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
    {
        throw new EngineException('The suite engine does not stroke.');
    }

    public function save(): void {}

    public function restore(): void {}

    public function transform(Matrix $matrix): void
    {
        throw new EngineException('The suite engine does not transform.');
    }

    public function clip(Outline $outline): void
    {
        throw new EngineException('The suite engine does not clip.');
    }
}
