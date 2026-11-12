<?php

return [

    /*
    | Automations: the scheduler reconciles every team's rules every 15 minutes,
    | and a change to a student's data reconciles that student right away, on the
    | queue. Off in tests, which run automations on purpose.
    */
    'automations' => (bool) env('TASK_AUTOMATIONS', true),

];
