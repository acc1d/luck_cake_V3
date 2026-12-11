<?php

namespace App\Models;

use App\Models\Concerns\HasImageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Customer (pelanggan) modul Sales. */
class Customer extends Model
{
    use HasImageUrl;

    protected $guarded = ['id'];

    protected $attributes = [
        'customer_type' => 'Company',
        'country' => 'Indonesia',
        'payment_terms' => 'Immediate Payment',
        'status' => 'Active',
    ];

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
