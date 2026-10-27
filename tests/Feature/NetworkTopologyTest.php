<?php

use App\Filament\Admin\Pages\NetworkTopology;
use App\Services\NetworkTopologyService;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

test('the topology page mounts with its data and responsive map assets', function () {
    $data = [
        'nodes' => [['id' => 'router_1', 'label' => 'Main router', 'type' => 'router']],
        'links' => [],
        'stats' => ['total_routers' => 1],
    ];
    $this->mock(NetworkTopologyService::class)->shouldReceive('getTopologyData')->once()->andReturn($data);

    Livewire::test(NetworkTopology::class)
        ->assertOk()
        ->assertSee('Network map')
        ->assertSee('Connected devices')
        ->assertSee('Main router')
        ->assertSee('x-load-src', false)
        ->assertSet('topologyError', null);
});

test('polling publishes a single named topology payload with fresh data', function () {
    $initial = ['nodes' => [], 'links' => [], 'stats' => ['total_devices' => 0]];
    $updated = ['nodes' => [['id' => 'device_1', 'label' => 'New CPE', 'type' => 'cpe', 'status' => 'active']], 'links' => [], 'stats' => ['total_devices' => 1]];
    $this->mock(NetworkTopologyService::class)->shouldReceive('getTopologyData')->twice()->andReturn($initial, $updated);

    Livewire::test(NetworkTopology::class)
        ->assertNotDispatched('topology-updated')
        ->call('poll')
        ->assertDispatched('topology-updated', fn ($event, $params) => $params['topology']['nodes'] === $updated['nodes']
            && $params['topology']['stats']['total_devices'] === 1
        )
        ->assertSet('topologyError', null);
});

test('failed refreshes show an error without replacing the last map and recover on retry', function () {
    $service = $this->mock(NetworkTopologyService::class);
    $service->shouldReceive('getTopologyData')->once()->ordered()->andReturn([]);
    $service->shouldReceive('getTopologyData')->once()->ordered()->andThrow(new RuntimeException('Private database details'));
    $service->shouldReceive('getTopologyData')->once()->ordered()->andReturn([]);

    Livewire::test(NetworkTopology::class)
        ->call('poll')
        ->assertSee('Unable to refresh network data')
        ->assertDontSee('Private database details')
        ->assertNotDispatched('topology-updated')
        ->call('poll')
        ->assertSet('topologyError', null)
        ->assertDispatched('topology-updated');
});
