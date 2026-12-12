<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'Kafe Kopi Senja',
            'street' => 'Jl. Soekarno Hatta No. 8',
            'city' => 'Malang',
            'email' => 'kafe@example.com',
        ]);
    }

    private function product(float $stock = 100): Product
    {
        return Product::create([
            'reference' => 'FG-001',
            'name' => 'Chocolate Cake',
            'track_inventory' => true,
            'qty_on_hand' => $stock,
            'sales_price' => 45000,
            'unit' => 'pcs',
        ]);
    }


    private function seedHistoricalSalesReferences(Customer $customer): void
    {
        foreach ([2, 3] as $number) {
            $salesOrder = SalesOrder::create([
                'reference' => 'S'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
                'customer_id' => $customer->id,
                'order_date' => now()->toDateString(),
                'state' => 'Sales Order',
                'invoice_status' => 'Fully Invoiced',
                'untaxed_amount' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
            ]);
            Delivery::create([
                'reference' => 'WH/OUT/'.str_pad((string) $number, 5, '0', STR_PAD_LEFT),
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $customer->id,
                'state' => 'Done',
            ]);
            Invoice::create([
                'reference' => 'INV/'.now()->format('Y').'/'.str_pad((string) ($number - 1), 5, '0', STR_PAD_LEFT),
                'sales_order_id' => $salesOrder->id,
                'customer_id' => $customer->id,
                'invoice_date' => now()->toDateString(),
                'state' => 'Posted',
                'payment_state' => 'Paid',
                'amount_due' => 0,
            ]);
        }
    }

    private function createConfirmedSalesOrder(Customer $customer, Product $product, float $quantity = 10): SalesOrder
    {
        $response = $this->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'lines' => [[
                'product_id' => $product->id,
                'quantity' => $quantity,
            ]],
        ])->assertCreated();

        $id = $response->json('id');
        $this->putJson("/api/sales-orders/{$id}", ['state' => 'Quotation Sent'])->assertOk();
        $this->putJson("/api/sales-orders/{$id}", ['state' => 'Sales Order'])->assertOk();

        return SalesOrder::findOrFail($id);
    }

    public function test_half_cent_sales_tax_is_rounded_up_without_float_error(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        $this->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'lines' => [[
                'product_id' => $product->id,
                'quantity' => 1,
                'unit_price' => '1.50',
            ]],
        ])->assertCreated()
            ->assertJsonPath('untaxed_amount', '1.50')
            ->assertJsonPath('tax_amount', '0.17')
            ->assertJsonPath('total_amount', '1.67');
    }

    public function test_sales_order_to_delivery_invoice_and_payment_flow(): void
    {
        $customer = $this->customer();
        $this->seedHistoricalSalesReferences($customer);
        $product = $this->product(100);
        $salesOrder = $this->createConfirmedSalesOrder($customer, $product, 10);

        $this->assertSame('S00004', $salesOrder->reference);
        $this->assertEquals(450000, (float) $salesOrder->untaxed_amount);
        $this->assertEquals(49500, (float) $salesOrder->tax_amount);
        $this->assertEquals(499500, (float) $salesOrder->total_amount);
        $this->assertSame('To Invoice', $salesOrder->invoice_status);

        $delivery = Delivery::where('sales_order_id', $salesOrder->id)->firstOrFail();
        $this->assertSame('WH/OUT/00004', $delivery->reference);
        $this->assertSame('Ready', $delivery->state);

        $this->postJson("/api/deliveries/{$delivery->id}/validate")
            ->assertOk()
            ->assertJsonPath('state', 'Done');
        $this->assertEquals(90, (float) $product->fresh()->qty_on_hand);

        $invoiceResponse = $this->postJson('/api/invoices', [
            'sales_order_id' => $salesOrder->id,
        ])->assertCreated()
            ->assertJsonPath('state', 'Draft')
            ->assertJsonPath('sales_order.lines.0.product.reference', 'FG-001');
        $invoiceId = $invoiceResponse->json('id');

        $this->getJson("/api/sales-orders/{$salesOrder->id}")
            ->assertOk()
            ->assertJsonStructure([
                'invoices' => [[
                    'id', 'sales_order_id', 'reference', 'state', 'payment_state', 'amount_due',
                ]],
            ]);
        $this->assertSame('Fully Invoiced', $salesOrder->fresh()->invoice_status);
        $this->assertEquals(499500, (float) Invoice::findOrFail($invoiceId)->amount_due);

        $this->postJson("/api/invoices/{$invoiceId}/confirm")
            ->assertOk()
            ->assertJsonPath('reference', 'INV/'.now()->format('Y').'/00003')
            ->assertJsonPath('state', 'Posted');

        $this->postJson("/api/invoices/{$invoiceId}/payments", [
            'payment_journal' => 'Bank',
            'payment_date' => now()->toDateString(),
            'payment_memo' => 'Pelunasan',
            'amount' => 499500,
        ])->assertOk()
            ->assertJsonPath('payment_state', 'Paid')
            ->assertJsonPath('amount_due', '0.00');
    }

    public function test_quotation_can_be_confirmed_directly_and_status_cannot_move_backwards(): void
    {
        $customer = $this->customer();
        $product = $this->product();

        $created = $this->postJson('/api/sales-orders', [
            'customer_id' => $customer->id,
            'lines' => [[
                'product_id' => $product->id,
                'quantity' => 2,
            ]],
        ])->assertCreated()
            ->assertJsonPath('state', 'Quotation')
            ->assertJsonPath('invoices', []);

        $salesOrderId = $created->json('id');

        $this->putJson("/api/sales-orders/{$salesOrderId}", [
            'state' => 'Sales Order',
        ])->assertOk()
            ->assertJsonPath('state', 'Sales Order')
            ->assertJsonPath('invoice_status', 'To Invoice');

        $this->assertDatabaseHas('deliveries', [
            'sales_order_id' => $salesOrderId,
            'state' => 'Ready',
        ]);

        $this->putJson("/api/sales-orders/{$salesOrderId}", [
            'state' => 'Quotation Sent',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('state');
    }

    public function test_delivery_rejects_insufficient_stock_without_changing_stock(): void
    {
        $customer = $this->customer();
        $product = $this->product(3);
        $salesOrder = $this->createConfirmedSalesOrder($customer, $product, 10);
        $delivery = Delivery::where('sales_order_id', $salesOrder->id)->firstOrFail();

        $this->postJson("/api/deliveries/{$delivery->id}/validate")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('stock');

        $this->assertEquals(3, (float) $product->fresh()->qty_on_hand);
        $this->assertSame('Ready', $delivery->fresh()->state);
    }

    public function test_deleting_draft_invoice_returns_sales_order_to_to_invoice(): void
    {
        $salesOrder = $this->createConfirmedSalesOrder($this->customer(), $this->product(), 1);
        $invoice = $this->postJson('/api/invoices', ['sales_order_id' => $salesOrder->id])
            ->assertCreated()
            ->json();

        $this->deleteJson("/api/invoices/{$invoice['id']}")->assertNoContent();
        $this->assertSame('To Invoice', $salesOrder->fresh()->invoice_status);
        $this->assertDatabaseMissing('invoices', ['id' => $invoice['id']]);
    }

    public function test_sales_order_cannot_be_edited_or_deleted_after_confirmation(): void
    {
        $salesOrder = $this->createConfirmedSalesOrder($this->customer(), $this->product(), 1);

        $this->putJson("/api/sales-orders/{$salesOrder->id}", ['payment_terms' => '15 Days'])
            ->assertUnprocessable();
        $this->deleteJson("/api/sales-orders/{$salesOrder->id}")->assertUnprocessable();
    }
}
