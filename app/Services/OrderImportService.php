<?php

namespace App\Services;

use App\Models\User;
use DateTime;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OrderImportService
{
    /** @var array<int, array>|null Cached category classification rules */
    protected ?array $cachedCategoryRules = null;

    /** @var array<int, array> Per-worksheet comments cache keyed by spl_object_id */
    protected array $commentsCache = [];

    /**
     * Process an array of uploaded files (.xlsx, .xls, .xlsm, .csv).
     */
    public function importUploadedFiles(array $files, ?User $user = null): array
    {
        $results = [
            'total_files' => count($files),
            'imported_orders' => [],
            'skipped_orders' => [],
            'errors' => [],
        ];

        foreach ($files as $file) {
            try {
                $fileResult = $this->importSingleFile($file, $user);
                $results['imported_orders'] = array_merge($results['imported_orders'], $fileResult['imported']);
                $results['skipped_orders'] = array_merge($results['skipped_orders'], $fileResult['skipped']);
                if (!empty($fileResult['errors'])) {
                    $results['errors'] = array_merge($results['errors'], $fileResult['errors']);
                }
            } catch (Exception $e) {
                $results['errors'][] = [
                    'file' => $file instanceof UploadedFile ? $file->getClientOriginalName() : (is_string($file) ? basename($file) : 'File'),
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * Ingest a single file.
     */
    public function importSingleFile(UploadedFile|string $file, ?User $user = null): array
    {
        $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalName = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($filePath);

        $spreadsheet = IOFactory::load($filePath);

        // Prefer named 'AIT PO' worksheet (matching reference Core PHP app)
        $wsPo = $spreadsheet->sheetNameExists('AIT PO')
            ? $spreadsheet->getSheetByName('AIT PO')
            : $spreadsheet->getActiveSheet();

        $wsPackingSlip = $spreadsheet->sheetNameExists('Packing Slip')
            ? $spreadsheet->getSheetByName('Packing Slip')
            : null;

        // Detect if this is a custom AIT PO format or a tabular format
        if ($spreadsheet->sheetNameExists('AIT PO') || $this->isCustomAitPoSheet($wsPo)) {
            return $this->parseAndPersistCustomPo($wsPo, $wsPackingSlip, $originalName, $filePath, $user);
        }

        return $this->parseAndPersistTabularSheet($wsPo, $originalName, $user);
    }

    /**
     * Determine if worksheet matches the AIT PO structure (Quantity in Col B starting row 14/15).
     */
    protected function isCustomAitPoSheet(Worksheet $worksheet): bool
    {
        $highestRow = min($worksheet->getHighestRow(), 40);
        for ($row = 14; $row <= $highestRow; $row++) {
            $val = $this->getCellValue($worksheet, 'B' . $row);
            if ($val !== null && is_numeric(trim((string) $val)) && trim((string) $val) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * Parse and persist custom AIT PO layout (ported with full parity from reference import_helpers.php & apis.php).
     */
    protected function parseAndPersistCustomPo(
        Worksheet $worksheet,
        ?Worksheet $wsPackingSlip,
        string $filename,
        string $filePath,
        ?User $user
    ): array {
        $orderNumber = $this->extractOrderNumber($worksheet, $filename);
        if (!$orderNumber) {
            throw new Exception("Unable to identify Order Number from file: {$filename}");
        }

        // Check duplicate
        $existing = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();
        if ($existing) {
            return [
                'imported' => [],
                'skipped' => [$orderNumber => 'Order already exists in database'],
                'errors' => [],
            ];
        }

        // External order ID (PO #: label if different from order number)
        $orderNumberFromSheet = $this->getResultByFindText($worksheet, 'PO #:', 1, 14, 1, 0);
        $externalOrderId = (!empty($orderNumberFromSheet) && $orderNumberFromSheet !== $orderNumber)
            ? $orderNumberFromSheet
            : null;

        // Vendor Info
        $vendorName = $this->getCellText($worksheet, 'B9');
        $vendorEmail = $this->getCellText($worksheet, 'B8');
        if (empty($vendorName)) {
            $vf = $this->getRangeByFindText($worksheet, 'VENDOR:', 1, 14);
            if ($vf) {
                $vendorName = $this->getCellText($worksheet, $vf['colLetter'] . ($vf['row'] + 1));
            }
        }
        if (empty($vendorEmail)) {
            $vendorEmail = $this->getResultByFindTextInColumn($worksheet, 'VENDOR:', 'A', 1, 14, 1, 0);
            if (empty($vendorEmail)) {
                $vendorEmail = $this->getResultByFindTextInColumn($worksheet, '@', 'A', 1, 14, 0, 0);
            }
        }

        // Ship To / Bill To labels on AIT PO sheet
        $shipTo = $this->getResultByFindText($worksheet, 'SHIP TO:', 1, 14, 1, 0);
        if (empty($shipTo)) {
            $sf = $this->getRangeByFindText($worksheet, 'SHIP TO:', 1, 14);
            if ($sf) {
                $shipTo = $this->getCellText($worksheet, $sf['colLetter'] . ($sf['row'] + 1));
            }
        }
        $billTo = $this->getResultByFindText($worksheet, 'BILL TO:', 1, 14, 1, 0);
        if (empty($billTo)) {
            $bf = $this->getRangeByFindText($worksheet, 'BILL TO:', 1, 14);
            if ($bf) {
                $billTo = $this->getCellText($worksheet, $bf['colLetter'] . ($bf['row'] + 1));
            }
        }

        // Shipping Method (e.g., B13="Shipping:" -> C13="PP-ADD")
        $shippingMethod = $this->getResultByFindText($worksheet, 'Shipping:', 1, 14, 1, 0);
        if (empty($shippingMethod)) {
            $shippingMethod = $this->getResultByFindTextPartial($worksheet, 'Shipping Method:', 1, 14, 1, 0);
        }
        if (empty($shippingMethod)) {
            $shippingMethod = $this->getResultByFindText($worksheet, 'PP-ADD', 1, 14, 0, 0);
        }

        // Order Date, Priority & Business-Day Due Date
        $orderDate = $this->extractOrderDate($worksheet);
        $priority = $this->extractShippingPriority($worksheet);
        $dueDate = $this->calculateDueDate($orderDate, $priority);

        // Billing Summary & Order-Level Notes
        $billing = $this->extractBillingSummary($worksheet);
        $orderNotes = $this->captureOrderLevelNotes($worksheet);

        // Customer & Address Info: prefer 'Packing Slip' sheet (exact reference behavior), fallback to 'AIT PO'
        $shippingAddress = '';
        $billingAddress = '';
        if ($wsPackingSlip) {
            $shippingAddress = $this->extractMultiRowAddress($wsPackingSlip, 'Shipping address', 2, 13);
            $billingAddress = $this->extractMultiRowAddress($wsPackingSlip, 'Billing address', 2, 13);
        }
        if ($shippingAddress === '') {
            $shippingAddress = $this->extractMultiRowAddress($worksheet, 'Ship To', 2, 13);
        }
        if ($billingAddress === '') {
            $billingAddress = $this->extractMultiRowAddress($worksheet, 'Bill To', 2, 13);
        }
        $shippingAddress = $this->cleanAddress($shippingAddress);
        $billingAddress = $this->cleanAddress($billingAddress);

        // Reference app parses customer info from billingAddress first, falling back to shippingAddress
        $customerInfo = $this->parseCustomerInfo($billingAddress !== '' ? $billingAddress : $shippingAddress);
        if (($customerInfo['name'] === '' || $customerInfo['name'] === 'Valued Customer') && $shippingAddress !== '') {
            $shipCust = $this->parseCustomerInfo($shippingAddress);
            if ($shipCust['name'] !== '') {
                $customerInfo['name'] = $shipCust['name'];
            }
            if (empty($customerInfo['email']) && !empty($shipCust['email'])) {
                $customerInfo['email'] = $shipCust['email'];
            }
            if (empty($customerInfo['phone']) && !empty($shipCust['phone'])) {
                $customerInfo['phone'] = $shipCust['phone'];
            }
        }

        // Line Items, Attributes, Comments, Notes & Images
        [$items, $itemStartRows] = $this->extractPoItems($worksheet);
        if (empty($items)) {
            throw new Exception("No items found in the purchase order: {$filename}");
        }

        $savedImagesByItem = $this->extractAndSaveImages($worksheet, $orderNumber, $itemStartRows);

        return $this->persistOrder(
            orderNumber: $orderNumber,
            externalOrderId: $externalOrderId,
            customerInfo: $customerInfo,
            vendorName: $vendorName ?: null,
            vendorEmail: $vendorEmail ?: null,
            shipTo: $shipTo ?: null,
            billTo: $billTo ?: null,
            shippingAddress: $shippingAddress,
            billingAddress: $billingAddress,
            shippingMethod: $shippingMethod ?: null,
            orderNotes: $orderNotes ?: null,
            orderDate: $orderDate,
            dueDate: $dueDate,
            priority: $priority,
            sourceFilename: $filename,
            sourceFilePath: $filePath,
            billing: $billing,
            items: $items,
            savedImagesByItem: $savedImagesByItem,
            user: $user
        );
    }

    /**
     * Parse standard tabular CSV or Excel sheets (Row 1 headers).
     */
    protected function parseAndPersistTabularSheet(Worksheet $worksheet, string $filename, ?User $user): array
    {
        $highestRow = $worksheet->getHighestRow();
        $highestCol = $worksheet->getHighestColumn();
        $highestColIndex = Coordinate::columnIndexFromString($highestCol);

        $headers = [];
        for ($col = 1; $col <= $highestColIndex; $col++) {
            $colLetter = Coordinate::stringFromColumnIndex($col);
            $val = trim((string) $worksheet->getCell($colLetter . '1')->getValue());
            $headers[strtolower($val)] = $colLetter;
        }

        $imported = [];
        $skipped = [];
        $errors = [];
        $ordersMap = [];

        for ($row = 2; $row <= $highestRow; $row++) {
            $orderNoCol = $headers['order number'] ?? $headers['order #'] ?? $headers['order_number'] ?? $headers['po #'] ?? 'A';
            $orderNumber = trim((string) $worksheet->getCell($orderNoCol . $row)->getValue());

            if (empty($orderNumber)) {
                continue;
            }

            if (!isset($ordersMap[$orderNumber])) {
                $custCol = $headers['customer'] ?? $headers['customer name'] ?? $headers['customer_name'] ?? 'B';
                $emailCol = $headers['email'] ?? $headers['customer email'] ?? 'C';
                $phoneCol = $headers['phone'] ?? $headers['customer phone'] ?? 'D';
                $dateCol = $headers['order date'] ?? $headers['date'] ?? 'E';
                $dueCol = $headers['due date'] ?? 'F';
                $prioCol = $headers['priority'] ?? $headers['shipping priority'] ?? 'G';
                $shipCol = $headers['shipping address'] ?? $headers['address'] ?? 'H';

                $ordersMap[$orderNumber] = [
                    'order_number' => $orderNumber,
                    'customer_name' => trim((string) $worksheet->getCell($custCol . $row)->getValue()) ?: 'Direct Customer',
                    'customer_email' => trim((string) $worksheet->getCell($emailCol . $row)->getValue()),
                    'customer_phone' => trim((string) $worksheet->getCell($phoneCol . $row)->getValue()),
                    'order_date' => $this->normalizeDate($worksheet->getCell($dateCol . $row)->getValue()) ?? now()->toDateString(),
                    'due_date' => $this->normalizeDate($worksheet->getCell($dueCol . $row)->getValue()) ?? now()->addDays(15)->toDateString(),
                    'priority' => trim((string) $worksheet->getCell($prioCol . $row)->getValue()) ?: 'Standard Order',
                    'shipping_address' => trim((string) $worksheet->getCell($shipCol . $row)->getValue()),
                    'billing_address' => trim((string) $worksheet->getCell($shipCol . $row)->getValue()),
                    'items' => [],
                    'billing' => ['subtotal' => 0, 'discount' => 0, 'tax' => 0, 'shipping' => 0, 'payment_method' => '', 'total' => 0],
                ];
            }

            $skuCol = $headers['sku'] ?? $headers['part #'] ?? 'I';
            $prodCol = $headers['product'] ?? $headers['product name'] ?? $headers['item'] ?? 'J';
            $qtyCol = $headers['quantity'] ?? $headers['qty'] ?? 'K';
            $costCol = $headers['unit cost'] ?? $headers['price'] ?? 'L';
            $totCol = $headers['total'] ?? $headers['total cost'] ?? 'M';

            $qty = max(1, (int) $worksheet->getCell($qtyCol . $row)->getValue());
            $unitCost = $this->extractNumber($this->getCellValue($worksheet, $costCol . $row));
            $totalCost = $this->extractNumber($this->getCellValue($worksheet, $totCol . $row));
            if ($totalCost <= 0) {
                $totalCost = $qty * $unitCost;
            }

            $ordersMap[$orderNumber]['items'][] = [
                'order_index' => count($ordersMap[$orderNumber]['items']) + 1,
                'sku' => trim((string) $worksheet->getCell($skuCol . $row)->getValue()) ?: 'CUSTOM-COVER',
                'product_name' => trim((string) $worksheet->getCell($prodCol . $row)->getValue()) ?: 'Custom Equipment Cover',
                'qty_ordered' => $qty,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'attributes' => [],
            ];

            $ordersMap[$orderNumber]['billing']['total'] += $totalCost;
            $ordersMap[$orderNumber]['billing']['subtotal'] += $totalCost;
        }

        foreach ($ordersMap as $orderNumber => $ord) {
            $existing = DB::table('ord_orders')->where('pk_order_number', $orderNumber)->first();
            if ($existing) {
                $skipped[$orderNumber] = 'Order already exists';
                continue;
            }

            $res = $this->persistOrder(
                orderNumber: $orderNumber,
                externalOrderId: $orderNumber,
                customerInfo: [
                    'name' => $ord['customer_name'],
                    'email' => $ord['customer_email'],
                    'phone' => $ord['customer_phone'],
                ],
                vendorName: null,
                vendorEmail: null,
                shipTo: null,
                billTo: null,
                shippingAddress: $ord['shipping_address'],
                billingAddress: $ord['billing_address'],
                shippingMethod: null,
                orderNotes: null,
                orderDate: $ord['order_date'],
                dueDate: $ord['due_date'],
                priority: $ord['priority'],
                sourceFilename: $filename,
                sourceFilePath: null,
                billing: $ord['billing'],
                items: $ord['items'],
                savedImagesByItem: [],
                user: $user
            );

            $imported = array_merge($imported, $res['imported']);
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Persist order and all related tables in an atomic transaction.
     */
    protected function persistOrder(
        string $orderNumber,
        ?string $externalOrderId,
        array $customerInfo,
        ?string $vendorName,
        ?string $vendorEmail,
        ?string $shipTo,
        ?string $billTo,
        string $shippingAddress,
        string $billingAddress,
        ?string $shippingMethod,
        ?string $orderNotes,
        string $orderDate,
        string $dueDate,
        string $priority,
        string $sourceFilename,
        ?string $sourceFilePath,
        array $billing,
        array $items,
        array $savedImagesByItem,
        ?User $user
    ): array {
        $empId = $user?->pk_employee_id ?? 2;
        $empName = $user?->full_name ?? 'System Importer';

        // Detect revised order (matching reference apis.php + explicit suffix check)
        $parts = explode('-', $orderNumber);
        $baseOrderNumber = $parts[0];
        $revisionOf = null;
        $isRevised = false;

        if (count($parts) > 1) {
            $priorOrder = DB::table('ord_orders')
                ->where('pk_order_number', 'like', $baseOrderNumber . '-%')
                ->where('pk_order_number', '!=', $orderNumber)
                ->orderBy('pk_order_number', 'asc')
                ->value('pk_order_number');

            $lastPart = end($parts);
            $hasRevisionSuffix = (ctype_digit($lastPart) && (int)$lastPart > 0) || (bool)preg_match('/^R\d+$/i', $lastPart);

            if ($priorOrder || $hasRevisionSuffix) {
                $isRevised = true;
                $revisionOf = $priorOrder ?: ($baseOrderNumber . '-00');
            }
        }

        $initialStage = null;
        if ($isRevised) {
            $initialStage = DB::table('prod_stages')
                ->where('is_active', 1)
                ->where('stage_name', 'Revised Order')
                ->first();
        }
        if (!$initialStage) {
            $initialStage = DB::table('prod_stages')
                ->where('is_active', 1)
                ->orderBy('stage_order', 'asc')
                ->first();
        }
        $defaultStageId = $initialStage->pk_stage_id ?? 1;
        $initialStatus = $initialStage->stage_name ?? ($isRevised ? 'Revised Order' : 'New Order');

        DB::beginTransaction();
        try {
            // 1. Master Order
            DB::table('ord_orders')->insert([
                'pk_order_number' => $orderNumber,
                'external_order_id' => $externalOrderId,
                'vendor_name' => $vendorName,
                'vendor_email' => $vendorEmail,
                'customer_name' => ($customerInfo['name'] ?? '') ?: 'Customer',
                'customer_email' => ($customerInfo['email'] ?? '') ?: null,
                'customer_phone' => ($customerInfo['phone'] ?? '') ?: null,
                'ship_to' => $shipTo,
                'bill_to' => $billTo,
                'shipping_address' => $shippingAddress ?: 'N/A',
                'billing_address' => $billingAddress ?: $shippingAddress,
                'shipping_method' => $shippingMethod,
                'order_notes' => $orderNotes,
                'order_date' => $orderDate,
                'due_date' => $dueDate,
                'shipping_priority' => $priority,
                'order_status' => $initialStatus,
                'is_revised' => $isRevised ? 1 : 0,
                'revision_of' => $revisionOf,
                'fulfillment_status' => 'Pending',
                'source_filename' => $sourceFilename,
                'source_file_path' => $sourceFilePath,
                'created_by_name' => $empName,
                'is_active' => 1,
                'is_deleted' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 2. Billing Details (including Payment Method)
            $billingRows = [
                ['Subtotal', (float) ($billing['subtotal'] ?? 0), null, 1],
                ['Discount', (float) ($billing['discount'] ?? 0), null, 2],
                ['Tax', (float) ($billing['tax'] ?? 0), null, 3],
                ['Shipping', (float) ($billing['shipping'] ?? 0), null, 4],
                ['Total', (float) ($billing['total'] ?? 0), null, 5],
                ['Payment Method', null, !empty($billing['payment_method']) ? $billing['payment_method'] : null, 6],
            ];
            foreach ($billingRows as [$bType, $bVal, $bText, $dispOrder]) {
                DB::table('ord_billing_details')->insert([
                    'fk_order_number' => $orderNumber,
                    'billing_type' => $bType,
                    'billing_value' => $bVal,
                    'billing_text' => $bText,
                    'display_order' => $dispOrder,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 3. Line Items, Attributes & Embedded Images
            foreach ($items as $itemIndex => $item) {
                $itemImages = $savedImagesByItem[$itemIndex] ?? [];
                $imageNamesStr = !empty($itemImages)
                    ? implode(', ', array_column($itemImages, 'filename'))
                    : null;

                $itemId = DB::table('ord_items')->insertGetId([
                    'fk_order_number' => $orderNumber,
                    'order_index' => $item['order_index'],
                    'sku' => ($item['sku'] ?? '') ?: null,
                    'product_name' => ($item['product_name'] ?? '') ?: 'Custom Cover Item',
                    'product_option' => $item['product_option'] ?? null,
                    'product_description' => $item['product_description'] ?? null,
                    'unit_cost' => (float) $item['unit_cost'],
                    'total_cost' => (float) $item['total_cost'],
                    'qty_ordered' => (int) $item['qty_ordered'],
                    'qty_shipped' => 0,
                    'item_notes' => $item['item_notes'] ?? null,
                    'product_url' => $item['product_url'] ?? null,
                    'image_names' => $imageNamesStr,
                    'source_row' => $item['source_row'] ?? null,
                    'fk_fulfillment_status_id' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if (!empty($item['attributes'])) {
                    foreach ($item['attributes'] as $attr) {
                        DB::table('ord_item_attributes')->insert([
                            'fk_item_id' => $itemId,
                            'attribute_name' => $this->cleanText($attr['attribute_name']),
                            'attribute_value' => $this->cleanText($attr['attribute_value']),
                            'attribute_type' => $attr['attribute_type'] ?? 'qty_based_material',
                            'comments' => isset($attr['comment']) && $attr['comment'] !== '' ? $this->cleanText($attr['comment']) : null,
                            'is_note' => !empty($attr['is_note']) ? 1 : 0,
                            'note_type' => $attr['note_type'] ?? null,
                            'source_column' => $attr['source_column'] ?? null,
                            'source_row' => $attr['source_row'] ?? null,
                            'display_order' => $attr['display_order'] ?? 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                if (!empty($itemImages)) {
                    foreach ($itemImages as $img) {
                        DB::table('ord_images')->insert([
                            'fk_order_number' => $orderNumber,
                            'fk_item_id' => $itemId,
                            'image_filename' => $img['filename'],
                            'image_path' => $img['path'],
                            'image_index' => $img['index'],
                            'file_type' => $img['extension'],
                            'is_primary' => $img['index'] == 1 ? 1 : 0,
                            'image_size' => $img['size'] ?? null,
                            'image_width' => $img['width'] ?? null,
                            'image_height' => $img['height'] ?? null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            // 4. Production State
            DB::table('prod_order_state')->insert([
                'pk_order_number' => $orderNumber,
                'fk_current_stage_id' => $defaultStageId,
                'fk_updated_by_employee_id' => $empId,
                'updated_at' => now(),
            ]);

            // 5. History Audit Event
            DB::table('prod_history')->insert([
                'fk_order_number' => $orderNumber,
                'fk_action_id' => 1, // STAGE_CHANGE
                'fk_stage_id' => $defaultStageId,
                'fk_changed_by_employee_id' => $empId,
                'description' => "Order imported from spreadsheet ({$sourceFilename}) with " . count($items) . " line item(s).",
                'changed_at' => now(),
            ]);

            // 6. Integration Log
            try {
                DB::table('ord_integration_log')->insert([
                    'fk_order_number' => $orderNumber,
                    'integration_type' => 'EXCEL_IMPORT',
                    'external_system' => 'Spreadsheet',
                    'external_order_id' => $orderNumber,
                    'action' => 'IMPORT_ORDER',
                    'status' => 'Success',
                    'request_payload' => json_encode(['file' => $sourceFilename, 'items_count' => count($items)]),
                    'completed_at' => now(),
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // Non-critical log insert
            }

            DB::commit();

            return [
                'imported' => [$orderNumber],
                'skipped' => [],
                'errors' => [],
            ];
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Create a realistic sample order directly for instantaneous verification and testing.
     */
    public function createSampleOrder(?User $user = null): string
    {
        $counter = DB::table('ord_orders')->count() + 1;
        $orderNumber = sprintf("PO-%s-%03d", date('Ym'), $counter);

        $sampleItems = [
            [
                'order_index' => 1,
                'sku' => 'AIT-V18-HD-BLK',
                'product_name' => 'Heavy Duty 18oz Industrial Generator Cover',
                'qty_ordered' => 2,
                'unit_cost' => 189.50,
                'total_cost' => 379.00,
                'attributes' => [
                    ['attribute_name' => 'Dimensions', 'attribute_value' => '84" L x 48" W x 36" H', 'display_order' => 1],
                    ['attribute_name' => 'Fabric Spec', 'attribute_value' => 'Vinyl 18oz HD - Matte Black', 'display_order' => 2],
                    ['attribute_name' => 'Cover Split', 'attribute_value' => 'Dual Heavy-Duty Zipper Splits', 'display_order' => 3],
                    ['attribute_name' => 'Tie Downs', 'attribute_value' => 'Brass Grommets every 12" with Drawstring', 'display_order' => 4],
                    ['attribute_name' => 'Weather Rating', 'attribute_value' => 'UV & Extreme Weather Resistant -40F', 'display_order' => 5],
                ],
            ],
            [
                'order_index' => 2,
                'sku' => 'AIT-P600-TAN',
                'product_name' => '600D Weatherproof Marine Equipment Shroud',
                'qty_ordered' => 1,
                'unit_cost' => 125.00,
                'total_cost' => 125.00,
                'attributes' => [
                    ['attribute_name' => 'Dimensions', 'attribute_value' => '60" L x 30" W x 40" H', 'display_order' => 1],
                    ['attribute_name' => 'Fabric Spec', 'attribute_value' => '600D Polyester - Desert Tan', 'display_order' => 2],
                    ['attribute_name' => 'Air Vents', 'attribute_value' => 'Dual Moisture Breathable Vents', 'display_order' => 3],
                    ['attribute_name' => 'Fastening', 'attribute_value' => 'Elastic Hem with Quick-Click Buckles', 'display_order' => 4],
                ],
            ],
        ];

        $billing = [
            'subtotal' => 504.00,
            'discount' => 25.00,
            'tax' => 38.32,
            'shipping' => 19.99,
            'payment_method' => 'Corporate Card',
            'total' => 537.31,
        ];

        $customer = [
            'name' => 'Apex Marine Logistics LLC',
            'email' => 'operations@apexmarinelogistics.com',
            'phone' => '+1 (555) 782-9014',
        ];

        $shippingAddress = "Apex Marine Logistics LLC|14800 Gulf Freeway, Dock 4|Houston, TX 77034|United States";

        $this->persistOrder(
            orderNumber: $orderNumber,
            externalOrderId: $orderNumber,
            customerInfo: $customer,
            vendorName: 'AITCovers Manufacturing',
            vendorEmail: 'orders@aitcovers.com',
            shipTo: 'Apex Marine Logistics LLC',
            billTo: 'Apex Marine Logistics LLC',
            shippingAddress: $shippingAddress,
            billingAddress: $shippingAddress,
            shippingMethod: 'Rush Freight',
            orderNotes: 'Sample generated test order',
            orderDate: now()->toDateString(),
            dueDate: $this->calculateDueDate(now()->toDateString(), 'Rush Order'),
            priority: 'Rush Order',
            sourceFilename: 'Sample_Industrial_Order.xlsx',
            sourceFilePath: null,
            billing: $billing,
            items: $sampleItems,
            savedImagesByItem: [],
            user: $user
        );

        return $orderNumber;
    }

    /* ══════════════════════════════════════════════════════════════
       HELPER PARSERS (Ported from reference import_helpers.php & notes_helpers.php)
       ══════════════════════════════════════════════════════════════ */

    protected function extractOrderNumber(Worksheet $worksheet, string $filename): ?string
    {
        $candidates = [
            $this->getCellText($worksheet, 'J3'),
            $this->getCellText($worksheet, 'F3'),
            $this->getResultByFindText($worksheet, 'PO #:', 1, 14, 1, 0),
            $this->getResultByFindText($worksheet, 'Order #:', 1, 14, 1, 0),
            $this->getResultByFindText($worksheet, 'PO#', 1, 14, 1, 0),
            $this->getResultByFindText($worksheet, 'Order#', 1, 14, 1, 0),
        ];

        foreach ($candidates as $val) {
            if (!empty($val) && preg_match('/^\d{6,7}-\d{2}$/', trim($val))) {
                return trim($val);
            }
        }
        foreach ($candidates as $val) {
            if (!empty($val) && preg_match('/^\d{5,8}-\d{1,3}$/i', trim($val))) {
                return trim($val);
            }
        }

        if (preg_match('/^(\d{6,7}-\d{2})/i', $filename, $m)) {
            return $m[1];
        }
        if (preg_match('/^(\d{5,8}-\d{1,3})/i', $filename, $m)) {
            return $m[1];
        }

        return 'ORD-' . date('Ymd') . '-' . substr(md5($filename), 0, 4);
    }

    protected function extractMultiRowAddress(Worksheet $worksheet, string $searchText, int $startRow = 2, int $endRow = 13): string
    {
        $parts = [];
        for ($row = $startRow; $row <= $endRow; $row++) {
            for ($col = 2; $col <= 11; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cell = $this->getCellText($worksheet, $colLetter . $row);
                if ($cell !== '' && stripos($cell, $searchText) !== false) {
                    $currentRow = $row + 1;
                    while ($currentRow <= $endRow) {
                        $val = $this->getCellValue($worksheet, $colLetter . $currentRow);
                        if ($val !== null && trim((string) $val) !== '') {
                            $valStr = trim((string) $val);
                            if (is_numeric($valStr) && strlen($valStr) === 10) {
                                $valStr = '+1 (' . substr($valStr, 0, 3) . ') ' . substr($valStr, 3, 3) . '-' . substr($valStr, 6);
                            }
                            $parts[] = $valStr;
                        }
                        $currentRow++;
                    }
                    return implode('|', $parts);
                }
            }
        }
        return '';
    }

    protected function parseCustomerInfo(string $addressStr): array
    {
        $parts = array_values(array_filter(array_map('trim', explode('|', $addressStr)), fn ($p) => $p !== ''));
        $name = $parts[0] ?? 'Valued Customer';
        $email = null;
        $phone = null;

        if (!empty($parts)) {
            $joined = implode(' ', $parts);
            if (preg_match('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', $joined, $emailMatch)) {
                $email = $emailMatch[0];
            }
            if (preg_match('/[\+]?[0-9]{1,4}?[-.\s]?\(?[0-9]{3}\)?[-.\s]?[0-9]{3}[-.\s]?[0-9]{4}/', $joined, $phoneMatch)) {
                $phone = $phoneMatch[0];
            }
        }

        return ['name' => $name, 'email' => $email, 'phone' => $phone];
    }

    protected function extractOrderDate(Worksheet $worksheet): string
    {
        $date = $this->getCellText($worksheet, 'K4');
        if ($date !== '') {
            $normalized = $this->normalizeDate($date);
            if ($normalized) {
                return $normalized;
            }
        }
        $date = $this->getResultByFindTextPartial($worksheet, 'Date:', 1, 14, 1, 0);
        if ($date !== '') {
            $normalized = $this->normalizeDate($date);
            if ($normalized) {
                return $normalized;
            }
        }
        return now()->toDateString();
    }

    protected function calculateDueDate(string $orderDate, string $shippingPriority): string
    {
        $workDays = (stripos($shippingPriority, 'Rush') !== false) ? 7 : 15;
        try {
            $date = new DateTime($orderDate);
        } catch (\Throwable $e) {
            $date = new DateTime();
        }
        $daysAdded = 0;
        while ($daysAdded < $workDays) {
            $date->modify('+1 day');
            if ((int) $date->format('N') < 6) {
                $daysAdded++;
            }
        }
        return $date->format('Y-m-d');
    }

    protected function normalizeDate(mixed $val): ?string
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_numeric($val)) {
            $unix = ((float) $val - 25569) * 86400;
            return date('Y-m-d', (int) $unix);
        }
        $ts = strtotime((string) $val);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    protected function extractShippingPriority(Worksheet $worksheet): string
    {
        // Reference app checks for a Rush badge image in rows 3-5, columns F-H (6..8)
        foreach ($worksheet->getDrawingCollection() as $drawing) {
            $coord = $drawing->getCoordinates();
            $imageRow = (int) preg_replace('/[^0-9]/', '', $coord);
            $imageCol = preg_replace('/[0-9]/', '', $coord);
            if ($imageCol === '') {
                continue;
            }
            $colIndex = Coordinate::columnIndexFromString($imageCol);
            if ($imageRow >= 3 && $imageRow <= 5 && $colIndex >= 6 && $colIndex <= 8) {
                return 'Rush Order';
            }
        }

        $priority = $this->getCellText($worksheet, 'F3');
        if ($priority === '') {
            $priority = $this->getCellText($worksheet, 'F4');
        }
        if (stripos($priority, 'Rush') !== false) {
            return 'Rush Order';
        }
        return 'Standard Order';
    }

    protected function extractBillingSummary(Worksheet $worksheet): array
    {
        $info = [
            'subtotal' => 0.0,
            'discount' => 0.0,
            'tax' => 0.0,
            'shipping' => 0.0,
            'payment_method' => '',
            'total' => 0.0,
        ];

        $highestRow = $worksheet->getHighestRow();
        $findValue = function (string $searchText) use ($worksheet, $highestRow): string {
            for ($row = 14; $row <= $highestRow; $row++) {
                $label = $this->getCellText($worksheet, 'I' . $row);
                if ($label !== '' && strcasecmp($label, $searchText) === 0) {
                    // Reference app reads Col J (colOffset = 1 from Col I); fall back to Col K if J is empty
                    $val = $this->getCellValue($worksheet, 'J' . $row);
                    $valStr = $val !== null ? trim((string) $val) : '';
                    if ($valStr === '') {
                        $valK = $this->getCellValue($worksheet, 'K' . $row);
                        $valStr = $valK !== null ? trim((string) $valK) : '';
                    }
                    return $valStr;
                }
            }
            return '';
        };

        $info['subtotal'] = $this->extractNumber($findValue('Subtotal:'));
        $info['discount'] = $this->extractNumber($findValue('Discount:'));
        $info['tax'] = $this->extractNumber($findValue('Tax:'));
        $info['shipping'] = $this->extractNumber($findValue('Shipping:'));
        $info['payment_method'] = $findValue('Payment method:');
        $info['total'] = $this->extractNumber($findValue('Total:'));

        if ($info['total'] <= 0 && $info['subtotal'] > 0) {
            $info['total'] = $info['subtotal'] + $info['tax'] + $info['shipping'] - $info['discount'];
        }

        return $info;
    }

    /**
     * Extract line items, attributes, notes, cell comments, SKUs, descriptions, and URLs.
     *
     * @return array{0: array<int, array>, 1: array<int, int>} [$items, $itemStartRows]
     */
    protected function extractPoItems(Worksheet $worksheet): array
    {
        $items = [];
        $highestRow = $worksheet->getHighestRow();
        $itemStartRows = [];

        // Reference app checks Col B starting at row 15; fall back to checking row 14 if empty at 15+
        for ($r = 15; $r <= $highestRow; $r++) {
            $b = $this->getCellValue($worksheet, 'B' . $r);
            if ($b !== null && is_numeric(trim((string) $b)) && trim((string) $b) !== '') {
                $itemStartRows[] = $r;
            }
        }
        if (empty($itemStartRows)) {
            $b14 = $this->getCellValue($worksheet, 'B14');
            if ($b14 !== null && is_numeric(trim((string) $b14)) && trim((string) $b14) !== '') {
                $itemStartRows[] = 14;
            }
        }

        foreach ($itemStartRows as $idx => $startRow) {
            $nextRow = $itemStartRows[$idx + 1] ?? ($highestRow + 1);

            $rawQty = $this->getCellValue($worksheet, 'B' . $startRow);
            $qty = (is_numeric(trim((string) $rawQty)) && (int) trim((string) $rawQty) > 0) ? (int) trim((string) $rawQty) : 1;

            $productName = $this->getCellText($worksheet, 'C' . $startRow);
            $productOption = $this->cleanText($this->getCellText($worksheet, 'D' . $startRow));

            $unitCost = $this->extractNumber($this->getCellValue($worksheet, 'J' . $startRow));
            $totalCost = $this->extractNumber($this->getCellValue($worksheet, 'K' . $startRow));
            if ($totalCost == 0 && $unitCost > 0 && $qty > 0) {
                $totalCost = $qty * $unitCost;
            }

            // Full attribute/note/comment scan between $startRow + 1 and $nextRow (ported from fetchItemDetails)
            $details = $this->fetchItemDetails($worksheet, $startRow, $nextRow);
            $attributes = $details['attributes'];
            $itemNotes = $details['item_notes'];

            $productUrl = '';
            $sku = '';
            $description = '';

            foreach ($attributes as $attr) {
                $lowerName = strtolower($attr['attribute_name']);
                if ($productUrl === '' && (
                    str_contains($lowerName, 'url') ||
                    str_contains($lowerName, 'link') ||
                    str_contains($lowerName, 'website')
                )) {
                    $productUrl = $this->cleanText($attr['attribute_value']);
                }
                if ($sku === '' && (
                    str_contains($lowerName, 'sku') ||
                    str_contains($lowerName, 'item #') ||
                    str_contains($lowerName, 'item number') ||
                    str_contains($lowerName, 'part number') ||
                    str_contains($lowerName, 'part #')
                )) {
                    $sku = $this->cleanText($attr['attribute_value']);
                }
                if ($description === '' && (
                    str_contains($lowerName, 'description') ||
                    str_contains($lowerName, 'details')
                )) {
                    $description = $this->cleanText($attr['attribute_value']);
                }
            }

            $items[] = [
                'order_index' => count($items) + 1,
                'sku' => $sku !== '' ? $sku : ($productName ?: ('AIT-ITEM-' . (count($items) + 1))),
                'product_name' => $productName ?: ($sku ?: 'Custom Fabricated Cover'),
                'product_option' => $productOption !== '' ? $productOption : null,
                'product_description' => $description !== '' ? $description : null,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'qty_ordered' => $qty,
                'item_notes' => $itemNotes !== '' ? $itemNotes : null,
                'product_url' => $productUrl !== '' ? $productUrl : null,
                'source_row' => $startRow,
                'attributes' => $attributes,
            ];
        }

        return [$items, $itemStartRows];
    }

    /**
     * Port of reference fetchItemDetails(): scans cols 1..13 for notes/comments, then G/I pairs.
     */
    protected function fetchItemDetails(Worksheet $worksheet, int $itemStartRow, int $nextItemRow): array
    {
        $attributes = [];
        $displayOrder = 0;
        $itemNotes = [];

        for ($row = $itemStartRow + 1; $row < $nextItemRow; $row++) {
            $noteColsInRow = [];
            for ($col = 1; $col <= 13; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cellText = $this->getCellText($worksheet, $colLetter . $row);
                $commentValue = $this->getCellComment($worksheet, $colLetter, $row);

                $notePatternText = '';
                $noteFromComment = false;
                if ($cellText !== '' && $this->isNotePattern($cellText)) {
                    $notePatternText = $cellText;
                } elseif ($commentValue !== '' && $this->isNotePattern($commentValue)) {
                    $notePatternText = $commentValue;
                    $noteFromComment = true;
                }

                if ($notePatternText !== '') {
                    $noteColsInRow[] = $colLetter;
                    $noteData = $this->extractNoteNameValue($notePatternText);
                    if ($noteData) {
                        $attributeValue = $noteData['value'];
                        // When the label (e.g. "Notes:") is in column B and the body is in column C/D
                        if ($attributeValue === '' && !$noteFromComment) {
                            for ($nextCol = $col + 1; $nextCol <= min($col + 3, 13); $nextCol++) {
                                $nextColLetter = Coordinate::stringFromColumnIndex($nextCol);
                                $nextVal = $this->cleanText($this->getCellText($worksheet, $nextColLetter . $row));
                                if ($nextVal !== '') {
                                    $attributeValue = $nextVal;
                                    break;
                                }
                            }
                        }
                        $comments = $noteFromComment ? '' : $commentValue;
                        if ($attributeValue !== '') {
                            $itemNotes[] = $noteData['name'] . ': ' . $attributeValue;
                        }
                        if ($attributeValue !== '' || $comments !== '') {
                            $this->addAttributeIfNew($attributes, $displayOrder, [
                                'attribute_name' => $noteData['name'],
                                'attribute_value' => $attributeValue,
                                'attribute_type' => $this->detectAttributeType($noteData['name'], $attributeValue),
                                'comment' => $comments,
                                'is_note' => true,
                                'note_type' => $noteData['name'],
                                'source_column' => $colLetter,
                                'source_row' => $row,
                            ]);
                        }
                    }
                    continue;
                }

                if ($commentValue !== '' && !in_array($colLetter, ['G', 'I'], true)) {
                    $labelBase = $cellText !== '' ? $cellText : ('Cell ' . $colLetter . $row);
                    $this->addAttributeIfNew($attributes, $displayOrder, [
                        'attribute_name' => $labelBase . ' - Comment',
                        'attribute_value' => $this->cleanText($commentValue),
                        'attribute_type' => $this->detectAttributeType('comment', $commentValue),
                        'comment' => $this->cleanText($commentValue),
                        'is_note' => false,
                        'note_type' => null,
                        'source_column' => $colLetter,
                        'source_row' => $row,
                    ]);
                }
            }

            if (!empty($noteColsInRow)) {
                continue;
            }

            $attribName = $this->getCellText($worksheet, 'G' . $row);
            $attribValue = $this->getCellText($worksheet, 'I' . $row);
            $iComment = $this->getCellComment($worksheet, 'I', $row);
            $gComment = $this->getCellComment($worksheet, 'G', $row);
            $comments = $iComment !== '' ? $iComment : $gComment;

            if ($attribName !== '' && $attribValue !== '') {
                $this->addAttributeIfNew($attributes, $displayOrder, [
                    'attribute_name' => $attribName,
                    'attribute_value' => $attribValue,
                    'attribute_type' => $this->detectAttributeType($attribName, $attribValue),
                    'comment' => $comments,
                    'is_note' => false,
                    'note_type' => null,
                    'source_column' => 'I',
                    'source_row' => $row,
                ]);
            }
        }

        return [
            'attributes' => $attributes,
            'item_notes' => implode(' | ', $itemNotes),
        ];
    }

    protected function addAttributeIfNew(array &$attributes, int &$displayOrder, array $data): void
    {
        foreach ($attributes as $attr) {
            if (
                $attr['attribute_name'] === $data['attribute_name'] &&
                $attr['attribute_value'] === $data['attribute_value']
            ) {
                return;
            }
        }
        $displayOrder++;
        $data['display_order'] = $displayOrder;
        $attributes[] = $data;
    }

    /**
     * Port of reference extractAndSaveImages(): saves embedded images into public/uploads/po_images/.
     */
    protected function extractAndSaveImages(Worksheet $worksheet, string $orderNumber, array $itemStartRows): array
    {
        $savedImages = [];
        if (empty($itemStartRows)) {
            return $savedImages;
        }

        $outputDir = public_path('uploads/po_images');
        if (!is_dir($outputDir)) {
            @mkdir($outputDir, 0775, true);
        }

        $orderedRowKeys = array_values($itemStartRows);
        $imageCounterPerItem = [];

        foreach ($worksheet->getDrawingCollection() as $drawing) {
            @set_time_limit(300);
            $coord = $drawing->getCoordinates();
            $imageRow = (int) preg_replace('/[^0-9]/', '', $coord);
            if ($imageRow < 14) {
                continue;
            }

            $itemIndex = null;
            $itemNumber = null;
            for ($i = 0; $i < count($orderedRowKeys); $i++) {
                $currentStart = $orderedRowKeys[$i];
                $nextStart = $orderedRowKeys[$i + 1] ?? PHP_INT_MAX;
                if ($imageRow >= $currentStart && $imageRow < $nextStart) {
                    $itemIndex = $i;
                    $itemNumber = $i + 1;
                    break;
                }
            }
            if ($itemIndex === null) {
                continue;
            }

            $imageCounterPerItem[$itemIndex] = ($imageCounterPerItem[$itemIndex] ?? 1);

            try {
                if ($drawing instanceof MemoryDrawing) {
                    ob_start();
                    call_user_func($drawing->getRenderingFunction(), $drawing->getImageResource());
                    $imageBytes = ob_get_clean();
                    $extension = $drawing->getMimeType() === 'image/jpeg' ? 'jpg' : 'png';
                } else {
                    $path = $drawing->getPath();
                    if (!$path) {
                        continue;
                    }
                    $zipReader = @fopen($path, 'r');
                    if (!$zipReader) {
                        continue;
                    }
                    $imageBytes = stream_get_contents($zipReader);
                    fclose($zipReader);
                    $extension = strtolower($drawing->getExtension());
                    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'webp'], true)) {
                        $extension = 'jpg';
                    }
                }

                if ($imageBytes === false || $imageBytes === '') {
                    continue;
                }

                $filename = sprintf(
                    '%s-%02d-IMG-%03d.%s',
                    $orderNumber,
                    $itemNumber,
                    $imageCounterPerItem[$itemIndex],
                    $extension
                );
                $fullPath = $outputDir . DIRECTORY_SEPARATOR . $filename;
                file_put_contents($fullPath, $imageBytes);

                $dimensions = @getimagesizefromstring($imageBytes);
                $savedImages[$itemIndex][] = [
                    'filename' => $filename,
                    'path' => 'uploads/po_images/' . $filename,
                    'extension' => $extension,
                    'index' => $imageCounterPerItem[$itemIndex],
                    'size' => strlen($imageBytes),
                    'width' => $dimensions !== false ? $dimensions[0] : null,
                    'height' => $dimensions !== false ? $dimensions[1] : null,
                ];
                $imageCounterPerItem[$itemIndex]++;
            } catch (\Throwable $e) {
                // Skip unreadable embedded image without failing whole order import
            }
        }

        return $savedImages;
    }

    /**
     * Port of reference captureOrderLevelNotes(): scans rows 1..14 and Subtotal row onward.
     */
    protected function captureOrderLevelNotes(Worksheet $worksheet): string
    {
        $orderNotes = [];
        $seen = [];
        $highestRow = $worksheet->getHighestRow();
        $subtotalRow = $this->findSubtotalRow($worksheet, 'I');

        $rowsToScan = [];
        for ($row = 1; $row <= min(14, $highestRow); $row++) {
            $rowsToScan[$row] = true;
        }
        if ($subtotalRow !== null) {
            for ($row = $subtotalRow; $row <= $highestRow; $row++) {
                $rowsToScan[$row] = true;
            }
        }
        ksort($rowsToScan);

        $addNote = function (string $text) use (&$orderNotes, &$seen): void {
            $text = trim($text);
            if ($text === '' || !$this->isNotePattern($text)) {
                return;
            }
            $noteData = $this->extractNoteNameValue($text);
            if ($noteData && $noteData['value'] !== '') {
                $key = strtolower($noteData['name'] . ':' . $noteData['value']);
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $orderNotes[] = $noteData['name'] . ': ' . $noteData['value'];
                }
            }
        };

        foreach (array_keys($rowsToScan) as $row) {
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cellText = $this->getCellText($worksheet, $colLetter . $row);
                $commentText = $this->getCellComment($worksheet, $colLetter, $row);
                $addNote($cellText);
                if ($commentText !== '' && $commentText !== $cellText) {
                    $addNote($commentText);
                }
            }
        }

        return implode(' | ', $orderNotes);
    }

    protected function findSubtotalRow(Worksheet $worksheet, string $column = 'I'): ?int
    {
        $highestRow = $worksheet->getHighestRow();
        for ($row = 1; $row <= $highestRow; $row++) {
            $cellText = $this->getCellText($worksheet, $column . $row);
            if ($cellText !== '' && stripos($cellText, 'Subtotal') === 0) {
                return $row;
            }
        }
        return null;
    }

    protected function isNotePattern(string $text): bool
    {
        if ($text === '') {
            return false;
        }
        $patterns = [
            '/^Special\s*Notes?\b\s*[:;]?\s*/i',
            '/^Special\s*Instructions?\b\s*[:;]?\s*/i',
            '/^Notes?\b\s*[:;]?\s*/i',
            '/^Instructions?\b\s*[:;]?\s*/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) && trim($m[0]) !== '') {
                return true;
            }
        }
        return false;
    }

    protected function extractNoteNameValue(string $text): ?array
    {
        if ($text === '') {
            return null;
        }
        $patterns = [
            '/^(Special\s*Notes?)\b\s*[:;]?\s*(.*)$/i',
            '/^(Special\s*Instructions?)\b\s*[:;]?\s*(.*)$/i',
            '/^(Notes?)\b\s*[:;]?\s*(.*)$/i',
            '/^(Instructions?)\b\s*[:;]?\s*(.*)$/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                return [
                    'name' => trim($matches[1]),
                    'value' => $this->cleanText($matches[2] ?? ''),
                ];
            }
        }
        return null;
    }

    protected function detectAttributeType(string $name, string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'qty_based_material';
        }

        if ($this->cachedCategoryRules === null) {
            try {
                $this->cachedCategoryRules = DB::table('cfg_category_rules as r')
                    ->leftJoin('cfg_categories as c', 'r.fk_category_id', '=', 'c.pk_category_id')
                    ->where('r.is_active', 1)
                    ->orderBy('r.priority', 'asc')
                    ->orderBy('r.pk_category_rule_id', 'asc')
                    ->get([
                        'r.match_type',
                        'r.match_pattern',
                        'c.category_code',
                        'c.category_name',
                    ])
                    ->map(fn ($r) => (array) $r)
                    ->toArray();
            } catch (\Throwable $e) {
                $this->cachedCategoryRules = [];
            }
        }

        foreach ($this->cachedCategoryRules as $rule) {
            $pattern = '/' . str_replace('/', '\/', $rule['match_pattern'] ?? '') . '/i';
            $type = $rule['match_type'] ?? '';
            $match = false;
            if ($type === 'key') {
                $match = (bool) @preg_match($pattern, $name);
            } elseif ($type === 'value') {
                $match = (bool) @preg_match($pattern, $value);
            } elseif ($type === 'both') {
                $match = (@preg_match($pattern, $name) && @preg_match($pattern, $value));
            } elseif ($type === 'any') {
                $match = (@preg_match($pattern, $name) || @preg_match($pattern, $value));
            }
            if ($match) {
                return $rule['category_code'] ?? $rule['category_name'] ?? 'qty_based_material';
            }
        }

        return 'qty_based_material';
    }

    protected function getCellComment(Worksheet $worksheet, string $column, int $row): string
    {
        $sheetId = spl_object_id($worksheet);
        if (!isset($this->commentsCache[$sheetId])) {
            $this->commentsCache[$sheetId] = $worksheet->getComments();
        }
        $coord = $column . $row;
        if (isset($this->commentsCache[$sheetId][$coord])) {
            return trim($this->commentsCache[$sheetId][$coord]->getText()->getPlainText());
        }
        return '';
    }

    protected function getRangeByFindText(Worksheet $worksheet, string $searchText, int $startRow = 1, int $endRow = 14): ?array
    {
        for ($row = $startRow; $row <= $endRow; $row++) {
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cell = $this->getCellText($worksheet, $colLetter . $row);
                if ($cell !== '' && $cell === $searchText) {
                    return ['row' => $row, 'col' => $col, 'colLetter' => $colLetter];
                }
            }
        }
        return null;
    }

    protected function getResultByFindText(Worksheet $worksheet, string $searchText, int $startRow = 1, int $endRow = 14, int $colOffset = 0, int $rowOffset = 0): string
    {
        for ($row = $startRow; $row <= $endRow; $row++) {
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cell = $this->getCellText($worksheet, $colLetter . $row);
                if ($cell !== '' && $cell === $searchText) {
                    $resCol = Coordinate::stringFromColumnIndex($col + $colOffset);
                    return $this->getCellText($worksheet, $resCol . ($row + $rowOffset));
                }
            }
        }
        return '';
    }

    protected function getResultByFindTextPartial(Worksheet $worksheet, string $searchText, int $startRow = 1, int $endRow = 14, int $colOffset = 0, int $rowOffset = 0): string
    {
        for ($row = $startRow; $row <= $endRow; $row++) {
            for ($col = 1; $col <= 26; $col++) {
                $colLetter = Coordinate::stringFromColumnIndex($col);
                $cell = $this->getCellText($worksheet, $colLetter . $row);
                if ($cell !== '' && stripos($cell, $searchText) !== false) {
                    $resCol = Coordinate::stringFromColumnIndex($col + $colOffset);
                    return $this->getCellText($worksheet, $resCol . ($row + $rowOffset));
                }
            }
        }
        return '';
    }

    protected function getResultByFindTextInColumn(Worksheet $worksheet, string $searchText, string $column, int $startRow = 1, int $endRow = 14, int $colOffset = 0, int $rowOffset = 0): string
    {
        for ($row = $startRow; $row <= $endRow; $row++) {
            $cell = $this->getCellText($worksheet, $column . $row);
            if ($cell !== '' && $cell === $searchText) {
                $colIndex = Coordinate::columnIndexFromString($column) + $colOffset;
                $resCol = Coordinate::stringFromColumnIndex($colIndex);
                return $this->getCellText($worksheet, $resCol . ($row + $rowOffset));
            }
        }
        return '';
    }

    protected function extractNumber(mixed $text): float
    {
        if ($text === null || $text === '') {
            return 0.0;
        }
        if (is_numeric($text)) {
            return (float) $text;
        }
        $cleaned = preg_replace('/[^0-9.]/', '', (string) $text);
        return $cleaned !== '' ? (float) $cleaned : 0.0;
    }

    protected function cleanText(mixed $text): string
    {
        if (($text === null || $text === '') && $text !== '0' && $text !== 0) {
            return '';
        }
        $result = html_entity_decode(trim((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $result = str_replace(["\r\n", "\r", "\n"], '|', $result);
        $result = preg_replace('/\|+/', '|', $result);
        $result = trim($result, '|');
        $result = preg_replace('/\s+/', ' ', $result);
        $result = str_replace([' |', '| '], ['|', '|'], $result);
        return $result;
    }

    protected function cleanAddress(string $address): string
    {
        $address = $this->cleanText($address);
        if ($address === '') {
            return '';
        }
        $result = str_replace(["\r\n", "\r", "\n"], '|', trim($address));
        $result = preg_replace('/\|+/', '|', $result);
        return trim($result, '|');
    }

    /**
     * Safely get calculated or raw cell value.
     */
    protected function getCellValue(Worksheet $worksheet, string $coord): mixed
    {
        try {
            $cell = $worksheet->getCell($coord);
            if ($cell->isFormula()) {
                return $cell->getCalculatedValue();
            }
            return $cell->getValue();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Safely get trimmed text representation of a cell.
     */
    protected function getCellText(Worksheet $worksheet, string $coord): string
    {
        $val = $this->getCellValue($worksheet, $coord);
        return $val !== null ? trim((string) $val) : '';
    }
}
