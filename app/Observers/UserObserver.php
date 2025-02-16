<?php

namespace App\Observers;

use App\Models\User;
use App\Models\Customer;

class UserObserver
{
    public function created(User $user)
    {
        if ($user->type === 'customer' && !$user->customer_id) {
            // Try to find an existing customer with the same email
            $customer = Customer::where('email', $user->email)->first();
            
            if ($customer) {
                $user->customer_id = $customer->id;
                $user->save();
            }
        }
    }
}
