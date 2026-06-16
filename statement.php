<?php
require_once 'config.php';
// session checking is handled inside header.php (require_login())

// Fetch all active subscribers for selection dropdown
$stmt = $pdo->query("SELECT id, name, account_number FROM subscribers ORDER BY name ASC");
$subscribers = $stmt->fetchAll();

$subscriber_id = (int)($_GET['subscriber_id'] ?? 0);
$period = sanitize($_GET['period'] ?? 'all');
$start_date = sanitize($_GET['start_date'] ?? '');
$end_date = sanitize($_GET['end_date'] ?? '');

// Resolve period dates
if ($period === 'current_month') {
    $start_date = date('Y-m-01');
    $end_date = date('Y-m-t');
} elseif ($period === 'last_month') {
    $start_date = date('Y-m-d', strtotime('first day of last month'));
    $end_date = date('Y-m-d', strtotime('last day of last month'));
} elseif ($period === 'all') {
    $start_date = '';
    $end_date = '';
}

// Fetch ledger data if subscriber is selected
$sub = null;
$ledger = [];
$opening_balance = 0.00;
$total_consumption = 0.00;
$total_debit = 0.00;
$total_credit = 0.00;
$net_balance = 0.00;

if ($subscriber_id > 0) {
    // Fetch Subscriber Info
    $stmt = $pdo->prepare("SELECT s.*, t.name as tariff_name FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.id = ?");
    $stmt->execute([$subscriber_id]);
    $sub = $stmt->fetch();

    if ($sub) {
        // 1. Calculate Opening Balance from before start_date
        $opening_debit = 0.00;
        $opening_credit = 0.00;
        
        if (!empty($start_date)) {
            $stmt = $pdo->prepare("SELECT SUM(amount_due) FROM invoices WHERE subscriber_id = ? AND billing_date < ?");
            $stmt->execute([$subscriber_id, $start_date]);
            $opening_debit = (float)($stmt->fetchColumn() ?? 0.00);

            $stmt = $pdo->prepare("SELECT SUM(amount) FROM payments WHERE subscriber_id = ? AND DATE(payment_date) < ?");
            $stmt->execute([$subscriber_id, $start_date]);
            $opening_credit = (float)($stmt->fetchColumn() ?? 0.00);
            
            $opening_balance = $opening_debit - $opening_credit;
        }

        // 2. Fetch Invoices within range
        $query_inv = "SELECT id, invoice_number as doc_number, billing_date as trans_date, 'invoice' as type, amount_due as debit, billing_month FROM invoices WHERE subscriber_id = ?";
        $params_inv = [$subscriber_id];
        if (!empty($start_date)) {
            $query_inv .= " AND billing_date >= ?";
            $params_inv[] = $start_date;
        }
        if (!empty($end_date)) {
            $query_inv .= " AND billing_date <= ?";
            $params_inv[] = $end_date;
        }
        $query_inv .= " ORDER BY billing_date ASC, id ASC";
        $stmt = $pdo->prepare($query_inv);
        $stmt->execute($params_inv);
        $inv_transactions = $stmt->fetchAll();

        // 3. Fetch Payments within range
        $query_pay = "SELECT id, payment_number as doc_number, payment_date as trans_date, 'payment' as type, amount as credit, notes FROM payments WHERE subscriber_id = ?";
        $params_pay = [$subscriber_id];
        if (!empty($start_date)) {
            $query_pay .= " AND DATE(payment_date) >= ?";
            $params_pay[] = $start_date;
        }
        if (!empty($end_date)) {
            $query_pay .= " AND DATE(payment_date) <= ?";
            $params_pay[] = $end_date;
        }
        $query_pay .= " ORDER BY payment_date ASC, id ASC";
        $stmt = $pdo->prepare($query_pay);
        $stmt->execute($params_pay);
        $pay_transactions = $stmt->fetchAll();

        // 4. Merge and sort
        foreach ($inv_transactions as $t) {
            $stmt_cons = $pdo->prepare("SELECT consumption FROM invoices WHERE id = ?");
            $stmt_cons->execute([$t['id']]);
            $cons = (float)($stmt_cons->fetchColumn() ?? 0.00);
            $total_consumption += $cons;

            $ledger[] = [
                'date' => $t['trans_date'],
                'doc_number' => $t['doc_number'],
                'type' => 'invoice',
                'desc' => 'فاتورة استهلاك مائي شهر ' . ($t['billing_month'] ?: format_date($t['trans_date'])),
                'debit' => (float)$t['debit'],
                'credit' => 0.00,
                'consumption' => $cons,
                'ref_id' => $t['id']
            ];
        }
        foreach ($pay_transactions as $t) {
            $ledger[] = [
                'date' => date('Y-m-d', strtotime($t['trans_date'])),
                'doc_number' => $t['doc_number'],
                'type' => 'payment',
                'desc' => 'سند قبض نقدي' . ($t['notes'] ? ' (' . $t['notes'] . ')' : ''),
                'debit' => 0.00,
                'credit' => (float)$t['credit'],
                'consumption' => 0.00,
                'ref_id' => $t['id']
            ];
        }

        // Sort chronologically
        usort($ledger, function($a, $b) {
            return strcmp($a['date'], $b['date']);
        });

        // Calculate running balance
        $balance = $opening_balance;
        for ($i = 0; $i < count($ledger); $i++) {
            $balance += $ledger[$i]['debit'] - $ledger[$i]['credit'];
            $ledger[$i]['running_balance'] = $balance;
            $total_debit += $ledger[$i]['debit'];
            $total_credit += $ledger[$i]['credit'];
        }
        $net_balance = $balance;
    }
}

