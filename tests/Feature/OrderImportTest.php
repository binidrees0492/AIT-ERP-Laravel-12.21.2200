<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OrderImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class OrderImportTest extends TestCase
{
    /**
     * Test viewing the imports workspace.
     */
    public function test_imports_page_can_be_rendered(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $response = $this->get('/imports');
        $response->assertStatus(200);
    }

    /**
     * Test creating a sample order and verifying all database records.
     */
    public function test_sample_order_generation_and_persistence(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $response = $this->post('/imports/sample');
        $response->assertSessionHas('success');
        $response->assertRedirect();

        // Verify order exists
        $order = DB::table('ord_orders')->latest('created_at')->first();
        $this->assertNotNull($order);

        $orderNumber = $order->pk_order_number;

        // Verify items
        $items = DB::table('ord_items')->where('fk_order_number', $orderNumber)->get();
        $this->assertGreaterThan(0, $items->count());

        // Verify item attributes
        $firstItemId = $items->first()->pk_item_id;
        $attrs = DB::table('ord_item_attributes')->where('fk_item_id', $firstItemId)->get();
        $this->assertGreaterThan(0, $attrs->count());

        // Verify billing details
        $billing = DB::table('ord_billing_details')->where('fk_order_number', $orderNumber)->get();
        $this->assertGreaterThan(0, $billing->count());

        // Verify production state
        $state = DB::table('prod_order_state')->where('pk_order_number', $orderNumber)->first();
        $this->assertNotNull($state);

        // Verify history entry
        $history = DB::table('prod_history')->where('fk_order_number', $orderNumber)->first();
        $this->assertNotNull($history);
    }

    /**
     * Test inspecting an order via the JSON API.
     */
    public function test_order_details_api_returns_structured_data(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        if (!$order) {
            $service = app(OrderImportService::class);
            $service->createSampleOrder($user);
            $order = DB::table('ord_orders')->first();
        }

        $response = $this->getJson("/imports/{$order->pk_order_number}");
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'order' => ['pk_order_number', 'customer_name', 'shipping_address'],
            'items',
            'billing',
            'history',
        ]);
    }

    /**
     * Test advancing an order to another production stage.
     */
    public function test_order_stage_transition(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        $stage = DB::table('prod_stages')->skip(1)->first();

        $response = $this->postJson("/imports/{$order->pk_order_number}/stage", [
            'stage_id' => $stage->pk_stage_id,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify in prod_order_state
        $state = DB::table('prod_order_state')->where('pk_order_number', $order->pk_order_number)->first();
        $this->assertEquals($stage->pk_stage_id, $state->fk_current_stage_id);
    }

    /**
     * Test CSV file upload ingestion.
     */
    public function test_csv_file_upload_ingestion(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $orderNum = 'CSV-' . uniqid();
        $csvContent = implode("\n", [
            'Order Number,Customer Name,Customer Email,Customer Phone,Order Date,Due Date,Priority,Shipping Address,SKU,Product Name,Quantity,Unit Cost,Total Cost',
            "{$orderNum},Falcon Logistics,ops@falcon.com,+1 800-555-1212,2026-11-04,2026-11-12,Rush Order,123 Cargo Way Dallas TX,AIT-CV-01,Heavy Industrial Tarpaulin,3,150.00,450.00",
        ]);

        $file = UploadedFile::fake()->createWithContent('test_orders.csv', $csvContent);

        $response = $this->post('/imports/upload', [
            'files' => [$file],
        ]);

        $response->assertSessionHas('success');
        $response->assertRedirect();

        // Verify imported
        $this->assertDatabaseHas('ord_orders', [
            'pk_order_number' => $orderNum,
            'customer_name' => 'Falcon Logistics',
        ]);

        $this->assertDatabaseHas('ord_items', [
            'fk_order_number' => $orderNum,
            'sku' => 'AIT-CV-01',
        ]);
    }

    /**
     * Test macro-enabled XLSM file upload ingestion.
     */
    public function test_xlsm_file_upload_ingestion(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $orderNum = 'XLSM-' . uniqid();

        // Generate a real XLSM spreadsheet using PhpSpreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Order Number');
        $sheet->setCellValue('B1', 'Customer Name');
        $sheet->setCellValue('C1', 'Customer Email');
        $sheet->setCellValue('D1', 'Customer Phone');
        $sheet->setCellValue('E1', 'Order Date');
        $sheet->setCellValue('F1', 'Due Date');
        $sheet->setCellValue('G1', 'Priority');
        $sheet->setCellValue('H1', 'Shipping Address');
        $sheet->setCellValue('I1', 'SKU');
        $sheet->setCellValue('J1', 'Product Name');
        $sheet->setCellValue('K1', 'Quantity');
        $sheet->setCellValue('L1', 'Unit Cost');
        $sheet->setCellValue('M1', 'Total Cost');

        $sheet->setCellValue('A2', $orderNum);
        $sheet->setCellValue('B2', 'Macro Logistics Corp');
        $sheet->setCellValue('C2', 'dispatch@macrologistics.com');
        $sheet->setCellValue('D2', '+1 555-888-9999');
        $sheet->setCellValue('E2', '2026-11-04');
        $sheet->setCellValue('F2', '2026-11-15');
        $sheet->setCellValue('G2', 'Rush Order');
        $sheet->setCellValue('H2', '777 Automated Way Chicago IL');
        $sheet->setCellValue('I2', 'AIT-MACRO-01');
        $sheet->setCellValue('J2', 'Heavy Duty Custom Machinery Shroud');
        $sheet->setCellValue('K2', 2);
        $sheet->setCellValue('L2', 210.00);
        $sheet->setCellValue('M2', 420.00);

        $tempPath = tempnam(sys_get_temp_dir(), 'xlsm_test_') . '.xlsm';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            'factory_orders.xlsm',
            'application/vnd.ms-excel.sheet.macroEnabled.12',
            null,
            true
        );

        $response = $this->post('/imports/upload', [
            'files' => [$uploadedFile],
        ]);

        @unlink($tempPath);

        $response->assertSessionHas('success');
        $response->assertRedirect();

        $this->assertDatabaseHas('ord_orders', [
            'pk_order_number' => $orderNum,
            'customer_name' => 'Macro Logistics Corp',
        ]);

        $this->assertDatabaseHas('ord_items', [
            'fk_order_number' => $orderNum,
            'sku' => 'AIT-MACRO-01',
        ]);
    }

    /**
     * Test archiving and restoring an order.
     */
    public function test_order_archive_toggle(): void
    {
        $user = User::first();
        $this->actingAs($user);

        $order = DB::table('ord_orders')->first();
        $this->assertEquals(0, $order->is_deleted);

        // Archive
        $response = $this->delete("/imports/{$order->pk_order_number}");
        $response->assertRedirect();

        $archivedOrder = DB::table('ord_orders')->where('pk_order_number', $order->pk_order_number)->first();
        $this->assertEquals(1, $archivedOrder->is_deleted);

        // Restore
        $this->delete("/imports/{$order->pk_order_number}");
        $restoredOrder = DB::table('ord_orders')->where('pk_order_number', $order->pk_order_number)->first();
        $this->assertEquals(0, $restoredOrder->is_deleted);
    }
}
