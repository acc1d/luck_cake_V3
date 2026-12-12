<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesOrder extends Model
{
    public const STATES = ['Quotation', 'Quotation Sent', 'Sales Order'];

    protected $guarded = ['id'];

    protected $attributes = [
        'payment_terms' => 'Immediate Payment',
        'state' => 'Quotation',
        'invoice_status' => 'Nothing to Invoice',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date:Y-m-d',
            'confirmation_date' => 'date:Y-m-d',
            'untaxed_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    /**
     * Invoices associated with this sales order.
     * Kept as hasMany for the API response contract; the current schema
     * still enforces one invoice per sales order.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Backward-compatible singular relation used by historical seeder tests/code.
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
