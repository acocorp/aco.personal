<?php

namespace App\Actions\Sessions;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutSession;
use Illuminate\Support\Facades\DB;

class Record
{
    /**
     * @param  array{performedOn: string, status: string, difficulty?: ?int, feedback?: ?string, duration?: ?int, items: list<array{workoutItemId: ?int, exerciseKey: string, exerciseName: string, done: bool, sets: ?int, reps: ?string, loadKg: ?float, feeling?: ?string, note?: ?string, series?: list<array{loadKg: ?float, reps: ?int, seconds: ?int}>}>}  $data
     */
    public function handle(User|Client $actor, Client $client, ?Workout $workout, array $data, ?Appointment $appointment = null): WorkoutSession
    {
        return DB::transaction(function () use ($actor, $client, $workout, $data, $appointment) {
            $session = $client->sessions()->create([
                'workout_id' => $workout?->id,
                'appointment_id' => $appointment?->id,
                'logged_by' => $actor instanceof User ? $actor->id : null,
                'by_client' => $actor instanceof Client,
                'workout_label' => $workout ? $workout->title() : __('Free workout'),
                'performed_on' => $data['performedOn'],
                'status' => $data['status'],
                'difficulty' => $data['difficulty'] ?? null,
                'feedback' => blank($data['feedback'] ?? null) ? null : $data['feedback'],
                'duration' => $data['duration'] ?? null,
            ]);

            foreach ($data['items'] as $position => $item) {
                $log = $session->items()->create([
                    'workout_item_id' => $item['workoutItemId'],
                    'exercise_key' => $item['exerciseKey'],
                    'exercise_name' => $item['exerciseName'],
                    'done' => $item['done'],
                    'sets_done' => $item['done'] ? $item['sets'] : null,
                    'reps_done' => $item['done'] && ! blank($item['reps']) ? $item['reps'] : null,
                    'load_kg' => $item['done'] ? $item['loadKg'] : null,
                    'position' => $position,
                    'feeling' => $item['feeling'] ?? null,
                    'note' => $item['note'] ?? null,
                ]);

                foreach ($item['series'] ?? [] as $index => $set) {
                    $log->sets()->create(['position' => $index, 'load_kg' => $set['loadKg'], 'reps' => $set['reps'], 'seconds' => $set['seconds']]);
                }
            }

            $appointment?->update(['status' => AppointmentStatus::Done]);

            activity()
                ->performedOn($client)
                ->causedBy($actor)
                ->event('session_logged')
                ->withProperties(['workout' => $session->workout_label, 'status' => $session->status->value, 'difficulty' => $session->difficulty])
                ->log('session_logged');

            return $session;
        });
    }
}
