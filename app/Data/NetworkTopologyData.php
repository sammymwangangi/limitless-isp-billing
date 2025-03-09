<?php

namespace App\Data;

class NetworkTopologyData
{
    private array $nodes = [];
    private array $links = [];
    private array $stats;

    public function __construct(array $data = [])
    {
        $this->nodes = $data['nodes'] ?? [];
        $this->links = $data['links'] ?? [];
        $this->stats = array_merge([
            'total_devices' => 0,
            'active_devices' => 0,
            'total_routers' => 0,
            'bandwidth' => [
                'total' => 0,
                'unit' => 'Mbps'
            ],
            'latency' => [
                'average' => 0,
                'unit' => 'ms'
            ],
            'ip_utilization' => [
                'used' => 0,
                'total' => 0
            ]
        ], $data['stats'] ?? []);
    }

    public function getNodes(): array
    {
        return $this->nodes;
    }

    public function getLinks(): array
    {
        return $this->links;
    }

    public function getStats(): array
    {
        return $this->stats;
    }

    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    public function toArray(): array
    {
        return [
            'nodes' => $this->nodes,
            'links' => $this->links,
            'stats' => $this->stats,
        ];
    }
}
