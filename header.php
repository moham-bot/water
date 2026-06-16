<?php
require_once 'config.php';
require_login();
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo SYS_NAME; ?></title>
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
                            500: '#0ea5e9',
                            600: '#0284c7',
                            700: '#0369a1',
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
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col md:flex-row">

    <!-- Mobile Nav Bar (No-Print) -->
    <header class="md:hidden bg-water-800 text-white flex justify-between items-center p-4 shadow-md no-print">
        <h1 class="text-lg font-bold font-sans">فواتير مياه غيل الضياء</h1>
        <button id="mobile-menu-toggle" class="focus:outline-none text-white hover:text-water-200">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
        </button>
    </header>

    <!-- Sidebar Navigation (No-Print) -->
    <aside id="sidebar" class="hidden md:flex flex-col w-full md:w-64 bg-water-900 text-white shadow-xl min-h-screen no-print transition-all duration-300 ease-in-out">
        <!-- Brand Header -->
        <div class="p-6 border-b border-water-800 bg-water-950 flex items-center gap-3">
            <div class="bg-water-500 p-2 rounded-lg text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                </svg>
            </div>
            <div>
                <h2 class="font-extrabold text-sm tracking-wide leading-none">مياه غيل الضياء</h2>
                <span class="text-xs text-water-400 mt-1 block">نظام إدارة الفواتير</span>
            </div>
        </div>

        <!-- Navigation Links -->
        <nav class="flex-1 px-4 py-6 space-y-1">
            <a href="index.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'index.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2H6a2 2 0 01-2-2v-4zM14 16a2 2 0 012-2h2a2 2 0 012 2v4a2 2 0 01-2 2h-2a2 2 0 01-2-2v-4z"></path>
                </svg>
                <span>الرئيسية (لوحة التحكم)</span>
            </a>

            <a href="subscribers.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'subscribers.php' || strpos($current_page, 'subscribers.php') !== false ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                </svg>
                <span>إدارة المشتركين</span>
            </a>

            <a href="create_invoice.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'create_invoice.php' || $current_page === 'edit_invoice.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <span>إصدار الفواتير</span>
            </a>

            <a href="statement.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'statement.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <span>كشوفات الحسابات</span>
            </a>
        </nav>

        <!-- Logout Button -->
        <div class="px-4 py-3 border-t border-water-800 bg-water-950/20">
            <a href="logout.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-rose-300 hover:bg-rose-950/40 hover:text-rose-100 transition duration-200 font-sans">
                <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                </svg>
                <span>تسجيل الخروج</span>
            </a>
        </div>

        <!-- System Footer Metadata -->
        <div class="p-4 border-t border-water-800 bg-water-950 text-xs text-water-400">
            <p class="font-sans">مشروع مياه غيل الضياء</p>
            <p class="mt-1 opacity-70">نسخة غير متصلة بالإنترنت v2.0</p>
        </div>
    </aside>

    <!-- Main Content Container -->
    <main class="flex-1 flex flex-col min-w-0 bg-slate-50">
        <!-- Top Toolbar (No-Print) -->
        <div class="bg-white border-b border-slate-200 px-6 py-4 flex justify-between items-center shadow-sm no-print">
            <h1 class="font-bold text-lg text-slate-800 hidden md:block">
                <?php
                if ($current_page === 'index.php') echo 'لوحة التحكم والملخص العام';
                elseif ($current_page === 'subscribers.php') echo 'سجل إدارة المشتركين';
                elseif ($current_page === 'create_invoice.php') echo 'محرك احتساب وإصدار الفواتير';
                elseif ($current_page === 'print_invoice.php') echo 'معاينة وإصدار الفواتير والوصولات';
                else echo SYS_NAME;
                ?>
            </h1>
            <!-- Live Date & Clock -->
            <div class="flex items-center gap-4 text-xs font-semibold text-slate-500 mr-auto md:mr-0">
                <span class="bg-slate-100 px-3 py-1.5 rounded-full flex items-center gap-1">
                    <svg class="w-4 h-4 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                    <span><?php echo date('Y/m/d'); ?></span>
                </span>
                <span class="bg-slate-100 px-3 py-1.5 rounded-full flex items-center gap-1" id="live-clock">
                    <svg class="w-4 h-4 text-water-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                    <span>--:--:--</span>
                </span>
            </div>
        </div>

        <!-- Flash Messages Block -->
        <div class="px-6 mt-4 no-print">
            <?php if ($flash = get_flash_message()): ?>
                <?php
                $color_classes = [
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                    'error' => 'bg-rose-50 border-rose-200 text-rose-800',
                    'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
                    'info' => 'bg-sky-50 border-sky-200 text-sky-800',
                ];
                $icon_svgs = [
                    'success' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                    'error' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                    'warning' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>',
                    'info' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>',
                ];
                $type = isset($color_classes[$flash['type']]) ? $flash['type'] : 'info';
                ?>
                <div class="flex items-center gap-3 p-4 border rounded-xl <?php echo $color_classes[$type]; ?> transition-all shadow-sm">
                    <svg class="w-6 h-6 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <?php echo $icon_svgs[$type]; ?>
                    </svg>
                    <div class="text-sm font-bold flex-1"><?php echo $flash['message']; ?></div>
                    <button onclick="this.parentElement.remove()" class="text-slate-400 hover:text-slate-600 focus:outline-none">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <!-- Inner Content Area -->
        <div class="p-6 flex-1">
