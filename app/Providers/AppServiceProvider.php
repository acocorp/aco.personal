<?php

namespace App\Providers;

use App\Actions\ProfileTemplates\CreateDefaults;
use App\Actions\Tasks\CreateRules;
use App\Auth\StudentUserProvider;
use App\Http\Middleware\AuthenticateStudent;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AcoApi::class);
        $this->app->scoped(ExerciseCatalog::class);
    }

    public function boot(): void
    {
        $this->configureDefaults();

        Auth::provider('students', fn ($app, array $config) => new StudentUserProvider($app['hash'], $config['model']));
        Livewire::addPersistentMiddleware([AuthenticateStudent::class]);

        Team::created(function (Team $team) {
            app(CreateDefaults::class)->handle($team);
            app(CreateRules::class)->handle($team);
        });

        foreach ([Student::class, Program::class, Workout::class, WorkoutItem::class, WorkoutSession::class, Appointment::class] as $model) {
            $model::saved(fn (Model $record) => ReconcileStudentTasks::after($record));
            $model::deleted(fn (Model $record) => ReconcileStudentTasks::after($record));
        }

        Relation::morphMap([
            'program_template' => ProgramTemplate::class,
            'workout' => Workout::class,
            'student' => Student::class,
        ]);
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Number::useLocale(config('app.locale'));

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
