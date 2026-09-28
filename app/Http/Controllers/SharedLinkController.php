<?php

namespace App\Http\Controllers;

use App\Actions\Programs\SummarizeActivation;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\Workout;
use App\Models\WorkoutItem;
use Illuminate\Http\Response;

/**
 * Public, read-only pages behind a share link: a program template with its
 * workouts, or one workout of a template. Nobody is signed in, so the team scope
 * would hide everything; each lookup lifts it explicitly and only for what the
 * active link points to. Only template content exists behind a link: a student's
 * phase or workout cannot be shared, and nothing here reads students.
 */
class SharedLinkController extends Controller
{
    public function template(string $token): Response
    {
        $template = $this->sharedTemplate($token);
        $workouts = $template->workouts()->with('items')->withCount('items')->get();
        $summarize = app(SummarizeActivation::class);

        return $this->page('shared.template', [
            'token' => $token,
            'template' => $template,
            'workouts' => $workouts,
            'activations' => $workouts->mapWithKeys(fn (Workout $workout) => [$workout->id => $summarize->handle($workout->items->map(fn (WorkoutItem $item) => $item->exercise()))]),
        ], $template->name);
    }

    public function templateWorkout(string $token, string $letter): Response
    {
        $template = $this->sharedTemplate($token);
        $workout = $template->workouts()->get()->get(ord($letter) - ord('A'));
        abort_if($workout === null, 404);

        return $this->workoutPage($workout, $letter, back: route('shared.template', $token), templateName: $template->name);
    }

    public function workout(string $token): Response
    {
        $link = $this->link($token, 'workout');

        $workout = Workout::query()->whereKey($link->shareable_id)->whereNotNull('program_template_id')->first();
        $template = $workout ? ProgramTemplate::withoutGlobalScopes()->whereKey($workout->program_template_id)->where('team_id', $link->team_id)->first() : null;
        abort_if($workout === null || $template === null, 404);

        return $this->workoutPage($workout, $template->letterOf($workout), templateName: $template->name);
    }

    private function sharedTemplate(string $token): ProgramTemplate
    {
        $link = $this->link($token, 'program_template');

        $template = ProgramTemplate::withoutGlobalScopes()->whereKey($link->shareable_id)->where('team_id', $link->team_id)->first();
        abort_if($template === null, 404);

        return $template;
    }

    /**
     * The active link for the token, of the expected kind; anything else is a 404,
     * the same answer for a wrong, expired or mistyped token.
     */
    private function link(string $token, string $type): ShareLink
    {
        $link = ShareLink::findActive($token);
        abort_if($link === null || $link->shareable_type !== $type, 404);

        return $link;
    }

    private function workoutPage(Workout $workout, string $letter, ?string $back = null, ?string $templateName = null): Response
    {
        $items = $workout->items()->get();

        return $this->page('shared.workout', [
            'workout' => $workout,
            'letter' => $letter,
            'items' => $items,
            'activation' => app(SummarizeActivation::class)->handle($items->map(fn (WorkoutItem $item) => $item->exercise())),
            'back' => $back,
            'templateName' => $templateName,
        ], $workout->title());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, array $data, string $title): Response
    {
        return response()->view($view, [...$data, 'title' => $title])->withHeaders([
            // The token is in the URL: keep it out of Referer headers (exercise pictures
            // come from another host), out of search engines and out of shared caches.
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
