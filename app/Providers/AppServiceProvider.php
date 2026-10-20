<?php

namespace App\Providers;

use App\Models\Team;
use App\Support\PageMeta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View as ViewContract;
use Laravel\Cashier\Cashier;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureBilling();
        $this->configureRouteBindings();
        $this->configureSeo();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * The team (shop) is the Stripe customer, not the individual user.
     */
    protected function configureBilling(): void
    {
        Cashier::useCustomerModel(Team::class);
    }

    /**
     * Bind {current_team} to a Team so nested tenant bindings can be scoped to it.
     */
    protected function configureRouteBindings(): void
    {
        Route::model('current_team', Team::class);
    }

    /**
     * Share the document metadata rendered into the root layout.
     */
    protected function configureSeo(): void
    {
        View::composer('app', function (ViewContract $view): void {
            $view->with('seo', PageMeta::for(request()));
        });
    }
}
