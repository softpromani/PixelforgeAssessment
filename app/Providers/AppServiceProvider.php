<?php

namespace App\Providers;

use App\Contracts\ImageProviderInterface;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ImageProviderInterface::class, PixelforgeClient::class);
    }

    public function boot(): void
    {
        //
    }
}
