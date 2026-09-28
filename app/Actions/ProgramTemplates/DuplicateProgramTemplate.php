<?php

namespace App\Actions\ProgramTemplates;

use App\Actions\Programs\CopyWorkouts;
use App\Models\ProgramTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuplicateProgramTemplate
{
    public function __construct(private CopyWorkouts $copyWorkouts)
    {
        //
    }

    /**
     * An independent copy of the template, written by whoever duplicated it. Links
     * are not copied: the copy starts private.
     */
    public function handle(ProgramTemplate $template, User $author): ProgramTemplate
    {
        return DB::transaction(function () use ($template, $author) {
            $copy = $template->replicate(['ulid', 'created_at', 'updated_at'])->fill([
                'name' => Str::limit(__(':name (copy)', ['name' => $template->name]), 120, ''),
                'user_id' => $author->id,
            ]);
            $copy->save();

            $this->copyWorkouts->handle($template, $copy);

            return $copy;
        });
    }
}
