<?php
require_once 'config.php';

// Redirect if already logged in
if (is_logged_in()) {
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = sanitize($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error = "يرجى إدخال اسم المستخدم وكلمة المرور.";
    } elseif ($username === ADMIN_USER && $password === ADMIN_PASS) {
        $_SESSION['logged_in'] = true;
        set_flash_message('success', 'مرحباً بك! تم تسجيل الدخول بنجاح.');
        header("Location: index.php");
        exit;
    } else {
        $error = "اسم المستخدم أو كلمة المرور غير صحيحة.";
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - نظام فواتير مياه غيل الضياء</title>
    <!-- Tailwind CSS (Offline Play CDN) -->
    <script src="assets/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        water: {
                            400: '#38bdf8',
                            500: '#0ea5e9',
                            600: '#0284c7',
                            700: '#0369a1',
                            900: '#0c4a6e',
                            950: '#082f49',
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
</head>
<body class="bg-gradient-to-tr from-slate-900 via-water-950 to-slate-900 min-h-screen flex items-center justify-center p-4">

    <!-- Glowing Background Decorative Elements -->
    <div class="absolute w-80 h-80 rounded-full bg-water-700/20 blur-3xl -top-10 -right-10 pointer-events-none"></div>
    <div class="absolute w-96 h-96 rounded-full bg-emerald-600/10 blur-3xl -bottom-20 -left-20 pointer-events-none"></div>

    <!-- Glassmorphic Login Container -->
    <div class="w-full max-w-md bg-white/10 backdrop-blur-xl border border-white/20 p-8 rounded-3xl shadow-2xl relative z-10 text-white">
        
        <!-- Logo and Brand -->
        <div class="text-center mb-8">
            <div class="bg-gradient-to-br from-water-400 to-water-600 p-4 rounded-2xl w-fit mx-auto shadow-lg shadow-water-500/20 mb-3 animate-bounce">
                <!-- Drop Logo -->
                <svg class="w-10 h-10 text-white" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0zM12 20a6 6 0 0 0 6-6c0-1.66-2-5.14-6-9.12C8 8.86 6 12.34 6 14a6 6 0 0 0 6 6z"/>
                </svg>
            </div>
            <h1 class="text-xl font-black tracking-tight mb-1">مشروع مياه غيل الضياء</h1>
            <p class="text-xs text-water-400 font-bold font-sans">نظام إدارة الفواتير والتحصيل المالي الذكي</p>
        </div>

        <!-- Error message -->
        <?php if (!empty($error)): ?>
            <div class="mb-5 flex items-center gap-2 bg-rose-500/20 border border-rose-500/30 p-3.5 rounded-2xl text-rose-200 text-xs font-semibold animate-pulse">
                <svg class="w-5 h-5 shrink-0 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <span><?php echo $error; ?></span>
            </div>
        <?php endif; ?>

        <!-- Form -->
        <form action="login.php" method="POST" class="space-y-5">
            <!-- Username Input -->
            <div>
                <label for="username" class="block text-xs font-bold text-slate-300 mb-2">اسم المستخدم</label>
                <div class="relative">
                    <input type="text" name="username" id="username" required autofocus placeholder="أدخل اسم المستخدم"
                           class="w-full bg-slate-900/50 border border-white/10 rounded-2xl px-4 py-3.5 text-sm font-semibold placeholder-slate-500 focus:outline-none focus:border-water-400 focus:bg-slate-950 transition">
                </div>
            </div>

            <!-- Password Input -->
            <div>
                <label for="password" class="block text-xs font-bold text-slate-300 mb-2">كلمة المرور</label>
                <div class="relative">
                    <input type="password" name="password" id="password" required placeholder="أدخل كلمة المرور"
                           class="w-full bg-slate-900/50 border border-white/10 rounded-2xl px-4 py-3.5 text-sm font-semibold placeholder-slate-500 focus:outline-none focus:border-water-400 focus:bg-slate-950 transition">
                </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" 
                    class="w-full bg-gradient-to-r from-water-500 to-water-600 hover:from-water-600 hover:to-water-700 text-white font-bold py-3.5 px-4 rounded-2xl shadow-lg shadow-water-600/10 hover:shadow-water-600/20 active:scale-[0.98] transition duration-150 text-sm mt-6">
                تسجيل الدخول للنظام
            </button>
        </form>

        <!-- System Credits -->
        <div class="text-center mt-8 pt-6 border-t border-white/5 text-[10px] text-slate-500 leading-relaxed font-sans">
            <p>© <?php echo date('Y'); ?> مشروع مياه غيل الضياء للماء النقي</p>
            <p class="opacity-65">الإصدار المطور v2.0 - جميع الحقوق محفوظة</p>
        </div>
    </div>
</body>
</html>
