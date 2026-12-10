<?php

namespace App\Services\Suppliers;

use App\Models\Order;

interface CancelsVerification
{
    public function cancelVerification(Order $order): bool;
}
