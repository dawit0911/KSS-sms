<?php

namespace App\Providers;

use App\Support\Access;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Access::registerGates();
    }
}