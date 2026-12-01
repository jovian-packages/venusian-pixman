<?php

namespace Jovian\Rendering\Pixman\Providers;

use Surface\Engines\DrawingKernel;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Rendering\Pixman\Middleware\PixmanLayoutConverter;

class VenusianPixmanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->registerSingleton(PixmanLayoutConverter::class, fn () => new PixmanLayoutConverter());

        $this->callAfterResolving('engines.kernel', function (DrawingKernel $kernel): void {
            $kernel->alias('pixman', PixmanLayoutConverter::class);
            if($this->app->make('config')->get('pixman.every_pipeline', false))
            {
                $kernel->push('pixman');
            }
        });
    }

    public function boot(): void
    {
        $source = realpath($raw = __DIR__.'/../../config/pixman.php') ?: $raw;
        $this->publishes([$source => $this->app->configPath('pixman.php')], 'pixman-config');
        $this->mergeConfigFrom($source, 'pixman');
    }
}
