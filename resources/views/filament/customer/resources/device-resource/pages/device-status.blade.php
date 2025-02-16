<x-filament-panels::page>
    <x-filament::grid class="gap-4 lg:gap-8 mb-8">
        <x-filament::grid.column>
            <x-filament::section>
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-medium">Device Status</h2>
                        <p class="text-sm text-gray-500">
                            {{ $device->hostname ?? $device->mac_address }}
                        </p>
                    </div>
                    <div>
                        <span @class([
                            'px-3 py-1 rounded-full text-sm font-medium',
                            'bg-success-100 text-success-700' => $status,
                            'bg-danger-100 text-danger-700' => !$status,
                        ])>
                            {{ $status ? 'Online' : 'Offline' }}
                        </span>
                    </div>
                </div>
            </x-filament::section>
        </x-filament::grid.column>
    </x-filament::grid>

    <x-filament::grid class="gap-4 lg:gap-8 mb-8">
        <x-filament::grid.column>
            <x-filament::section>
                <h2 class="text-lg font-medium mb-4">Bandwidth Usage</h2>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-sm text-gray-500">Download</p>
                        <p class="text-lg font-medium">{{ $bandwidth['download'] }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Upload</p>
                        <p class="text-lg font-medium">{{ $bandwidth['upload'] }}</p>
                    </div>
                </div>
            </x-filament::section>
        </x-filament::grid.column>

        <x-filament::grid.column>
            <x-filament::section>
                <h2 class="text-lg font-medium mb-4">Signal Strength</h2>
                <div class="flex items-center">
                    <div class="flex-1">
                        <p class="text-lg font-medium">{{ $signal }}</p>
                        <p class="text-sm text-gray-500">Current Signal Strength</p>
                    </div>
                    @if (is_numeric($signal))
                        <div class="w-24">
                            @php
                                $signalQuality = match(true) {
                                    $signal >= -50 => 'Excellent',
                                    $signal >= -60 => 'Very Good',
                                    $signal >= -70 => 'Good',
                                    $signal >= -80 => 'Fair',
                                    default => 'Poor'
                                };
                                
                                $signalColor = match($signalQuality) {
                                    'Excellent', 'Very Good' => 'success',
                                    'Good' => 'info',
                                    'Fair' => 'warning',
                                    'Poor' => 'danger'
                                };
                            @endphp
                            <span @class([
                                'px-3 py-1 rounded-full text-sm font-medium',
                                "bg-{$signalColor}-100 text-{$signalColor}-700",
                            ])>
                                {{ $signalQuality }}
                            </span>
                        </div>
                    @endif
                </div>
            </x-filament::section>
        </x-filament::grid.column>
    </x-filament::grid>

    <x-filament::section>
        <h2 class="text-lg font-medium mb-4">Network Interfaces</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="text-left py-2 px-4">Name</th>
                        <th class="text-left py-2 px-4">Type</th>
                        <th class="text-left py-2 px-4">MAC Address</th>
                        <th class="text-left py-2 px-4">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($interfaces as $interface)
                        <tr class="border-b">
                            <td class="py-2 px-4">{{ $interface['name'] }}</td>
                            <td class="py-2 px-4">{{ $interface['type'] }}</td>
                            <td class="py-2 px-4">{{ $interface['mac-address'] ?? 'N/A' }}</td>
                            <td class="py-2 px-4">
                                <span @class([
                                    'px-2 py-1 rounded-full text-xs font-medium',
                                    'bg-success-100 text-success-700' => $interface['running'],
                                    'bg-danger-100 text-danger-700' => !$interface['running'],
                                ])>
                                    {{ $interface['running'] ? 'Up' : 'Down' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-4 text-center text-gray-500">
                                No interfaces found
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
