<?php

namespace App\Providers;

use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\RecurringOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Date::setLocale(app()->getLocale());

        Relation::morphMap([
            'debt' => Debt::class,
            'debt_payment' => DebtPayment::class,
            'recurring_occurrence' => RecurringOccurrence::class,
        ]);

        // Surface N+1 queries while developing and testing; production keeps lazy loading as a safety net.
        Model::preventLazyLoading(! app()->isProduction());

        if (app()->isLocal()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relation) => logger()->warning('N+1: lazy loaded ['.$relation.'] on ['.$model::class.']'));
        }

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
}
