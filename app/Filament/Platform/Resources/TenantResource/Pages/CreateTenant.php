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
        // Store only the subdomain slug — InitializeTenancyBySubdomain
        // extracts the first segment of the hostname before matching.
        $this->record->domains()->create(['domain' => $this->record->slug]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
