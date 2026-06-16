<?php
require_once 'config.php';

$action = sanitize($_GET['action'] ?? 'list');
$pre_sub_id = (int)($_GET['subscriber_id'] ?? 0);

$months_ar = [
    'January' => 'يناير', 'February' => 'فبراير', 'March' => 'مارس', 'April' => 'أبريل',
    'May' => 'مايو', 'June' => 'يونيو', 'July' => 'يوليو', 'August' => 'أغسطس',
    'September' => 'سبتمبر', 'October' => 'أكتوبر', 'November' => 'نوفمبر', 'December' => 'ديسمبر'
];

// ----------------------------------------------------
// PROCESS FORM SUBMISSIONS
// ----------------------------------------------------

// 1. Single Invoice Post
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_invoice') {
    $subscriber_id = (int)$_POST['subscriber_id'];
    $current_reading = (float)$_POST['current_reading'];
    $billing_date = sanitize($_POST['billing_date']);
    $due_date = sanitize($_POST['due_date']);
    $billing_month = sanitize($_POST['billing_month'] ?? '');
    
    $work_units = (float)($_POST['work_units'] ?? 0.00);
    $estimated_units = (float)($_POST['estimated_units'] ?? 0.00);
    $service_fees = (float)($_POST['service_fees'] ?? 0.00);
    $fines = (float)($_POST['fines'] ?? 0.00);
    $exemptions = (float)($_POST['exemptions'] ?? 0.00);
    $meter_status = sanitize($_POST['meter_status'] ?? 'ممتاز');

    // Get subscriber details
    $stmt = $pdo->prepare("SELECT s.*, t.rate_per_cubic_meter, t.fixed_fee FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.id = ?");
    $stmt->execute([$subscriber_id]);
    $sub = $stmt->fetch();

    if (!$sub) {
        set_flash_message('error', 'المشترك المحدد غير موجود.');
    } else {
        $previous_reading = (float)$sub['current_reading'];
        if ($current_reading < $previous_reading) {
            set_flash_message('error', "خطأ: القراءة الحالية ({$current_reading}) أقل من القراءة السابقة ({$previous_reading}) للمشترك.");
        } else {
            try {
                $pdo->beginTransaction();

                $consumption = $current_reading - $previous_reading;
                $total_water_units = $consumption + $estimated_units;
                
                // Progressive tariff
                $water_cost = calculate_water_consumption_cost($total_water_units);
                
                // Work units cost
                $work_units_cost = $work_units * WORK_UNIT_RATE;
                
                // Month total
                $month_total = $water_cost + $work_units_cost + $service_fees + $fines - $exemptions;

                // Previous balance (sum of unpaid invoices before this one)
                $stmt_bal = $pdo->prepare("SELECT SUM(total_due - amount_paid) FROM invoices WHERE subscriber_id = ? AND status != 'paid'");
                $stmt_bal->execute([$subscriber_id]);
                $previous_balance = (float)($stmt_bal->fetchColumn() ?? 0.00);

                $total_due = $month_total + $previous_balance;
                $invoice_number = generate_invoice_number($pdo);

                // Insert new invoice
                $stmt_ins = $pdo->prepare("INSERT INTO invoices (invoice_number, subscriber_id, billing_date, due_date, previous_reading, current_reading, consumption, tariff_id, rate_per_cubic_meter, fixed_fee, meter_number, region, meter_status, billing_month, estimated_units, work_units, work_units_cost, service_fees, fines, exemptions, month_total, amount_due, previous_balance, total_due, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid')");
                $stmt_ins->execute([
                    $invoice_number, 
                    $subscriber_id, 
                    $billing_date, 
                    $due_date, 
                    $previous_reading, 
                    $current_reading, 
                    $consumption, 
                    $sub['tariff_id'], 
                    WATER_RATE_TIER_2, 
                    $sub['fixed_fee'],
                    $sub['meter_number'],
                    $sub['region'],
                    $meter_status,
                    $billing_month,
                    $estimated_units,
                    $work_units,
                    $work_units_cost,
                    $service_fees,
                    $fines,
                    $exemptions,
                    $month_total,
                    $month_total,
                    $previous_balance,
                    $total_due
                ]);
                $invoice_db_id = $pdo->lastInsertId();

                // Update subscriber's reading and status
                $stmt_upd = $pdo->prepare("UPDATE subscribers SET current_reading = ?, meter_status = ? WHERE id = ?");
                $stmt_upd->execute([$current_reading, $meter_status, $subscriber_id]);

                $pdo->commit();
                set_flash_message('success', "تم إصدار الفاتورة رقم {$invoice_number} بنجاح.");
                header("Location: print_invoice.php?invoice_id=" . $invoice_db_id);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                set_flash_message('error', "فشل إدراج الفاتورة: " . $e->getMessage());
            }
        }
    }
}

