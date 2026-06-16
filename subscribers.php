<?php
require_once 'config.php';

$action = sanitize($_GET['action'] ?? 'list');
$id = (int)($_GET['id'] ?? 0);

// Fetch all tariffs for dropdowns
$stmt = $pdo->query("SELECT * FROM tariffs ORDER BY id ASC");
$tariffs = $stmt->fetchAll();

// Handle Actions (Add, Edit, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add') {
        $name = sanitize($_POST['name']);
        $phone = sanitize($_POST['phone']);
        $address = sanitize($_POST['address']);
        $region = sanitize($_POST['region'] ?? '');
        $tariff_id = (int)$_POST['tariff_id'];
        $meter_number = sanitize($_POST['meter_number'] ?? '');
        $initial_reading = (float)$_POST['initial_reading'];
        $status = sanitize($_POST['status'] ?? 'active');
        $meter_status = sanitize($_POST['meter_status'] ?? 'ممتاز');

        if (empty($name) || empty($tariff_id)) {
            set_flash_message('error', 'يرجى ملء جميع الحقول المطلوبة.');
        } else {
            try {
                $account_number = generate_account_number($pdo);
                $stmt = $pdo->prepare("INSERT INTO subscribers (account_number, name, phone, address, region, tariff_id, meter_number, initial_reading, current_reading, status, meter_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$account_number, $name, $phone, $address, $region, $tariff_id, $meter_number, $initial_reading, $initial_reading, $status, $meter_status]);
                
                set_flash_message('success', "تم إضافة المشترك بنجاح برقم حساب {$account_number}");
                header("Location: subscribers.php");
                exit;
            } catch (Exception $e) {
                set_flash_message('error', "حدث خطأ أثناء إضافة المشترك: " . $e->getMessage());
            }
        }
    } elseif ($action === 'edit' && $id > 0) {
        $name = sanitize($_POST['name']);
        $phone = sanitize($_POST['phone']);
        $address = sanitize($_POST['address']);
        $region = sanitize($_POST['region'] ?? '');
        $tariff_id = (int)$_POST['tariff_id'];
        $status = sanitize($_POST['status']);
        $current_reading = (float)$_POST['current_reading'];
        $meter_number = sanitize($_POST['meter_number'] ?? '');
        $meter_status = sanitize($_POST['meter_status'] ?? 'ممتاز');

        if (empty($name) || empty($tariff_id)) {
            set_flash_message('error', 'يرجى ملء جميع الحقول المطلوبة.');
        } else {
            try {
                // Update subscriber details
                $stmt = $pdo->prepare("UPDATE subscribers SET name = ?, phone = ?, address = ?, region = ?, tariff_id = ?, status = ?, current_reading = ?, meter_number = ?, meter_status = ? WHERE id = ?");
                $stmt->execute([$name, $phone, $address, $region, $tariff_id, $status, $current_reading, $meter_number, $meter_status, $id]);
                
                set_flash_message('success', "تم تحديث بيانات المشترك بنجاح");
                header("Location: subscribers.php?action=view&id={$id}");
                exit;
            } catch (Exception $e) {
                set_flash_message('error', "حدث خطأ أثناء تحديث البيانات: " . $e->getMessage());
            }
        }
    }
}

// Handle Delete Action (GET Request)
if ($action === 'delete' && $id > 0) {
    try {
        // Confirm if subscriber has unpaid invoices
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE subscriber_id = ? AND status != 'paid'");
        $stmt->execute([$id]);
        $unpaid = $stmt->fetchColumn();
        
        if ($unpaid > 0) {
            set_flash_message('error', 'لا يمكن حذف المشترك لوجود فواتير مستحقة وغير مسددة بذمته.');
        } else {
            $stmt = $pdo->prepare("DELETE FROM subscribers WHERE id = ?");
            $stmt->execute([$id]);
            set_flash_message('success', 'تم حذف المشترك بنجاح.');
        }
    } catch (Exception $e) {
        set_flash_message('error', "تعذر حذف المشترك بسبب وجود عمليات مرتبطة بحسابه: " . $e->getMessage());
    }
    header("Location: subscribers.php");
    exit;
}

