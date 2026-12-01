<?php

namespace Jovian\Rendering\Pixman\Tests\Support;

use WeakMap;
use Jovian\Rendering\Pixman\Middleware\PixmanLayoutConverter;

/** The converter, with what it keeps open to the suite. */
class SuiteConverter extends PixmanLayoutConverter
{
    /** @return WeakMap<\Surface\Contracts\Engines\Frame, array<string, \Jovian\Rendering\Pixman\Middleware\PixmanConvertedFrame>> */
    public function kept(): WeakMap
    {
        return $this->converted;
    }
}
