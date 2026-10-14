<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RadiusService
{
    protected $radiusDb;

    // Authentication types
    const AUTH_TYPE_PPPOE = 'pppoe';
    const AUTH_TYPE_HOTSPOT = 'hotspot';
    const AUTH_TYPE_PPTP = 'pptp';
    const AUTH_TYPE_L2TP = 'l2tp';

    // Attributes for different auth types
    protected $authTypeAttributes = [
        self::AUTH_TYPE_PPPOE => [
            'Service-Type' => 'Framed-User',
            'Framed-Protocol' => 'PPP',
            'Framed-MTU' => '1492',
        ],
        self::AUTH_TYPE_HOTSPOT => [
            'Service-Type' => 'Login-User',
            'Framed-Protocol' => 'HTTPS',
            'WISPr-Bandwidth-Max-Up' => '0',
            'WISPr-Bandwidth-Max-Down' => '0',
        ],
        self::AUTH_TYPE_PPTP => [
            'Service-Type' => 'Framed-User',
            'Framed-Protocol' => 'PPTP',
            'Framed-MTU' => '1436',
            'Framed-Pool' => 'pptp-pool',
            'MS-CHAP-Challenge' => '',
            'MS-CHAP-Response' => '',
        ],
        self::AUTH_TYPE_L2TP => [
            'Service-Type' => 'Framed-User',
            'Framed-Protocol' => 'L2TP',
            'Framed-MTU' => '1436',
            'Framed-Pool' => 'l2tp-pool',
            'Tunnel-Type' => 'L2TP',
            'Tunnel-Medium-Type' => 'IP',
            'Tunnel-Server-Endpoint' => '',
        ],
    ];

    // Rate limiting policies
    protected $rateLimitPolicies = [
        'standard' => [
            'Max-Daily-Session' => '86400',    // 24 hours in seconds
            'Max-Monthly-Session' => '2592000', // 30 days in seconds
            'Max-Daily-Traffic' => '0',         // Unlimited by default
            'Acct-Interim-Interval' => '300',   // 5 minutes
        ],
        'strict' => [
            'Max-Daily-Session' => '43200',     // 12 hours in seconds
            'Max-Monthly-Session' => '1296000', // 15 days in seconds
            'Max-Daily-Traffic' => '5368709120', // 5 GB
            'Acct-Interim-Interval' => '180',    // 3 minutes
        ],
    ];

    public function __construct()
    {
        try {
            Log::info('Initializing RadiusService, attempting to connect to RADIUS database');
            $this->radiusDb = DB::connection('radius');
            Log::info('Successfully connected to RADIUS database');
            
            // Test connection by running a simple query
            $tables = $this->radiusDb->select('SHOW TABLES');
            Log::info('RADIUS database tables: ' . json_encode($tables));
        } catch (\Exception $e) {
            Log::error('Failed to connect to RADIUS database: ' . $e->getMessage());
            Log::error('RADIUS DB Config: ' . json_encode([
                'Connection' => config('database.connections.radius.driver'),
                'Host' => config('database.connections.radius.host'),
                'Database' => config('database.connections.radius.database'),
                'Username' => config('database.connections.radius.username'),
                // Don't log the actual password
                'Password' => 'REDACTED'
            ]));
            // Set radiusDb to null to indicate connection failure
            $this->radiusDb = null;
        }
    }

    /**
     * Sync customer credentials with RADIUS
     */
    public function syncCustomerCredentials(Customer $customer)
    {
        Log::info("Syncing customer credentials for ID: {$customer->id}, Username: {$customer->radius_username}");
        Log::info("Customer active status: " . ($customer->is_active ? 'ACTIVE' : 'INACTIVE'));
        
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            // Check if radcheck table exists
            try {
                $tableExists = $this->radiusDb->select("SHOW TABLES LIKE 'radcheck'");
                Log::info("radcheck table exists: " . (count($tableExists) > 0 ? 'YES' : 'NO'));
            } catch (\Exception $e) {
                Log::error("Error checking radcheck table: {$e->getMessage()}");
            }
            
            // Check existing entries
            $existingEntries = $this->radiusDb->table('radcheck')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                ->get();
            Log::info("Existing radcheck entries for {$customer->radius_username}: " . count($existingEntries));
            foreach($existingEntries as $entry) {
                Log::info("Entry: {$entry->attribute}, Op: {$entry->op}, Value: [REDACTED]");
            }
            
            // Update or create radcheck entry for username
            Log::info("Updating password entry for {$customer->radius_username}");
            $this->radiusDb->table('radcheck')
                ->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($customer->radius_username),
                        'attribute' => 'Cleartext-Password'
                    ],
                    [
                        'op' => ':=',
                        'value' => $customer->radius_password
                    ]
                );

            // If customer is not active, add disabled check
            if (!$customer->is_active) {
                Log::info("Customer {$customer->radius_username} is inactive, adding Auth-Type=Reject");
                $this->radiusDb->table('radcheck')
                    ->updateOrInsert(
                        [
                            'username' => \App\Services\Radius\RadiusIdentity::username($customer->radius_username),
                            'attribute' => 'Auth-Type'
                        ],
                        [
                            'op' => ':=',
                            'value' => 'Reject'
                        ]
                    );
            } else {
                Log::info("Customer {$customer->radius_username} is active, removing any Auth-Type=Reject entries");
                // Remove any reject entries if customer is active
                $deleted = $this->radiusDb->table('radcheck')
                    ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                    ->where('attribute', 'Auth-Type')
                    ->where('value', 'Reject')
                    ->delete();
                Log::info("Deleted {$deleted} Auth-Type=Reject entries");
            }
            
            // Verify final state
            $finalEntries = $this->radiusDb->table('radcheck')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                ->get();
            Log::info("Final radcheck entries for {$customer->radius_username}: " . count($finalEntries));
            foreach($finalEntries as $entry) {
                Log::info("Final Entry: {$entry->attribute}, Op: {$entry->op}, Value: [REDACTED]");
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to sync customer credentials with RADIUS: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            return false;
        }
    }

    /**
     * Update customer usage from RADIUS accounting
     */
    public function updateCustomerUsage(Customer $customer)
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            $usage = $this->radiusDb->table('radacct')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                ->where('acctstoptime', '>=', now()->startOfMonth())
                ->sum('acctinputoctets') + 
                $this->radiusDb->table('radacct')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                ->where('acctstoptime', '>=', now()->startOfMonth())
                ->sum('acctoutputoctets');

            // Convert to MB
            $usageMB = round($usage / 1024 / 1024);

            // Update active subscription
            $activeSubscription = $customer->subscriptions()
                ->where('status', 'active')
                ->first();

            if ($activeSubscription) {
                $activeSubscription->update([
                    'data_used_mb' => $usageMB
                ]);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to update customer usage: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check and suspend overdue accounts
     */
    public function checkAndSuspendOverdueAccounts()
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            $overdueSubscriptions = Subscription::query()
                ->where('status', 'active')
                ->where('end_date', '<', now())
                ->get();

            foreach ($overdueSubscriptions as $subscription) {
                $customer = $subscription->customer;
                
                // Update subscription status
                $subscription->update(['status' => 'suspended']);
                
                // Deactivate customer in RADIUS
                $customer->update(['is_active' => false]);
                $this->syncCustomerCredentials($customer);
                
                // Log the suspension
                Log::info("Customer {$customer->id} suspended due to overdue subscription");
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to check and suspend overdue accounts: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get daily usage history for a customer
     */
    /**
     * Sync device credentials with RADIUS
     */
    public function syncDeviceCredentials(Device $device): bool
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            // Update or create radcheck entry for username/password
            $this->radiusDb->table('radcheck')
                ->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                        'attribute' => 'Cleartext-Password'
                    ],
                    [
                        'op' => ':=',
                        'value' => $device->password
                    ]
                );

            // Add auth type specific attributes
            if (isset($this->authTypeAttributes[$device->auth_type])) {
                foreach ($this->authTypeAttributes[$device->auth_type] as $attribute => $value) {
                    $this->radiusDb->table('radreply')
                        ->updateOrInsert(
                            [
                                'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                                'attribute' => $attribute
                            ],
                            [
                                'op' => ':=',
                                'value' => $value
                            ]
                        );
                }
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to sync device credentials with RADIUS: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Block device access in RADIUS
     */
    public function blockDeviceAccess(Device $device): bool
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            $this->radiusDb->table('radcheck')
                ->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                        'attribute' => 'Auth-Type'
                    ],
                    [
                        'op' => ':=',
                        'value' => 'Reject'
                    ]
                );

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to block device access in RADIUS: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Unblock device access in RADIUS
     */
    public function unblockDeviceAccess(Device $device): bool
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return false;
        }

        try {
            // Remove any reject entries
            $this->radiusDb->table('radcheck')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($device->username))
                ->where('attribute', 'Auth-Type')
                ->where('value', 'Reject')
                ->delete();

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to unblock device access in RADIUS: ' . $e->getMessage());
            return false;
        }
    }

    public function getDailyUsageHistory(Customer $customer, int $days = 30)
    {
        if (!$this->radiusDb) {
            Log::warning('RADIUS database connection not available');
            return collect();
        }

        try {
            return $this->radiusDb->table('radacct')
                ->select(
                    $this->radiusDb->raw('DATE(acctstarttime) as date'),
                    $this->radiusDb->raw('SUM(acctinputoctets + acctoutputoctets) as total_bytes')
                )
                ->where('username', \App\Services\Radius\RadiusIdentity::username($customer->radius_username))
                ->where('acctstarttime', '>=', now()->subDays($days))
                ->groupBy('date')
                ->orderBy('date', 'asc')
                ->get();
        } catch (\Exception $e) {
            Log::error('Failed to get daily usage history: ' . $e->getMessage());
            return collect();
        }
    }

    /**
     * Apply rate limiting policy to a device
     */
    public function applyRateLimitPolicy(Device $device, string $policyType = 'standard'): bool
    {
        if (!$this->radiusDb || !isset($this->rateLimitPolicies[$policyType])) {
            return false;
        }

        try {
            foreach ($this->rateLimitPolicies[$policyType] as $attribute => $value) {
                $this->radiusDb->table('radreply')
                    ->updateOrInsert(
                        [
                            'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                            'attribute' => $attribute
                        ],
                        [
                            'op' => ':=',
                            'value' => $value
                        ]
                    );
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to apply rate limit policy: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get active sessions for a device
     */
    public function getActiveSessions(Device $device): array
    {
        if (!$this->radiusDb) {
            return [];
        }

        try {
            return $this->radiusDb->table('radacct')
                ->where('username', \App\Services\Radius\RadiusIdentity::username($device->username))
                ->whereNull('acctstoptime')
                ->get([
                    'radacctid',
                    'acctstarttime',
                    'framedipaddress',
                    'callingstationid',
                    'nasipaddress',
                    'nasportid',
                ])
                ->toArray();
        } catch (\Exception $e) {
            Log::error('Failed to get active sessions: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Terminate specific session
     */
    public function terminateSession(int $sessionId): bool
    {
        // Changing accounting rows does not disconnect a router session.
        // Keep this fail-closed until an authenticated Disconnect-ACK is handled.
        return false;
    }

    /**
     * Apply bandwidth limits to a device
     */
    public function applyBandwidthLimits(Device $device, int $uploadKbps, int $downloadKbps): bool
    {
        if (!$this->radiusDb) {
            return false;
        }

        try {
            // Set upload limit
            $this->radiusDb->table('radreply')
                ->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                        'attribute' => 'WISPr-Bandwidth-Max-Up'
                    ],
                    [
                        'op' => ':=',
                        'value' => $uploadKbps
                    ]
                );

            // Set download limit
            $this->radiusDb->table('radreply')
                ->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($device->username),
                        'attribute' => 'WISPr-Bandwidth-Max-Down'
                    ],
                    [
                        'op' => ':=',
                        'value' => $downloadKbps
                    ]
                );

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to apply bandwidth limits: ' . $e->getMessage());
            return false;
        }
    }
}
