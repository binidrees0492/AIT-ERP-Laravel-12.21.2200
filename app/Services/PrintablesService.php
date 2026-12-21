<?php

namespace App\Services;

use App\Models\SysCompanySetting;
use Illuminate\Support\Facades\DB;

class PrintablesService
{
    /**
     * Get rich structured data for Purchase Order and Packing Slip
     */
    public function getOrderPrintData(string $orderNumber): ?array
    {
        $order = DB::table('ord_orders')
            ->where('pk_order_number', $orderNumber)
            ->first();

        if (!$order) {
            return null;
        }

        $items = DB::table('ord_items')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('order_index')
            ->get();

        $itemIds = $items->pluck('pk_item_id')->filter()->toArray();

        $attributesByItem = [];
        if (!empty($itemIds)) {
            $attrs = DB::table('ord_item_attributes')
                ->whereIn('fk_item_id', $itemIds)
                ->orderBy('display_order')
                ->get();

            foreach ($attrs as $attr) {
                $attributesByItem[$attr->fk_item_id][] = [
                    'name' => $attr->attribute_name,
                    'value' => $attr->attribute_value,
                    'is_note' => (bool)($attr->is_note ?? false),
                ];
            }
        }

        $billing = DB::table('ord_billing_details')
            ->where('fk_order_number', $orderNumber)
            ->orderBy('display_order')
            ->get();

        // Calculate totals
        $subtotal = 0;
        $shipping = 0;
        $tax = 0;
        $discount = 0;
        $total = 0;

        foreach ($billing as $bill) {
            $type = strtolower(trim($bill->billing_type));
            $val = (float)$bill->billing_value;
            if ($type === 'total') $total = $val;
            elseif ($type === 'shipping') $shipping = $val;
            elseif ($type === 'tax') $tax = $val;
            elseif ($type === 'discount') $discount = $val;
            elseif ($type === 'subtotal') $subtotal = $val;
        }

        $itemsFormatted = $items->map(function ($it) use ($attributesByItem) {
            $itAttrs = $attributesByItem[$it->pk_item_id] ?? [];
            return [
                'id' => $it->pk_item_id,
                'index' => $it->order_index,
                'sku' => $it->sku ?: 'SKU-' . $it->pk_item_id,
                'name' => $it->product_name,
                'option' => $it->product_option,
                'description' => $it->product_description,
                'unit_cost' => (float)$it->unit_cost,
                'total_cost' => (float)$it->total_cost,
                'qty_ordered' => (int)($it->qty_ordered ?: 1),
                'qty_shipped' => (int)($it->qty_shipped ?: 0),
                'qty_backordered' => (int)($it->qty_backordered ?: 0),
                'attributes' => $itAttrs,
            ];
        })->toArray();

        if ($subtotal === 0 && !empty($itemsFormatted)) {
            $subtotal = array_sum(array_column($itemsFormatted, 'total_cost'));
        }
        if ($total === 0) {
            $total = $subtotal + $shipping + $tax - $discount;
        }

        $company = [
            'name' => SysCompanySetting::get('company_name', 'AITCovers Enterprise'),
            'app_name' => SysCompanySetting::get('app_name', 'AITCovers ERP'),
            'logo' => SysCompanySetting::get('company_logo', 'uploads/core/logo_1791015813.jpg'),
            'address' => '100 Industrial Parkway, Suite 400',
            'phone' => '+1 (800) 555-0199',
            'email' => 'operations@aitcovers.com',
            'website' => 'www.aitcovers.com',
        ];

        return [
            'order_number' => $order->pk_order_number,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_phone' => $order->customer_phone,
            'vendor_name' => $order->vendor_name ?: 'AIT Manufacturing Division',
            'order_date' => $order->order_date,
            'due_date' => $order->due_date,
            'shipping_priority' => $order->shipping_priority ?: 'Standard Order',
            'shipping_method' => $order->shipping_method ?: 'Standard Ground',
            'carrier' => $order->carrier ?: 'DHL Express',
            'tracking_number' => $order->tracking_number,
            'shipping_address' => $order->shipping_address ?: $order->ship_to ?: 'N/A',
            'billing_address' => $order->billing_address ?: $order->bill_to ?: 'N/A',
            'order_notes' => $order->order_notes,
            'order_status' => $order->order_status,
            'items' => $itemsFormatted,
            'billing' => [
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'tax' => $tax,
                'discount' => $discount,
                'total' => $total,
            ],
            'company' => $company,
        ];
    }

    /**
     * Get order list for switcher
     */
    public function getOrderList(int $limit = 60): array
    {
        return DB::table('ord_orders')
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
            })
            ->select(['pk_order_number as order_number', 'customer_name', 'order_date', 'order_status'])
            ->orderBy('order_date', 'desc')
            ->take($limit)
            ->get()
            ->toArray();
    }
}
