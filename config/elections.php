<?php

/**
 * Offices party agents currently work on. Keep it to one while a single election is running:
 * agents then never see an election switcher. Add more (e.g. 'senate') when several run together.
 */
return [
    'active_offices' => ['governor'],

    /* Our party's code in results (results.party_votes keys). Drives "our votes" on every dashboard. */
    'our_party' => env('OUR_PARTY', 'PRP'),
];
