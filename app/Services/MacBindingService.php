<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\MacBinding;
use App\Models\Package;
use App\Services\Radius\RadiusProvisioner;

class MacBindingService
{
    public function __construct(protected RadiusProvisioner $radius)
    {
    }

    /**
     * Bind a MAC for hotspot auto-auth. Creates/updates the binding and a RADIUS
     * user keyed on the (normalised) MAC with the package's bandwidth.
     */
    public function bind(string $mac, ?Customer $customer = null, ?Package $package = null, ?string $description = null): MacBinding
    {
        $mac = MacBinding::normalizeMac($mac);

        $binding = MacBinding::updateOrCreate(
            ['mac_address' => $mac],
            [
                'customer_id' => $customer?->id,
                'package_id'  => $package?->id,
                'description' => $description,
                'status'      => 'active',
            ],
        );

        $this->radius->setUser($mac, $mac, array_filter([
            // Package speeds are Mbps; WISPr attributes require bits per second.
            'WISPr-Bandwidth-Max-Up'   => $package?->upload_speed * 1_000_000,
            'WISPr-Bandwidth-Max-Down' => $package?->download_speed * 1_000_000,
        ]));

        return $binding;
    }

    /** Block a bound MAC without deleting the record (revokes RADIUS access). */
    public function block(MacBinding $binding): MacBinding
    {
        $binding->update(['status' => 'blocked']);
        $this->radius->removeUser($binding->mac_address);

        return $binding;
    }

    /** Remove a binding entirely and revoke RADIUS access. */
    public function unbind(MacBinding $binding): void
    {
        $this->radius->removeUser($binding->mac_address);
        $binding->delete();
    }
}
