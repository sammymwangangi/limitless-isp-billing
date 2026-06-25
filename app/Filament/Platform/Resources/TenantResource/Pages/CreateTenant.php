<?php

namespace App\Filament\Platform\Resources\TenantResource\Pages;

use App\Filament\Platform\Resources\TenantResource;
use App\Models\Tenant;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Auto-generate a UUID-based tenant ID from the slug
        $data['id'] = Str::slug($data['slug']);

        // Set trial_ends_at for new trial tenants
        if ($data['plan'] === 'trial' && empty($data['trial_ends_at'])) {
            $data['trial_ends_at'] = now()->addDays(14);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $tenant = $this->record;
        $centralDomain = env('CENTRAL_DOMAIN', 'limitless.co.ke');

        $domains = [['domain' => $tenant->slug . '.' . $centralDomain]];
        if ($centralDomain !== 'limitless.co.ke') {
            $domains[] = ['domain' => $tenant->slug . '.limitless.co.ke'];
        }

        $tenant->domains()->createMany($domains);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
