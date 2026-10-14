<?php

use App\Filament\Customer\Resources\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function makeInvoice(int $customerId, string $number, string $status = 'pending'): Invoice
{
    return Invoice::create([
        'customer_id'    => $customerId,
        'invoice_number' => $number,
        'amount'         => 1000,
        'tax_amount'     => 160,
        'total_amount'   => 1160,
        'status'         => $status,
        'due_date'       => now()->addDays(7),
    ]);
}

test('a customer only sees their own invoices in the portal', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('custinv', [
        'email' => 'me@example.com',
        'type'  => 'customer',
    ]);

    tenancy()->initialize($tenant);

    $mine = Customer::create([
        'name' => 'Me', 'email' => 'me@example.com', 'phone' => '0700111000',
        'address' => 'Addr', 'city' => 'Nairobi',
        'radius_username' => 'me.user', 'radius_password' => 'secret', 'is_active' => true,
    ]);
    $other = Customer::create([
        'name' => 'Other', 'email' => 'other@example.com', 'phone' => '0700111999',
        'address' => 'Addr', 'city' => 'Nairobi',
        'radius_username' => 'other.user', 'radius_password' => 'secret', 'is_active' => true,
    ]);

    makeInvoice($mine->id, 'INV-MINE');
    makeInvoice($other->id, 'INV-OTHER');

    // The portal query keys off the authenticated user's email.
    Auth::login($user);

    $numbers = InvoiceResource::getEloquentQuery()->pluck('invoice_number');

    expect($numbers)->toContain('INV-MINE')
        ->and($numbers)->not->toContain('INV-OTHER');

    Auth::logout();
    tenancy()->end();

    $this->destroyTenant($tenant);
});

test('the customer invoice resource is read-only', function () {
    expect(InvoiceResource::canCreate())->toBeFalse();
});
