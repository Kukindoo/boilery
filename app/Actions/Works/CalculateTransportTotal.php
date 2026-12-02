<?php

namespace App\Actions\Works;

use App\Models\Work;

class CalculateTransportTotal
{
    /**
     * Return the total transport charge in cents.
     */
    public function handle(Work $work): int
    {
        $distanceInHundredths = (int) round((float) ($work->transport_distance_in_km ?? 0) * 100);

        return ($work->transport_rate_in_czk ?? 0) * $distanceInHundredths;
    }
}
