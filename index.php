<?php
require_once 'config.php';

// Handle Recording a Payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'record_payment') {
    $subscriber_id = (int)$_POST['subscriber_id'];
    $invoice_id = !empty($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : null;
    $amount = (float)$_POST['amount'];
    $method = sanitize($_POST['payment_method']);
    $notes = sanitize($_POST['notes']);

    if ($amount <= 0) {
        set_flash_message('error', 'يجب أن يكون مبلغ السداد أكبر من صفر.');
    } else {
        try {
            $pdo->beginTransaction();

            // Generate Payment Number
            $payment_number = generate_payment_number($pdo);

            // Insert Payment
            $stmt = $pdo->prepare("INSERT INTO payments (payment_number, subscriber_id, invoice_id, amount, payment_method, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$payment_number, $subscriber_id, $invoice_id, $amount, $method, $notes]);
            $payment_db_id = $pdo->lastInsertId();

            // If linked to an invoice, update it
            if ($invoice_id) {
                // Get current status of invoice
                $stmt = $pdo->prepare("SELECT total_due, amount_paid FROM invoices WHERE id = ?");
                $stmt->execute([$invoice_id]);
                $inv = $stmt->fetch();
                if ($inv) {
                    $new_paid = $inv['amount_paid'] + $amount;
                    $status = 'partially_paid';
                    if ($new_paid >= $inv['total_due']) {
                        $status = 'paid';
                    }
                    $stmt = $pdo->prepare("UPDATE invoices SET amount_paid = ?, status = ? WHERE id = ?");
                    $stmt->execute([$new_paid, $status, $invoice_id]);
                }
            } else {
                // Auto-apply payment to outstanding invoices of this subscriber from oldest to newest
                $stmt = $pdo->prepare("SELECT id, total_due, amount_paid FROM invoices WHERE subscriber_id = ? AND status != 'paid' ORDER BY billing_date ASC");
                $stmt->execute([$subscriber_id]);
                $unpaid_invoices = $stmt->fetchAll();

                $remaining_payment = $amount;
                foreach ($unpaid_invoices as $inv) {
                    if ($remaining_payment <= 0) break;

                    $inv_pending = $inv['total_due'] - $inv['amount_paid'];
                    if ($remaining_payment >= $inv_pending) {
                        // Fully pay this invoice
                        $stmt2 = $pdo->prepare("UPDATE invoices SET amount_paid = total_due, status = 'paid' WHERE id = ?");
                        $stmt2->execute([$inv['id']]);
                        $remaining_payment -= $inv_pending;
                    } else {
                        // Partially pay this invoice
                        $stmt2 = $pdo->prepare("UPDATE invoices SET amount_paid = amount_paid + ?, status = 'partially_paid' WHERE id = ?");
                        $stmt2->execute([$remaining_payment, $inv['id']]);
                        $remaining_payment = 0;
                    }
                }
            }

            $pdo->commit();
            set_flash_message('success', "تم تسجيل السداد بنجاح بموجب السند رقم {$payment_number}");
            header("Location: print_invoice.php?payment_id=" . $payment_db_id);
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            set_flash_message('error', "حدث خطأ أثناء حفظ عملية السداد: " . $e->getMessage());
        }
    }
}

// ----------------------------------------------------
// FETCH STATISTICS
// ----------------------------------------------------

// 1. Subscribers Count
$stmt = $pdo->query("SELECT COUNT(*) as total, SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) as active FROM subscribers");
$sub_stats = $stmt->fetch();
$total_subscribers = $sub_stats['total'] ?? 0;
$active_subscribers = $sub_stats['active'] ?? 0;

// 2. Consumption this month
$stmt = $pdo->query("SELECT SUM(consumption) as total_cons FROM invoices WHERE MONTH(billing_date) = MONTH(CURRENT_DATE()) AND YEAR(billing_date) = YEAR(CURRENT_DATE())");
$consumption_this_month = $stmt->fetch()['total_cons'] ?? 0;

// 3. Financial Totals (Billed this month, Collected Total, Outstanding Dues)
$stmt = $pdo->query("SELECT SUM(amount_due) as billed_month FROM invoices WHERE MONTH(billing_date) = MONTH(CURRENT_DATE()) AND YEAR(billing_date) = YEAR(CURRENT_DATE())");
$billed_this_month = $stmt->fetch()['billed_month'] ?? 0;

$stmt = $pdo->query("SELECT SUM(amount) as collected_total FROM payments");
$collected_total = $stmt->fetch()['collected_total'] ?? 0;

$stmt = $pdo->query("SELECT SUM(total_due - amount_paid) as outstanding_total FROM invoices WHERE status != 'paid'");
$outstanding_total = $stmt->fetch()['outstanding_total'] ?? 0;

// 4. Unpaid Invoices Count
$stmt = $pdo->query("SELECT COUNT(*) as unpaid_count FROM invoices WHERE status != 'paid'");
$unpaid_count = $stmt->fetch()['unpaid_count'] ?? 0;

// 5. Recent Payments List
$stmt = $pdo->query("SELECT p.*, s.name as subscriber_name, s.account_number FROM payments p JOIN subscribers s ON p.subscriber_id = s.id ORDER BY p.id DESC LIMIT 5");
$recent_payments = $stmt->fetchAll();

// 6. Recent Unpaid Invoices List
$stmt = $pdo->query("SELECT i.*, s.name as subscriber_name, s.account_number FROM invoices i JOIN subscribers s ON i.subscriber_id = s.id WHERE i.status != 'paid' ORDER BY i.id DESC LIMIT 5");
$recent_unpaid_invoices = $stmt->fetchAll();

// 7. Fetch All Active Subscribers (for payment modal select option)
$stmt = $pdo->query("SELECT id, name, account_number FROM subscribers WHERE status = 'active' ORDER BY name ASC");
$subscribers_list = $stmt->fetchAll();

// Fetch outstanding invoices for AJAX/JS search inside payment modal
$stmt = $pdo->query("SELECT id, subscriber_id, invoice_number, (total_due - amount_paid) as balance FROM invoices WHERE status != 'paid'");
$unpaid_invoices_lookup = $stmt->fetchAll();
$unpaid_json = json_encode($unpaid_invoices_lookup);

require_once 'header.php';
?>

<!-- KPI Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <!-- Subscribers Card -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 hover:shadow-md transition duration-200 flex items-center justify-between">
        <div>
            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">المشتركون النشطون</span>
            <h3 class="text-2xl font-black text-slate-800 mt-2"><?php echo number_format($active_subscribers); ?></h3>
            <p class="text-xs text-slate-500 mt-1">إجمالي المسجلين: <?php echo number_format($total_subscribers); ?></p>
        </div>
        <div class="bg-sky-50 p-4 rounded-xl text-sky-600">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path>
            </svg>
        </div>
    </div>

    <!-- Consumption Card -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 hover:shadow-md transition duration-200 flex items-center justify-between">
        <div>
            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">استهلاك الشهر الحالي</span>
            <h3 class="text-2xl font-black text-slate-800 mt-2"><?php echo number_format($consumption_this_month, 2); ?> م³</h3>
            <p class="text-xs text-slate-500 mt-1">دورة مياه غيل الضياء الحالية</p>
        </div>
        <div class="bg-blue-50 p-4 rounded-xl text-blue-600">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
            </svg>
        </div>
    </div>

    <!-- Collection Card -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 hover:shadow-md transition duration-200 flex items-center justify-between">
        <div>
            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">إجمالي الإيرادات المحصلة</span>
            <h3 class="text-2xl font-black text-emerald-600 mt-2"><?php echo format_money($collected_total); ?></h3>
            <p class="text-xs text-slate-500 mt-1">مبيعات الشهر الحالي: <?php echo format_money($billed_this_month); ?></p>
        </div>
        <div class="bg-emerald-50 p-4 rounded-xl text-emerald-600">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
        </div>
    </div>

    <!-- Dues Card -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 hover:shadow-md transition duration-200 flex items-center justify-between">
        <div>
            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">الفواتير غير المدفوعة</span>
            <h3 class="text-2xl font-black text-rose-600 mt-2"><?php echo format_money($outstanding_total); ?></h3>
            <p class="text-xs text-slate-500 mt-1">عدد الفواتير المعلقة: <?php echo number_format($unpaid_count); ?></p>
        </div>
        <div class="bg-rose-50 p-4 rounded-xl text-rose-600">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
            </svg>
        </div>
    </div>
</div>

<!-- Dashboard Actions and Lists Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
    <!-- Quick Actions -->
    <div class="lg:col-span-1 bg-white rounded-2xl p-6 shadow-sm border border-slate-200 flex flex-col justify-between">
        <div>
            <h3 class="text-lg font-black text-slate-800 mb-4 border-b pb-3 border-slate-100 flex items-center gap-2">
                <svg class="w-5 h-5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
                <span>إجراءات سريعة</span>
            </h3>
            <div class="space-y-3">
                <a href="subscribers.php?action=add" class="flex items-center justify-between p-4 rounded-xl border border-slate-100 bg-slate-50 hover:bg-water-50 hover:border-water-200 transition group">
                    <div class="flex items-center gap-3">
                        <div class="bg-sky-100 text-sky-700 p-2 rounded-lg group-hover:bg-water-500 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-slate-700">مشترك جديد</p>
                            <p class="text-xs text-slate-400 mt-0.5">تسجيل حساب اشتراك جديد بالشبكة</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>

                <a href="create_invoice.php" class="flex items-center justify-between p-4 rounded-xl border border-slate-100 bg-slate-50 hover:bg-water-50 hover:border-water-200 transition group">
                    <div class="flex items-center gap-3">
                        <div class="bg-blue-100 text-blue-700 p-2 rounded-lg group-hover:bg-water-500 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-slate-700">إصدار الفواتير</p>
                            <p class="text-xs text-slate-400 mt-0.5">قراءة العدادات واحتساب الاستهلاك</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>

                <button onclick="openPaymentModal()" class="w-full text-right flex items-center justify-between p-4 rounded-xl border border-slate-100 bg-slate-50 hover:bg-water-50 hover:border-water-200 transition group">
                    <div class="flex items-center gap-3">
                        <div class="bg-emerald-100 text-emerald-700 p-2 rounded-lg group-hover:bg-water-500 group-hover:text-white transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-slate-700">تسجيل دفعة سداد</p>
                            <p class="text-xs text-slate-400 mt-0.5">إدخال دفعة مالية لحساب مشترك</p>
                        </div>
                    </div>
                    <svg class="w-5 h-5 text-slate-400 group-hover:text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Outstanding Invoices List -->
    <div class="lg:col-span-2 bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <h3 class="text-lg font-black text-slate-800 mb-4 border-b pb-3 border-slate-100 flex items-center justify-between">
            <span class="flex items-center gap-2">
                <svg class="w-5 h-5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <span>أحدث الفواتير المستحقة (غير المسددة)</span>
            </span>
            <a href="create_invoice.php" class="text-xs font-bold text-water-600 hover:text-water-800 transition">عرض جميع الفواتير ←</a>
        </h3>

        <div class="overflow-x-auto">
            <table class="w-full text-right text-sm">
                <thead>
                    <tr class="text-slate-400 font-bold border-b border-slate-100">
                        <th class="pb-3">رقم الفاتورة</th>
                        <th class="pb-3">المشترك</th>
                        <th class="pb-3">تاريخ الفاتورة</th>
                        <th class="pb-3 text-left">المبلغ المتبقي</th>
                        <th class="pb-3">الخيار</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($recent_unpaid_invoices)): ?>
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-400 font-semibold">ممتاز! لا توجد فواتير معلقة سداد.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recent_unpaid_invoices as $inv): ?>
                            <?php $remaining = $inv['total_due'] - $inv['amount_paid']; ?>
                            <tr class="hover:bg-slate-50 transition duration-150">
                                <td class="py-3.5 font-bold text-slate-700">
                                    <a href="print_invoice.php?invoice_id=<?php echo $inv['id']; ?>" class="text-water-600 hover:underline">
                                        <?php echo $inv['invoice_number']; ?>
                                    </a>
                                </td>
                                <td class="py-3.5">
                                    <div class="font-bold text-slate-800"><?php echo $inv['subscriber_name']; ?></div>
                                    <div class="text-xs text-slate-400"><?php echo $inv['account_number']; ?></div>
                                </td>
                                <td class="py-3.5 text-slate-500 text-xs"><?php echo format_date($inv['billing_date']); ?></td>
                                <td class="py-3.5 text-left font-black text-rose-600"><?php echo format_money($remaining); ?></td>
                                <td class="py-3.5">
                                    <button onclick="payInvoice(<?php echo $inv['subscriber_id']; ?>, <?php echo $inv['id']; ?>, <?php echo $remaining; ?>)" class="bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white px-3 py-1 rounded-lg text-xs font-bold transition">
                                        سداد
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Recent Transactions -->
<div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
    <h3 class="text-lg font-black text-slate-800 mb-4 border-b pb-3 border-slate-100 flex items-center justify-between">
        <span class="flex items-center gap-2">
            <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
            </svg>
            <span>آخر حركات السداد المستلمة</span>
        </span>
    </h3>

    <div class="overflow-x-auto">
        <table class="w-full text-right text-sm">
            <thead>
                <tr class="text-slate-400 font-bold border-b border-slate-100">
                    <th class="pb-3">رقم السند</th>
                    <th class="pb-3">المشترك</th>
                    <th class="pb-3">تاريخ الدفع</th>
                    <th class="pb-3">طريقة السداد</th>
                    <th class="pb-3 text-left">المبلغ المدفوع</th>
                    <th class="pb-3 text-center">وصل الحساب</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($recent_payments)): ?>
                    <tr>
                        <td colspan="6" class="py-6 text-center text-slate-400 font-semibold">لا توجد عمليات سداد مسجلة بعد.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recent_payments as $pay): ?>
                        <tr class="hover:bg-slate-50 transition duration-150">
                            <td class="py-3.5 font-bold text-slate-700"><?php echo $pay['payment_number']; ?></td>
                            <td class="py-3.5">
                                <div class="font-bold text-slate-800"><?php echo $pay['subscriber_name']; ?></div>
                                <div class="text-xs text-slate-400"><?php echo $pay['account_number']; ?></div>
                            </td>
                            <td class="py-3.5 text-slate-500 text-xs"><?php echo format_datetime($pay['payment_date']); ?></td>
                            <td class="py-3.5 text-slate-600 font-semibold">
                                <?php
                                if ($pay['payment_method'] === 'Cash') echo 'نقدي';
                                elseif ($pay['payment_method'] === 'Bank') echo 'تحويل بنكي';
                                else echo $pay['payment_method'];
                                ?>
                            </td>
                            <td class="py-3.5 text-left font-black text-emerald-600"><?php echo format_money($pay['amount']); ?></td>
                            <td class="py-3.5 text-center">
                                <a href="print_invoice.php?payment_id=<?php echo $pay['id']; ?>" class="inline-flex items-center gap-1 bg-slate-100 text-slate-700 hover:bg-water-600 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold transition">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                                    </svg>
                                    طباعة
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- RECORD PAYMENT MODAL (No-Print) -->
<div id="payment-modal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden transform scale-95 transition-all duration-300">
        <!-- Header -->
        <div class="bg-water-900 text-white p-6 flex justify-between items-center">
            <h3 class="text-lg font-black flex items-center gap-2">
                <svg class="w-5 h-5 text-water-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
                <span>تسجيل دفعة سداد جديدة</span>
            </h3>
            <button onclick="closePaymentModal()" class="text-water-300 hover:text-white focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>

        <!-- Body Form -->
        <form action="index.php" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="action" value="record_payment">
            
            <!-- Subscriber Selection -->
            <div>
                <label for="modal_subscriber_id" class="block text-sm font-bold text-slate-600 mb-1.5">اختر المشترك *</label>
                <select name="subscriber_id" id="modal_subscriber_id" onchange="loadSubscriberInvoices()" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <option value="">-- اختر المشترك من القائمة --</option>
                    <?php foreach ($subscribers_list as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>"><?php echo $sub['name']; ?> (<?php echo $sub['account_number']; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Invoice Selection (Optional: defaults to oldest invoices) -->
            <div>
                <label for="modal_invoice_id" class="block text-sm font-bold text-slate-600 mb-1.5">ربط بفاتورة مستحقة (اختياري)</label>
                <select name="invoice_id" id="modal_invoice_id" onchange="fillInvoiceAmount()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <option value="">سداد تلقائي (توزيع على أقدم الفواتير)</option>
                </select>
            </div>

            <!-- Amount & Payment Method -->
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="modal_amount" class="block text-sm font-bold text-slate-600 mb-1.5">مبلغ السداد *</label>
                    <div class="relative">
                        <input type="number" step="0.01" name="amount" id="modal_amount" required class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-12 pr-4 py-3 text-sm font-black text-emerald-600 focus:outline-none focus:border-water-500">
                        <span class="absolute left-4 top-3.5 text-xs font-bold text-slate-400"><?php echo CURRENCY; ?></span>
                    </div>
                </div>
                <div>
                    <label for="modal_payment_method" class="block text-sm font-bold text-slate-600 mb-1.5">طريقة السداد *</label>
                    <select name="payment_method" id="modal_payment_method" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="Cash">نقدي</option>
                        <option value="Bank">تحويل بنكي / محفظة الكترونية</option>
                        <option value="Other">أخرى</option>
                    </select>
                </div>
            </div>

            <!-- Notes -->
            <div>
                <label for="modal_notes" class="block text-sm font-bold text-slate-600 mb-1.5">ملاحظات / رقم الحوالة</label>
                <textarea name="notes" id="modal_notes" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-water-500" placeholder="مثال: حوالة عبر الكريمي، أو رقم العملية..."></textarea>
            </div>

            <!-- Buttons -->
            <div class="pt-4 flex justify-end gap-3 border-t border-slate-100">
                <button type="button" onclick="closePaymentModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-500 hover:bg-slate-50 transition">إلغاء</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-md shadow-emerald-600/20 transition">حفظ الدفعة وطباعة السند</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Lookups injected from PHP
    const unpaidInvoices = <?php echo $unpaid_json; ?>;

    function openPaymentModal() {
        const modal = document.getElementById('payment-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        // Reset form
        document.getElementById('modal_subscriber_id').value = "";
        document.getElementById('modal_invoice_id').innerHTML = '<option value="">سداد تلقائي (توزيع على أقدم الفواتير)</option>';
        document.getElementById('modal_amount').value = "";
        document.getElementById('modal_notes').value = "";
    }

    function closePaymentModal() {
        const modal = document.getElementById('payment-modal');
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }

    function loadSubscriberInvoices() {
        const subId = document.getElementById('modal_subscriber_id').value;
        const invoiceSelect = document.getElementById('modal_invoice_id');
        
        // Clear options except first
        invoiceSelect.innerHTML = '<option value="">سداد تلقائي (توزيع على أقدم الفواتير)</option>';
        
        if (!subId) return;

        // Filter invoices for this subscriber
        const filtered = unpaidInvoices.filter(inv => inv.subscriber_id == subId);
        
        filtered.forEach(inv => {
            const opt = document.createElement('option');
            opt.value = inv.id;
            opt.textContent = `${inv.invoice_number} (المتبقي: ${inv.balance} ر.ي.)`;
            opt.dataset.balance = inv.balance;
            invoiceSelect.appendChild(opt);
        });
    }

    function fillInvoiceAmount() {
        const invoiceSelect = document.getElementById('modal_invoice_id');
        const selectedOpt = invoiceSelect.options[invoiceSelect.selectedIndex];
        
        if (selectedOpt.value) {
            document.getElementById('modal_amount').value = selectedOpt.dataset.balance;
        } else {
            document.getElementById('modal_amount').value = "";
        }
    }

    function payInvoice(subscriberId, invoiceId, balance) {
        openPaymentModal();
        document.getElementById('modal_subscriber_id').value = subscriberId;
        loadSubscriberInvoices();
        document.getElementById('modal_invoice_id').value = invoiceId;
        document.getElementById('modal_amount').value = balance;
    }
</script>

<?php
require_once 'footer.php';
?>
