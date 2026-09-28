<?php

namespace App\Providers;

use App\Actions\ProfileTemplates\CreateDefaultProfileTemplates;
use App\Models\ProgramTemplate;
use App\Models\Team;
use App\Models\Workout;
use App\Services\ExerciseCatalog;
use App\Services\KronofitGymApi;
use Carbon\CarbonImmutable;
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
        // One instance per request, so the catalog and aliases are loaded once.
        $this->app->scoped(KronofitGymApi::class);
        $this->app->scoped(ExerciseCatalog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Team::created(fn (Team $team) => app(CreateDefaultProfileTemplates::class)->handle($team));

        // Short names for what a share link points to, so a class rename does not break links.
        Relation::morphMap([
            'program_template' => ProgramTemplate::class,
            'workout' => Workout::class,
        ]);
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
}
