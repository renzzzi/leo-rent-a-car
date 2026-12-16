                </div>
            </main>
        </div>
    </div>

    <!-- Help / Operations Quick Guide Modal -->
    <div id="modal-fleet-help" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-md w-full my-auto overflow-hidden">
            <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Leo Rent-A-Car Operations Guide</h3>
                        <p class="text-[11px] text-slate-500">Quick fleet management reference</p>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('modal-fleet-help').classList.add('hidden')" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
            </div>
            <div class="p-6 space-y-3 text-xs text-slate-600 leading-relaxed">
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <strong class="text-slate-900 block mb-0.5">Suggested Rate Notes</strong>
                    Each vehicle carries a suggested rate guide so managers know what daily or provincial rates to quote clients.
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <strong class="text-slate-900 block mb-0.5">Schedule Conflict Protection</strong>
                    When creating or editing a booking, the system displays all existing rental and maintenance schedules for each car, blocks overlapping dates, and computes the exact next available booking date.
                </div>
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                    <strong class="text-slate-900 block mb-0.5">Auto Status Sync</strong>
                    Setting a booking to <strong>Ongoing</strong> automatically marks the vehicle as <strong>Rented</strong> and the assigned driver as <strong>On Trip</strong>.
                </div>
            </div>
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                <span>&copy; <?= date('Y') ?> Leo Rent-A-Car Zamboanga</span>
                <button type="button" onclick="document.getElementById('modal-fleet-help').classList.add('hidden')" class="px-4 py-1.5 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl cursor-pointer">Got it</button>
            </div>
        </div>
    </div>

    <!-- Sign Out Confirmation Modal -->
    <div id="modal-sign-out" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto" onclick="if (event.target === this) closeSignOutModal()">
        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
            <div class="p-6 text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center mx-auto">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Sign Out?</h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        You are about to sign out of the Leo Rent-A-Car operations portal.
                    </p>
                </div>
            </div>
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button type="button" onclick="closeSignOutModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-xl transition-colors cursor-pointer">
                    Cancel
                </button>
                <a href="index.php?logout=1" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-sm transition-colors">
                    Yes, Sign Out
                </a>
            </div>
        </div>
    </div>

    <!-- Global Dropdowns & Smooth Tab Animation Handler -->
    <script>
        function openSignOutModal() {
            const userMenu = document.getElementById('topbar-user-menu');
            if (userMenu) userMenu.classList.add('hidden');
            const mobileDrawer = document.getElementById('mobile-sidebar-drawer');
            if (mobileDrawer) mobileDrawer.classList.add('hidden');
            const modal = document.getElementById('modal-sign-out');
            if (modal) modal.classList.remove('hidden');
        }

        function closeSignOutModal() {
            const modal = document.getElementById('modal-sign-out');
            if (modal) modal.classList.add('hidden');
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeSignOutModal();
            }
        });
        document.addEventListener('DOMContentLoaded', function () {
            // Portal all modals directly to document.body so no parent stacking context can trap them behind header/sidebar
            document.querySelectorAll('.modal-backdrop-custom').forEach(function (modal) {
                if (modal.parentElement !== document.body) {
                    document.body.appendChild(modal);
                }
            });

            const viewContent = document.getElementById('main-view-content');
            if (viewContent) {
                // Remove animation class after entrance completes so fixed modals cover full viewport cleanly
                viewContent.addEventListener('animationend', function () {
                    viewContent.classList.remove('view-tab-enter');
                }, { once: true });
            }

            // Smooth exit transition when switching sidebar tabs or filter pills
            document.querySelectorAll('a.smooth-tab-trigger, a.filter-pill-tab').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    const href = link.getAttribute('href');
                    if (!href || href.startsWith('javascript:') || href.startsWith('#') || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) {
                        return;
                    }
                    // Skip animation if browser natively runs @view-transition
                    if ('onpagereveal' in window) {
                        return;
                    }
                    if (viewContent) {
                        e.preventDefault();
                        viewContent.classList.add('view-tab-leave');
                        setTimeout(function () {
                            window.location.href = href;
                        }, 125);
                    }
                });
            });
        });

        document.addEventListener('click', function (e) {
            const notifMenu = document.getElementById('topbar-notif-menu');
            if (notifMenu && !notifMenu.classList.contains('hidden') && !notifMenu.parentElement.contains(e.target)) {
                notifMenu.classList.add('hidden');
            }
            const userMenu = document.getElementById('topbar-user-menu');
            if (userMenu && !userMenu.classList.contains('hidden') && !userMenu.parentElement.contains(e.target)) {
                userMenu.classList.add('hidden');
            }
        });
    </script>

    <!-- View-specific script loader -->
    <?php
    $scriptName = ($pageToLoad ?? 'bookings') . 'ViewScript.js';
    $scriptPath = __DIR__ . '/../../public/assets/js/' . $scriptName;
    if (file_exists($scriptPath)):
    ?>
        <script src="assets/js/<?= htmlspecialchars($scriptName) ?>"></script>
    <?php endif; ?>

    <?php if (!empty($_GET['new']) && ($currentView ?? '') === 'bookings'): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof openCreateBookingModal === 'function') openCreateBookingModal();
        });
    </script>
    <?php endif; ?>

</body>
</html>
