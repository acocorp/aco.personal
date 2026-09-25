<?php

namespace App\Actions\Sessions;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Student;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

class LogWorkoutSession
{
    /**
     * Record what the student did. A linked appointment is marked done.
     *
     * @param  array{performedOn: string, status: string, difficulty?: ?int, feedback?: ?string, items: list<array{workoutItemId: ?int, exerciseKey: string, exerciseName: string, done: bool, sets: ?int, reps: ?string, loadKg: ?float}>}  $data
     */
    public function handle(User $actor, Student $student, ?Workout $workout, array $data, ?Appointment $appointment = null): WorkoutSession
    {
        return DB::transaction(function () use ($actor, $student, $workout, $data, $appointment) {
            $session = $student->sessions()->create([
                'workout_id' => $workout?->id,
                'appointment_id' => $appointment?->id,
                'logged_by' => $actor->id,
                'workout_label' => $workout ? trim($workout->label.' '.$workout->name) : __('Free workout'),
                'performed_on' => $data['performedOn'],
                'status' => $data['status'],
                'difficulty' => $data['difficulty'] ?? null,
                'feedback' => blank($data['feedback'] ?? null) ? null : $data['feedback'],
            ]);

            foreach (array_values($data['items']) as $position => $item) {
                $session->items()->create([
                    'workout_item_id' => $item['workoutItemId'],
                    'exercise_key' => $item['exerciseKey'],
                    'exercise_name' => $item['exerciseName'],
                    'done' => $item['done'],
                    'sets_done' => $item['done'] ? $item['sets'] : null,
                    'reps_done' => $item['done'] && ! blank($item['reps']) ? $item['reps'] : null,
                    'load_kg' => $item['done'] ? $item['loadKg'] : null,
                    'position' => $position,
                ]);
            }

            $appointment?->update(['status' => AppointmentStatus::Done]);

            activity()
                ->performedOn($student)
                ->causedBy($actor)
                ->event('session_logged')
                ->withProperties(['workout' => $session->workout_label, 'status' => $session->status->value, 'difficulty' => $session->difficulty])
                ->log('session_logged');

            return $session;
        });
    }
}