// 2. Batch Invoice Post
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'batch_invoice') {
    $readings = $_POST['readings'] ?? []; // Array: [sub_id => current_reading]
    $billing_date = sanitize($_POST['billing_date']);
    $due_date = sanitize($_POST['due_date']);
    
    // Convert current English month name to Arabic for billing_month
    $months_ar = [
        'January' => 'يناير', 'February' => 'فبراير', 'March' => 'مارس', 'April' => 'أبريل',
        'May' => 'مايو', 'June' => 'يونيو', 'July' => 'يوليو', 'August' => 'أغسطس',
        'September' => 'سبتمبر', 'October' => 'أكتوبر', 'November' => 'نوفمبر', 'December' => 'ديسمبر'
    ];
    $billing_month = $months_ar[date('F', strtotime($billing_date))] ?? date('F', strtotime($billing_date));

    $success_count = 0;
    $error_count = 0;

    if (empty($readings)) {
        set_flash_message('error', 'يرجى تحديد المشتركين وإدخال القراءات.');
    } else {
        try {
            $pdo->beginTransaction();

            foreach ($readings as $sub_id => $curr_read) {
                if ($curr_read === '') continue; // Skip empty readings
                
                $sub_id = (int)$sub_id;
                $curr_read = (float)$curr_read;

                $stmt = $pdo->prepare("SELECT s.*, t.rate_per_cubic_meter, t.fixed_fee FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.id = ?");
                $stmt->execute([$sub_id]);
                $sub = $stmt->fetch();
                if (!$sub) continue;

                $prev_read = (float)$sub['current_reading'];
                if ($curr_read < $prev_read) {
                    $error_count++;
                    continue; // Skip invalid entries
                }

                $consumption = $curr_read - $prev_read;
                $water_cost = calculate_water_consumption_cost($consumption);
                $service_fees = (float)$sub['fixed_fee'];
                $month_total = $water_cost + $service_fees;

                // Get previous unpaid balance
                $stmt_bal = $pdo->prepare("SELECT SUM(total_due - amount_paid) FROM invoices WHERE subscriber_id = ? AND status != 'paid'");
                $stmt_bal->execute([$sub_id]);
                $previous_balance = (float)($stmt_bal->fetchColumn() ?? 0.00);

                $total_due = $month_total + $previous_balance;
                $invoice_number = generate_invoice_number($pdo);

                // Insert
                $stmt_ins = $pdo->prepare("INSERT INTO invoices (invoice_number, subscriber_id, billing_date, due_date, previous_reading, current_reading, consumption, tariff_id, rate_per_cubic_meter, fixed_fee, meter_number, region, meter_status, billing_month, estimated_units, work_units, work_units_cost, service_fees, fines, exemptions, month_total, amount_due, previous_balance, total_due, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, 0.00, 0.00, ?, 0.00, 0.00, ?, ?, ?, ?, 'unpaid')");
                $stmt_ins->execute([
                    $invoice_number, 
                    $sub_id, 
                    $billing_date, 
                    $due_date, 
                    $prev_read, 
                    $curr_read, 
                    $consumption, 
                    $sub['tariff_id'], 
                    WATER_RATE_TIER_2, 
                    $sub['fixed_fee'],
                    $sub['meter_number'],
                    $sub['region'],
                    $sub['meter_status'],
                    $billing_month,
                    $service_fees,
                    $month_total,
                    $month_total,
                    $previous_balance,
                    $total_due
                ]);

                // Update subscriber current reading
                $stmt_upd = $pdo->prepare("UPDATE subscribers SET current_reading = ? WHERE id = ?");
                $stmt_upd->execute([$curr_read, $sub_id]);

                $success_count++;
            }

            $pdo->commit();
            set_flash_message('success', "اكتملت الفوترة الجماعية: تم إصدار {$success_count} فاتورة بنجاح. تخطي {$error_count} قراءات خاطئة.");
            header("Location: create_invoice.php?action=list");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', "حدث خطأ عام أثناء معالجة الدورة الجماعية: " . $e->getMessage());
        }
    }
}

