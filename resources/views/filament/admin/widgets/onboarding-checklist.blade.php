<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Get your ISP up and running</x-slot>
        <x-slot name="description">{{ $completedCount }} of {{ $totalCount }} required setup steps saved ({{ $percentComplete }}%). Complete the connection and payment tests before serving customers.</x-slot>

        {{--
            Inline styles (with CSS-var + hex fallbacks) so the card renders correctly
            without a custom Filament/Tailwind theme build. Vars theme it when present;
            fallbacks guarantee a correct light-mode appearance otherwise.
        --}}
        <div style="height:0.5rem;width:100%;background:rgb(var(--gray-200, 229 231 235));border-radius:9999px;overflow:hidden;margin-bottom:1.25rem;">
            <div style="height:0.5rem;width:{{ $percentComplete }}%;background:rgb(var(--primary-600, 79 70 229));border-radius:9999px;transition:width .3s;"></div>
        </div>

        <div style="display:flex;flex-direction:column;gap:0.625rem;">
            @foreach ($steps as $step)
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:0.875rem 1rem;border:1px solid rgb(var(--gray-200, 229 231 235));border-radius:0.75rem;">
                    <div style="display:flex;align-items:flex-start;gap:0.75rem;min-width:0;">
                        @if ($step['completed'])
                            <x-filament::icon
                                icon="heroicon-s-check-circle"
                                style="width:1.5rem;height:1.5rem;flex-shrink:0;color:rgb(var(--success-600, 22 163 74));"
                            />
                        @else
                            <x-filament::icon
                                icon="heroicon-o-clock"
                                style="width:1.5rem;height:1.5rem;flex-shrink:0;color:rgb(var(--gray-400, 156 163 175));"
                            />
                        @endif

                        <div style="min-width:0;">
                            <p style="margin:0;font-size:0.875rem;font-weight:600;color:rgb(var(--gray-950, 17 24 39));">
                                {{ $step['label'] }}
                            </p>
                            <p style="margin:0;font-size:0.8125rem;color:rgb(var(--gray-500, 107 114 128));">
                                {{ $step['description'] }}
                            </p>
                        </div>
                    </div>

                    <div style="flex-shrink:0;">
                        @if ($step['completed'])
                            <x-filament::badge color="success">Saved</x-filament::badge>
                        @elseif ($step['url'])
                            <x-filament::button tag="a" :href="$step['url']" size="sm">
                                Set up
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div style="margin-top:1rem;">
            <x-filament::button tag="a" :href="$guideUrl">Open setup and testing guide</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
