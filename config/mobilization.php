<?php

return [
    /*
     * Default pledge target per polling unit, as a share of its registered voters, used when a
     * unit has no target of its own (pus.mobilization_target). 0.25 = aim to sign up one in four
     * registered voters. Raise it in strongholds, lower it where turnout is historically low.
     */
    'target_share' => (float) env('MOBILIZATION_TARGET_SHARE', 0.25),

    /* A mobilizer with no new record for this many days is flagged as inactive. */
    'inactive_after_days' => (int) env('MOBILIZATION_INACTIVE_DAYS', 7),
];
