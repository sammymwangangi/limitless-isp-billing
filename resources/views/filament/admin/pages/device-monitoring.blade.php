<x-filament-panels::page>
    <x-filament::grid>
        <x-filament::grid.column span="12">
            {{ $this->getHeaderWidgets() }}
        </x-filament::grid.column>

        <x-filament::grid.column span="12">
            {{ $this->getFooterWidgets() }}
        </x-filament::grid.column>
    </x-filament::grid>
</x-filament-panels::page>
