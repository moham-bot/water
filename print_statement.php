<?php
require_once 'config.php';
require_login();

$subscriber_id = (int)($_GET['subscriber_id'] ?? 0);
if ($subscriber_id <= 0) {
    die("معرف المشترك غير صالح.");
}

$start_date = sanitize($_GET['start_date'] ?? '');
$end_date = sanitize($_GET['end_date'] ?? '');

// Fetch subscriber details
$stmt = $pdo->prepare("SELECT s.*, t.name as tariff_name FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.id = ?");
$stmt->execute([$subscriber_id]);
$sub = $stmt->fetch();
if (!$sub) {
    die("المشترك المطلوب غير موجود.");
}

// 1. Calculate Opening Balance (before start_date)
$opening_balance = 0.00;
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
$query_inv = "SELECT id, invoice_number as doc_number, billing_date as trans_date, 'invoice' as type, amount_due as debit, total_due, amount_paid, billing_month FROM invoices WHERE subscriber_id = ?";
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

// 4. Merge, calculate consumption, and sort
$ledger = [];
$total_consumption = 0.00;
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
        'consumption' => $cons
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
        'consumption' => 0.00
    ];
}

// Sort chronologically
usort($ledger, function($a, $b) {
    return strcmp($a['date'], $b['date']);
});

