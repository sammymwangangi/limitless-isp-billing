<?php

namespace App\Livewire\Synthesizers;

use App\Data\NetworkTopologyData;
use Livewire\Mechanisms\HandleComponents\Synthesizers\Synthesizer;

class NetworkTopologyDataSynthesizer extends Synthesizer
{
    public static $key = 'network-topology';

    public function set($value)
    {
        if (is_array($value)) {
            // Handle case where value might be wrapped in an array
            $data = is_array($value[0] ?? null) ? $value[0] : $value;
            return NetworkTopologyData::fromArray($data);
        }

        return $value;
    }

    public function get($value)
    {
        if ($value instanceof NetworkTopologyData) {
            return $value->toArray();
        }

        return $value;
    }
}
