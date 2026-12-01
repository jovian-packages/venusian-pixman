<?php

declare(strict_types=1);

use Voyager\Config\Repository;
use Surface\Engines\PixelMemory;
use Voyager\Core\RenderedInstance;
use Surface\Engines\EngineManager;
use Surface\Core\Providers\TopsideServiceProvider;
use Jovian\Rendering\Pixman\Tests\Support\SuiteCanvas;
use Jovian\Rendering\Pixman\Tests\Support\SuiteEngine;
use Jovian\Rendering\Pixman\Tests\Support\SuiteConverter;
use Jovian\Rendering\Pixman\Middleware\PixmanLayoutConverter;
use Jovian\Rendering\Pixman\Providers\VenusianPixmanServiceProvider;

/*
| A real framework core with topside and this package's provider, and the suite's own engine on topside's engine
| manager: suite, whose frames give pixel memory, and suite-canvas, whose frames give a canvas form before it. Nothing
| from another jovian package.
*/

extension_loaded('pixman') || throw new RuntimeException('ext-pixman is not loaded in this PHP; these tests need it.');

pest()->beforeEach(function (): void {
    $this->app = core();
})->in('Unit');

/** A booted framework core with topside's providers, this package's, and $config over the package's own. */
function core(array $config = []): RenderedInstance
{
    $app = new RenderedInstance(sys_get_temp_dir());
    $app->registerInstance('config', new Repository(['app' => ['name' => 'venusian-pixman-tests'], 'main' => ['title' => 'Pixman Tests'], ...$config]));
    $app->register(TopsideServiceProvider::class);
    $app->register(VenusianPixmanServiceProvider::class);
    $app->registerSingleton(PixmanLayoutConverter::class, fn () => new SuiteConverter());
    $app->boot();
    $app->make('engines')->extend('suite', fn () => new SuiteEngine());
    $app->make('engines')->extend('suite-canvas', fn () => new SuiteEngine([SuiteCanvas::class, PixelMemory::class]));

    return $app;
}

require_once __DIR__.'/Support/scene.php';