// Calculate running balance
$balance = $opening_balance;
$total_debit = 0.00;
$total_credit = 0.00;
for ($i = 0; $i < count($ledger); $i++) {
    $balance += $ledger[$i]['debit'] - $ledger[$i]['credit'];
    $ledger[$i]['running_balance'] = $balance;
    $total_debit += $ledger[$i]['debit'];
    $total_credit += $ledger[$i]['credit'];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف حساب - <?php echo $sub['name']; ?></title>
    <!-- Tailwind CSS (Offline Play CDN) -->
    <script src="assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        water: {
                            800: '#075985',
                            900: '#0c4a6e',
                        }
                    },
                    fontFamily: {
                        sans: ['Cairo', 'Segoe UI', 'Tahoma', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="assets/css/custom.css">
    <style>
        @media print {
            body {
                background: white !important;
                color: black !important;
            }
            .no-print {
                display: none !important;
            }
            .print-area {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 auto !important;
            }
            tr {
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen p-4 md:p-8 flex flex-col items-center">

    <!-- Print Toolbar (No-Print) -->
    <div class="no-print bg-white p-4 rounded-2xl border border-slate-200 shadow-sm w-full max-w-4xl mb-6 flex justify-between items-center">
        <div>
            <h3 class="font-extrabold text-slate-800 text-md">كشف الحساب المالي للمشترك</h3>
            <p class="text-xs text-slate-400">يمكنك طباعة كشف الحساب مباشرة أو حفظه كملف PDF</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-5 py-2 rounded-xl text-sm font-bold shadow-md shadow-emerald-600/10 transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                </svg>
                <span>طباعة كشف الحساب</span>
            </button>
            <button onclick="window.close()" class="bg-slate-100 hover:bg-slate-200 text-slate-600 px-4 py-2 rounded-xl text-sm font-bold transition">
                إغلاق
            </button>
        </div>
    </div>

    <!-- Printable Statement Sheet (A4 Portrait) -->
    <div class="print-area bg-white p-8 border border-slate-200 shadow-lg w-full max-w-4xl text-black">
        
        <!-- Header -->
        <div class="flex justify-between items-start border-b-2 border-black pb-4 mb-6">
            <div class="flex items-center gap-4">
                <div class="bg-water-50 text-water-800 p-2 rounded-xl border border-water-100">
                    <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0zM12 20a6 6 0 0 0 6-6c0-1.66-2-5.14-6-9.12C8 8.86 6 12.34 6 14a6 6 0 0 0 6 6z"/>
                    </svg>
                </div>
                <div class="space-y-0.5">
                    <h2 class="font-bold text-[10px] text-slate-400">الجمهورية اليمنية</h2>
                    <h1 class="font-black text-lg tracking-tight leading-none text-slate-900"><?php echo ORG_NAME; ?></h1>
                    <p class="text-[10px] text-slate-400 font-bold">للمياه النقية الصالحة للشرب - غيل باوزير</p>
                </div>
            </div>
            
            <div class="text-left space-y-0.5 text-xs text-slate-500 font-semibold font-sans">
                <div>تاريخ الطباعة: <?php echo date('Y/m/d H:i'); ?></div>
                <div class="bg-slate-900 text-white px-3 py-1 rounded text-xxs font-bold w-fit ml-auto mt-2 font-sans">كشف حساب مالي تفصيلي</div>
            </div>
        </div>

        <!-- Meta Info Grid -->
        <div class="grid grid-cols-2 gap-6 bg-slate-50 p-5 rounded-2xl border border-slate-100 mb-6 text-sm">
            <div class="space-y-2">
                <div><span class="font-bold text-slate-400 ml-2">اسم العميل:</span> <span class="font-black text-slate-900"><?php echo $sub['name']; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">رقم الحساب:</span> <span class="font-bold text-slate-800"><?php echo $sub['account_number']; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">رقم العداد:</span> <span class="font-bold text-slate-800"><?php echo $sub['meter_number'] ?: '--'; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">حالة العداد:</span> <span class="font-semibold text-slate-700"><?php echo $sub['meter_status']; ?></span></div>
            </div>
            <div class="space-y-2">
                <div><span class="font-bold text-slate-400 ml-2">المنطقة:</span> <span class="font-semibold text-slate-700"><?php echo $sub['region'] ?: '--'; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">العنوان بالتفصيل:</span> <span class="font-semibold text-slate-700"><?php echo $sub['address']; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">رقم الهاتف:</span> <span class="font-semibold text-slate-700 font-sans"><?php echo $sub['phone']; ?></span></div>
                <div><span class="font-bold text-slate-400 ml-2">فئة التعرفة:</span> <span class="font-semibold text-water-800"><?php echo $sub['tariff_name']; ?></span></div>
            </div>
        </div>

        <!-- Summary Metrics Dashboard -->
        <div class="grid grid-cols-4 gap-4 mb-8">
            <div class="bg-blue-50 border border-blue-100 p-4 rounded-xl text-center">
                <span class="text-[11px] font-bold text-blue-500 block">إجمالي كمية الاستهلاك</span>
                <span class="text-lg font-black text-blue-900 mt-1 block"><?php echo number_format($total_consumption, 2); ?> م³</span>
            </div>
            <div class="bg-rose-50 border border-rose-100 p-4 rounded-xl text-center">
                <span class="text-[11px] font-bold text-rose-500 block">إجمالي المطالبات المالية (مدين)</span>
                <span class="text-lg font-black text-rose-900 mt-1 block"><?php echo format_money($total_debit); ?></span>
            </div>
            <div class="bg-emerald-50 border border-emerald-100 p-4 rounded-xl text-center">
                <span class="text-[11px] font-bold text-emerald-500 block">إجمالي الواصل والمدفوع (دائن)</span>
                <span class="text-lg font-black text-emerald-900 mt-1 block"><?php echo format_money($total_credit); ?></span>
            </div>
            <div class="bg-amber-50 border border-amber-100 p-4 rounded-xl text-center <?php echo $balance > 0 ? 'bg-rose-50 border-rose-100 text-rose-900' : ''; ?>">
                <span class="text-[11px] font-bold text-amber-600 <?php echo $balance > 0 ? 'text-rose-500' : ''; ?> block">صافي الرصيد المستحق</span>
                <span class="text-lg font-black mt-1 block <?php echo $balance > 0 ? 'text-rose-900' : 'text-amber-900'; ?>"><?php echo format_money($balance); ?></span>
            </div>
        </div>

        <!-- Ledger Table -->
        <div class="border border-slate-300 rounded-xl overflow-hidden mb-8">
            <table class="w-full text-right text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                        <th class="py-3 px-4">التاريخ</th>
                        <th class="py-3 px-4">رقم المستند</th>
                        <th class="py-3 px-4">البيان / الحركة</th>
                        <th class="py-3 px-4 text-center">الاستهلاك (م³)</th>
                        <th class="py-3 px-4 text-left">مستحق (مدين)</th>
                        <th class="py-3 px-4 text-left">واصل (دائن)</th>
                        <th class="py-3 px-4 text-left">الرصيد المتبقي</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <!-- Opening balance row if date range is selected -->
                    <?php if (!empty($start_date)): ?>
                        <tr class="bg-slate-50/60 text-slate-500 font-semibold font-sans">
                            <td class="py-3 px-4"><?php echo format_date($start_date); ?></td>
                            <td class="py-3 px-4">--</td>
                            <td class="py-3 px-4 font-bold">رصيد افتتاحـي منقول (قبل فترة الفلترة)</td>
                            <td class="py-3 px-4 text-center">--</td>
                            <td class="py-3 px-4 text-left">--</td>
                            <td class="py-3 px-4 text-left">--</td>
                            <td class="py-3 px-4 text-left font-black text-slate-700 font-sans"><?php echo format_money($opening_balance); ?></td>
                        </tr>
                    <?php endif; ?>

                    <?php if (empty($ledger)): ?>
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400 font-semibold">لا توجد أي حركات مالية مسجلة في كشف الحساب.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ledger as $item): ?>
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3 px-4 text-slate-500"><?php echo format_date($item['date']); ?></td>
                                <td class="py-3 px-4 font-bold text-slate-700"><?php echo $item['doc_number']; ?></td>
                                <td class="py-3 px-4 text-slate-600 font-semibold"><?php echo $item['desc']; ?></td>
                                <td class="py-3 px-4 text-center font-bold text-slate-500"><?php echo $item['consumption'] > 0 ? number_format($item['consumption'], 2) : '--'; ?></td>
                                <td class="py-3 px-4 text-left font-semibold text-rose-600"><?php echo $item['debit'] > 0 ? format_money($item['debit']) : '--'; ?></td>
                                <td class="py-3 px-4 text-left font-semibold text-emerald-600"><?php echo $item['credit'] > 0 ? format_money($item['credit']) : '--'; ?></td>
                                <td class="py-3 px-4 text-left font-black <?php echo $item['running_balance'] > 0 ? 'text-rose-800' : 'text-slate-800'; ?>">
                                    <?php echo format_money($item['running_balance']); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Written Balance Box -->
        <div class="bg-slate-50 p-4 border border-dashed border-slate-300 rounded-xl mb-12 text-sm text-right">
            <span class="font-bold text-slate-500 ml-2">صافي المستحق بذمة العميل كتابةً:</span>
            <span class="font-black text-rose-800"><?php echo $balance > 0 ? number_to_arabic_words($balance) : 'مسدد بالكامل'; ?></span>
        </div>

        <!-- Footer Signatures -->
        <div class="grid grid-cols-3 gap-6 text-center text-xs mt-12 pt-8 border-t border-slate-200">
            <div>
                <p class="font-bold text-slate-500 mb-8">إعداد الحسابات</p>
                <p class="border-b border-dashed border-slate-400 w-36 mx-auto mb-2"></p>
                <p class="font-semibold text-slate-400">التوقيع والتاريخ</p>
            </div>
            <div>
                <p class="font-bold text-slate-500 mb-8">المطابق المالي (العميل)</p>
                <p class="border-b border-dashed border-slate-400 w-36 mx-auto mb-2"></p>
                <p class="font-semibold text-slate-400">التوقيع والتاريخ</p>
            </div>
            <div>
                <p class="font-bold text-slate-500 mb-8">اعتماد إدارة المشروع</p>
                <p class="border-b border-dashed border-slate-400 w-36 mx-auto mb-2"></p>
                <p class="font-semibold text-slate-400">الختم والتوقيع</p>
            </div>
        </div>

    </div>

    <script>
        // Auto trigger browser print dialogue
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => {
                window.print();
            }, 800);
        });
    </script>
</body>
</html>
