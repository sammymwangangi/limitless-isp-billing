<?php

namespace App\Console\Commands;

use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Models\Tenant;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ReconcileMpesaPayments extends Command
{
    protected $signature = 'payments:reconcile-mpesa {--tenant=} {--sandbox-only}';

    protected $description = 'Recover recent pending M-Pesa payments using authenticated gateway queries';

    public function handle(): int
    {
        if (tenancy()->initialized) {
            $this->error('Run reconciliation from the central context.');

            return self::FAILURE;
        }
        $checked = 0;
        $completed = 0;
        $records = MpesaTransaction::where('status', 'pending')
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(2)])
            ->when($this->option('tenant'), fn ($query, $id) => $query->where('tenant_id', $id))
            ->orderBy('id')->lazyById(100);

        foreach ($records as $record) {
            $tenant = Tenant::find($record->tenant_id);
            if (! $tenant || ($this->option('sandbox-only') && ($tenant->getDarajaCredentials()['env'] ?? '') !== 'sandbox')) {
                continue;
            }
            // Resolve central cache before tenancy changes cache prefixes. This
            // prevents the scheduler and lab worker from querying simultaneously.
            $cache = Cache::store();
            $lock = $cache->lock('mpesa-reconcile-'.$record->id, 120);
            if (! $lock->get()) {
                continue;
            }
            try {
                if (! $cache->add('mpesa-query-recent-'.$record->id, true, 120)) {
                    continue;
                }
                tenancy()->initialize($tenant);
                $payment = Payment::where('transaction_id', $record->checkout_request_id)
                    ->where('payment_method', 'mpesa')->where('status', 'pending')->first();
                if (! $payment) {
                    continue;
                }
                $result = PaymentService::forTenant($tenant)->checkPaymentStatus($payment);
                $checked++;
                if (($result['status'] ?? null) === 'completed') {
                    $completed++;
                }
            } catch (\Throwable $e) {
                Log::error('M-Pesa reconciliation failed', ['registry_id' => $record->id,
                    'exception' => get_class($e)]);
            } finally {
                if (tenancy()->initialized) {
                    tenancy()->end();
                }
                $lock->release();
            }
            if ($checked >= 50) {
                break;
            }
        }
        $this->info("Checked {$checked} pending payments; recovered {$completed}.");

        return self::SUCCESS;
    }
}
