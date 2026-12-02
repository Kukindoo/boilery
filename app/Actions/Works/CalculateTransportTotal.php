<?php

namespace App\Actions\Works;

use App\Models\Work;

class CalculateTransportTotal
{
    public function handle(Work $work): string
    {
        $total = ($work->transport_rate_in_czk ?? 0) * (float) ($work->transport_distance_in_km ?? 0);

        return config('price.currency') . ' ' . number_format($total, 2, ',', ' ');
    }
}
