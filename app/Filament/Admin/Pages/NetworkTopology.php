<?php

namespace App\Filament\Admin\Pages;

use App\Services\NetworkTopologyService;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Vite;
use Livewire\Attributes\Layout;

class NetworkTopology extends Page
{
    protected static string $view = 'filament.admin.pages.network-topology';
    protected static ?string $navigationIcon = 'heroicon-o-globe-alt';
    protected static ?string $navigationGroup = 'Network Management';
    protected static ?int $navigationSort = 1;
    protected static ?string $title = 'Network Topology';
    protected static ?string $slug = 'network-topology';

    protected $networkTopologyService;

    public function mount(NetworkTopologyService $networkTopologyService)
    {
        $this->networkTopologyService = $networkTopologyService;
    }

    public function getTopologyData()
    {
        return $this->networkTopologyService->getTopologyData();
    }

    public function getTopologyUpdates()
    {
        return $this->networkTopologyService->getTopologyUpdates();
    }

    protected function getViewData(): array
    {
        return [
            'topology' => $this->getTopologyData(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
