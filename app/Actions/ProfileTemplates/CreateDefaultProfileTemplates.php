<?php

namespace App\Actions\ProfileTemplates;

use App\Models\ProfileTemplate;
use App\Models\Team;

class CreateDefaultProfileTemplates
{
    /**
     * Starter profiles every new team gets. Teams can edit or delete them.
     */
    public const DEFAULTS = [
        'Sedentário' => ['sedentário', 'iniciante', 'baixo condicionamento'],
        'Iniciante' => ['iniciante'],
        'Atleta' => ['atleta', 'alto rendimento'],
        'Idoso' => ['idoso', 'equilíbrio', 'mobilidade'],
        'Sem tempo' => ['pouco tempo', 'treino curto'],
        'Reabilitação' => ['pós-lesão', 'progressão lenta'],
    ];

    public function handle(Team $team): void
    {
        foreach (self::DEFAULTS as $name => $tags) {
            ProfileTemplate::withoutGlobalScopes()->firstOrCreate(
                ['team_id' => $team->id, 'name' => $name],
                ['tags' => $tags],
            );
        }
    }
}
