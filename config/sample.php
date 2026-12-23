<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sample Deadline
    |--------------------------------------------------------------------------
    |
    | The days the sample department has to submit, from the day CAD gives
    | the fabric consumption (the sample submission request) to the day the
    | sample entry is saved (the submission). The "Delay or Advance" of the
    | sample sheet is measured against it.
    |
    */

    'deadline_days' => (int) env('SAMPLE_DEADLINE_DAYS', 3),

];
