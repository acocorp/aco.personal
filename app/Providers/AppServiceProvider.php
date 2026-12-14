<?php

namespace App\Providers;

use App\Actions\ProfileTemplates\CreateDefaults;
use App\Actions\Tasks\CreateRules;
use App\Auth\ClientUserProvider;
use App\Http\Middleware\AuthenticateClient;
use App\Jobs\ReconcileClientTasks;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Program;
use App\Models\ProgramTemplate;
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

        Auth::provider('clients', fn ($app, array $config) => new ClientUserProvider($app['hash'], $config['model']));
        Livewire::addPersistentMiddleware([AuthenticateClient::class]);

        Team::created(function (Team $team) {
            app(CreateDefaults::class)->handle($team);
            app(CreateRules::class)->handle($team);
        });

        foreach ([Client::class, Program::class, Workout::class, WorkoutItem::class, WorkoutSession::class, Appointment::class] as $model) {
            $model::saved(fn (Model $record) => ReconcileClientTasks::after($record));
            $model::deleted(fn (Model $record) => ReconcileClientTasks::after($record));
        }

        Relation::morphMap([
            'program_template' => ProgramTemplate::class,
            'workout' => Workout::class,
            'client' => Client::class,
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