// ----------------------------------------------------
// PREPARE DATA FOR PAGES
// ----------------------------------------------------

// Fetch JSON list of subscribers for Single Invoicing calculation (Works Offline!)
$stmt = $pdo->query("SELECT s.id, s.name, s.account_number, s.current_reading, t.rate_per_cubic_meter, t.fixed_fee FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.status = 'active'");
$subs_data = [];
foreach ($stmt->fetchAll() as $row) {
    // Get unpaid balance
    $stmt_bal = $pdo->prepare("SELECT SUM(total_due - amount_paid) FROM invoices WHERE subscriber_id = ? AND status != 'paid'");
    $stmt_bal->execute([$row['id']]);
    $bal = $stmt_bal->fetchColumn() ?? 0.00;

    $subs_data[$row['id']] = [
        'name' => $row['name'],
        'account_number' => $row['account_number'],
        'prev_reading' => (float)$row['current_reading'],
        'rate' => (float)$row['rate_per_cubic_meter'],
        'fixed_fee' => (float)$row['fixed_fee'],
        'balance' => (float)$bal
    ];
}
$subs_json = json_encode($subs_data);

require_once 'header.php';
?>

<!-- Secondary Sub-Navigation Toolbar (No-Print) -->
<div class="flex gap-4 mb-6 border-b pb-3 border-slate-200 no-print">
    <a href="create_invoice.php?action=list" class="px-4 py-2 text-sm font-bold rounded-lg transition <?php echo $action === 'list' ? 'bg-water-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'; ?>">
        سجل الفواتير الصادرة
    </a>
    <a href="create_invoice.php?action=single" class="px-4 py-2 text-sm font-bold rounded-lg transition <?php echo $action === 'single' ? 'bg-water-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'; ?>">
        إصدار فاتورة فردية
    </a>
    <a href="create_invoice.php?action=batch" class="px-4 py-2 text-sm font-bold rounded-lg transition <?php echo $action === 'batch' ? 'bg-water-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100'; ?>">
        الفوترة الجماعية (الدورية)
    </a>
</div>

