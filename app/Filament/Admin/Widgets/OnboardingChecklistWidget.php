<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Pages\PaymentMethodSettings;
use App\Filament\Admin\Pages\ProfileBranding;
use App\Filament\Admin\Pages\SmsPreferences;
use App\Filament\Admin\Resources\CustomerResource;
use App\Filament\Admin\Resources\PackageResource;
use App\Services\Onboarding\OnboardingChecklist;
use Filament\Widgets\Widget;

/**
 * Activation checklist shown at the top of the dashboard until every step is
 * complete. Completion is derived from real tenant state; each step deep-links
 * to the page/resource that completes it.
 */
class OnboardingChecklistWidget extends Widget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.onboarding-checklist';

    /**
     * Hide the card once onboarding is complete.
     */
    public static function canView(): bool
    {
        if (! tenant()) {
            return false;
        }

        return ! OnboardingChecklist::forCurrentTenant()->isComplete();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $checklist = OnboardingChecklist::forCurrentTenant();

        $urls = [
            OnboardingChecklist::STEP_BRANDING   => ProfileBranding::getUrl(),
            OnboardingChecklist::STEP_SMS        => SmsPreferences::getUrl(),
            OnboardingChecklist::STEP_PAYMENTS   => PaymentMethodSettings::getUrl(),
            OnboardingChecklist::STEP_PLAN       => PackageResource::getUrl('create'),
            OnboardingChecklist::STEP_SUBSCRIBER => CustomerResource::getUrl('create'),
        ];

        $steps = array_map(function (array $step) use ($urls) {
            $step['url'] = $urls[$step['key']] ?? null;

            return $step;
        }, $checklist->steps());

        return [
            'steps'           => $steps,
            'completedCount'  => $checklist->completedCount(),
            'totalCount'      => $checklist->totalCount(),
            'percentComplete' => $checklist->percentComplete(),
        ];
    }
}
