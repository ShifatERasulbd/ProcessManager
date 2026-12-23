<?php

return [

    /*
    |--------------------------------------------------------------------------
    | IE Technical Deadline
    |--------------------------------------------------------------------------
    |
    | The standard days IE has to send SMV & CM back after the request: the
    | deadline of every order not given its own IE deadline on the Deadline
    | page. "Delay or Advance" on the IE Technical page is measured against
    | the order's deadline.
    |
    */

    'ie_deadline_days' => (int) env('IE_DEADLINE_DAYS', 3),

];