require_once 'header.php';
?>

<div class="space-y-6 no-print">
    
    <!-- Filter Control Panel Card -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <h3 class="text-lg font-black text-slate-800 border-b pb-3.5 mb-5 flex items-center gap-2">
            <svg class="w-5 h-5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path>
            </svg>
            <span>فلترة كشوفات الحسابات المالية</span>
        </h3>

        <form action="statement.php" method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-5 items-end">
            <!-- Select Subscriber -->
            <div>
                <label for="subscriber_id" class="block text-xs font-bold text-slate-500 mb-1.5">اختر المشترك *</label>
                <select name="subscriber_id" id="subscriber_id" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs focus:outline-none focus:border-water-500 font-semibold font-sans">
                    <option value="">-- اختر المشترك من القائمة --</option>
                    <?php foreach ($subscribers as $s): ?>
                        <option value="<?php echo $s['id']; ?>" <?php echo $subscriber_id === (int)$s['id'] ? 'selected' : ''; ?>>
                            <?php echo $s['name']; ?> (<?php echo $s['account_number']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Select Period -->
            <div>
                <label for="period" class="block text-xs font-bold text-slate-500 mb-1.5">فترة كشف الحساب</label>
                <select name="period" id="period" onchange="toggleCustomDates()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-xs focus:outline-none focus:border-water-500 font-semibold font-sans">
                    <option value="all" <?php echo $period === 'all' ? 'selected' : ''; ?>>كافة الحركات (الكل)</option>
                    <option value="current_month" <?php echo $period === 'current_month' ? 'selected' : ''; ?>>الشهر الحالي</option>
                    <option value="last_month" <?php echo $period === 'last_month' ? 'selected' : ''; ?>>الشهر السابق</option>
                    <option value="custom" <?php echo $period === 'custom' ? 'selected' : ''; ?>>فترة مخصصة (تاريخ معين)</option>
                </select>
            </div>

            <!-- Custom Dates -->
            <div id="custom-date-fields" class="<?php echo $period === 'custom' ? 'grid' : 'hidden'; ?> grid-cols-2 gap-2 md:col-span-1">
                <div>
                    <label for="start_date" class="block text-[10px] font-bold text-slate-400 mb-1">من تاريخ</label>
                    <input type="date" name="start_date" id="start_date" value="<?php echo $start_date; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-water-500 font-sans">
                </div>
                <div>
                    <label for="end_date" class="block text-[10px] font-bold text-slate-400 mb-1">إلى تاريخ</label>
                    <input type="date" name="end_date" id="end_date" value="<?php echo $end_date; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:border-water-500 font-sans">
                </div>
            </div>

            <!-- Action buttons -->
            <div class="flex gap-2">
                <button type="submit" class="flex-1 bg-water-600 hover:bg-water-700 text-white py-2.5 rounded-xl text-xs font-bold shadow-md shadow-water-600/10 transition">
                    عرض الحساب
                </button>
                <?php if ($subscriber_id > 0): ?>
                    <a href="print_statement.php?subscriber_id=<?php echo $subscriber_id; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>" 
                       target="_blank" class="bg-emerald-600 hover:bg-emerald-700 text-white p-2.5 rounded-xl text-xs font-bold transition flex items-center justify-center" title="طباعة كشف الحساب">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                        </svg>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Statement View Dashboard -->
    <?php if ($subscriber_id > 0 && $sub): ?>
        
        <!-- Subscriber Card Profile Overview -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="md:col-span-1 bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
                <h4 class="font-extrabold text-slate-800 text-sm border-b pb-3 mb-4 flex items-center gap-2">
                    <svg class="w-4.5 h-4.5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                    </svg>
                    <span>ملف المشترك المختصر</span>
                </h4>
                <div class="space-y-3 text-xs">
                    <div class="flex justify-between border-b pb-1.5 border-slate-50"><span class="text-slate-400 font-semibold">المشترك:</span> <span class="font-bold text-slate-900"><?php echo $sub['name']; ?></span></div>
                    <div class="flex justify-between border-b pb-1.5 border-slate-50"><span class="text-slate-400 font-semibold">رقم الحساب:</span> <span class="font-bold text-slate-700"><?php echo $sub['account_number']; ?></span></div>
                    <div class="flex justify-between border-b pb-1.5 border-slate-50"><span class="text-slate-400 font-semibold">رقم العداد:</span> <span class="font-bold text-slate-700"><?php echo $sub['meter_number'] ?: '--'; ?></span></div>
                    <div class="flex justify-between border-b pb-1.5 border-slate-50"><span class="text-slate-400 font-semibold">المنطقة:</span> <span class="font-semibold text-slate-600"><?php echo $sub['region'] ?: '--'; ?></span></div>
                    <div class="flex justify-between border-b pb-1.5 border-slate-50"><span class="text-slate-400 font-semibold">التعرفة:</span> <span class="font-semibold text-water-600"><?php echo $sub['tariff_name']; ?></span></div>
                    <div class="flex justify-between"><span class="text-slate-400 font-semibold">حالة العداد الفنية:</span> <span class="font-semibold text-slate-600"><?php echo $sub['meter_status']; ?></span></div>
                </div>
            </div>

            <!-- Ledger Summary cards -->
            <div class="md:col-span-2 grid grid-cols-2 gap-4">
                <div class="bg-blue-50 border border-blue-100 rounded-2xl p-5 flex flex-col justify-between">
                    <div>
                        <span class="text-[10px] font-bold text-blue-500 uppercase">إجمالي الاستهلاك بالفترة</span>
                        <h3 class="text-xl font-black text-blue-900 mt-2 font-sans"><?php echo number_format($total_consumption, 2); ?> م³</h3>
                    </div>
                    <span class="text-[10px] text-blue-400 opacity-80 mt-1 font-sans">القراءة الافتتاحية بالفترة: <?php echo number_format($sub['initial_reading'], 2); ?> م³</span>
                </div>
                
                <div class="bg-rose-50 border border-rose-100 rounded-2xl p-5 flex flex-col justify-between">
                    <div>
                        <span class="text-[10px] font-bold text-rose-500 uppercase">إجمالي الفواتير الصادرة بالفترة</span>
                        <h3 class="text-xl font-black text-rose-900 mt-2 font-sans"><?php echo format_money($total_debit); ?></h3>
                    </div>
                    <span class="text-[10px] text-rose-400 opacity-80 mt-1 font-sans">الرصيد الافتتاحي المنقول: <?php echo format_money($opening_balance); ?></span>
                </div>

                <div class="bg-emerald-50 border border-emerald-100 rounded-2xl p-5 flex flex-col justify-between">
                    <div>
                        <span class="text-[10px] font-bold text-emerald-500 uppercase">إجمالي المدفوع والواصل بالفترة</span>
                        <h3 class="text-xl font-black text-emerald-900 mt-2 font-sans"><?php echo format_money($total_credit); ?></h3>
                    </div>
                    <span class="text-[10px] text-emerald-400 opacity-80 mt-1">تأكيد تحصيلات السندات</span>
                </div>

                <div class="bg-slate-900 text-white rounded-2xl p-5 flex flex-col justify-between shadow-md">
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase">صافي المستحق الكلي بذمته</span>
                        <h3 class="text-xl font-black text-amber-400 mt-2 font-sans"><?php echo format_money($net_balance); ?></h3>
                    </div>
                    <span class="text-[10px] text-slate-400 font-semibold block truncate mt-1">المبلغ كتابة: فقط <?php echo $net_balance > 0 ? number_to_arabic_words($net_balance) : 'مسدد بالكامل'; ?></span>
                </div>
            </div>
        </div>

        <!-- Ledger Table Details -->
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
            <h4 class="font-extrabold text-slate-800 text-sm border-b pb-3.5 mb-4 flex justify-between items-center">
                <span class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>كشف حركات الحساب المالي (الدفتر العام المساعد)</span>
                </span>
                <?php if (!empty($start_date)): ?>
                    <span class="text-xxs font-bold text-slate-400 bg-slate-50 px-2 py-1 rounded border border-slate-100 font-sans">من: <?php echo format_date($start_date); ?> إلى: <?php echo format_date($end_date); ?></span>
                <?php endif; ?>
            </h4>

            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-400 font-bold border-b border-slate-200">
                            <th class="py-3 px-4">التاريخ</th>
                            <th class="py-3 px-4">رقم المستند</th>
                            <th class="py-3 px-4">البيان / تفصيل الحركة</th>
                            <th class="py-3 px-4 text-center font-sans">الاستهلاك (م³)</th>
                            <th class="py-3 px-4 text-left">مستحق (مدين)</th>
                            <th class="py-3 px-4 text-left">واصل (دائن)</th>
                            <th class="py-3 px-4 text-left">الرصيد المتبقي</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <!-- Opening balance row if date range is selected -->
                        <?php if (!empty($start_date)): ?>
                            <tr class="bg-slate-50/40 text-slate-500 font-semibold font-sans">
                                <td class="py-3.5 px-4"><?php echo format_date($start_date); ?></td>
                                <td class="py-3.5 px-4">--</td>
                                <td class="py-3.5 px-4 font-bold">رصيد افتتاحـي منقول (قبل فترة الفلترة)</td>
                                <td class="py-3.5 px-4 text-center">--</td>
                                <td class="py-3.5 px-4 text-left">--</td>
                                <td class="py-3.5 px-4 text-left">--</td>
                                <td class="py-3.5 px-4 text-left font-black text-slate-700"><?php echo format_money($opening_balance); ?></td>
                            </tr>
                        <?php endif; ?>

                        <?php if (empty($ledger)): ?>
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-400 font-bold">لا توجد حركات مالية مسجلة للمشترك خلال الفترة المحددة.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($ledger as $item): ?>
                                <tr class="hover:bg-slate-50 transition duration-150 font-sans">
                                    <td class="py-3.5 px-4 text-slate-500 font-sans"><?php echo format_date($item['date']); ?></td>
                                    <td class="py-3.5 px-4 font-bold text-slate-700">
                                        <?php if ($item['type'] === 'invoice'): ?>
                                            <a href="print_invoice.php?invoice_id=<?php echo $item['ref_id']; ?>" target="_blank" class="text-water-600 hover:underline font-sans">
                                                <?php echo $item['doc_number']; ?>
                                            </a>
                                        <?php else: ?>
                                            <a href="print_invoice.php?payment_id=<?php echo $item['ref_id']; ?>" target="_blank" class="text-emerald-600 hover:underline font-sans">
                                                <?php echo $item['doc_number']; ?>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600 font-semibold"><?php echo $item['desc']; ?></td>
                                    <td class="py-3.5 px-4 text-center font-bold text-slate-500 font-sans"><?php echo $item['consumption'] > 0 ? number_format($item['consumption'], 2) : '--'; ?></td>
                                    <td class="py-3.5 px-4 text-left font-semibold text-rose-600 font-sans"><?php echo $item['debit'] > 0 ? format_money($item['debit']) : '--'; ?></td>
                                    <td class="py-3.5 px-4 text-left font-semibold text-emerald-600 font-sans"><?php echo $item['credit'] > 0 ? format_money($item['credit']) : '--'; ?></td>
                                    <td class="py-3.5 px-4 text-left font-black font-sans <?php echo $item['running_balance'] > 0 ? 'text-rose-800' : 'text-slate-800'; ?>">
                                        <?php echo format_money($item['running_balance']); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($subscriber_id > 0): ?>
        <div class="bg-rose-50 border border-rose-100 rounded-2xl p-6 text-center text-rose-800 text-sm font-bold">
            حدث خطأ: لم نتمكن من العثور على بيانات المشترك المحدد.
        </div>
    <?php else: ?>
        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-10 text-center text-slate-400 text-sm font-bold">
            الرجاء اختيار مشترك وتحديد فترة الفلترة المطلوبة لعرض كشف الحساب المالي التفصيلي له.
        </div>
    <?php endif; ?>

</div>

<script>
    function toggleCustomDates() {
        const periodSelect = document.getElementById('period');
        const customDateFields = document.getElementById('custom-date-fields');
        if (periodSelect.value === 'custom') {
            customDateFields.classList.remove('hidden');
            customDateFields.classList.add('grid');
        } else {
            customDateFields.classList.remove('grid');
            customDateFields.classList.add('hidden');
        }
    }
</script>

<?php
require_once 'footer.php';
?>
