<?php
// Ensure session is available in the layout
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_loggedUser = htmlspecialchars($_SESSION['username'] ?? 'User');
$_loggedRole = htmlspecialchars($_SESSION['role'] ?? 'Staff');
$currentView = $_GET['view'] ?? 'bookings';

// Compute 2-letter avatar initials
$_rawUser = trim((string)($_SESSION['username'] ?? 'LR'));
$_initials = strtoupper(substr($_rawUser, 0, 2));
if ($_rawUser === 'owner') {
    $_initials = 'OW';
} elseif ($_rawUser === 'manager') {
    $_initials = 'MG';
}

// Contextual header metadata per module
$viewConfigs = [
    'bookings' => [
        'title'              => 'Bookings',
        'subtitle'           => 'Manage and track all your fleet reservations and dispatches',
        'search_placeholder' => 'Search by reference, customer, plate, or trip...',
        'cta_label'          => 'Add Booking',
        'cta_onclick'        => 'openCreateBookingModal()',
    ],
    'vehicles' => [
        'title'              => 'Vehicles',
        'subtitle'           => 'Manage and view all your fleet vehicle listings & suggested rates',
        'search_placeholder' => 'Search by make, model, plate, or category...',
        'cta_label'          => 'Add Vehicle',
        'cta_onclick'        => 'openCreateVehicleModal()',
    ],
    'customers' => [
        'title'              => 'Customers',
        'subtitle'           => 'Manage and view client profiles, VIP tiers, and history',
        'search_placeholder' => 'Search by client name, phone, or email...',
        'cta_label'          => 'Add Customer',
        'cta_onclick'        => 'openCreateCustomerModal()',
    ],
    'drivers' => [
        'title'              => 'Drivers',
        'subtitle'           => 'Manage staff chauffeurs, licenses, and duty availability',
        'search_placeholder' => 'Search by driver name, phone, or license...',
        'cta_label'          => 'Add Driver',
        'cta_onclick'        => 'openCreateDriverModal()',
    ],
    'maintenance' => [
        'title'              => 'Maintenance',
        'subtitle'           => 'Track fleet servicing, preventative upkeep, and repairs',
        'search_placeholder' => 'Search by vehicle, plate, or service type...',
        'cta_label'          => 'Log Service',
        'cta_onclick'        => 'openCreateMaintenanceModal()',
    ],
    'users' => [
        'title'              => 'Managers',
        'subtitle'           => 'Manage staff operator accounts and system permissions',
        'search_placeholder' => 'Search by account username...',
        'cta_label'          => 'Add Manager',
        'cta_onclick'        => 'openCreateUserModal()',
    ],
];

$activeMeta = $viewConfigs[$currentView] ?? $viewConfigs['bookings'];
$globalSearchVal = trim((string)($_GET['search'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-[#F4F5F7]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leo Rent-A-Car | <?= htmlspecialchars($activeMeta['title']) ?></title>

    <!-- Google Font: Inter (Preserved) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="assets/css/tailwind.min.css">
    <script src="assets/js/tailwind.js"></script>

    <!-- Tailwind Theme Extension -->
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
                    },
                    colors: {
                        brand: {
                            red:       '#DC2626',
                            darkred:   '#991B1B',
                            hover:     '#B91C1C',
                            lightred:  '#FEF2F2',
                            redborder: '#FECACA'
                        }
                    }
                }
            }
        };
    </script>

    <!-- Universal Custom Style -->
    <link rel="stylesheet" href="assets/css/universal-style.css?v=3">
