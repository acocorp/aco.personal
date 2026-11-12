<?php

namespace App\Providers;

use App\Actions\ProfileTemplates\CreateDefaultProfileTemplates;
use App\Actions\Tasks\CreateDefaultTaskRules;
use App\Jobs\ReconcileStudentTasks;
use App\Models\Appointment;
use App\Models\Program;
use App\Models\ProgramTemplate;
use App\Models\Student;
use App\Models\Team;
use App\Models\Workout;
use App\Models\WorkoutItem;
use App\Models\WorkoutSession;
use App\Services\AcoApi;
use App\Services\ExerciseCatalog;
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
        // One instance per request, so the catalog and aliases are loaded once.
        $this->app->scoped(AcoApi::class);
        $this->app->scoped(ExerciseCatalog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Team::created(function (Team $team) {
            app(CreateDefaultProfileTemplates::class)->handle($team);
            app(CreateDefaultTaskRules::class)->handle($team);
        });

        // A change to a student's data reconciles their automated tasks (ReconcileStudentTasks).
        foreach ([Student::class, Program::class, Workout::class, WorkoutItem::class, WorkoutSession::class, Appointment::class] as $model) {
            $model::saved(fn (Model $record) => ReconcileStudentTasks::after($record));
            $model::deleted(fn (Model $record) => ReconcileStudentTasks::after($record));
        }

        // Short names for what a share link points to, so a class rename does not break links.
        Relation::morphMap([
            'program_template' => ProgramTemplate::class,
            'workout' => Workout::class,
            'student' => Student::class,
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
