<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CAD Deadline
    |--------------------------------------------------------------------------
    |
    | The standard days CAD has to give the fabric consumption, from the day
    | IE & Technical authorize the SMV & CM (the request to CAD): the deadline
    | of every order not given its own CAD deadline on the Deadline page.
    |
    */

    'deadline_days' => (int) env('CAD_DEADLINE_DAYS', 3),

];
