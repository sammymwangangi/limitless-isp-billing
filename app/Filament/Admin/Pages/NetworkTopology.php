<?php

namespace App\Filament\Admin\Pages;

use App\Data\NetworkTopologyData;
use App\Livewire\Synthesizers\NetworkTopologyDataSynthesizer;
use App\Services\NetworkTopologyService;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Synthesize;
use Filament\Support\Facades\FilamentView;

class NetworkTopology extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';
    protected static ?string $navigationGroup = 'Network Management';
    protected static ?int $navigationSort = 1;
    protected static ?string $title = 'Network Topology';
    protected static ?string $slug = 'network-topology';
    
    private ?array $cachedTopologyData = null;
    
    public NetworkTopologyService $networkTopologyService;
    
    public function boot(): void
    {
        $this->networkTopologyService = app(NetworkTopologyService::class);
        $this->cachedTopologyData = (new NetworkTopologyData())->toArray();
    }

    public function mount(): void
    {
        $this->loadTopologyData();
    }
    
    #[On('poll')]
    public function poll(): void
    {
        $this->loadTopologyData();
        $this->dispatch('topology-updated', topology: $this->topology);
    }

    protected function loadTopologyData(): void
    {
        try {
            if (!isset($this->networkTopologyService)) {
                $this->networkTopologyService = app(NetworkTopologyService::class);
            }
            $data = $this->networkTopologyService->getTopologyData();
            $this->cachedTopologyData = NetworkTopologyData::fromArray($data)->toArray();
            $this->dispatch('topology-updated', ['topology' => $this->cachedTopologyData]);
        } catch (\Exception $e) {
            $this->cachedTopologyData = (new NetworkTopologyData())->toArray();
            $this->notify('error', 'Error loading topology data: ' . $e->getMessage());
            report($e);
        }
    }
    
    #[Computed]
    public function topologyData(): array
    {
        return $this->cachedTopologyData ?? (new NetworkTopologyData())->toArray();
    }
    
    protected static string $view = 'filament.admin.pages.network-topology';

    public function getViewData(): array
    {
        return [
            'topology' => $this->topologyData()
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
