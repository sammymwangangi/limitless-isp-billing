<?php

namespace App\Filament\Platform\Widgets;

use App\Models\Tenant;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class TenantGrowthChart extends ChartWidget
{
    protected static ?string $heading = 'New Tenants — Last 12 Weeks';
    protected static ?int $sort = 2;
    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $weeks  = collect(range(11, 0))->map(fn($i) => now()->startOfWeek()->subWeeks($i));
        $labels = $weeks->map(fn($w) => $w->format('d M'));

        $counts = $weeks->map(fn($w) => Tenant::whereBetween('created_at', [
            $w->copy()->startOfWeek(),
            $w->copy()->endOfWeek(),
        ])->count());

        return [
            'datasets' => [[
                'label'           => 'New ISPs',
                'data'            => $counts->values()->all(),
                'borderColor'     => '#6366f1',
                'backgroundColor' => 'rgba(99,102,241,0.15)',
                'fill'            => true,
                'tension'         => 0.3,
            ]],
            'labels' => $labels->values()->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
