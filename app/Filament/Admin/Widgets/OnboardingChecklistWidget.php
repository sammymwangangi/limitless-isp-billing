<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Pages\PaymentMethodSettings;
use App\Filament\Admin\Pages\ProfileBranding;
use App\Filament\Admin\Pages\SmsPreferences;
use App\Filament\Admin\Resources\CustomerResource;
use App\Filament\Admin\Resources\PackageResource;
use App\Filament\Admin\Resources\RouterResource;
use App\Filament\Admin\Pages\GettingStarted;
use App\Services\Onboarding\OnboardingChecklist;
use Filament\Widgets\Widget;

/**
 * Saved settings checklist. Keep the guide available after setup; saved settings
 * are not evidence that real network and payment tests have passed.
 */
class OnboardingChecklistWidget extends Widget
{
    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.onboarding-checklist';

    /**
     * Show the guide for an initialized tenant, including after setup.
     */
    public static function canView(): bool
    {
        if (! tenant()) {
            return false;
        }

        return true;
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
            OnboardingChecklist::STEP_ROUTER     => RouterResource::getUrl('index'),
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
            'guideUrl' => GettingStarted::getUrl(),
        ];
    }
}
