<?php
require_once 'config.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    set_flash_message('error', 'معرّف الفاتورة غير صالح.');
    header("Location: create_invoice.php");
    exit;
}

// Fetch invoice and subscriber details
$stmt = $pdo->prepare("SELECT i.*, s.name as sub_name, s.account_number 
                       FROM invoices i 
                       JOIN subscribers s ON i.subscriber_id = s.id 
                       WHERE i.id = ?");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    set_flash_message('error', 'الفاتورة المطلوبة غير موجودة.');
    header("Location: create_invoice.php");
    exit;
}

$months_ar = [
    'January' => 'يناير', 'February' => 'فبراير', 'March' => 'مارس', 'April' => 'أبريل',
    'May' => 'مايو', 'June' => 'يونيو', 'July' => 'يوليو', 'August' => 'أغسطس',
    'September' => 'سبتمبر', 'October' => 'أكتوبر', 'November' => 'نوفمبر', 'December' => 'ديسمبر'
];

// Process Update Form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_reading = (float)$_POST['current_reading'];
    $previous_reading = (float)$_POST['previous_reading'];
    $billing_date = sanitize($_POST['billing_date']);
    $due_date = sanitize($_POST['due_date']);
    $billing_month = sanitize($_POST['billing_month'] ?? '');
    
    $work_units = (float)($_POST['work_units'] ?? 0.00);
    $estimated_units = (float)($_POST['estimated_units'] ?? 0.00);
    $service_fees = (float)($_POST['service_fees'] ?? 0.00);
    $fines = (float)($_POST['fines'] ?? 0.00);
    $exemptions = (float)($_POST['exemptions'] ?? 0.00);
    $meter_status = sanitize($_POST['meter_status'] ?? 'ممتاز');
    $meter_number = sanitize($_POST['meter_number'] ?? '');
    $region = sanitize($_POST['region'] ?? '');

    if ($current_reading < $previous_reading) {
        set_flash_message('error', "خطأ: القراءة الحالية ({$current_reading}) أقل من القراءة السابقة ({$previous_reading}).");
    } else {
        try {
            $pdo->beginTransaction();

            $consumption = $current_reading - $previous_reading;
            $total_water_units = $consumption + $estimated_units;
            
            // Progressive water tariff
            $water_cost = calculate_water_consumption_cost($total_water_units);
            
            // Work units cost
            $work_units_cost = $work_units * WORK_UNIT_RATE;
            
            // Month total
            $month_total = $water_cost + $work_units_cost + $service_fees + $fines - $exemptions;
            
            // Recalculate invoice due amounts
            $previous_balance = (float)$invoice['previous_balance'];
            $total_due = $month_total + $previous_balance;
            $amount_paid = (float)$invoice['amount_paid'];

            // Determine status
            $status = 'unpaid';
            if ($amount_paid >= $total_due) {
                $status = 'paid';
            } elseif ($amount_paid > 0) {
                $status = 'partially_paid';
            }

            // Update Invoice Table
            $stmt_upd = $pdo->prepare("UPDATE invoices SET 
                previous_reading = ?, 
                current_reading = ?, 
                consumption = ?, 
                estimated_units = ?, 
                work_units = ?, 
                work_units_cost = ?, 
                service_fees = ?, 
                fines = ?, 
                exemptions = ?, 
                month_total = ?, 
                amount_due = ?, 
                total_due = ?, 
                status = ?,
                meter_status = ?, 
                billing_month = ?, 
                billing_date = ?, 
                due_date = ?, 
                meter_number = ?, 
                region = ? 
                WHERE id = ?");
            $stmt_upd->execute([
                $previous_reading, 
                $current_reading, 
                $consumption, 
                $estimated_units, 
                $work_units, 
                $work_units_cost, 
                $service_fees, 
                $fines, 
                $exemptions, 
                $month_total, 
                $month_total, 
                $total_due, 
                $status,
                $meter_status,
                $billing_month,
                $billing_date,
                $due_date,
                $meter_number,
                $region,
                $id
            ]);

            // If this is the latest invoice for the subscriber, update their current reading
            $stmt_max = $pdo->prepare("SELECT MAX(id) FROM invoices WHERE subscriber_id = ?");
            $stmt_max->execute([$invoice['subscriber_id']]);
            $max_id = $stmt_max->fetchColumn();

            if ($max_id == $id) {
                $stmt_upd_sub = $pdo->prepare("UPDATE subscribers SET 
                    current_reading = ?, 
                    meter_status = ?, 
                    meter_number = ?, 
                    region = ? 
                    WHERE id = ?");
                $stmt_upd_sub->execute([
                    $current_reading, 
                    $meter_status, 
                    $meter_number, 
                    $region, 
                    $invoice['subscriber_id']
                ]);
            }

            $pdo->commit();
            set_flash_message('success', "تم تعديل الفاتورة رقم {$invoice['invoice_number']} بنجاح.");
            header("Location: print_invoice.php?invoice_id=" . $id);
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', "حدث خطأ أثناء حفظ التعديلات: " . $e->getMessage());
        }
    }
}

require_once 'header.php';
?>

<div class="max-w-3xl mx-auto bg-white rounded-2xl p-8 border border-slate-200 shadow-sm no-print">
    <h3 class="text-lg font-black text-slate-800 border-b pb-4 mb-6 flex items-center gap-2">
        <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
        </svg>
        <span>تعديل الفاتورة رقم: <?php echo $invoice['invoice_number']; ?></span>
    </h3>

    <form action="edit_invoice.php?id=<?php echo $id; ?>" method="POST" class="space-y-6">
        
        <!-- Subscriber Info Grid (Readonly) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50 p-4 rounded-xl border border-slate-100 text-sm">
            <div>
                <span class="font-bold text-slate-400 block mb-0.5">اسم المشترك</span>
                <span class="font-black text-slate-800"><?php echo $invoice['sub_name']; ?></span>
            </div>
            <div>
                <span class="font-bold text-slate-400 block mb-0.5">رقم الحساب</span>
                <span class="font-bold text-slate-700"><?php echo $invoice['account_number']; ?></span>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Billing Month & Meter Status -->
            <div>
                <label for="billing_month" class="block text-sm font-bold text-slate-600 mb-1.5">الشهر المستحق *</label>
                <select name="billing_month" id="billing_month" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
                    <?php
                    $months_list = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
                    foreach ($months_list as $m) {
                        $selected = ($m === $invoice['billing_month']) ? 'selected' : '';
                        echo "<option value=\"$m\" $selected>$m</option>";
                    }
                    ?>
                </select>
            </div>
            <div>
                <label for="meter_status" class="block text-sm font-bold text-slate-600 mb-1.5">حالة العداد *</label>
                <select name="meter_status" id="meter_status" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
                    <option value="ممتاز" <?php echo $invoice['meter_status'] === 'ممتاز' ? 'selected' : ''; ?>>ممتاز</option>
                    <option value="جيد" <?php echo $invoice['meter_status'] === 'جيد' ? 'selected' : ''; ?>>جيد</option>
                    <option value="متوسط" <?php echo $invoice['meter_status'] === 'متوسط' ? 'selected' : ''; ?>>متوسط</option>
                    <option value="عاطل" <?php echo $invoice['meter_status'] === 'عاطل' ? 'selected' : ''; ?>>عاطل</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Meter Number & Region -->
            <div>
                <label for="meter_number" class="block text-sm font-bold text-slate-600 mb-1.5">رقم العداد *</label>
                <input type="text" name="meter_number" id="meter_number" required value="<?php echo sanitize($invoice['meter_number']); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
            </div>
            <div>
                <label for="region" class="block text-sm font-bold text-slate-600 mb-1.5">المنطقة *</label>
                <input type="text" name="region" id="region" required value="<?php echo sanitize($invoice['region']); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Dates -->
            <div>
                <label for="billing_date" class="block text-sm font-bold text-slate-600 mb-1.5">تاريخ القراءة *</label>
                <input type="date" name="billing_date" id="billing_date" required value="<?php echo $invoice['billing_date']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
            </div>
            <div>
                <label for="due_date" class="block text-sm font-bold text-slate-600 mb-1.5">تاريخ الاستحقاق *</label>
                <input type="date" name="due_date" id="due_date" required value="<?php echo $invoice['due_date']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold font-sans">
            </div>
        </div>

        <!-- Meter Readings Details -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 bg-slate-50 p-6 rounded-2xl border border-slate-100">
            <div>
                <label for="previous_reading" class="block text-xs font-bold text-slate-600 mb-1">القراءة السابقة</label>
                <div class="relative">
                    <input type="number" step="0.01" name="previous_reading" id="previous_reading" oninput="calculateConsumption()" value="<?php echo $invoice['previous_reading']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
                    <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold font-sans">م3</span>
                </div>
            </div>
            <div>
                <label for="current_reading" class="block text-xs font-bold text-slate-600 mb-1">القراءة الحالية للعداد *</label>
                <div class="relative">
                    <input type="number" step="0.01" name="current_reading" id="current_reading" oninput="calculateConsumption()" required value="<?php echo $invoice['current_reading']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-slate-800 focus:outline-none focus:border-water-500 font-sans">
                    <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold font-sans">م3</span>
                </div>
                <span id="reading-warning" class="text-rose-600 text-xxs font-bold mt-1 hidden font-sans">خطأ: القراءة الحالية أقل من السابقة!</span>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-400 mb-1">كمية الاستهلاك الفعلي</label>
                <div class="relative">
                    <input type="text" id="consumption" readonly value="<?php echo $invoice['consumption']; ?>" class="w-full bg-slate-200/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-slate-700 font-sans">
                    <span class="absolute left-3 top-3 text-xs text-slate-400 font-bold font-sans">م3</span>
                </div>
            </div>
        </div>

        <!-- Additional billing variables -->
        <div class="grid grid-cols-1 md:grid-cols-5 gap-4 bg-slate-50 p-6 rounded-2xl border border-slate-100">
            <div>
                <label for="estimated_units" class="block text-xs font-bold text-slate-600 mb-1 font-sans">وحدات تقديرية</label>
                <input type="number" step="0.01" name="estimated_units" id="estimated_units" oninput="calculateConsumption()" value="<?php echo $invoice['estimated_units']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
            </div>
            <div>
                <label for="work_units" class="block text-xs font-bold text-slate-600 mb-1 font-sans">وحدات العمل</label>
                <input type="number" step="0.01" name="work_units" id="work_units" oninput="calculateConsumption()" value="<?php echo $invoice['work_units']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
            </div>
            <div>
                <label for="service_fees" class="block text-xs font-bold text-slate-600 mb-1 font-sans">رسوم الخدمات</label>
                <input type="number" step="0.01" name="service_fees" id="service_fees" oninput="calculateConsumption()" value="<?php echo $invoice['service_fees']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
            </div>
            <div>
                <label for="fines" class="block text-xs font-bold text-slate-600 mb-1 font-sans">الغرامات</label>
                <input type="number" step="0.01" name="fines" id="fines" oninput="calculateConsumption()" value="<?php echo $invoice['fines']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
            </div>
            <div>
                <label for="exemptions" class="block text-xs font-bold text-slate-600 mb-1 font-sans">الإعفاءات</label>
                <input type="number" step="0.01" name="exemptions" id="exemptions" oninput="calculateConsumption()" value="<?php echo $invoice['exemptions']; ?>" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500 font-sans">
            </div>
        </div>

        <!-- Invoicing Calculations Breakdown -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden shadow-inner bg-slate-50/50">
            <div class="bg-slate-200/50 px-6 py-3 border-b border-slate-200">
                <h4 class="text-sm font-black text-slate-700">تفاصيل احتساب المستحقات المالية المعدلة</h4>
            </div>
            <div class="p-6 space-y-3.5 text-sm">
                <div class="flex justify-between border-b pb-2 border-slate-100">
                    <span class="text-slate-500 font-sans">قيمة استهلاك المياه (فعلية + تقديرية)</span>
                    <span class="font-bold text-slate-800 font-sans" id="total_cons_charge">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100">
                    <span class="text-slate-500 font-sans">قيمة وحدات العمل (<span id="calc_work_units">0</span> × 2,000 ر.ي.)</span>
                    <span class="font-bold text-slate-800 font-sans" id="total_work_charge">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100">
                    <span class="text-slate-500 font-sans">رسوم الخدمات</span>
                    <span class="font-bold text-slate-800 font-sans" id="service_fees_charge">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100">
                    <span class="text-slate-500 font-sans">الغرامات</span>
                    <span class="font-bold text-slate-800 font-sans" id="fines_charge">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100 text-emerald-700">
                    <span class="font-sans">الإعفاءات / الخصومات</span>
                    <span class="font-bold font-sans" id="exemptions_charge">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100 bg-sky-50/40 p-2.5 rounded-lg text-sky-900">
                    <span class="font-bold font-sans">قيمة الفاتورة الحالية (الاستهلاك + العمل + الرسوم + الغرامات - الإعفاءات)</span>
                    <span class="font-black text-sky-700 font-sans" id="current_invoice_total">0.00 ر.ي.</span>
                </div>
                <div class="flex justify-between border-b pb-2 border-slate-100 text-rose-800">
                    <span class="font-sans">الرصيد المتبقي ذمته (فواتير سابقة غير مسددة)</span>
                    <span class="font-bold font-sans" id="prev_unpaid_balance"><?php echo number_format($invoice['previous_balance'], 2); ?> ر.ي.</span>
                </div>
                <div class="flex justify-between bg-water-800 text-white p-4 rounded-xl items-center font-bold">
                    <span class="text-md font-black">المبلغ الإجمالي المستحق للدفع</span>
                    <span class="text-xl font-black font-sans" id="final_invoice_amount">0.00 ر.ي.</span>
                </div>
                <?php if ($invoice['amount_paid'] > 0): ?>
                    <div class="flex justify-between text-emerald-700 font-semibold">
                        <span class="font-sans">المبلغ المدفوع (المحصل سابقاً لهذه الفاتورة)</span>
                        <span class="font-sans">- <?php echo number_format($invoice['amount_paid'], 2); ?> ر.ي.</span>
                    </div>
                    <div class="flex justify-between text-rose-800 font-bold border-t pt-2 border-dashed border-slate-300">
                        <span class="font-sans">المتبقي الصافي المطلوب تحصيله</span>
                        <span id="net_due_amount" class="font-sans">0.00 ر.ي.</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Buttons -->
        <div class="flex justify-end gap-3 font-sans">
            <a href="create_invoice.php" class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-500 hover:bg-slate-50 transition">إلغاء</a>
            <button type="submit" id="submit-btn" class="px-6 py-2.5 rounded-xl bg-water-600 hover:bg-water-700 text-white text-sm font-bold shadow-md shadow-water-600/10 transition">حفظ التعديلات</button>
        </div>
    </form>
</div>

<script>
    const prevBalance = <?php echo (float)$invoice['previous_balance']; ?>;
    const amountPaid = <?php echo (float)$invoice['amount_paid']; ?>;

    function calculateConsumption() {
        const prev = parseFloat(document.getElementById('previous_reading').value);
        const curr = parseFloat(document.getElementById('current_reading').value);
        const warning = document.getElementById('reading-warning');
        const btn = document.getElementById('submit-btn');

        if (isNaN(curr) || isNaN(prev)) {
            resetBreakdown();
            warning.classList.add('hidden');
            return;
        }

        if (curr < prev) {
            warning.classList.remove('hidden');
            resetBreakdown();
            btn.disabled = true;
            btn.classList.add('cursor-not-allowed', 'opacity-60');
            return;
        }

        warning.classList.add('hidden');
        btn.disabled = false;
        btn.classList.remove('cursor-not-allowed', 'opacity-60');

        // Math Calculations
        const consumption = curr - prev;
        const estUnits = parseFloat(document.getElementById('estimated_units').value) || 0;
        const workUnits = parseFloat(document.getElementById('work_units').value) || 0;
        const serviceFees = parseFloat(document.getElementById('service_fees').value) || 0;
        const fines = parseFloat(document.getElementById('fines').value) || 0;
        const exemptions = parseFloat(document.getElementById('exemptions').value) || 0;

        const totalWaterUnits = consumption + estUnits;
        
        // Progressive rate logic: 0-4 = 700, 5+ = 1000
        let waterCost = 0;
        if (totalWaterUnits <= 4) {
            waterCost = totalWaterUnits * 700;
        } else {
            waterCost = (4 * 700) + ((totalWaterUnits - 4) * 1000);
        }

        const workUnitsCost = workUnits * 2000;
        const currentInvoiceTotal = waterCost + workUnitsCost + serviceFees + fines - exemptions;
        const finalTotal = currentInvoiceTotal + prevBalance;
        const netDue = Math.max(0, finalTotal - amountPaid);

        // Fill elements
        document.getElementById('consumption').value = consumption.toFixed(2);
        document.getElementById('calc_work_units').textContent = workUnits.toFixed(2);
        document.getElementById('total_work_charge').textContent = workUnitsCost.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('total_cons_charge').textContent = waterCost.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('service_fees_charge').textContent = serviceFees.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('fines_charge').textContent = fines.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('exemptions_charge').textContent = exemptions.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('current_invoice_total').textContent = currentInvoiceTotal.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        document.getElementById('final_invoice_amount').textContent = finalTotal.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        
        const netDueEl = document.getElementById('net_due_amount');
        if (netDueEl) {
            netDueEl.textContent = netDue.toLocaleString('en-US', {minimumFractionDigits: 2}) + " ر.ي.";
        }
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
        document.getElementById('final_invoice_amount').textContent = "0.00 ر.ي.";
        const netDueEl = document.getElementById('net_due_amount');
        if (netDueEl) {
            netDueEl.textContent = "0.00 ر.ي.";
        }
    }

    // Run on page load
    window.addEventListener('DOMContentLoaded', () => {
        calculateConsumption();
    });
</script>

<?php
require_once 'footer.php';
?>
