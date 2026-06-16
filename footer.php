        </div><!-- /Inner Content Area -->
    </main><!-- /Main Content Container -->

    <!-- Mobile Navigation Overlay Drawer (No-Print) -->
    <div id="mobile-sidebar" class="fixed inset-0 z-50 bg-water-950/80 backdrop-blur-sm hidden flex-row-reverse no-print md:hidden">
        <div class="w-64 bg-water-900 text-white flex flex-col h-full shadow-2xl">
            <!-- Mobile Brand Header -->
            <div class="p-6 border-b border-water-800 bg-water-950 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="bg-water-500 p-1.5 rounded text-white">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"></path>
                        </svg>
                    </div>
                    <span class="font-extrabold text-sm text-white">مياه غيل الضياء</span>
                </div>
                <button id="mobile-menu-close" class="text-water-400 hover:text-white focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            
            <!-- Mobile Menu Links -->
            <nav class="flex-1 px-4 py-6 space-y-1">
                <a href="index.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'index.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                    <span>الرئيسية (لوحة التحكم)</span>
                </a>
                <a href="subscribers.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'subscribers.php' || strpos($current_page, 'subscribers.php') !== false ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                    <span>إدارة المشتركين</span>
                </a>
                <a href="create_invoice.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'create_invoice.php' || $current_page === 'edit_invoice.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                    <span>إصدار الفواتير</span>
                </a>
                <a href="statement.php" class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm font-semibold transition duration-200 <?php echo $current_page === 'statement.php' ? 'bg-water-700 text-white shadow-md' : 'text-water-200 hover:bg-water-800 hover:text-white'; ?>">
                    <span>كشوفات الحسابات</span>
                </a>
            </nav>
            
            <!-- Mobile Logout Button -->
            <div class="px-4 py-3 border-t border-water-800 bg-water-950/20">
                <a href="logout.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-semibold text-rose-300 hover:bg-rose-950/40 hover:text-rose-100 transition duration-200 font-sans">
                    <span>تسجيل الخروج</span>
                </a>
            </div>
            
            <div class="p-4 border-t border-water-800 bg-water-950 text-xs text-water-400">
                <p>مشروع مياه غيل الضياء للماء النقي</p>
            </div>
        </div>
        <!-- Spacer to dismiss drawer -->
        <div class="flex-1" id="mobile-sidebar-backdrop"></div>
    </div>

    <!-- Script Operations -->
    <script>
        // Real-time Clock Implementation
        function updateClock() {
            const clockEl = document.getElementById('live-clock');
            if (clockEl) {
                const now = new Date();
                const hours = String(now.getHours()).padStart(2, '0');
                const minutes = String(now.getMinutes()).padStart(2, '0');
                const seconds = String(now.getSeconds()).padStart(2, '0');
                clockEl.querySelector('span').textContent = `${hours}:${minutes}:${seconds}`;
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Mobile Sidebar Navigation Toggle
        const toggleBtn = document.getElementById('mobile-menu-toggle');
        const closeBtn = document.getElementById('mobile-menu-close');
        const mobileSidebar = document.getElementById('mobile-sidebar');
        const backdrop = document.getElementById('mobile-sidebar-backdrop');

        if (toggleBtn && mobileSidebar) {
            toggleBtn.addEventListener('click', () => {
                mobileSidebar.classList.remove('hidden');
                mobileSidebar.classList.add('flex');
            });
        }

        const closeSidebar = () => {
            mobileSidebar.classList.remove('flex');
            mobileSidebar.classList.add('hidden');
        };

        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        if (backdrop) backdrop.addEventListener('click', closeSidebar);
    </script>
</body>
</html>
