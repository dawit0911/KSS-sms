<?php

namespace App\Providers;

use App\Support\Access;
use Illuminate\Support\Facades\Blade;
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

        // Usage in a view: @dual($model->start_date)
        Blade::directive('dual', function (string $expression) {
            return "<?php echo e(\\App\\Support\\EthiopianDate::both({$expression})); ?>";
        });
    }
}