</head>
<body class="min-h-full lg:h-screen lg:overflow-hidden bg-[#F4F5F7] text-slate-800 antialiased selection:bg-red-600 selection:text-white">

    <!-- Fixed-Viewport Desktop Frame so Logo, Top Searchbar, and Sidebar Never Scroll Out of Sight -->
    <div class="max-w-[1480px] mx-auto px-4 sm:px-6 lg:px-8 pt-4 pb-3 min-h-screen lg:h-screen flex flex-col gap-4">

        <!-- ===============================================================
             PINNED TOP BAR: Original Logo (Left) + Heading & Searchbar (Right)
             =============================================================== -->
        <header class="shrink-0 sticky top-0 z-20 bg-[#F4F5F7]/95 backdrop-blur-md py-1 flex flex-col lg:flex-row lg:items-center gap-3.5">

            <!-- Brand Identity with public/assets/images/Leo-rent-a-car.jpg -->
            <div class="lg:w-60 shrink-0 flex items-center justify-between">
                <a href="index.php?view=bookings" class="flex items-center gap-3 group smooth-tab-trigger">
                    <div class="w-11 h-11 rounded-xl bg-white border border-red-200/90 p-0.5 flex items-center justify-center shadow-xs overflow-hidden shrink-0 group-hover:border-red-400 transition-colors">
                        <img
                            src="assets/images/Leo-rent-a-car.jpg"
                            alt="Leo Rent-A-Car Logo"
                            class="w-full h-full object-contain rounded-lg"
                            onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'font-extrabold text-red-600 text-sm\'>LEO</span>';"
                        >
                    </div>
                    <div>
                        <div class="text-base font-extrabold tracking-tight text-slate-900 group-hover:text-red-600 transition-colors leading-tight">
                            Leo <span class="text-red-600">Rent-A-Car</span>
                        </div>
                        <div class="text-[11px] font-medium text-slate-400 leading-tight">
                            Zamboanga Operations
                        </div>
                    </div>
                </a>

                <!-- Mobile Menu Toggle -->
                <button
                    type="button"
                    onclick="document.getElementById('mobile-sidebar-drawer').classList.toggle('hidden')"
                    class="lg:hidden p-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-red-600 shadow-2xs"
                    aria-label="Toggle Menu"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>

            <!-- Main Top Header: Module Title (Left) + Pinned Search/Action/User Bar (Right) -->
            <div class="flex-1 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-snug">
                        <?= htmlspecialchars($activeMeta['title']) ?>
                    </h1>
                    <p class="text-xs text-slate-400 font-medium mt-0.5">
                        <?= htmlspecialchars($activeMeta['subtitle']) ?>
                    </p>
                </div>

                <!-- Floating White Top Utility Container -->
                <div class="bg-white p-1.5 rounded-2xl border border-slate-200/70 shadow-2xs flex flex-wrap sm:flex-nowrap items-center gap-2">

                    <!-- Contextual Search Input -->
                    <form method="GET" action="index.php" class="relative flex-1 sm:flex-initial">
                        <input type="hidden" name="view" value="<?= htmlspecialchars($currentView) ?>">
                        <?php foreach (['status', 'type', 'filter', 'role', 'sort', 'mode'] as $keepParam): ?>
                            <?php if (!empty($_GET[$keepParam])): ?>
                                <input type="hidden" name="<?= htmlspecialchars($keepParam) ?>" value="<?= htmlspecialchars((string)$_GET[$keepParam]) ?>">
                            <?php endif; ?>
                        <?php endforeach; ?>

                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </span>
                        <input
                            type="text"
                            name="search"
                            value="<?= htmlspecialchars($globalSearchVal) ?>"
                            placeholder="<?= htmlspecialchars($activeMeta['search_placeholder']) ?>"
                            class="w-full sm:w-56 xl:w-64 pl-9 pr-7 py-2 text-xs font-medium text-slate-800 bg-slate-50/80 border border-slate-200/70 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/15 focus:border-red-500 transition-all placeholder:text-slate-400"
                        >
                        <?php if ($globalSearchVal !== ''): ?>
                            <a
                                href="index.php?view=<?= urlencode($currentView) ?>"
                                title="Clear search"
                                class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-red-600 text-sm font-bold smooth-tab-trigger"
                            >&times;</a>
                        <?php endif; ?>
                    </form>

                    <!-- Primary Red Action CTA -->
                    <?php if (!($currentView === 'users' && ($_SESSION['role'] ?? '') !== 'Owner')): ?>
                    <button
                        type="button"
                        onclick="<?= htmlspecialchars($activeMeta['cta_onclick']) ?>"
                        class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 active:bg-red-800 rounded-xl shadow-xs transition-colors whitespace-nowrap cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span><?= htmlspecialchars($activeMeta['cta_label']) ?></span>
                    </button>
                    <?php endif; ?>

                    <!-- Notification Bell -->
                    <div class="relative">
                        <button
                            type="button"
                            onclick="document.getElementById('topbar-notif-menu').classList.toggle('hidden')"
                            class="w-9 h-9 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200/60 flex items-center justify-center text-slate-700 transition-colors relative cursor-pointer"
                            title="System Notifications"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="w-2 h-2 rounded-full bg-red-600 ring-2 ring-white absolute top-1.5 right-2"></span>
                        </button>

                        <div id="topbar-notif-menu" class="hidden absolute right-0 mt-2 w-72 bg-white border border-slate-200/80 rounded-2xl shadow-xl p-3.5 z-50 text-xs">
                            <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-100">
                                <span class="font-bold text-slate-900">Operations Feed</span>
                                <span class="px-2 py-0.5 text-[10px] font-semibold bg-red-50 text-red-600 rounded-full">Live</span>
                            </div>
                            <div class="space-y-2 text-[11px] text-slate-600">
                                <a href="index.php?view=bookings" class="flex items-start gap-2.5 p-2 rounded-xl hover:bg-slate-50 transition-colors smooth-tab-trigger">
                                    <span class="w-2 h-2 rounded-full bg-red-500 mt-1 shrink-0"></span>
                                    <div>
                                        <div class="font-semibold text-slate-800">Schedule Conflict Guard Active</div>
                                        <div class="text-slate-400">Overlapping bookings &amp; maintenance blocked automatically</div>
                                    </div>
                                </a>
                                <a href="index.php?view=vehicles" class="flex items-start gap-2.5 p-2 rounded-xl hover:bg-slate-50 transition-colors smooth-tab-trigger">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 mt-1 shrink-0"></span>
                                    <div>
                                        <div class="font-semibold text-slate-800">Suggested Rate Notes</div>
                                        <div class="text-slate-400">View manager rate guides per fleet unit</div>
                                    </div>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- User Identity Dropdown Pill -->
                    <div class="relative">
                        <button
                            type="button"
                            onclick="document.getElementById('topbar-user-menu').classList.toggle('hidden')"
                            class="flex items-center gap-2.5 pl-1.5 pr-2.5 py-1 rounded-xl hover:bg-slate-50 transition-colors text-left cursor-pointer"
                        >
                            <div class="w-9 h-9 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center text-xs font-extrabold shrink-0">
                                <?= htmlspecialchars($_initials) ?>
                            </div>
                            <div class="hidden sm:block leading-tight">
                                <div class="text-xs font-bold text-slate-900 capitalize"><?= $_loggedUser ?></div>
                                <div class="text-[11px] text-slate-400 font-medium"><?= $_loggedRole ?> &bull; leo-ops.ph</div>
                            </div>
                            <svg class="w-3.5 h-3.5 text-slate-400 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <div id="topbar-user-menu" class="hidden absolute right-0 mt-2 w-52 bg-white border border-slate-200/80 rounded-2xl shadow-xl p-2 z-50 text-xs">
                            <div class="px-3 py-2 border-b border-slate-100 mb-1">
                                <div class="font-bold text-slate-900 capitalize"><?= $_loggedUser ?></div>
                                <div class="text-[11px] text-slate-400">Role: <span class="text-red-600 font-semibold"><?= $_loggedRole ?></span></div>
                            </div>
                            <?php if (($_SESSION['role'] ?? '') === 'Owner'): ?>
                            <a href="index.php?view=users" class="flex items-center gap-2 px-3 py-2 rounded-xl text-slate-700 hover:bg-slate-50 font-medium smooth-tab-trigger">
                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                                <span>Manage Staff Accounts</span>
                            </a>
                            <?php endif; ?>
                            <a
                                href="index.php?logout=1"
                                onclick="return confirm('Sign out of Leo Rent-A-Car operations portal?');"
                                class="flex items-center gap-2 px-3 py-2 rounded-xl text-red-600 hover:bg-red-50 font-semibold"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>Sign Out</span>
                            </a>
                        </div>
                    </div>

                </div>
            </div>
        </header>

        <!-- Mobile Slide-Down Navigation Drawer -->
        <div id="mobile-sidebar-drawer" class="hidden lg:hidden bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-1">
            <div class="text-[11px] font-semibold text-slate-400 px-3 pb-1">Menu</div>
            <a href="index.php?view=bookings" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'bookings' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Bookings</a>
            <a href="index.php?view=vehicles" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'vehicles' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Vehicles</a>
            <a href="index.php?view=customers" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'customers' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Customers</a>
            <a href="index.php?view=drivers" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'drivers' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Drivers</a>
            <a href="index.php?view=maintenance" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'maintenance' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Maintenance</a>
            <?php if (($_SESSION['role'] ?? '') === 'Owner'): ?>
                <a href="index.php?view=users" class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'users' ? 'bg-red-50 text-red-600 font-semibold' : 'text-slate-600 hover:bg-slate-50 font-medium' ?>">Managers</a>
            <?php endif; ?>
            <div class="pt-2 border-t border-slate-100">
                <a href="index.php?logout=1" onclick="return confirm('Sign out of Leo Rent-A-Car operations portal?');" class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-xs text-red-600 font-semibold hover:bg-red-50">Logout</a>
            </div>
        </div>

        <!-- ===============================================================
             BODY GRID: Pinned Left Sidebar + Independently Scrollable Main
             =============================================================== -->
        <div class="flex-1 min-h-0 flex gap-6 items-stretch">

            <!-- Left Sidebar Navigation Card (Stays Visible While Scrolling) -->
            <aside class="hidden lg:flex lg:w-60 shrink-0 bg-white rounded-2xl p-4 border border-slate-200/60 shadow-2xs flex-col justify-between overflow-y-auto">
                <div class="space-y-6">
                    <!-- Menu Section -->
                    <div>
                        <div class="px-3.5 mb-2 text-xs font-medium text-slate-400">Menu</div>
                        <nav class="space-y-1">
                            <!-- Bookings -->
                            <a href="index.php?view=bookings"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'bookings' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'bookings' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                                </svg>
                                <span>Bookings</span>
                            </a>

                            <!-- Vehicles -->
                            <a href="index.php?view=vehicles"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'vehicles' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'vehicles' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M8 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM19 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M3 12l2-5.5A2 2 0 016.88 5.2h10.24a2 2 0 011.88 1.3L21 12v4a1 1 0 01-1 1h-1m-14 0H4a1 1 0 01-1-1v-4zm0 0h18" />
                                </svg>
                                <span>Vehicles</span>
                            </a>

                            <!-- Customers -->
                            <a href="index.php?view=customers"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'customers' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'customers' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span>Customers</span>
                            </a>

                            <!-- Drivers -->
                            <a href="index.php?view=drivers"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'drivers' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'drivers' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2" />
                                </svg>
                                <span>Drivers</span>
                            </a>

                            <!-- Maintenance -->
                            <a href="index.php?view=maintenance"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'maintenance' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'maintenance' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <span>Maintenance</span>
                            </a>
                        </nav>
                    </div>

                    <!-- General Section -->
                    <div>
                        <div class="px-3.5 mb-2 text-xs font-medium text-slate-400">General</div>
                        <nav class="space-y-1">
                            <?php if (($_SESSION['role'] ?? '') === 'Owner'): ?>
                            <a href="index.php?view=users"
                               class="nav-tab-link smooth-tab-trigger flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs <?= $currentView === 'users' ? 'bg-red-50 text-red-600 font-semibold shadow-2xs' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' ?>">
                                <svg class="w-4 h-4 shrink-0 <?= $currentView === 'users' ? 'text-red-600' : 'text-slate-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                                </svg>
                                <span>Managers</span>
                            </a>
                            <?php endif; ?>

                            <button
                                type="button"
                                onclick="document.getElementById('modal-fleet-help').classList.remove('hidden')"
                                class="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium transition-colors text-left cursor-pointer"
                            >
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>Help</span>
                            </button>

                            <a href="index.php?logout=1"
                               onclick="return confirm('Sign out of Leo Rent-A-Car operations portal?');"
                               class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-xs text-slate-600 hover:bg-red-50 hover:text-red-600 font-medium transition-colors">
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                                <span>Logout</span>
                            </a>
                        </nav>
                    </div>
                </div>

                <!-- Bottom Sidebar Quick Dispatch Card (Red-Branded) -->
                <div class="mt-6 bg-red-50/70 border border-red-100 rounded-2xl p-4">
                    <div class="text-sm font-bold text-slate-900">Quick Dispatch</div>
                    <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">
                        Check live schedules, suggested rates &amp; dispatch conflict-free trips.
                    </p>
                    <a
                        href="<?= $currentView === 'bookings' ? 'javascript:void(0)' : 'index.php?view=bookings&new=1' ?>"
                        <?= $currentView === 'bookings' ? 'onclick="openCreateBookingModal()"' : '' ?>
                        class="mt-3.5 block w-full py-2 px-3 text-center text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-xs transition-colors"
                    >
                        New Booking
                    </a>
                    <a
                        href="index.php?view=vehicles"
                        class="mt-2 block w-full py-2 px-3 text-center text-xs font-semibold text-slate-800 bg-white hover:bg-slate-50 border border-slate-200/70 rounded-xl transition-colors smooth-tab-trigger"
                    >
                        View Fleet
                    </a>
                </div>
            </aside>

            <!-- Scrollable Main Content Column -->
            <main id="main-scroll-container" class="flex-1 min-w-0 min-h-0 lg:overflow-y-auto lg:pr-1.5 pb-6">
                <div id="main-view-content" class="view-tab-enter">
