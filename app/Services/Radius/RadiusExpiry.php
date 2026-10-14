<?php

namespace App\Services\Radius;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class RadiusExpiry
{
    public function set(string $username, CarbonInterface $deadline): void
    {
        // FreeRADIUS expiration computes a fresh Session-Timeout on each login
        // and rejects expired accounts. Epoch seconds avoid timezone ambiguity.
        DB::connection('radius')->table('radcheck')->updateOrInsert(
            ['username' => RadiusIdentity::username($username), 'attribute' => 'Expiration'],
            ['op' => ':=', 'value' => (string) $deadline->timestamp],
        );
    }
}
