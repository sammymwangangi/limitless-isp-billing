<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Get your ISP up and running</x-slot>
        <x-slot name="description">
            {{ $completedCount }} of {{ $totalCount }} steps complete ({{ $percentComplete }}%)
        </x-slot>

        <div class="mb-4 h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
            <div class="h-2 rounded-full bg-primary-600" style="width: {{ $percentComplete }}%"></div>
        </div>

        <ul class="divide-y divide-gray-100 dark:divide-white/10">
            @foreach ($steps as $step)
                <li class="flex items-center justify-between gap-4 py-3">
                    <div class="flex items-start gap-3">
                        @if ($step['completed'])
                            <x-filament::icon icon="heroicon-s-check-circle" class="mt-0.5 h-6 w-6 text-success-600" />
                        @else
                            <x-filament::icon icon="heroicon-o-clock" class="mt-0.5 h-6 w-6 text-gray-400" />
                        @endif
                        <div>
                            <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $step['label'] }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $step['description'] }}</p>
                        </div>
                    </div>

                    @if (! $step['completed'] && $step['url'])
                        <x-filament::button tag="a" :href="$step['url']" size="sm" color="primary">
                            Set up
                        </x-filament::button>
                    @elseif ($step['completed'])
                        <span class="text-sm font-medium text-success-600">Done</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