require_once 'header.php';
?>

<!-- Action Router -->
<?php if ($action === 'add'): ?>
    <!-- ADD SUBSCRIBER FORM -->
    <div class="max-w-2xl mx-auto bg-white rounded-2xl p-8 border border-slate-200 shadow-sm">
        <h3 class="text-xl font-black text-slate-800 border-b pb-4 mb-6 flex items-center gap-2">
            <svg class="w-6 h-6 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
            </svg>
            <span>تسجيل مشترك جديد بالشبكة</span>
        </h3>
        
        <form action="subscribers.php?action=add" method="POST" class="space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="name" class="block text-sm font-bold text-slate-600 mb-1.5">الاسم الكامل للمشترك *</label>
                    <input type="text" name="name" id="name" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold" placeholder="أدخل اسم المشترك الرباعي">
                </div>
                <div>
                    <label for="phone" class="block text-sm font-bold text-slate-600 mb-1.5">رقم الهاتف (الواتساب) *</label>
                    <input type="text" name="phone" id="phone" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold" placeholder="77xxxxxxx">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="address" class="block text-sm font-bold text-slate-600 mb-1.5">العنوان بالتفصيل *</label>
                    <input type="text" name="address" id="address" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold" placeholder="الشارع - الحي - معلم بارز">
                </div>
                <div>
                    <label for="region" class="block text-sm font-bold text-slate-600 mb-1.5">المنطقة *</label>
                    <input type="text" name="region" id="region" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold" placeholder="أدخل اسم المنطقة (مثال: المقاتل)">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="meter_number" class="block text-sm font-bold text-slate-600 mb-1.5">رقم العداد *</label>
                    <input type="text" name="meter_number" id="meter_number" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold" placeholder="مثال: 1 أو M-1001">
                </div>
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

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label for="tariff_id" class="block text-sm font-bold text-slate-600 mb-1.5">فئة التعرفة المعتمدة *</label>
                    <select name="tariff_id" id="tariff_id" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="">-- اختر فئة التعرفة --</option>
                        <?php foreach ($tariffs as $tf): ?>
                            <option value="<?php echo $tf['id']; ?>"><?php echo $tf['name']; ?> (<?php echo $tf['rate_per_cubic_meter'] . ' ر.ي./م³'; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="initial_reading" class="block text-sm font-bold text-slate-600 mb-1.5">قراءة العداد الحالية (الافتتاحية)</label>
                    <input type="number" step="0.01" name="initial_reading" id="initial_reading" value="0.00" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500">
                </div>
                <div>
                    <label for="status" class="block text-sm font-bold text-slate-600 mb-1.5">حالة الحساب *</label>
                    <select name="status" id="status" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="active">نشط</option>
                        <option value="inactive">موقف مؤقتاً</option>
                    </select>
                </div>
            </div>

            <div class="pt-6 border-t border-slate-100 flex justify-end gap-3">
                <a href="subscribers.php" class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-500 hover:bg-slate-50 transition">إلغاء</a>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-water-600 hover:bg-water-700 text-white text-sm font-bold shadow-md shadow-water-600/20 transition">حفظ المشترك</button>
            </div>
        </form>
    </div>

<?php elseif ($action === 'edit' && $id > 0): ?>
    <!-- EDIT SUBSCRIBER FORM -->
    <?php
    $stmt = $pdo->prepare("SELECT * FROM subscribers WHERE id = ?");
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) {
        set_flash_message('error', 'المشترك غير موجود.');
        header("Location: subscribers.php");
        exit;
    }
    ?>
    <div class="max-w-2xl mx-auto bg-white rounded-2xl p-8 border border-slate-200 shadow-sm">
        <h3 class="text-xl font-black text-slate-800 border-b pb-4 mb-6 flex items-center gap-2">
            <svg class="w-6 h-6 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
            </svg>
            <span>تعديل بيانات المشترك: <?php echo $sub['name']; ?></span>
        </h3>
        
        <form action="subscribers.php?action=edit&id=<?php echo $id; ?>" method="POST" class="space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-bold text-slate-400 mb-1.5">رقم الحساب الفريد</label>
                    <input type="text" disabled value="<?php echo $sub['account_number']; ?>" class="w-full bg-slate-100 border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-500 cursor-not-allowed">
                </div>
                <div>
                    <label for="name" class="block text-sm font-bold text-slate-600 mb-1.5">الاسم الكامل للمشترك *</label>
                    <input type="text" name="name" id="name" required value="<?php echo $sub['name']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="phone" class="block text-sm font-bold text-slate-600 mb-1.5">رقم الهاتف *</label>
                    <input type="text" name="phone" id="phone" required value="<?php echo $sub['phone']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
                <div>
                    <label for="address" class="block text-sm font-bold text-slate-600 mb-1.5">العنوان بالتفصيل *</label>
                    <input type="text" name="address" id="address" required value="<?php echo $sub['address']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="region" class="block text-sm font-bold text-slate-600 mb-1.5">المنطقة *</label>
                    <input type="text" name="region" id="region" required value="<?php echo $sub['region']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
                <div>
                    <label for="meter_number" class="block text-sm font-bold text-slate-600 mb-1.5">رقم العداد *</label>
                    <input type="text" name="meter_number" id="meter_number" required value="<?php echo $sub['meter_number']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label for="meter_status" class="block text-sm font-bold text-slate-600 mb-1.5">حالة العداد *</label>
                    <select name="meter_status" id="meter_status" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="ممتاز" <?php echo $sub['meter_status'] === 'ممتاز' ? 'selected' : ''; ?>>ممتاز</option>
                        <option value="جيد" <?php echo $sub['meter_status'] === 'جيد' ? 'selected' : ''; ?>>جيد</option>
                        <option value="متوسط" <?php echo $sub['meter_status'] === 'متوسط' ? 'selected' : ''; ?>>متوسط</option>
                        <option value="عاطل" <?php echo $sub['meter_status'] === 'عاطل' ? 'selected' : ''; ?>>عاطل</option>
                    </select>
                </div>
                <div>
                    <!-- Empty placeholder for grid balance -->
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label for="tariff_id" class="block text-sm font-bold text-slate-600 mb-1.5">فئة التعرفة المعتمدة *</label>
                    <select name="tariff_id" id="tariff_id" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <?php foreach ($tariffs as $tf): ?>
                            <option value="<?php echo $tf['id']; ?>" <?php echo $sub['tariff_id'] == $tf['id'] ? 'selected' : ''; ?>>
                                <?php echo $tf['name']; ?> (<?php echo $tf['rate_per_cubic_meter'] . ' ر.ي./م³'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="current_reading" class="block text-sm font-bold text-slate-600 mb-1.5">قراءة العداد الحالية</label>
                    <input type="number" step="0.01" name="current_reading" id="current_reading" value="<?php echo $sub['current_reading']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-bold text-slate-700 focus:outline-none focus:border-water-500">
                </div>
                <div>
                    <label for="status" class="block text-sm font-bold text-slate-600 mb-1.5">حالة الحساب *</label>
                    <select name="status" id="status" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-water-500 font-semibold">
                        <option value="active" <?php echo $sub['status'] === 'active' ? 'selected' : ''; ?>>نشط</option>
                        <option value="inactive" <?php echo $sub['status'] === 'inactive' ? 'selected' : ''; ?>>موقف مؤقتاً</option>
                    </select>
                </div>
            </div>

            <div class="pt-6 border-t border-slate-100 flex justify-end gap-3">
                <a href="subscribers.php?action=view&id=<?php echo $id; ?>" class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-500 hover:bg-slate-50 transition">إلغاء</a>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-water-600 hover:bg-water-700 text-white text-sm font-bold shadow-md shadow-water-600/20 transition">حفظ التغييرات</button>
            </div>
        </form>
    </div>

<?php elseif ($action === 'view' && $id > 0): ?>
    <!-- VIEW SUBSCRIBER PROFILE & BILLING HISTORY -->
    <?php
    $stmt = $pdo->prepare("SELECT s.*, t.name as tariff_name, t.rate_per_cubic_meter, t.fixed_fee FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE s.id = ?");
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) {
        set_flash_message('error', 'المشترك غير موجود.');
        header("Location: subscribers.php");
        exit;
    }

    // Fetch Invoices
    $stmt = $pdo->prepare("SELECT * FROM invoices WHERE subscriber_id = ? ORDER BY id DESC");
    $stmt->execute([$id]);
    $invoices = $stmt->fetchAll();

    // Fetch Payments
    $stmt = $pdo->prepare("SELECT * FROM payments WHERE subscriber_id = ? ORDER BY id DESC");
    $stmt->execute([$id]);
    $payments = $stmt->fetchAll();

    // Calculate Dues Balance
    $stmt = $pdo->prepare("SELECT SUM(total_due - amount_paid) FROM invoices WHERE subscriber_id = ? AND status != 'paid'");
    $stmt->execute([$id]);
    $total_balance = $stmt->fetchColumn() ?? 0.00;

    // Fetch Invoices for Ledger
    $stmt = $pdo->prepare("SELECT id, invoice_number as doc_number, billing_date as trans_date, 'invoice' as type, amount_due as debit, total_due, amount_paid, billing_month FROM invoices WHERE subscriber_id = ? ORDER BY billing_date ASC, id ASC");
    $stmt->execute([$id]);
    $inv_transactions = $stmt->fetchAll();

    // Fetch Payments for Ledger
    $stmt = $pdo->prepare("SELECT id, payment_number as doc_number, payment_date as trans_date, 'payment' as type, amount as credit, notes FROM payments WHERE subscriber_id = ? ORDER BY payment_date ASC, id ASC");
    $stmt->execute([$id]);
    $pay_transactions = $stmt->fetchAll();

    // Merge and sort
    $ledger = [];
    foreach ($inv_transactions as $t) {
        $ledger[] = [
            'date' => $t['trans_date'],
            'doc_number' => $t['doc_number'],
            'type' => 'invoice',
            'desc' => 'فاتورة استهلاك مائي شهر ' . ($t['billing_month'] ?: format_date($t['trans_date'])),
            'debit' => (float)$t['debit'],
            'credit' => 0.00,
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
            'ref_id' => $t['id']
        ];
    }

    // Sort chronologically
    usort($ledger, function($a, $b) {
        return strcmp($a['date'], $b['date']);
    });

    // Calculate running balance
    $balance = 0.00;
    for ($i = 0; $i < count($ledger); $i++) {
        $balance += $ledger[$i]['debit'] - $ledger[$i]['credit'];
        $ledger[$i]['running_balance'] = $balance;
    }
    ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Subscriber Card Profile -->
        <div class="lg:col-span-1 space-y-6">
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
                <div class="flex items-center gap-3 border-b pb-4 mb-4">
                    <div class="bg-water-100 text-water-700 p-3 rounded-full">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                    </div>
                    <div>
                        <h2 class="font-extrabold text-slate-800 text-lg leading-tight"><?php echo $sub['name']; ?></h2>
                        <span class="inline-block bg-slate-100 text-slate-600 font-bold px-2 py-0.5 rounded text-xs mt-1"><?php echo $sub['account_number']; ?></span>
                    </div>
                </div>

                <div class="space-y-3.5 text-sm">
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">حالة الحساب</span>
                        <span>
                            <?php if ($sub['status'] === 'active'): ?>
                                <span class="bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-full text-xs font-bold border border-emerald-200">نشط</span>
                            <?php else: ?>
                                <span class="bg-rose-50 text-rose-700 px-2 py-0.5 rounded-full text-xs font-bold border border-rose-200">موقف مؤقتاً</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">رقم الهاتف</span>
                        <span class="font-semibold text-slate-700"><?php echo $sub['phone']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">العنوان</span>
                        <span class="font-semibold text-slate-700"><?php echo $sub['address']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">المنطقة</span>
                        <span class="font-semibold text-slate-700"><?php echo $sub['region']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">رقم العداد</span>
                        <span class="font-semibold text-slate-700"><?php echo $sub['meter_number']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">حالة العداد</span>
                        <span class="font-semibold text-slate-700"><?php echo $sub['meter_status']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">التعرفة الحالية</span>
                        <span class="font-semibold text-water-600"><?php echo $sub['tariff_name']; ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">سعر المتر المكعب</span>
                        <span class="font-semibold text-slate-700"><?php echo format_money($sub['rate_per_cubic_meter']); ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">الرسوم الثابتة</span>
                        <span class="font-semibold text-slate-700"><?php echo format_money($sub['fixed_fee']); ?></span>
                    </div>
                    <div class="flex justify-between border-b pb-2 border-slate-50">
                        <span class="text-slate-400 font-bold">آخر قراءة للعداد</span>
                        <span class="font-black text-slate-800"><?php echo number_format($sub['current_reading'], 2); ?> م³</span>
                    </div>
                    <div class="flex justify-between bg-rose-50 p-3 rounded-xl border border-rose-100 text-rose-800">
                        <span class="font-bold">الرصيد المستحق بذمته</span>
                        <span class="font-black"><?php echo format_money($total_balance); ?></span>
                    </div>
                </div>

                <div class="mt-6 pt-6 border-t border-slate-100 flex gap-2.5">
                    <a href="subscribers.php?action=edit&id=<?php echo $id; ?>" class="flex-1 text-center bg-slate-100 text-slate-700 hover:bg-water-600 hover:text-white px-3 py-2 rounded-xl text-sm font-bold transition">
                        تعديل البيانات
                    </a>
                    <a href="subscribers.php?action=delete&id=<?php echo $id; ?>" onclick="return confirm('هل أنت متأكد من حذف حساب هذا المشترك نهائياً؟ لا يمكن التراجع عن هذا الإجراء.')" class="bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white px-4 py-2 rounded-xl text-sm font-bold transition">
                        حذف
                    </a>
                </div>
            </div>

            <!-- Profile Actions -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 space-y-3">
                <h3 class="font-extrabold text-slate-800 text-md mb-2">إجراءات سريعة للمشترك</h3>
                <a href="create_invoice.php?subscriber_id=<?php echo $sub['id']; ?>" class="w-full inline-flex justify-center items-center gap-2 bg-water-600 hover:bg-water-700 text-white py-2.5 rounded-xl font-bold text-sm shadow-md shadow-water-600/10 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <span>إصدار فاتورة جديدة له</span>
                </a>
                <a href="print_statement.php?subscriber_id=<?php echo $sub['id']; ?>" target="_blank" class="w-full inline-flex justify-center items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 rounded-xl font-bold text-sm shadow-md shadow-emerald-600/10 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                    </svg>
                    <span>طباعة كشف حساب المشترك</span>
                </a>
                <a href="index.php" class="w-full inline-flex justify-center items-center gap-2 border border-slate-200 hover:bg-slate-50 text-slate-600 py-2.5 rounded-xl font-bold text-sm transition">
                    <span>العودة للرئيسية</span>
                </a>
            </div>
        </div>

        <!-- Invoices and Payments Lists -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Invoices List -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
                <h3 class="text-md font-black text-slate-800 mb-4 border-b pb-3 border-slate-100 flex items-center gap-2">
                    <svg class="w-5 h-5 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <span>تاريخ الفواتير الصادرة</span>
                </h3>

                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs">
                        <thead>
                            <tr class="text-slate-400 font-bold border-b border-slate-100">
                                <th class="pb-3">رقم الفاتورة</th>
                                <th class="pb-3">تاريخ الفاتورة</th>
                                <th class="pb-3">الاستهلاك</th>
                                <th class="pb-3 text-left">المبلغ الكلي</th>
                                <th class="pb-3 text-left">المدفوع</th>
                                <th class="pb-3 text-center">الحالة</th>
                                <th class="pb-3 text-center">الخيار</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($invoices)): ?>
                                <tr>
                                    <td colspan="7" class="py-6 text-center text-slate-400 font-semibold">لم يصدر أي فواتير لهذا الحساب بعد.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($invoices as $inv): ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="py-3 font-bold text-slate-700">
                                            <a href="print_invoice.php?invoice_id=<?php echo $inv['id']; ?>" class="text-water-600 hover:underline">
                                                <?php echo $inv['invoice_number']; ?>
                                            </a>
                                        </td>
                                        <td class="py-3 text-slate-500"><?php echo format_date($inv['billing_date']); ?></td>
                                        <td class="py-3 font-semibold text-slate-600"><?php echo $inv['consumption']; ?> م³</td>
                                        <td class="py-3 text-left font-bold text-slate-800"><?php echo format_money($inv['total_due']); ?></td>
                                        <td class="py-3 text-left font-semibold text-emerald-600"><?php echo format_money($inv['amount_paid']); ?></td>
                                        <td class="py-3 text-center">
                                            <?php if ($inv['status'] === 'paid'): ?>
                                                <span class="bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded-full font-bold border border-emerald-100">مسددة</span>
                                            <?php elseif ($inv['status'] === 'partially_paid'): ?>
                                                <span class="bg-amber-50 text-amber-700 px-2 py-0.5 rounded-full font-bold border border-amber-100">مسددة جزئياً</span>
                                            <?php else: ?>
                                                <span class="bg-rose-50 text-rose-700 px-2 py-0.5 rounded-full font-bold border border-rose-100">غير مسددة</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 text-center">
                                            <div class="flex items-center justify-center gap-1">
                                                <a href="print_invoice.php?invoice_id=<?php echo $inv['id']; ?>" class="bg-slate-100 text-slate-600 hover:bg-water-600 hover:text-white px-2.5 py-1 rounded text-xxs font-bold transition">
                                                    طباعة
                                                </a>
                                                <a href="edit_invoice.php?id=<?php echo $inv['id']; ?>" class="bg-amber-50 text-amber-700 hover:bg-amber-600 hover:text-white px-2.5 py-1 rounded text-xxs font-bold transition">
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

            <!-- Payments List -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
                <h3 class="text-md font-black text-slate-800 mb-4 border-b pb-3 border-slate-100 flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    <span>سجل الحركات المالية (المقبوضات)</span>
                </h3>

                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs">
                        <thead>
                            <tr class="text-slate-400 font-bold border-b border-slate-100">
                                <th class="pb-3">رقم السند</th>
                                <th class="pb-3">تاريخ السداد</th>
                                <th class="pb-3">النوع</th>
                                <th class="pb-3 text-left">المبلغ المدفوع</th>
                                <th class="pb-3 text-center">الخيار</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($payments)): ?>
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-slate-400 font-semibold">لا توجد دفعات مالية مسجلة بعد.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payments as $pay): ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="py-3 font-bold text-slate-700"><?php echo $pay['payment_number']; ?></td>
                                        <td class="py-3 text-slate-500"><?php echo format_datetime($pay['payment_date']); ?></td>
                                        <td class="py-3 text-slate-600 font-semibold">
                                            <?php echo $pay['payment_method'] === 'Cash' ? 'نقدي' : ($pay['payment_method'] === 'Bank' ? 'تحويل بنكي' : 'أخرى'); ?>
                                        </td>
                                        <td class="py-3 text-left font-bold text-emerald-600"><?php echo format_money($pay['amount']); ?></td>
                                        <td class="py-3 text-center">
                                            <a href="print_invoice.php?payment_id=<?php echo $pay['id']; ?>" class="bg-slate-100 text-slate-600 hover:bg-water-600 hover:text-white px-2.5 py-1 rounded text-xxs font-bold transition">
                                                طباعة وصل
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Detailed Statement Ledger -->
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
                <div class="flex justify-between items-center mb-4 border-b pb-3 border-slate-100">
                    <h3 class="text-md font-black text-slate-800 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        <span>كشف حساب المشترك التفصيلي (الدفتر العام)</span>
                    </h3>
                    <a href="print_statement.php?subscriber_id=<?php echo $sub['id']; ?>" target="_blank" class="bg-indigo-50 text-indigo-700 hover:bg-indigo-600 hover:text-white px-3.5 py-1.5 rounded-lg text-xs font-bold transition">
                        طباعة كشف الحساب
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs">
                        <thead>
                            <tr class="text-slate-400 font-bold border-b border-slate-100">
                                <th class="pb-3">التاريخ</th>
                                <th class="pb-3">رقم المستند</th>
                                <th class="pb-3">البيان / الحركة</th>
                                <th class="pb-3 text-left">مستحق (مدين)</th>
                                <th class="pb-3 text-left">واصل (دائن)</th>
                                <th class="pb-3 text-left">الرصيد المتبقي</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($ledger)): ?>
                                <tr>
                                    <td colspan="6" class="py-6 text-center text-slate-400 font-semibold">لا توجد حركات مالية مسجلة في كشف حساب هذا العميل.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ledger as $item): ?>
                                    <tr class="hover:bg-slate-50 transition">
                                        <td class="py-3 text-slate-500"><?php echo format_date($item['date']); ?></td>
                                        <td class="py-3 font-bold text-slate-700">
                                            <?php if ($item['type'] === 'invoice'): ?>
                                                <a href="print_invoice.php?invoice_id=<?php echo $item['ref_id']; ?>" class="text-water-600 hover:underline">
                                                    <?php echo $item['doc_number']; ?>
                                                </a>
                                            <?php else: ?>
                                                <a href="print_invoice.php?payment_id=<?php echo $item['ref_id']; ?>" class="text-emerald-600 hover:underline">
                                                    <?php echo $item['doc_number']; ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3 text-slate-600 font-semibold"><?php echo $item['desc']; ?></td>
                                        <td class="py-3 text-left font-semibold text-rose-600"><?php echo $item['debit'] > 0 ? format_money($item['debit']) : '--'; ?></td>
                                        <td class="py-3 text-left font-semibold text-emerald-600"><?php echo $item['credit'] > 0 ? format_money($item['credit']) : '--'; ?></td>
                                        <td class="py-3 text-left font-black text-slate-800 <?php echo $item['running_balance'] > 0 ? 'text-rose-800' : 'text-slate-800'; ?>">
                                            <?php echo format_money($item['running_balance']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

<?php else: ?>
    <!-- LIST ALL SUBSCRIBERS (DEFAULT VIEW) -->
    <?php
    $search = sanitize($_GET['search'] ?? '');
    $status_filter = sanitize($_GET['status'] ?? '');
    
    // Construct Query
    $query = "SELECT s.*, t.name as tariff_name, t.rate_per_cubic_meter FROM subscribers s JOIN tariffs t ON s.tariff_id = t.id WHERE 1=1";
    $params = [];
    
    if (!empty($search)) {
        $query .= " AND (s.name LIKE ? OR s.phone LIKE ? OR s.account_number LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    if (!empty($status_filter)) {
        $query .= " AND s.status = ?";
        $params[] = $status_filter;
    }
    
    $query .= " ORDER BY s.id DESC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $subscribers = $stmt->fetchAll();
    ?>

    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200">
        <!-- Search and Action Headers -->
        <div class="flex flex-col md:flex-row gap-4 justify-between items-center border-b pb-5 mb-5 border-slate-100">
            <!-- Search & Filters -->
            <form action="subscribers.php" method="GET" class="flex flex-wrap items-center gap-3 w-full md:w-auto">
                <div class="relative flex-1 md:flex-none">
                    <input type="text" name="search" value="<?php echo $search; ?>" placeholder="ابحث باسم المشترك أو رقم حسابه..." class="w-full md:w-72 bg-slate-50 border border-slate-200 rounded-xl pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <div class="absolute left-3 top-3.5 text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                    </div>
                </div>

                <select name="status" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-water-500 font-semibold">
                    <option value="">جميع الحالات</option>
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>نشط</option>
                    <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>موقف</option>
                </select>

                <button type="submit" class="bg-water-600 hover:bg-water-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-water-600/10 transition">بحث تصفية</button>
                <?php if (!empty($search) || !empty($status_filter)): ?>
                    <a href="subscribers.php" class="text-xs text-slate-400 hover:text-slate-600 font-bold transition">إلغاء التصفية</a>
                <?php endif; ?>
            </form>

            <!-- Add Subscriber Button -->
            <a href="subscribers.php?action=add" class="inline-flex items-center gap-2 bg-water-600 hover:bg-water-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-md shadow-water-600/15 transition w-full md:w-auto justify-center">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                <span>تسجيل مشترك جديد</span>
            </a>
        </div>

        <!-- Table Listing -->
        <div class="overflow-x-auto">
            <table class="w-full text-right text-sm">
                <thead>
                    <tr class="text-slate-400 font-bold border-b border-slate-100">
                        <th class="pb-3">رقم الحساب</th>
                        <th class="pb-3">الاسم الكامل</th>
                        <th class="pb-3">الهاتف</th>
                        <th class="pb-3">العنوان</th>
                        <th class="pb-3">فئة التعرفة</th>
                        <th class="pb-3 text-center">آخر قراءة</th>
                        <th class="pb-3 text-center">حالة الاشتراك</th>
                        <th class="pb-3 text-center">خيارات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($subscribers)): ?>
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400 font-semibold">لم يتم العثور على أي مشتركين يطابقون شروط البحث.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($subscribers as $s): ?>
                            <tr class="hover:bg-slate-50 transition duration-150">
                                <td class="py-4 font-bold text-slate-700">
                                    <a href="subscribers.php?action=view&id=<?php echo $s['id']; ?>" class="text-water-600 hover:underline">
                                        <?php echo $s['account_number']; ?>
                                    </a>
                                </td>
                                <td class="py-4">
                                    <a href="subscribers.php?action=view&id=<?php echo $s['id']; ?>" class="font-bold text-slate-800 hover:text-water-600 transition">
                                        <?php echo $s['name']; ?>
                                    </a>
                                </td>
                                <td class="py-4 text-slate-600 font-semibold text-xs"><?php echo $s['phone']; ?></td>
                                <td class="py-4 text-slate-500 text-xs"><?php echo $s['address']; ?></td>
                                <td class="py-4 font-semibold text-slate-600 text-xs"><?php echo $s['tariff_name']; ?></td>
                                <td class="py-4 text-center font-black text-slate-700"><?php echo number_format($s['current_reading'], 2); ?> م³</td>
                                <td class="py-4 text-center">
                                    <?php if ($s['status'] === 'active'): ?>
                                        <span class="bg-emerald-50 text-emerald-700 px-2.5 py-0.5 rounded-full text-xs font-bold border border-emerald-100">نشط</span>
                                    <?php else: ?>
                                        <span class="bg-rose-50 text-rose-700 px-2.5 py-0.5 rounded-full text-xs font-bold border border-rose-100">موقف</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <a href="subscribers.php?action=view&id=<?php echo $s['id']; ?>" class="bg-slate-100 hover:bg-water-600 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold text-slate-600 transition">
                                            ملف المشترك
                                        </a>
                                        <a href="create_invoice.php?subscriber_id=<?php echo $s['id']; ?>" class="bg-sky-50 hover:bg-sky-600 hover:text-white px-3 py-1.5 rounded-lg text-xs font-bold text-sky-600 transition">
                                            فوترة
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
