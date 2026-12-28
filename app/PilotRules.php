<?php

namespace App;

final class PilotRules
{
    public const DEFAULTS = [
        'min_viewers' => 1000,
        'green_finish' => 70,
        'green_signup' => 15,
        'pause_finish' => 50,
        'pause_signup' => 5,
    ];

    public const LABELS = [
        'greenlight' => 'Greenlight',
        'retest' => 'Retest',
        'pause' => 'Pause',
        'collecting' => 'Collecting data',
    ];

    public static function evaluate(array $pilot, array $rules): array
    {
        $needed = $rules['min_viewers'] - $pilot['tracked'];
        if ($needed > 0) {
            return ['decision' => 'collecting', 'reason' => number_format($needed).' more tracked '.($needed === 1 ? 'viewer' : 'viewers').' needed.'];
        }

        $finish = $pilot['completion'];
        $signup = $pilot['conversion'];
        $misses = [];
        if ($finish < $rules['green_finish']) {
            $misses[] = 'finish rate below '.(float) $rules['green_finish'].'%';
        }
        if ($signup < $rules['green_signup']) {
            $misses[] = 'signup rate below '.(float) $rules['green_signup'].'%';
        }
        if (! $misses) {
            return ['decision' => 'greenlight', 'reason' => 'Both targets met.'];
        }
        if ($finish < $rules['pause_finish'] && $signup < $rules['pause_signup']) {
            return ['decision' => 'pause', 'reason' => 'Finish rate below '.(float) $rules['pause_finish'].'% and signup rate below '.(float) $rules['pause_signup'].'%.'];
        }

        return ['decision' => 'retest', 'reason' => ucfirst(implode(' and ', $misses)).'.'];
    }
}
