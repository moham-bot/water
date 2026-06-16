<?php
require_once 'config.php';
require_login();

$invoice_id = (int)($_GET['invoice_id'] ?? 0);
$payment_id = (int)($_GET['payment_id'] ?? 0);

$invoice = null;
$payment = null;
$title = "";
$qr_text = "";

if ($invoice_id > 0) {
    // Fetch Invoice
    $stmt = $pdo->prepare("SELECT i.*, s.name as sub_name, s.account_number, s.phone, s.address, t.name as tariff_name 
                           FROM invoices i 
                           JOIN subscribers s ON i.subscriber_id = s.id 
                           JOIN tariffs t ON i.tariff_id = t.id 
                           WHERE i.id = ?");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch();
    if (!$invoice) {
        die("الفاتورة المطلوبة غير موجودة في النظام.");
    }
    $title = "فاتورة استهلاك مياه رقم " . $invoice['invoice_number'];
    
    // QR code content for verification
    $qr_text = "مشروع مياه غيل الضياء\n" . 
               "فاتورة رقم: " . $invoice['invoice_number'] . "\n" . 
               "المشترك: " . $invoice['sub_name'] . "\n" . 
               "إجمالي الاستهلاك: " . ($invoice['consumption'] + $invoice['estimated_units']) . " م³\n" . 
               "المستحق الكلي: " . number_format($invoice['total_due'], 2) . " ر.ي.";
} elseif ($payment_id > 0) {
    // Fetch Payment
    $stmt = $pdo->prepare("SELECT p.*, s.name as sub_name, s.account_number, s.phone, s.address, i.invoice_number, i.billing_month 
                           FROM payments p 
                           JOIN subscribers s ON p.subscriber_id = s.id 
                           LEFT JOIN invoices i ON p.invoice_id = i.id 
                           WHERE p.id = ?");
    $stmt->execute([$payment_id]);
    $payment = $stmt->fetch();
    if (!$payment) {
        die("سند القبض المالي غير موجود.");
    }
    $title = "سند قبض مالي رقم " . $payment['payment_number'];
    $qr_text = "مشروع مياه غيل الضياء\n" . 
               "سند قبض رقم: " . $payment['payment_number'] . "\n" . 
               "المشترك: " . $payment['sub_name'] . "\n" . 
               "المبلغ المدفوع: " . number_format($payment['amount'], 2) . " ر.ي.";
} else {
    die("معلمات الطلب غير صالحة. يرجى تمرير معرف فاتورة أو سند سداد.");
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <!-- Tailwind CSS (Offline Play CDN) -->
    <script src="assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        water: {
                            50: '#f0f9ff',
                            100: '#e0f2fe',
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
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/custom.css">
    <!-- QRCode Offline Library -->
    <script src="assets/js/qrcode.min.js"></script>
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
                width: 100% !important;
                max-width: 100% !important;
            }
            @page {
                size: A4 portrait;
                margin: 15mm;
            }
            tr {
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 min-h-screen p-4 md:p-8 flex flex-col items-center">

    <!-- Top Toolbar Controls (No-Print) -->
    <div class="no-print bg-white p-4 rounded-2xl border border-slate-200 shadow-sm w-full max-w-4xl mb-6 flex justify-between items-center">
        <div>
            <h3 class="font-extrabold text-slate-800 text-sm">معاينة وطباعة المستند</h3>
            <p class="text-xs text-slate-400">تنسيق المستند مخصص للطباعة على ورق قياس A4</p>
        </div>
        <div class="flex gap-2">
            <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-emerald-600/10 transition flex items-center gap-1.5 font-sans">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                </svg>
                <span>طباعة المستند (A4)</span>
            </button>
            <?php if ($invoice): ?>
                <a href="create_invoice.php" class="bg-slate-100 hover:bg-slate-200 text-slate-600 px-4 py-2.5 rounded-xl text-sm font-bold transition">العودة للفواتير</a>
            <?php else: ?>
                <a href="index.php" class="bg-slate-100 hover:bg-slate-200 text-slate-600 px-4 py-2.5 rounded-xl text-sm font-bold transition font-sans">الرئيسية</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Printable Invoice Sheet (A4 Portrait) -->
    <div class="print-area bg-white p-10 border border-slate-200 shadow-lg w-full max-w-4xl text-black relative flex flex-col justify-between">
        
        <?php if ($invoice): ?>
            <!-- ================= INVOICE LAYOUT ================= -->
            <div>
                <!-- Header Section -->
                <div class="flex justify-between items-start border-b-2 border-black pb-4 mb-6">
                    <!-- Right Logo & Project Title -->
                    <div class="flex items-center gap-4">
                        <div class="bg-water-100 text-water-800 p-2.5 rounded-2xl border border-water-200">
                            <!-- Premium Water Droplet SVG Icon -->
                            <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0zM12 20a6 6 0 0 0 6-6c0-1.66-2-5.14-6-9.12C8 8.86 6 12.34 6 14a6 6 0 0 0 6 6z"/>
                            </svg>
                        </div>
                        <div class="space-y-1">
                            <h2 class="font-bold text-xs text-slate-500">الجمهورية اليمنية</h2>
                            <h1 class="font-black text-xl tracking-tight leading-none text-slate-900"><?php echo ORG_NAME; ?></h1>
                            <p class="text-[10px] text-slate-400 font-bold">للمياه النقية الصالحة للشرب - غيل باوزير</p>
                        </div>
                    </div>
                    
                    <!-- Center Document Type -->
                    <div class="text-center self-center bg-slate-100 px-6 py-2 rounded-xl border border-slate-200">
                        <span class="font-extrabold text-sm block tracking-widest text-slate-800">فاتورة استهلاك مياه</span>
                        <span class="text-xs font-bold text-slate-500 font-sans mt-0.5 block"><?php echo $invoice['invoice_number']; ?></span>
                    </div>

                    <!-- Left Dates & Meta Info -->
                    <div class="text-left space-y-1 text-xs font-sans">
                        <div><span class="font-bold text-slate-400">تاريخ الإصدار:</span> <span class="font-semibold text-slate-700"><?php echo format_date($invoice['billing_date']); ?></span></div>
                        <div><span class="font-bold text-slate-400">تاريخ الاستحقاق:</span> <span class="font-semibold text-slate-700"><?php echo format_date($invoice['due_date']); ?></span></div>
                        <div>
                            <span class="font-bold text-slate-400">حالة الفاتورة:</span> 
                            <?php if ($invoice['status'] === 'paid'): ?>
                                <span class="bg-emerald-100 text-emerald-800 font-bold px-2 py-0.5 rounded text-[10px]">مسددة بالكامل</span>
                            <?php elseif ($invoice['status'] === 'partially_paid'): ?>
                                <span class="bg-amber-100 text-amber-800 font-bold px-2 py-0.5 rounded text-[10px]">مسددة جزئياً</span>
                            <?php else: ?>
                                <span class="bg-rose-100 text-rose-800 font-bold px-2 py-0.5 rounded text-[10px]">غير مسددة</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Subscriber Info Metadata Grid Table -->
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-5 mb-6 text-sm grid grid-cols-2 gap-4">
                    <div class="space-y-2.5">
                        <div><span class="font-bold text-slate-400 ml-2">اسم المشترك:</span> <span class="font-black text-slate-900"><?php echo $invoice['sub_name']; ?></span></div>
                        <div><span class="font-bold text-slate-400 ml-2">رقم الحساب:</span> <span class="font-semibold text-slate-800"><?php echo $invoice['account_number']; ?></span></div>
                        <div><span class="font-bold text-slate-400 ml-2">رقم العداد:</span> <span class="font-semibold text-slate-800"><?php echo $invoice['meter_number'] ?: '--'; ?></span></div>
                    </div>
                    <div class="space-y-2.5">
                        <div><span class="font-bold text-slate-400 ml-2">المنطقة:</span> <span class="font-semibold text-slate-800"><?php echo $invoice['region'] ?: '--'; ?></span></div>
                        <div><span class="font-bold text-slate-400 ml-2">دورة شهر استهلاك:</span> <span class="font-bold text-slate-900"><?php echo $invoice['billing_month']; ?></span></div>
                        <div><span class="font-bold text-slate-400 ml-2">حالة العداد الفنية:</span> <span class="font-semibold text-slate-700"><?php echo $invoice['meter_status']; ?></span></div>
                    </div>
                </div>

                <!-- Section: Readings and Consumption -->
                <h3 class="font-extrabold text-sm text-slate-800 mb-2 mt-4 flex items-center gap-1.5 border-r-4 border-water-800 pr-2">
                    <span>بيانات قراءة العداد والاستهلاك</span>
                </h3>
                <div class="border border-slate-300 rounded-xl overflow-hidden mb-6">
                    <table class="w-full text-right text-xs">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                                <th class="py-3 px-4">رقم العداد</th>
                                <th class="py-3 px-4 text-center">القراءة السابقة (م³)</th>
                                <th class="py-3 px-4 text-center">القراءة الحالية (م³)</th>
                                <th class="py-3 px-4 text-center">الاستهلاك الفعلي (م³)</th>
                                <th class="py-3 px-4 text-center">وحدات تقديرية (م³)</th>
                                <th class="py-3 px-4 text-left">إجمالي كمية المياه (م³)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 font-sans">
                            <tr>
                                <td class="py-3 px-4 font-bold text-slate-800"><?php echo $invoice['meter_number'] ?: '--'; ?></td>
                                <td class="py-3 px-4 text-center font-semibold text-slate-700"><?php echo number_format($invoice['previous_reading'], 2); ?></td>
                                <td class="py-3 px-4 text-center font-semibold text-slate-900"><?php echo number_format($invoice['current_reading'], 2); ?></td>
                                <td class="py-3 px-4 text-center font-black text-slate-800"><?php echo number_format($invoice['consumption'], 2); ?></td>
                                <td class="py-3 px-4 text-center font-semibold text-slate-600"><?php echo number_format($invoice['estimated_units'], 2); ?></td>
                                <td class="py-3 px-4 text-left font-black text-water-900 bg-water-50/30">
                                    <?php $total_units = $invoice['consumption'] + $invoice['estimated_units']; echo number_format($total_units, 2); ?> م³
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Section: Charges Breakdown -->
                <h3 class="font-extrabold text-sm text-slate-800 mb-2 mt-4 flex items-center gap-1.5 border-r-4 border-water-800 pr-2">
                    <span>تفاصيل المبالغ والرسوم المحتسبة</span>
                </h3>
                <div class="border border-slate-300 rounded-xl overflow-hidden mb-6">
                    <table class="w-full text-right text-xs">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                                <th class="py-3 px-4">البند والبيان</th>
                                <th class="py-3 px-4 text-center">سعر الوحدة / التعرفة</th>
                                <th class="py-3 px-4 text-center">الكمية / الوحدات</th>
                                <th class="py-3 px-4 text-left">المبلغ الصافي (ر.ي.)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <!-- Water Consumption Cost (Progressive) -->
                            <tr class="font-sans">
                                <td class="py-2.5 px-4 font-semibold text-slate-800 font-sans">قيمة استهلاك مياه الشبكة (تصاعدي)</td>
                                <td class="py-2.5 px-4 text-center text-slate-500 font-sans">تدرج (0-4 بسعر 700 / 5+ بسعر 1000)</td>
                                <td class="py-2.5 px-4 text-center font-bold text-slate-600 font-sans"><?php echo number_format($total_units, 2); ?> م³</td>
                                <td class="py-2.5 px-4 text-left font-semibold text-slate-800 font-sans">
                                    <?php 
                                    $water_cost = calculate_water_consumption_cost($total_units);
                                    echo number_format($water_cost, 2); 
                                    ?>
                                </td>
                            </tr>
                            <!-- Work Units Cost -->
                            <?php if ($invoice['work_units'] > 0): ?>
                                <tr class="font-sans">
                                    <td class="py-2.5 px-4 font-semibold text-slate-800 font-sans">قيمة وحدات العمل المنجزة</td>
                                    <td class="py-2.5 px-4 text-center text-slate-500 font-sans"><?php echo number_format(WORK_UNIT_RATE, 2); ?> ر.ي.</td>
                                    <td class="py-2.5 px-4 text-center font-bold text-slate-600 font-sans"><?php echo number_format($invoice['work_units'], 2); ?> وحدة</td>
                                    <td class="py-2.5 px-4 text-left font-semibold text-slate-800 font-sans"><?php echo number_format($invoice['work_units_cost'], 2); ?></td>
                                </tr>
                            <?php endif; ?>
                            <!-- Fixed Service Fees -->
                            <tr class="font-sans">
                                <td class="py-2.5 px-4 font-semibold text-slate-800 font-sans">رسوم الخدمات الثابتة للمشروع</td>
                                <td class="py-2.5 px-4 text-center text-slate-500 font-sans">مقطوع</td>
                                <td class="py-2.5 px-4 text-center text-slate-500 font-sans">--</td>
                                <td class="py-2.5 px-4 text-left font-semibold text-slate-800 font-sans"><?php echo number_format($invoice['service_fees'], 2); ?></td>
                            </tr>
                            <!-- Fines if any -->
                            <?php if ($invoice['fines'] > 0): ?>
                                <tr class="font-sans">
                                    <td class="py-2.5 px-4 font-semibold text-slate-800 font-sans">الغرامات والجزاءات الفنية</td>
                                    <td class="py-2.5 px-4 text-center text-slate-500 font-sans">مقطوع</td>
                                    <td class="py-2.5 px-4 text-center text-slate-500 font-sans">--</td>
                                    <td class="py-2.5 px-4 text-left font-semibold text-rose-600 font-sans">+ <?php echo number_format($invoice['fines'], 2); ?></td>
                                </tr>
                            <?php endif; ?>
                            <!-- Exemptions if any -->
                            <?php if ($invoice['exemptions'] > 0): ?>
                                <tr class="font-sans text-emerald-800 bg-emerald-50/20">
                                    <td class="py-2.5 px-4 font-semibold font-sans">الخصومات والإعفاءات الخاصة</td>
                                    <td class="py-2.5 px-4 text-center text-slate-500 font-sans">حالة خاصة</td>
                                    <td class="py-2.5 px-4 text-center text-slate-500 font-sans">--</td>
                                    <td class="py-2.5 px-4 text-left font-bold font-sans">- <?php echo number_format($invoice['exemptions'], 2); ?></td>
                                </tr>
                            <?php endif; ?>
                            <!-- Month Total -->
                            <tr class="bg-slate-50 text-xs font-bold border-t-2 border-slate-300">
                                <td class="py-3 px-4 font-black" colspan="3">صافي مستحقات الدورة الحالية لشهر (<?php echo $invoice['billing_month']; ?>)</td>
                                <td class="py-3 px-4 text-left font-black text-slate-900 font-sans"><?php echo number_format($invoice['month_total'], 2); ?> ر.ي.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Account Summary Box -->
                <div class="grid grid-cols-2 gap-6 items-start mt-6">
                    <!-- Written Arabic Total & Instructions -->
                    <div class="space-y-4">
                        <div class="bg-slate-50 border border-dashed border-slate-300 p-4 rounded-xl text-xs">
                            <span class="font-bold text-slate-500 block mb-1">المبلغ الإجمالي المطلـوب كتابةً:</span>
                            <span class="font-black text-rose-800 text-[13px]">فقط <?php echo number_to_arabic_words($invoice['total_due']); ?> لا غير.</span>
                        </div>
                        
                        <!-- System notifications -->
                        <div class="text-[10px] text-slate-500 space-y-1.5 leading-relaxed bg-amber-50/30 border border-amber-100 p-3.5 rounded-xl">
                            <span class="font-bold text-amber-800 block text-xs mb-1">💡 تنبيهات هامة للمشترك:</span>
                            <p>1. يرجى تسديد هذه الفاتورة خلال فترة أقصاها 15 يوماً من تاريخ التوزيع تجنباً لفصل الخدمة أو فرض غرامات التأخير.</p>
                            <p>2. يرجى الحفاظ على سلامة العداد وحمايته، ويُمنع منعاً باتاً زراعة القات أو رمي المخلفات بجانبه.</p>
                            <p>3. في حال وجود أي اعتراض على القراءة يرجى مراجعة إدارة المشروع في فترة أقصاها يومين من استلام الفاتورة.</p>
                        </div>
                    </div>

                    <!-- Ledger Summary Table Box -->
                    <div class="bg-slate-900 text-white rounded-2xl overflow-hidden shadow-md">
                        <div class="bg-slate-800 px-5 py-3 border-b border-slate-700">
                            <span class="font-bold text-xs text-slate-300 block uppercase">خلاصة الموقف المالي للمشترك</span>
                        </div>
                        <div class="p-5 space-y-2.5 text-xs font-sans">
                            <div class="flex justify-between">
                                <span class="text-slate-400">مستحقات الشهر الحالي (الصافي):</span>
                                <span class="font-bold"><?php echo number_format($invoice['month_total'], 2); ?> ر.ي.</span>
                            </div>
                            <div class="flex justify-between text-rose-300">
                                <span>ديون ومتأخرات سابقة متراكمة:</span>
                                <span class="font-bold">+ <?php echo number_format($invoice['previous_balance'], 2); ?> ر.ي.</span>
                            </div>
                            <div class="flex justify-between border-t border-slate-800 pt-2 font-black text-sm">
                                <span>المطالبة المالية الإجمالية:</span>
                                <span class="text-amber-400 font-sans"><?php echo number_format($invoice['total_due'], 2); ?> ر.ي.</span>
                            </div>
                            <div class="flex justify-between text-emerald-400 font-bold">
                                <span>الواصل والمسدد حالياً:</span>
                                <span>- <?php echo number_format($invoice['amount_paid'], 2); ?> ر.ي.</span>
                            </div>
                            <div class="flex justify-between border-t border-double border-slate-700 pt-2.5 font-black text-md bg-slate-950/40 p-2 rounded-lg">
                                <span class="text-xs">المتبقي الصافي بذمة العميل:</span>
                                <span class="text-rose-400 text-sm font-sans"><?php echo number_format($invoice['total_due'] - $invoice['amount_paid'], 2); ?> ر.ي.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Signatures, Stamp & QR Verification -->
            <div class="mt-12 pt-6 border-t border-slate-200">
                <div class="flex justify-between items-center">
                    
                    <!-- Left: Signatures & Stamp block -->
                    <div class="grid grid-cols-3 gap-8 text-center text-xs flex-1 max-w-2xl ml-8">
                        <div>
                            <p class="font-bold text-slate-500 mb-8">إعداد الحسابات / المحصل</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400 font-sans"><?php echo date('Y/m/d'); ?></p>
                        </div>
                        <div>
                            <p class="font-bold text-slate-500 mb-8">المشترك / المستلم</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400">التوقيع</p>
                        </div>
                        <div>
                            <p class="font-bold text-slate-500 mb-8">إدارة مشروع مياه الضياء</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400">التوقيع والختم المعتمد</p>
                        </div>
                    </div>

                    <!-- Right: QR Code for authenticity verification -->
                    <div class="flex flex-col items-center text-center justify-center p-2 bg-slate-50 border border-slate-200 rounded-xl w-32 shrink-0">
                        <div id="qrcode" class="p-1.5 bg-white border border-slate-100 rounded-lg shadow-sm"></div>
                        <span class="text-[8px] text-slate-400 font-semibold mt-1">التحقق الرقمي للمشروع</span>
                    </div>

                </div>
            </div>

        <?php else: ?>
            <!-- ================= PAYMENT RECEIPT LAYOUT ================= -->
            <div>
                <!-- Header Section -->
                <div class="flex justify-between items-start border-b-2 border-black pb-4 mb-6">
                    <div class="flex items-center gap-4">
                        <div class="bg-emerald-50 text-emerald-800 p-2.5 rounded-2xl border border-emerald-200">
                            <!-- Premium Receipt SVG Icon -->
                            <svg class="w-12 h-12" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-2 10H7v-2h10v2zm0-4H7V7h10v2zm0 8H7v-2h10v2z"/>
                            </svg>
                        </div>
                        <div class="space-y-1">
                            <h2 class="font-bold text-xs text-slate-500">الجمهورية اليمنية</h2>
                            <h1 class="font-black text-xl tracking-tight leading-none text-slate-900"><?php echo ORG_NAME; ?></h1>
                            <p class="text-[10px] text-slate-400 font-bold">للمياه النقية الصالحة للشرب - غيل باوزير</p>
                        </div>
                    </div>
                    
                    <div class="text-center self-center bg-slate-100 px-6 py-2 rounded-xl border border-slate-200">
                        <span class="font-extrabold text-sm block tracking-widest text-slate-800">سند قبض نقدي مالي</span>
                        <span class="text-xs font-bold text-slate-500 font-sans mt-0.5 block"><?php echo $payment['payment_number']; ?></span>
                    </div>

                    <div class="text-left space-y-1 text-xs font-sans">
                        <div><span class="font-bold text-slate-400">تاريخ السند:</span> <span class="font-semibold text-slate-700"><?php echo format_datetime($payment['payment_date']); ?></span></div>
                        <div><span class="font-bold text-slate-400">رقم السند:</span> <span class="font-bold text-slate-700"><?php echo $payment['payment_number']; ?></span></div>
                        <div><span class="font-bold text-slate-400">طريقة القبض:</span> <span class="font-bold text-emerald-700"><?php echo $payment['payment_method'] === 'Cash' ? 'نقداً' : ($payment['payment_method'] === 'Bank' ? 'حوالة بنكية' : 'أخرى'); ?></span></div>
                    </div>
                </div>

                <!-- Payment details grid table -->
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-5 mb-6 text-sm grid grid-cols-2 gap-4">
                    <div class="space-y-2.5">
                        <div><span class="font-bold text-slate-400 ml-2">استلمنا من الأخ:</span> <span class="font-black text-slate-900 text-[15px]"><?php echo $payment['sub_name']; ?></span></div>
                        <div><span class="font-bold text-slate-400 ml-2">رقم الحساب:</span> <span class="font-bold text-slate-800"><?php echo $payment['account_number']; ?></span></div>
                        <?php if (!empty($payment['invoice_number'])): ?>
                            <div><span class="font-bold text-slate-400 ml-2">مقابل فاتورة رقم:</span> <span class="font-semibold text-slate-700"><?php echo $payment['invoice_number']; ?> (شهر <?php echo $payment['billing_month'] ?: '--'; ?>)</span></div>
                        <?php else: ?>
                            <div><span class="font-bold text-slate-400 ml-2">مقابل:</span> <span class="font-semibold text-slate-700">دفعة مالية من الحساب لتسديد المتأخرات</span></div>
                        <?php endif; ?>
                    </div>
                    <div class="space-y-2.5">
                        <div><span class="font-bold text-slate-400 ml-2">مبلغ وقدره:</span> <span class="font-black text-emerald-700 text-lg font-sans"><?php echo number_format($payment['amount'], 2); ?> ر.ي.</span></div>
                        <div><span class="font-bold text-slate-400 ml-2">المبلغ كتابة:</span> <span class="font-bold text-slate-700 text-[13px]">فقط <?php echo number_to_arabic_words($payment['amount']); ?> لا غير.</span></div>
                        <?php if (!empty($payment['notes'])): ?>
                            <div><span class="font-bold text-slate-400 ml-2">ملاحظات/توضيح:</span> <span class="font-semibold text-slate-600 text-xs"><?php echo $payment['notes']; ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Warning box -->
                <div class="bg-emerald-50/20 border border-dashed border-emerald-300 p-4 rounded-xl text-xs leading-relaxed text-emerald-900 mt-6 max-w-xl">
                    <span class="font-bold block text-emerald-800 mb-1">📋 ملاحظة هامة:</span>
                    <p>يعتبر هذا السند وثيقة رسمية تؤكد قيام العميل بسداد المبلغ المذكور أعلاه لتنزيله من رصيده المالي لدى مشروع مياه غيل الضياء للماء النقي. يرجى الاحتفاظ بهذا السند لضمان حقوقكم المالية.</p>
                </div>
            </div>

            <!-- Bottom Signatures, Stamp & QR Verification -->
            <div class="mt-16 pt-6 border-t border-slate-200">
                <div class="flex justify-between items-center">
                    
                    <!-- Left: Signatures & Stamp block -->
                    <div class="grid grid-cols-3 gap-8 text-center text-xs flex-1 max-w-2xl ml-8">
                        <div>
                            <p class="font-bold text-slate-500 mb-12">أمين الصندوق / المحصل</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400 font-sans"><?php echo date('Y/m/d'); ?></p>
                        </div>
                        <div>
                            <p class="font-bold text-slate-500 mb-12">المشترك المسدد</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400">التوقيع</p>
                        </div>
                        <div>
                            <p class="font-bold text-slate-500 mb-12">اعتماد إدارة المشروع</p>
                            <p class="border-b border-dashed border-slate-400 w-32 mx-auto mb-1"></p>
                            <p class="text-[10px] text-slate-400">الختم والتوقيع</p>
                        </div>
                    </div>

                    <!-- Right: QR Code for authenticity verification -->
                    <div class="flex flex-col items-center text-center justify-center p-2 bg-slate-50 border border-slate-200 rounded-xl w-32 shrink-0">
                        <div id="qrcode" class="p-1.5 bg-white border border-slate-100 rounded-lg shadow-sm"></div>
                        <span class="text-[8px] text-slate-400 font-semibold mt-1">التحقق الرقمي للمشروع</span>
                    </div>

                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- Script to render offline QR Code and trigger printer dialog -->
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            const qrcodeEl = document.getElementById('qrcode');
            if (qrcodeEl) {
                if (typeof QRCode !== 'undefined') {
                    new QRCode(qrcodeEl, {
                        text: <?php echo json_encode($qr_text); ?>,
                        width: 80,
                        height: 80,
                        colorDark : "#0f172a",
                        colorLight : "#ffffff",
                        correctLevel : QRCode.CorrectLevel.M
                    });
                } else {
                    qrcodeEl.innerHTML = `
                        <div class="flex flex-col items-center justify-center p-1 bg-slate-50 border border-slate-100 rounded text-[7px] text-slate-400 font-sans">
                            <div class="w-12 h-3 bg-slate-900 mb-1 flex items-center justify-between overflow-hidden">
                                <div class="w-1 h-full bg-white"></div>
                                <div class="w-1.5 h-full bg-white"></div>
                                <div class="w-1 h-full bg-white"></div>
                            </div>
                            <span>تحقق محلي</span>
                        </div>
                    `;
                }
            }
            
            // Auto trigger browser print dialogue
            setTimeout(() => {
                window.print();
            }, 800);
        });
    </script>
</body>
</html>