<!-- ACTIONS ROUTER -->
<?php if ($action === 'single'): ?>
    <!-- SINGLE INVOICING -->
    <div class="max-w-3xl mx-auto bg-white rounded-2xl p-8 border border-slate-200 shadow-sm">
        <h3 class="text-lg font-black text-slate-800 border-b pb-4 mb-6 flex items-center gap-2">
            <svg class="w-5 h-5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
            </svg>
            <span>إصدار فاتورة مياه لمشترك منفرد</span>
        </h3>

        <form action="create_invoice.php?action=single" method="POST" class="space-y-6">
            <input type="hidden" name="action" value="generate_invoice">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Subscriber Select -->
                <div>
                    <label for="subscriber_id" class="block text-sm font-bold text-slate-600 mb-1.5">اختر المشترك *</label>
                    <select name="subscriber_id" id="subscriber_id" onchange="loadSubscriberDetails()" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="">-- اختر المشترك --</option>
                        <?php foreach ($subs_data as $sub_id => $sub): ?>
                            <option value="<?php echo $sub_id; ?>" <?php echo $pre_sub_id == $sub_id ? 'selected' : ''; ?>>
                                <?php echo $sub['name']; ?> (<?php echo $sub['account_number']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Billing Cycle Dates -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="billing_date" class="block text-sm font-bold text-slate-600 mb-1.5">تاريخ القراءة *</label>
                        <input type="date" name="billing_date" id="billing_date" required value="<?php echo date('Y-m-d'); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
                    </div>
                    <div>
                        <label for="due_date" class="block text-sm font-bold text-slate-600 mb-1.5">تاريخ الاستحقاق *</label>
                        <input type="date" name="due_date" id="due_date" required value="<?php echo date('Y-m-d', strtotime('+15 days')); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Billing Month -->
                <div>
                    <label for="billing_month" class="block text-sm font-bold text-slate-600 mb-1.5">الشهر المستحق *</label>
                    <select name="billing_month" id="billing_month" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <?php
                        $months_list = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
                        $current_month_ar = $months_ar[date('F')] ?? 'يونيو';
                        foreach ($months_list as $m) {
                            $selected = ($m == $current_month_ar) ? 'selected' : '';
                            echo "<option value=\"$m\" $selected>$m</option>";
                        }
                        ?>
                    </select>
                </div>
                <!-- Meter Status -->
                <div>
                    <label for="meter_status" class="block text-sm font-bold text-slate-600 mb-1.5">حالة العداد *</label>
                    <select name="meter_status" id="meter_status" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="ممتاز">ممتاز</option>
                        <option value="جيد">جيد</option>
                        <option value="متوسط">متوسط</option>
                        <option value="عاطل">عاطل</option>
                    </select>
                </div>
            </div>

            <!-- Meter Readings Details -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 bg-slate-50 p-6 rounded-2xl border border-slate-100">
                <div>
                    <label class="block text-xs font-bold text-slate-400 mb-1">القراءة السابقة (مسترجعة تلقائياً)</label>
                    <div class="relative">
                        <input type="number" id="prev_reading" disabled value="0.00" class="w-full bg-slate-200/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-500 cursor-not-allowed">
                        <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold">م3</span>
                    </div>
                </div>
                <div>
                    <label for="current_reading" class="block text-xs font-bold text-slate-600 mb-1">القراءة الحالية للعداد *</label>
                    <div class="relative">
                        <input type="number" step="0.01" name="current_reading" id="current_reading" oninput="calculateConsumption()" required class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-slate-800 focus:outline-none focus:border-water-500">
                        <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold font-sans">م3</span>
                    </div>
                    <span id="reading-warning" class="text-rose-600 text-xxs font-bold mt-1 hidden">خطأ: القراءة الحالية أقل من السابقة!</span>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 mb-1">كمية الاستهلاك الفعلي</label>
                    <div class="relative">
                        <input type="text" id="consumption" readonly value="0.00" class="w-full bg-slate-200/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-slate-700">
                        <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold font-sans">م3</span>
                    </div>
                </div>
            </div>

            <!-- Additional billing variables -->
            <div class="grid grid-cols-1 md:grid-cols-5 gap-4 bg-slate-50 p-6 rounded-2xl border border-slate-100">
                <div>
                    <label for="estimated_units" class="block text-xs font-bold text-slate-600 mb-1">وحدات تقديرية</label>
                    <input type="number" step="0.01" name="estimated_units" id="estimated_units" oninput="calculateConsumption()" value="0.00" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                </div>
                <div>
                    <label for="work_units" class="block text-xs font-bold text-slate-600 mb-1">وحدات العمل</label>
                    <input type="number" step="0.01" name="work_units" id="work_units" oninput="calculateConsumption()" value="0.00" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                </div>
                <div>
                    <label for="service_fees" class="block text-xs font-bold text-slate-600 mb-1">رسوم الخدمات</label>
                    <input type="number" step="0.01" name="service_fees" id="service_fees" oninput="calculateConsumption()" value="0.00" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                </div>
                <div>
                    <label for="fines" class="block text-xs font-bold text-slate-600 mb-1">الغرامات</label>
                    <input type="number" step="0.01" name="fines" id="fines" oninput="calculateConsumption()" value="0.00" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                </div>
                <div>
                    <label for="exemptions" class="block text-xs font-bold text-slate-600 mb-1">الإعفاءات</label>
                    <input type="number" step="0.01" name="exemptions" id="exemptions" oninput="calculateConsumption()" value="0.00" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                </div>
            </div>

            <!-- Invoicing Calculations Breakdown -->
            <div class="border border-slate-200 rounded-2xl overflow-hidden shadow-inner bg-slate-50/50">
                <div class="bg-slate-200/50 px-6 py-3 border-b border-slate-200">
                    <h4 class="text-sm font-black text-slate-700">تفاصيل احتساب المستحقات المالية</h4>
                </div>
                <div class="p-6 space-y-3.5 text-sm">
                    <div class="flex justify-between border-b pb-2 border-slate-100">
                        <span class="text-slate-500">قيمة استهلاك المياه (فعلية + تقديرية)</span>
                        <span class="font-bold text-slate-800" id="total_cons_charge">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100">
                        <span class="text-slate-500">قيمة وحدات العمل (<span id="calc_work_units">0</span> × 2,000 ر.ي.)</span>
                        <span class="font-bold text-slate-800" id="total_work_charge">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100">
                        <span class="text-slate-500">رسوم الخدمات</span>
                        <span class="font-bold text-slate-800" id="service_fees_charge">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100">
                        <span class="text-slate-500">الغرامات</span>
                        <span class="font-bold text-slate-800" id="fines_charge">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100 text-emerald-700">
                        <span>الإعفاءات / الخصومات</span>
                        <span class="font-bold" id="exemptions_charge">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100 bg-sky-50/40 p-2.5 rounded-lg text-sky-900">
                        <span class="font-bold">قيمة الفاتورة الحالية (الاستهلاك + العمل + الرسوم + الغرامات - الإعفاءات)</span>
                        <span class="font-black text-sky-700" id="current_invoice_total">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-100 text-rose-800">
                        <span>الرصيد المتبقي بذمته (فواتير سابقة غير مسددة)</span>
                        <span class="font-bold" id="prev_unpaid_balance">0.00 ر.ي.</span>
                    </div>
                    <div class="flex justify-between bg-water-800 text-white p-4 rounded-xl items-center">
                        <span class="font-black text-md">المبلغ الإجمالي المستحق للدفع</span>
                        <span class="font-black text-xl" id="final_invoice_amount">0.00 ر.ي.</span>
                    </div>
                </div>
            </div>

            <!-- Buttons -->
            <div class="flex justify-end gap-3">
                <a href="create_invoice.php" class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-500 hover:bg-slate-50 transition">إلغاء</a>
                <button type="submit" id="submit-btn" disabled class="px-6 py-2.5 rounded-xl bg-water-600 hover:bg-water-700 text-white text-sm font-bold shadow-md shadow-water-600/10 cursor-not-allowed transition opacity-60">إصدار وحفظ الفاتورة</button>
            </div>
        </form>
    </div>

    <script>
        const subsLookup = <?php echo $subs_json; ?>;

        function loadSubscriberDetails() {
            const subId = document.getElementById('subscriber_id').value;
            const prevInput = document.getElementById('prev_reading');
            const currentInput = document.getElementById('current_reading');

            if (!subId) {
                prevInput.value = "0.00";
                currentInput.value = "";
                resetBreakdown();
                return;
            }

            const details = subsLookup[subId];
            prevInput.value = details.prev_reading.toFixed(2);
            currentInput.value = ""; // Reset current
            
            // Set default service fees (fixed fee) from subscriber tariff
            document.getElementById('service_fees').value = details.fixed_fee.toFixed(2);
            document.getElementById('estimated_units').value = "0.00";
            document.getElementById('work_units').value = "0.00";
            document.getElementById('fines').value = "0.00";
            document.getElementById('exemptions').value = "0.00";
            
            currentInput.focus();
            resetBreakdown();
        }

        function resetBreakdown() {
            document.getElementById('consumption').value = "0.00";
            document.getElementById('calc_work_units').textContent = "0";
            document.getElementById('total_work_charge').textContent = "0.00 ر.ي.";
            document.getElementById('total_cons_charge').textContent = "0.00 ر.ي.";
            document.getElementById('service_fees_charge').textContent = "0.00 ر.ي.";
            document.getElementById('fines_charge').textContent = "0.00 ر.ي.";
            document.getElementById('exemptions_charge').textContent = "0.00 ر.ي.";
            document.getElementById('current_invoice_total').textContent = "0.00 ر.ي.";
            document.getElementById('prev_unpaid_balance').textContent = "0.00 ر.ي.";
            document.getElementById('final_invoice_amount').textContent = "0.00 ر.ي.";
            
            const btn = document.getElementById('submit-btn');
            btn.disabled = true;
            btn.classList.add('cursor-not-allowed', 'opacity-60');
            btn.classList.remove('hover:bg-water-700');
        }

        function calculateConsumption() {
            const subId = document.getElementById('subscriber_id').value;
            if (!subId) return;

            const details = subsLookup[subId];
            const prev = details.prev_reading;
            const curr = parseFloat(document.getElementById('current_reading').value);
            const warning = document.getElementById('reading-warning');
            const btn = document.getElementById('submit-btn');

            if (isNaN(curr)) {
                resetBreakdown();
                warning.classList.add('hidden');
                return;
            }

            if (curr < prev) {
                warning.classList.remove('hidden');
                resetBreakdown();
                return;
            }

            warning.classList.add('hidden');

            // Do Math
            const consumption = curr - prev;
            const estUnits = parseFloat(document.getElementById('estimated_units').value) || 0;
            const workUnits = parseFloat(document.getElementById('work_units').value) || 0;
            const serviceFees = parseFloat(document.getElementById('service_fees').value) || 0;
            const fines = parseFloat(document.getElementById('fines').value) || 0;
            const exemptions = parseFloat(document.getElementById('exemptions').value) || 0;
            const balance = details.balance;

            const totalWaterUnits = consumption + estUnits;
            
            // Progressive tariff logic (0-4: 700, 5+: 1000)
            let waterCost = 0;
            if (totalWaterUnits <= 4) {
                waterCost = totalWaterUnits * 700;
            } else {
                waterCost = (4 * 700) + ((totalWaterUnits - 4) * 1000);
            }

            const workUnitsCost = workUnits * 2000;
            const currentInvoiceTotal = waterCost + workUnitsCost + serviceFees + fines - exemptions;
            const finalTotal = currentInvoiceTotal + balance;

            // Fill Fields
            document.getElementById('consumption').value = consumption.toFixed(2);
            document.getElementById('calc_work_units').textContent = workUnits.toFixed(2);
            document.getElementById('total_work_charge').textContent = workUnitsCost.toFixed(2) + " ر.ي.";
            document.getElementById('total_cons_charge').textContent = waterCost.toFixed(2) + " ر.ي.";
            document.getElementById('service_fees_charge').textContent = serviceFees.toFixed(2) + " ر.ي.";
            document.getElementById('fines_charge').textContent = fines.toFixed(2) + " ر.ي.";
            document.getElementById('exemptions_charge').textContent = exemptions.toFixed(2) + " ر.ي.";
            document.getElementById('current_invoice_total').textContent = currentInvoiceTotal.toFixed(2) + " ر.ي.";
            document.getElementById('prev_unpaid_balance').textContent = balance.toFixed(2) + " ر.ي.";
            document.getElementById('final_invoice_amount').textContent = finalTotal.toFixed(2) + " ر.ي.";

            // Enable Submit
            btn.disabled = false;
            btn.classList.remove('cursor-not-allowed', 'opacity-60');
            btn.classList.add('hover:bg-water-700');
        }

        // Initialize preselected subscriber from URL
        window.addEventListener('DOMContentLoaded', () => {
            if (document.getElementById('subscriber_id').value) {
                loadSubscriberDetails();
            }
        });
    </script>

<?php elseif ($action === 'batch'): ?>
    <!-- BATCH INVOICING -->
    <?php
    // Fetch all active subscribers who haven't been billed yet this month (optional filter, let's load all active subscribers for input)
    $stmt = $pdo->query("SELECT s.*, t.name as tariff_name, t.rate_per_cubic_meter, t.fixed_fee FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.status = 'active' ORDER BY s.account_number ASC");
    $active_subs = $stmt->fetchAll();
    ?>

    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <h3 class="text-lg font-black text-slate-800 border-b pb-4 mb-6 flex items-center gap-2">
            <svg class="w-5 h-5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
            </svg>
            <span>الفوترة الجماعية الدورية (الدورة الشهرية لمياه غيل الضياء)</span>
        </h3>

        <form action="create_invoice.php?action=batch" method="POST" class="space-y-6">
            <input type="hidden" name="action" value="batch_invoice">

            <!-- Global Dates Configuration -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5 max-w-xl">
                <div>
                    <label for="batch_billing_date" class="block text-sm font-bold text-slate-600 mb-1.5">تاريخ إصدار الفواتير *</label>
                    <input type="date" name="billing_date" id="batch_billing_date" required value="<?php echo date('Y-m-d'); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
                <div>
                    <label for="batch_due_date" class="block text-sm font-bold text-slate-600 mb-1.5">آخر موعد سداد (الاستحقاق) *</label>
                    <input type="date" name="due_date" id="batch_due_date" required value="<?php echo date('Y-m-d', strtotime('+15 days')); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
                </div>
            </div>

            <!-- Tabular Entry of Meter Readings -->
            <div class="overflow-x-auto border border-slate-100 rounded-2xl shadow-inner">
                <table class="w-full text-right text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-slate-400 font-bold border-b border-slate-200">
                            <th class="py-3 px-4">رقم المشترك</th>
                            <th class="py-3 px-4">الاسم</th>
                            <th class="py-3 px-4">التعرفة / سعر المتر</th>
                            <th class="py-3 px-4 text-center">القراءة السابقة (م³)</th>
                            <th class="py-3 px-4 text-center w-48">القراءة الحالية (م³)</th>
                            <th class="py-3 px-4 text-center">الاستهلاك المتوقع</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($active_subs as $index => $as): ?>
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="py-3 px-4 font-bold text-slate-600"><?php echo $as['account_number']; ?></td>
                                <td class="py-3 px-4 font-bold text-slate-800"><?php echo $as['name']; ?></td>
                                <td class="py-3 px-4 text-xs font-semibold text-slate-500">
                                    <?php echo $as['tariff_name']; ?> (<?php echo $as['rate_per_cubic_meter']; ?> ر.ي.)
                                </td>
                                <td class="py-3 px-4 text-center font-bold text-slate-500">
                                    <span id="prev_<?php echo $as['id']; ?>"><?php echo number_format($as['current_reading'], 2); ?></span>
                                </td>
                                <td class="py-2 px-4 text-center">
                                    <input type="number" step="0.01" 
                                           name="readings[<?php echo $as['id']; ?>]" 
                                           oninput="calcBatchConsumption(<?php echo $as['id']; ?>)" 
                                           id="input_<?php echo $as['id']; ?>" 
                                           placeholder="أدخل القراءة الحالية"
                                           class="w-full bg-slate-50 border border-slate-200 rounded-lg px-3 py-1.5 text-sm text-center font-black text-slate-700 focus:outline-none focus:border-water-500">
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span id="calc_<?php echo $as['id']; ?>" class="font-black text-slate-400">--</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Submit Button -->
            <div class="flex justify-end pt-4 border-t border-slate-100">
                <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3 rounded-xl text-sm font-bold shadow-md shadow-emerald-600/15 transition">إصدار وحفظ جميع الفواتير المدخلة</button>
            </div>
        </form>
    </div>

    <script>
        function calcBatchConsumption(subId) {
            const prev = parseFloat(document.getElementById('prev_' + subId).textContent);
            const inputVal = parseFloat(document.getElementById('input_' + subId).value);
            const calcSpan = document.getElementById('calc_' + subId);

            if (isNaN(inputVal)) {
                calcSpan.textContent = "--";
                calcSpan.className = "font-black text-slate-400";
                return;
            }

            if (inputVal < prev) {
                calcSpan.textContent = "قراءة خاطئة";
                calcSpan.className = "font-bold text-rose-600 text-xs";
                return;
            }

            const consumption = inputVal - prev;
            calcSpan.textContent = `${consumption.toFixed(2)} م³`;
            calcSpan.className = "font-black text-emerald-600";
        }
    </script>

<?php else: ?>
    <!-- LIST ALL ISSUED INVOICES -->
    <?php
    $search = sanitize($_GET['search'] ?? '');
    $status_filter = sanitize($_GET['status'] ?? '');

    $query = "SELECT i.*, s.name as subscriber_name, s.account_number FROM invoices i JOIN subscribers s ON i.subscriber_id = s.id WHERE 1=1";
    $params = [];

    if (!empty($search)) {
        $query .= " AND (s.name LIKE ? OR s.account_number LIKE ? OR i.invoice_number LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if (!empty($status_filter)) {
        $query .= " AND i.status = ?";
        $params[] = $status_filter;
    }

    $query .= " ORDER BY i.id DESC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll();
    ?>

    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <!-- Filters header -->
        <div class="flex flex-col md:flex-row gap-4 justify-between items-center border-b pb-5 mb-5 border-slate-100">
            <form action="create_invoice.php" method="GET" class="flex flex-wrap items-center gap-3 w-full md:w-auto">
                <div class="relative flex-1 md:flex-none">
                    <input type="text" name="search" value="<?php echo $search; ?>" placeholder="ابحث باسم المشترك أو رقم الفاتورة..." class="w-full md:w-72 bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <div class="absolute left-3 top-3.5 text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>
                </div>

                <select name="status" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <option value="">جميع الحالات</option>
                    <option value="unpaid" <?php echo $status_filter === 'unpaid' ? 'selected' : ''; ?>>غير مسددة</option>
                    <option value="partially_paid" <?php echo $status_filter === 'partially_paid' ? 'selected' : ''; ?>>مسددة جزئياً</option>
                    <option value="paid" <?php echo $status_filter === 'paid' ? 'selected' : ''; ?>>مسددة بالكامل</option>
                </select>

                <button type="submit" class="bg-water-600 hover:bg-water-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-water-600/10 transition">بحث تصفية</button>
                <?php if (!empty($search) || !empty($status_filter)): ?>
                    <a href="create_invoice.php" class="text-xs text-slate-400 hover:text-slate-600 font-bold transition">إلغاء التصفية</a>
                <?php endif; ?>
            </form>

            <div class="flex gap-2 w-full md:w-auto">
                <a href="create_invoice.php?action=single" class="flex-1 md:flex-none text-center bg-water-600 hover:bg-water-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-water-600/10 transition">
                    إصدار فاتورة فردية
                </a>
                <a href="create_invoice.php?action=batch" class="flex-1 md:flex-none text-center bg-emerald-600 hover:bg-emerald-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-emerald-600/10 transition">
                    دورة فوترة جماعية
                </a>
            </div>
        </div>

        <!-- Table list -->
        <div class="overflow-x-auto">
            <table class="w-full text-right text-sm">
                <thead>
                    <tr class="text-slate-400 font-bold border-b border-slate-100">
                        <th class="pb-3">رقم الفاتورة</th>
                        <th class="pb-3">المشترك</th>
                        <th class="pb-3">تاريخ الفوترة</th>
                        <th class="pb-3 text-center">الاستهلاك</th>
                        <th class="pb-3 text-left">قيمة الفاتورة</th>
                        <th class="pb-3 text-left">المدفوع</th>
                        <th class="pb-3 text-center">حالة السداد</th>
                        <th class="pb-3 text-center">خيارات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($invoices)): ?>
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400 font-semibold">لا توجد أي فواتير مسجلة في النظام تطابق الشروط.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $i): ?>
                            <tr class="hover:bg-slate-50 transition duration-150">
                                <td class="py-4 font-bold text-slate-700">
                                    <a href="print_invoice.php?invoice_id=<?php echo $i['id']; ?>" class="text-water-600 hover:underline">
                                        <?php echo $i['invoice_number']; ?>
                                    </a>
                                </td>
                                <td class="py-4">
                                    <div class="font-bold text-slate-800"><?php echo $i['subscriber_name']; ?></div>
                                    <div class="text-xs text-slate-400"><?php echo $i['account_number']; ?></div>
                                </td>
                                <td class="py-4 text-slate-500 text-xs"><?php echo format_date($i['billing_date']); ?></td>
                                <td class="py-4 text-center font-bold text-slate-600"><?php echo number_format($i['consumption'], 2); ?> م³</td>
                                <td class="py-4 text-left font-black text-slate-800"><?php echo format_money($i['total_due']); ?></td>
                                <td class="py-4 text-left font-semibold text-emerald-600"><?php echo format_money($i['amount_paid']); ?></td>
                                <td class="py-4 text-center">
                                    <?php if ($i['status'] === 'paid'): ?>
                                        <span class="bg-emerald-50 text-emerald-700 px-2.5 py-0.5 rounded-full text-xs font-bold border border-emerald-100">مسددة</span>
                                    <?php elseif ($i['status'] === 'partially_paid'): ?>
                                        <span class="bg-amber-50 text-amber-700 px-2.5 py-0.5 rounded-full text-xs font-bold border border-amber-100">مسدد جزئي</span>
                                    <?php else: ?>
                                        <span class="bg-rose-50 text-rose-700 px-2.5 py-0.5 rounded-full text-xs font-bold border border-rose-100">غير مسدد</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <a href="print_invoice.php?invoice_id=<?php echo $i['id']; ?>" class="bg-slate-100 hover:bg-water-600 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 transition">
                                            طباعة
                                        </a>
                                        <a href="edit_invoice.php?id=<?php echo $i['id']; ?>" class="bg-amber-50 hover:bg-amber-600 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold text-amber-700 transition">
                                            تعديل
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php
require_once 'footer.php';
?>
