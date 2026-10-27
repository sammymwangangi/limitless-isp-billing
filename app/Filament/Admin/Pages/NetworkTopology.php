<?php

namespace App\Filament\Admin\Pages;

use App\Data\NetworkTopologyData;
use App\Services\NetworkTopologyService;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

class NetworkTopology extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Network Topology';

    protected static ?string $slug = 'network-topology';

    private ?array $cachedTopologyData = null;

    public ?string $topologyError = null;

    public function boot(): void
    {
        $this->cachedTopologyData = (new NetworkTopologyData)->toArray();
    }

    public function mount(): void
    {
        $this->loadTopologyData();
    }

    #[On('poll')]
    public function poll(): void
    {
        if ($this->loadTopologyData()) {
            $this->dispatch('topology-updated', topology: $this->cachedTopologyData);
        }
    }

    protected function loadTopologyData(): bool
    {
        try {
            $data = app(NetworkTopologyService::class)->getTopologyData();
            $this->cachedTopologyData = NetworkTopologyData::fromArray($data)->toArray();
            $this->topologyError = null;

            return true;
        } catch (\Throwable $e) {
            $this->cachedTopologyData = (new NetworkTopologyData)->toArray();
            $this->topologyError = 'Unable to refresh network data. Please try again in a moment.';
            report($e);

            return false;
        }
    }

    #[Computed]
    public function topologyData(): array
    {
        return $this->cachedTopologyData ?? (new NetworkTopologyData)->toArray();
    }

    protected string $view = 'filament.admin.pages.network-topology';

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getViewData(): array
    {
        return [
            'topology' => $this->topologyData(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
