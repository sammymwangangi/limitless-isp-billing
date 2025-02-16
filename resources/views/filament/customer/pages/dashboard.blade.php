<x-filament-panels::page>
    <x-filament::grid>
        <!-- Subscription Status Card -->
        <x-filament::grid.column>
            <x-filament::card>
                <div class="flex items-center gap-4">
                    <div>
                        <h2 class="text-lg font-bold tracking-tight">Subscription Status</h2>
                        <p class="text-sm text-gray-500">Your current subscription details</p>
                    </div>
                </div>
            </x-filament::card>
        </x-filament::grid.column>

        <!-- Billing Overview Card -->
        <x-filament::grid.column>
            <x-filament::card>
                <div class="flex items-center gap-4">
                    <div>
                        <h2 class="text-lg font-bold tracking-tight">Billing Overview</h2>
                        <p class="text-sm text-gray-500">Your billing and payment status</p>
                    </div>
                </div>
            </x-filament::card>
        </x-filament::grid.column>

        <!-- Usage Statistics Card -->
        <x-filament::grid.column>
            <x-filament::card>
                <div class="flex items-center gap-4">
                    <div>
                        <h2 class="text-lg font-bold tracking-tight">Usage Statistics</h2>
                        <p class="text-sm text-gray-500">Your internet usage statistics</p>
                    </div>
                </div>
            </x-filament::card>
        </x-filament::grid.column>
    </x-filament::grid>
</x-filament-panels::page>
