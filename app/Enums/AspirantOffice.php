<?php

namespace App\Enums;

enum AspirantOffice: string
{
    case PRESIDENT = 'president';
    case GOVERNOR = 'governor';
    case SENATE = 'senate';
    case HOUSE_OF_REPS = 'house_of_reps';
    case HOUSE_OF_ASSEMBLY = 'house_of_assembly';
    case CHAIRMAN = 'chairman';
    case COUNCILLOR = 'councillor';
    case OTHER = 'other';

    /**
     * Legacy offices retained for compatibility with existing records.
     *
     * These should not be offered as separate election offices.
     *
     * @deprecated Running mates are part of the main candidate's ticket.
     */
    case VICE_PRESIDENT = 'vice_president';

    /** @deprecated Running mates are part of the Governor's ticket. */
    case DEPUTY_GOVERNOR = 'deputy_governor';

    /** @deprecated Running mates are part of the Chairman's ticket. */
    case VICE_CHAIRMAN = 'vice_chairman';
}