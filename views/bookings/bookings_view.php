<?php
use App\Bookings\BookingsService;

// Ensure session exists
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$bookingsService = new BookingsService();

$flashSuccess = '';
$flashError   = '';

// Check query string flash messages (PRG pattern)
if (!empty($_GET['msg'])) {
    $flashSuccess = match ($_GET['msg']) {
        'created'        => 'Booking created successfully.',
        'updated'        => 'Booking updated successfully.',
        'status_updated' => 'Booking status updated successfully.',
        'deleted'        => 'Booking record removed successfully.',
        'customer_added' => 'New customer registered successfully.',
        default          => ''
    };
}

// Handle incoming POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'create_booking') {
            $userId = (int)($_SESSION['user_id'] ?? 1);
            $bookingsService->createBooking($_POST, $userId);
            header('Location: index.php?view=bookings&msg=created');
            exit;
        }

        if ($action === 'update_booking') {
            $bookingId = (int)($_POST['booking_id'] ?? 0);
            $bookingsService->updateBooking($bookingId, $_POST);
            header('Location: index.php?view=bookings&msg=updated');
            exit;
        }

        if ($action === 'update_status') {
            $bookingId = (int)($_POST['booking_id'] ?? 0);
            $newStatus = trim($_POST['booking_status'] ?? '');
            $bookingsService->updateBookingStatus($bookingId, $newStatus);
            header('Location: index.php?view=bookings&msg=status_updated');
            exit;
        }

        if ($action === 'delete_booking') {
            $bookingId = (int)($_POST['booking_id'] ?? 0);
            $bookingsService->deleteBooking($bookingId);
            header('Location: index.php?view=bookings&msg=deleted');
            exit;
        }

        if ($action === 'quick_customer') {
            $bookingsService->createCustomer($_POST);
            header('Location: index.php?view=bookings&msg=customer_added');
            exit;
        }
    } catch (\Throwable $e) {
        $flashError = $e->getMessage();
    }
}

// Filters & Sorting
$selectedStatus = $_GET['status'] ?? 'all';
$selectedSort   = $_GET['sort'] ?? 'date_desc';
$viewMode       = $_GET['mode'] ?? 'grid';
$searchTerm     = trim($_GET['search'] ?? '');
$dateFrom       = trim($_GET['date_from'] ?? '');
$dateTo         = trim($_GET['date_to'] ?? '');
$currentPage    = max(1, (int)($_GET['page'] ?? 1));

$filterParams = [
    'status'    => $selectedStatus,
    'sort'      => $selectedSort,
    'search'    => $searchTerm,
    'date_from' => $dateFrom,
    'date_to'   => $dateTo,
];

// Data loading with graceful fallback
$stats = [
    'total_bookings'    => 0,
    'pending_count'     => 0,
    'confirmed_count'   => 0,
    'ongoing_count'     => 0,
    'completed_count'   => 0,
    'cancelled_count'   => 0,
    'formatted_revenue' => '₱0.00',
];
$allBookings = [];
$formData = [
    'customers' => [],
    'vehicles'  => [],
    'drivers'   => [],
];

try {
    $stats       = $bookingsService->getDashboardStats();
    $allBookings = $bookingsService->getBookings($filterParams);
    $formData    = $bookingsService->getFormData();
} catch (\Throwable $e) {
    $flashError = 'Database error: ' . $e->getMessage();
}

// Pagination
$perPage       = ($viewMode === 'table') ? 12 : 8;
$totalFiltered = count($allBookings);
$totalPages    = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset   = ($currentPage - 1) * $perPage;
$bookings = array_slice($allBookings, $offset, $perPage);
$showFrom = $totalFiltered > 0 ? $offset + 1 : 0;
$showTo   = min($offset + $perPage, $totalFiltered);

$buildBookingUrl = function (array $overrides = []) use ($selectedStatus, $selectedSort, $viewMode, $searchTerm, $dateFrom, $dateTo, $currentPage): string {
    $params = array_merge([
        'view'      => 'bookings',
        'status'    => $selectedStatus,
        'sort'      => $selectedSort,
        'mode'      => $viewMode,
        'search'    => $searchTerm,
        'date_from' => $dateFrom,
        'date_to'   => $dateTo,
        'page'      => $currentPage,
    ], $overrides);

    foreach (['status' => 'all', 'sort' => 'date_desc', 'mode' => 'grid', 'search' => '', 'date_from' => '', 'date_to' => '', 'page' => 1] as $k => $def) {
        if ($params[$k] === $def || $params[$k] === '') {
            unset($params[$k]);
        }
    }
    return 'index.php?' . http_build_query($params);
};

$hasDateFilter = ($dateFrom !== '' || $dateTo !== '');
$endedBookings = array_values(array_filter($allBookings, fn($item) => !empty($item['is_ended'])));
?>

<!-- Main Bookings View -->
<div class="space-y-5">

    <!-- Ended Bookings Notification Banner (Light Orange Alert) -->
    <?php if (!empty($endedBookings)): ?>
    <div id="ended-bookings-banner" class="p-4 bg-orange-50 border border-orange-300 text-orange-950 rounded-2xl shadow-2xs space-y-2.5">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-orange-100 text-orange-600 border border-orange-200 flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <div class="text-xs font-extrabold text-orange-900">
                        Booking End Time Reached &bull; Vehicle Return Due (<?= count($endedBookings) ?>)
                    </div>
                    <p class="text-[11px] text-orange-800 mt-0.5">
                        The following booking(s) have reached their End Date &amp; Time. The car must already be returned — please set the booking status to <strong>Completed</strong>.
                    </p>
                </div>
            </div>
        </div>
        <div class="flex flex-col gap-1.5 pl-10">
            <?php foreach ($endedBookings as $eb): ?>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-white/80 border border-orange-200/80 rounded-xl px-3 py-2 text-xs">
                <div class="min-w-0">
                    <span class="font-mono font-bold text-orange-900"><?= htmlspecialchars($eb['booking_reference']) ?></span>
                    <span class="text-orange-700 mx-1">&bull;</span>
                    <span class="font-semibold text-slate-900"><?= htmlspecialchars($eb['vehicle_make'] . ' ' . $eb['vehicle_model']) ?> [<?= htmlspecialchars($eb['vehicle_plate']) ?>]</span>
                    <span class="text-slate-500 text-[11px] ml-1">(Ended <?= htmlspecialchars($eb['end_date_fmt']) ?>)</span>
                </div>
                <form method="POST" action="index.php?view=bookings" class="shrink-0">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="booking_id" value="<?= (int)$eb['booking_id'] ?>">
                    <input type="hidden" name="booking_status" value="Completed">
                    <button type="submit" class="px-3 py-1 bg-orange-600 hover:bg-orange-700 text-white text-[11px] font-semibold rounded-lg shadow-2xs transition-colors cursor-pointer">
                        Mark Completed
                    </button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>
    <div id="ended-bookings-banner" class="hidden p-4 bg-orange-50 border border-orange-300 text-orange-950 rounded-2xl shadow-2xs space-y-2"></div>
    <?php endif; ?>

    <!-- Alert Notifications -->
    <?php if ($flashSuccess !== ''): ?>
    <div class="flex items-center justify-between p-3.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold rounded-2xl shadow-2xs">
        <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= htmlspecialchars($flashSuccess) ?></span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 text-base leading-none">&times;</button>
    </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
    <div class="flex items-center justify-between p-3.5 bg-red-50 border border-red-200 text-red-800 text-xs font-semibold rounded-2xl shadow-2xs">
        <div class="flex items-center gap-2">
            <svg class="w-4 h-4 text-red-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= htmlspecialchars($flashError) ?></span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-800 text-base leading-none">&times;</button>
    </div>
    <?php endif; ?>

    <!-- =====================================================================
         FILTER PILLS & SORT BAR (Sticky on Scroll)
         ===================================================================== -->
    <div class="sticky-filter-bar flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <?php
            $statusPills = [
                'all'       => 'All',
                'Ongoing'   => 'Ongoing',
                'Confirmed' => 'Confirmed',
                'Pending'   => 'Pending',
                'Completed' => 'Completed',
                'Cancelled' => 'Cancelled',
            ];
            foreach ($statusPills as $val => $label):
                $isActive = ($selectedStatus === $val);
            ?>
            <a
                href="<?= htmlspecialchars($buildBookingUrl(['status' => $val, 'page' => 1])) ?>"
                class="filter-pill-tab px-4 py-2 text-xs rounded-xl <?= $isActive
                    ? 'bg-red-50 text-red-600 border border-red-300 font-semibold shadow-2xs'
                    : 'bg-white text-slate-700 border border-slate-200/80 hover:border-slate-300 font-medium shadow-2xs' ?>"
            >
                <?= htmlspecialchars($label) ?>
            </a>
            <?php endforeach; ?>

            <!-- More Filters Toggle Pill -->
            <button
                type="button"
                onclick="document.getElementById('bookings-more-filters').classList.toggle('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 text-xs rounded-xl border transition-all cursor-pointer shadow-2xs <?= $hasDateFilter
                    ? 'bg-red-50/70 text-red-600 border-red-200 font-semibold'
                    : 'bg-white text-slate-700 border-slate-200/80 hover:border-slate-300 font-medium' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                </svg>
                <span>More Filters</span>
            </button>

            <?php if ($selectedStatus !== 'all' || $searchTerm !== '' || $hasDateFilter): ?>
            <a
                href="index.php?view=bookings<?= $viewMode !== 'grid' ? '&mode=' . urlencode($viewMode) : '' ?>"
                class="px-3 py-2 text-xs font-semibold text-red-600 hover:text-red-700 hover:bg-red-50 rounded-xl transition-colors"
            >
                Reset
            </a>
            <?php endif; ?>
        </div>

        <!-- Right: View Switcher + Sort Dropdown -->
        <div class="flex items-center gap-3 self-end sm:self-auto">
            <div class="inline-flex items-center bg-white border border-slate-200/80 rounded-xl p-0.5 shadow-2xs">
                <a
                    href="<?= htmlspecialchars($buildBookingUrl(['mode' => 'grid', 'page' => 1])) ?>"
                    title="Photo Cards View"
                    class="p-1.5 rounded-lg transition-colors <?= $viewMode === 'grid' ? 'bg-red-50 text-red-600' : 'text-slate-400 hover:text-slate-700' ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                    </svg>
                </a>
                <a
                    href="<?= htmlspecialchars($buildBookingUrl(['mode' => 'table', 'page' => 1])) ?>"
                    title="Table List View"
                    class="p-1.5 rounded-lg transition-colors <?= $viewMode === 'table' ? 'bg-red-50 text-red-600' : 'text-slate-400 hover:text-slate-700' ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </a>
            </div>

            <form method="GET" action="index.php" class="inline-flex items-center">
                <input type="hidden" name="view" value="bookings">
                <?php if ($selectedStatus !== 'all'): ?><input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus) ?>"><?php endif; ?>
                <?php if ($viewMode !== 'grid'): ?><input type="hidden" name="mode" value="<?= htmlspecialchars($viewMode) ?>"><?php endif; ?>
                <?php if ($searchTerm !== ''): ?><input type="hidden" name="search" value="<?= htmlspecialchars($searchTerm) ?>"><?php endif; ?>
                <?php if ($dateFrom !== ''): ?><input type="hidden" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>"><?php endif; ?>
                <?php if ($dateTo !== ''): ?><input type="hidden" name="date_to" value="<?= htmlspecialchars($dateTo) ?>"><?php endif; ?>

                <div class="inline-flex items-center">
                    <span class="text-xs text-slate-500 font-medium mr-1.5">Sort by</span>
                    <select
                        name="sort"
                        onchange="this.form.submit()"
                        class="text-xs font-semibold text-slate-800 bg-white border border-slate-200/80 rounded-xl px-3 py-2 shadow-2xs focus:outline-none focus:border-red-500 cursor-pointer"
                    >
                        <option value="date_desc" <?= $selectedSort === 'date_desc' ? 'selected' : '' ?>>Schedule (Latest)</option>
                        <option value="date_asc" <?= $selectedSort === 'date_asc' ? 'selected' : '' ?>>Schedule (Earliest)</option>
                        <option value="amount_desc" <?= $selectedSort === 'amount_desc' ? 'selected' : '' ?>>Amount (High - Low)</option>
                        <option value="amount_asc" <?= $selectedSort === 'amount_asc' ? 'selected' : '' ?>>Amount (Low - High)</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Collapsible Date Range & Operations KPI Summary Drawer -->
    <div id="bookings-more-filters" class="<?= $hasDateFilter ? '' : 'hidden' ?> bg-white border border-slate-200/70 rounded-2xl p-4 shadow-2xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <form method="GET" action="index.php" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="view" value="bookings">
                <?php if ($selectedStatus !== 'all'): ?><input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus) ?>"><?php endif; ?>
                <?php if ($viewMode !== 'grid'): ?><input type="hidden" name="mode" value="<?= htmlspecialchars($viewMode) ?>"><?php endif; ?>
                <?php if ($searchTerm !== ''): ?><input type="hidden" name="search" value="<?= htmlspecialchars($searchTerm) ?>"><?php endif; ?>

                <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-xl">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">From</span>
                    <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="text-xs bg-transparent text-slate-800 focus:outline-none">
                </div>
                <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-xl">
                    <span class="text-[11px] font-bold text-slate-400 uppercase">To</span>
                    <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="text-xs bg-transparent text-slate-800 focus:outline-none">
                </div>
                <button type="submit" class="px-3.5 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer">
                    Apply Dates
                </button>
                <button type="button" onclick="openQuickCustomerModal()" class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-xl transition-colors cursor-pointer">
                    + Quick Customer
                </button>
            </form>

            <!-- Summary Metrics -->
            <div class="flex items-center gap-2 flex-wrap text-[11px]">
                <span class="px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200/80 text-slate-600 font-medium">
                    Bookings: <strong class="text-slate-900"><?= (int)$stats['total_bookings'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200/70 text-emerald-700 font-medium">
                    Ongoing: <strong><?= (int)$stats['ongoing_count'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200/70 text-amber-800 font-medium">
                    Pending: <strong><?= (int)$stats['pending_count'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-red-50 border border-red-200/70 text-red-700 font-semibold">
                    Gross Value: <strong><?= htmlspecialchars($stats['formatted_revenue']) ?></strong>
                </span>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         BOOKINGS LISTING: PHOTO CARD GRID OR TABLE VIEW
         ===================================================================== -->
    <?php if (empty($bookings)): ?>
    <div class="bg-white border border-slate-200/70 rounded-2xl py-16 px-4 text-center shadow-2xs">
        <div class="w-12 h-12 mx-auto rounded-2xl bg-red-50 border border-red-100 text-red-600 flex items-center justify-center mb-3">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
            </svg>
        </div>
        <h3 class="text-sm font-bold text-slate-900">No Bookings Found</h3>
        <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
            No reservation records match the active search criteria or status filter.
        </p>
        <div class="mt-4 flex items-center justify-center gap-2">
            <?php if ($searchTerm !== '' || $selectedStatus !== 'all' || $hasDateFilter): ?>
            <a href="index.php?view=bookings" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                Clear Filters
            </a>
            <?php endif; ?>
            <button type="button" onclick="openCreateBookingModal()" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors cursor-pointer">
                + Add Booking
            </button>
        </div>
    </div>

    <?php elseif ($viewMode === 'grid'): ?>
    <!-- 4-COLUMN PHOTO CARD GRID (Matches Reference UI) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <?php foreach ($bookings as $b):
            $bJson   = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
            $isEnded = !empty($b['is_ended']);
            $statusPillClass = match ($b['booking_status']) {
                'Ongoing'   => 'bg-emerald-600/85 hover:bg-emerald-600 text-white',
                'Cancelled' => 'bg-red-600/85 hover:bg-red-600 text-white',
                'Pending'   => 'bg-amber-600/85 hover:bg-amber-600 text-white',
                default     => 'bg-black/45 hover:bg-black/65 text-white',
            };
            $cardContainerClass = $isEnded
                ? 'bg-orange-50 border-orange-300 ring-1 ring-orange-200'
                : 'bg-white border-slate-200/60';
        ?>
        <div
            class="booking-card-tile rounded-2xl p-3 border shadow-2xs hover:shadow-md transition-all group flex flex-col <?= $cardContainerClass ?>"
            data-booking-id="<?= (int)$b['booking_id'] ?>"
            data-end-date="<?= htmlspecialchars($b['end_date']) ?>"
            data-booking-status="<?= htmlspecialchars($b['booking_status']) ?>"
            data-booking-ref="<?= htmlspecialchars($b['booking_reference']) ?>"
            data-vehicle-label="<?= htmlspecialchars($b['vehicle_make'] . ' ' . $b['vehicle_model'] . ' [' . $b['vehicle_plate'] . ']') ?>"
        >

            <!-- Booked Car Photograph Header -->
            <div class="relative h-44 w-full rounded-xl overflow-hidden bg-slate-100">
                <img
                    src="<?= htmlspecialchars($b['vehicle_image']) ?>"
                    alt="<?= htmlspecialchars($b['vehicle_name']) ?>"
                    onclick="viewBookingDetails(<?= $bJson ?>)"
                    class="w-full h-full object-cover car-card-photo cursor-pointer"
                    onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                >

                <!-- Top-Right Circular Diagonal Arrow Button -->
                <button
                    type="button"
                    onclick="viewBookingDetails(<?= $bJson ?>)"
                    title="View Booking Voucher"
                    class="w-8 h-8 rounded-full bg-black/30 hover:bg-red-600 backdrop-blur-xs text-white flex items-center justify-center absolute top-2.5 right-2.5 transition-colors cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16" />
                    </svg>
                </button>

                <!-- Bottom-Left Frosted Status Pill (Click to Quick-Change Status) -->
                <button
                    type="button"
                    onclick="promptStatusChange(<?= (int)$b['booking_id'] ?>, '<?= htmlspecialchars($b['booking_status']) ?>', '<?= htmlspecialchars($b['booking_reference'], ENT_QUOTES) ?>')"
                    title="Click to change booking status"
                    class="absolute bottom-2.5 left-2.5 px-3 py-1 rounded-full text-[11px] font-semibold backdrop-blur-md transition-colors cursor-pointer <?= $statusPillClass ?>"
                >
                    <?= htmlspecialchars($b['booking_status']) ?>
                </button>
            </div>

            <!-- Card Body -->
            <div class="pt-3 px-1 flex-1 flex flex-col justify-between">
                <div>
                    <!-- Vehicle Title -->
                    <div class="flex items-center justify-between gap-1.5">
                        <h3
                            onclick="viewBookingDetails(<?= $bJson ?>)"
                            class="text-sm font-bold text-slate-900 group-hover:text-red-600 transition-colors truncate cursor-pointer"
                            title="<?= htmlspecialchars($b['vehicle_name']) ?>"
                        >
                            <?= htmlspecialchars($b['vehicle_make'] . ' ' . $b['vehicle_model']) ?>
                        </h3>
                        <span class="text-[10px] font-mono font-semibold text-slate-400 shrink-0"><?= htmlspecialchars($b['vehicle_plate']) ?></span>
                    </div>

                    <!-- Destination & Customer Location Pin Row -->
                    <div class="flex items-center gap-1.5 text-xs text-slate-400 font-medium mt-1 truncate" title="<?= htmlspecialchars($b['destination'] . ' • ' . $b['customer_name']) ?>">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span class="truncate"><?= htmlspecialchars($b['destination']) ?> &bull; <?= htmlspecialchars($b['customer_name']) ?></span>
                    </div>

                    <!-- 3 Spec Pills (Pax | Duration | Start Date mm/dd/yyyy) -->
                    <div class="grid grid-cols-3 gap-1.5 my-3">
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= (int)$b['number_of_passengers'] ?> Pax
                        </div>
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= htmlspecialchars($b['duration_text']) ?>
                        </div>
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= date('m/d/Y', strtotime($b['start_date'])) ?>
                        </div>
                    </div>

                    <?php if ($isEnded): ?>
                    <div class="booking-ended-notice mb-2.5 p-2 rounded-xl bg-orange-100/90 border border-orange-200 flex items-center justify-between gap-2">
                        <span class="text-[10px] font-bold text-orange-900 leading-tight">Ended &bull; Return car &amp; complete</span>
                        <form method="POST" action="index.php?view=bookings" class="shrink-0">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                            <input type="hidden" name="booking_status" value="Completed">
                            <button type="submit" class="px-2 py-1 bg-orange-600 hover:bg-orange-700 text-white text-[10px] font-semibold rounded-lg cursor-pointer">
                                Complete
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Bottom Row: Bold Amount + Quick Actions & Type Tag -->
                <div class="flex items-center justify-between gap-2 pt-0.5">
                    <span class="text-base font-extrabold text-slate-900 tracking-tight">
                        <?= htmlspecialchars($b['formatted_amount']) ?>
                    </span>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            onclick="openEditBookingModal(<?= $bJson ?>)"
                            title="Edit Booking"
                            class="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            onclick="openDeleteBookingModal(<?= (int)$b['booking_id'] ?>, '<?= htmlspecialchars($b['booking_reference'], ENT_QUOTES) ?>')"
                            title="Delete Booking"
                            class="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </button>
                        <span class="px-2.5 py-1 text-[10px] font-semibold bg-slate-100 text-slate-700 rounded-lg">
                            <?= htmlspecialchars($b['vehicle_type']) ?>
                        </span>
                    </div>
                </div>
            </div>

        </div>
        <?php endforeach; ?>
    </div>

    <?php else: ?>
    <!-- TABLE VIEW (With Car Photo Thumbnails) -->
    <div class="bg-white border border-slate-200/70 rounded-2xl shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500">
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Ref #</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Customer</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Vehicle Assigned</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Destination &amp; Pax</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Schedule</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Amount</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Status</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($bookings as $b):
                        $bJson = htmlspecialchars(json_encode($b), ENT_QUOTES, 'UTF-8');
                        $isEnded = !empty($b['is_ended']);
                    ?>
                    <tr class="transition-colors <?= $isEnded ? 'bg-orange-50/90 hover:bg-orange-100/70' : 'hover:bg-slate-50/80' ?>">
                        <td class="py-3 px-4 whitespace-nowrap">
                            <span class="font-mono font-semibold text-slate-800 bg-slate-100 px-2 py-0.5 rounded-md">
                                <?= htmlspecialchars($b['booking_reference']) ?>
                            </span>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-bold text-slate-900 flex items-center gap-1.5">
                                <span><?= htmlspecialchars($b['customer_name']) ?></span>
                                <?php if (!empty($b['customer_is_vip'])): ?>
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200/80 rounded-md">VIP</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                                <?= htmlspecialchars($b['customer_phone'] ?? '-') ?>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-2.5">
                                <img
                                    src="<?= htmlspecialchars($b['vehicle_image']) ?>"
                                    alt="<?= htmlspecialchars($b['vehicle_name']) ?>"
                                    class="w-12 h-9 rounded-lg object-cover border border-slate-200/80 shrink-0"
                                    onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                                >
                                <div>
                                    <div class="font-semibold text-slate-800"><?= htmlspecialchars($b['vehicle_make'] . ' ' . $b['vehicle_model']) ?></div>
                                    <div class="text-[11px] text-slate-400 font-mono"><?= htmlspecialchars($b['vehicle_plate']) ?> &bull; <?= !empty($b['driver_id']) ? htmlspecialchars($b['driver_name']) : 'Self-Drive' ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-medium text-slate-800 max-w-[180px] truncate" title="<?= htmlspecialchars($b['destination']) ?>">
                                <?= htmlspecialchars($b['destination']) ?>
                            </div>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                <?= (int)$b['number_of_passengers'] ?> Pax
                            </div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <div class="text-slate-800 font-medium"><?= date('m/d/Y h:i A', strtotime($b['start_date'])) ?></div>
                            <div class="text-[11px] text-slate-400">to <?= date('m/d/Y h:i A', strtotime($b['end_date'])) ?> &bull; <?= htmlspecialchars($b['duration_text']) ?></div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap font-bold text-slate-900">
                            <?= htmlspecialchars($b['formatted_amount']) ?>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <button
                                type="button"
                                onclick="promptStatusChange(<?= (int)$b['booking_id'] ?>, '<?= htmlspecialchars($b['booking_status']) ?>', '<?= htmlspecialchars($b['booking_reference'], ENT_QUOTES) ?>')"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold border rounded-full cursor-pointer <?= $b['status_badge']['bg'] ?> <?= $b['status_badge']['text'] ?> <?= $b['status_badge']['border'] ?>"
                            >
                                <span class="w-1.5 h-1.5 rounded-full <?= $b['status_badge']['dot'] ?>"></span>
                                <span><?= htmlspecialchars($b['booking_status']) ?></span>
                            </button>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" onclick="viewBookingDetails(<?= $bJson ?>)" class="p-1.5 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg></button>
                                <button type="button" onclick="openEditBookingModal(<?= $bJson ?>)" class="p-1.5 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg></button>
                                <button type="button" onclick="openDeleteBookingModal(<?= (int)$b['booking_id'] ?>, '<?= htmlspecialchars($b['booking_reference'], ENT_QUOTES) ?>')" class="p-1.5 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- =====================================================================
         PAGINATION & FOOTER BAR (Matching Reference UI Bottom Bar)
         ===================================================================== -->
    <?php if ($totalFiltered > 0): ?>
    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
        <div class="text-xs font-medium text-slate-600">
            Showing <strong class="text-slate-900"><?= $showFrom ?> - <?= $showTo ?></strong> of <strong class="text-slate-900"><?= $totalFiltered ?></strong> bookings
        </div>

        <div class="flex items-center gap-1.5">
            <a
                href="<?= $currentPage > 1 ? htmlspecialchars($buildBookingUrl(['page' => $currentPage - 1])) : 'javascript:void(0)' ?>"
                class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs transition-colors <?= $currentPage > 1 ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            </a>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a
                    href="<?= htmlspecialchars($buildBookingUrl(['page' => $p])) ?>"
                    class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-semibold transition-colors <?= $p === $currentPage
                        ? 'bg-red-600 text-white shadow-xs'
                        : 'bg-white border border-slate-200/80 text-slate-700 hover:border-slate-300' ?>"
                >
                    <?= $p ?>
                </a>
            <?php endfor; ?>

            <a
                href="<?= $currentPage < $totalPages ? htmlspecialchars($buildBookingUrl(['page' => $currentPage + 1])) : 'javascript:void(0)' ?>"
                class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs transition-colors <?= $currentPage < $totalPages ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
            </a>
        </div>
    </div>
    <?php endif; ?>

</div>


<!-- =========================================================================
     MODALS SECTION (Strict Sharp 4px-6px Border Radius Architecture)
     ========================================================================= -->

<!-- 1. CREATE BOOKING MODAL -->
<div id="modal-create-booking" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-3xl w-full max-h-[90vh] flex flex-col my-auto overflow-hidden">

        <!-- Modal Header -->
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-red-50 text-red-600 rounded-xl flex items-center justify-center border border-red-100/80">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 tracking-tight">Create Fleet Reservation</h3>
                    <p class="text-[11px] text-slate-500">Schedule vehicle dispatch and customer booking</p>
                </div>
            </div>
            <button type="button" onclick="closeCreateBookingModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg font-bold transition-colors">&times;</button>
        </div>

        <!-- Modal Form Body -->
        <form method="POST" action="index.php?view=bookings" class="flex-1 overflow-y-auto p-6 space-y-4" id="form-create-booking">
            <input type="hidden" name="action" value="create_booking">

            <!-- Personalized Customer Selection (Full Width) -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-800">
                        Customer <span class="text-red-500">*</span>
                    </label>
                    <button type="button" onclick="openQuickCustomerModal()" class="text-[11px] font-bold text-red-600 hover:text-red-700 underline">
                        + New Customer
                    </button>
                </div>

                <!-- Hidden Input holding the selected customer ID -->
                <input type="hidden" id="create_customer_id" name="customer_id" required value="">

                <!-- Empty State Prompt -->
                <div id="create_customer_empty_state" class="border border-dashed border-slate-200 rounded-xl p-4 bg-slate-50/70 hover:bg-slate-100/80 transition-colors cursor-pointer" onclick="openCustomerPickerModal('create')">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3.5">
                            <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-slate-400 shadow-2xs">
                                <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-800">No Customer Selected</div>
                                <div class="text-[11px] text-slate-500">Click to search directory by name, mobile, or email</div>
                            </div>
                        </div>
                        <button type="button" onclick="event.stopPropagation(); openCustomerPickerModal('create');" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg shadow-2xs transition-colors">
                            <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <span>Search Customer</span>
                        </button>
                    </div>
                </div>

                <!-- Personalized Selected Customer Card -->
                <div id="create_customer_selected_card" class="hidden border border-slate-200 bg-slate-50/80 rounded-xl p-4 flex items-center justify-between shadow-2xs">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-red-50 text-red-600 border border-red-100/80 flex items-center justify-center font-bold text-sm shadow-2xs" id="create_cust_avatar">
                            --
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-xs text-slate-900" id="create_cust_name"></span>
                                <span id="create_cust_vip_badge"></span>
                            </div>
                            <div class="text-[11px] text-slate-500 flex items-center gap-2 mt-0.5">
                                <span class="font-mono text-slate-700 font-semibold" id="create_cust_phone"></span>
                                <span class="text-slate-300">&bull;</span>
                                <span id="create_cust_email" class="text-slate-500"></span>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="openCustomerPickerModal('create')" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg shadow-2xs transition-colors">
                            Change
                        </button>
                        <button type="button" onclick="clearCustomerSelection('create')" class="p-1.5 text-slate-400 hover:text-red-500 rounded-lg transition-colors" title="Clear selection">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Personalized Assigned Vehicle (Full Width - No Squishing!) -->
            <div>
                <label class="block text-xs font-bold text-slate-800 mb-1.5">
                    Assigned Vehicle <span class="text-red-500">*</span>
                </label>

                <!-- Hidden Input holding the selected vehicle ID -->
                <input type="hidden" id="create_vehicle_id" name="vehicle_id" required value="">

                <!-- Empty State Prompt -->
                <div id="create_vehicle_empty_state" class="border border-dashed border-slate-200 rounded-xl p-4 bg-slate-50/70 hover:bg-slate-100/80 transition-colors cursor-pointer" onclick="openVehiclePickerModal('create')">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3.5">
                            <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-slate-400 shadow-2xs">
                                <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-800">No Vehicle Assigned</div>
                                <div class="text-[11px] text-slate-500">Click to choose an available fleet unit</div>
                            </div>
                        </div>
                        <button type="button" onclick="event.stopPropagation(); openVehiclePickerModal('create');" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg shadow-2xs transition-colors">
                            <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <span>Search Vehicle</span>
                        </button>
                    </div>
                </div>

                <!-- Personalized Selected Vehicle Card -->
                <div id="create_vehicle_selected_card" class="hidden border border-slate-200 bg-slate-50/80 rounded-xl p-3.5 flex items-center justify-between shadow-2xs">
                    <div class="flex items-center gap-3.5">
                        <img
                            id="create_veh_photo"
                            src="assets/images/cars/fortuner.jpg"
                            alt="Selected Vehicle"
                            class="w-16 h-12 rounded-xl object-cover border border-slate-200 bg-white shrink-0"
                        >
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-xs text-slate-900" id="create_veh_name"></span>
                                <span class="font-mono font-semibold text-[11px] bg-white border border-slate-200 px-2 py-0.5 rounded-md text-slate-700" id="create_veh_plate"></span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-2 flex-wrap">
                                <span id="create_veh_type"></span> &bull;
                                Max: <strong class="text-slate-700" id="create_veh_capacity"></strong> Pax &bull;
                                <span class="text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-2 py-0.5 rounded-md font-semibold text-[10px]" id="create_veh_status">Available</span>
                            </div>
                            <div id="create_veh_rate_note" class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-red-50 border border-red-100 text-[10px] font-semibold text-red-700"></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="openVehiclePickerModal('create')" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg shadow-2xs transition-colors">
                            Change
                        </button>
                        <button type="button" onclick="clearVehicleSelection('create')" class="p-1.5 text-slate-400 hover:text-red-500 rounded-lg transition-colors" title="Clear selection">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>

                <p id="vehicle_capacity_hint" class="text-[11px] text-slate-400 mt-1.5 font-medium"></p>
                <div id="create_schedule_status_box" class="hidden mt-2"></div>
            </div>

            <!-- Driver & Destination (2-Column Grid) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="create_driver_id" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Assigned Chauffeur / Driver
                    </label>
                    <select
                        id="create_driver_id"
                        name="driver_id"
                        class="w-full px-3.5 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                        <option value="">Self-Drive (No Staff Driver)</option>
                        <?php foreach ($formData['drivers'] as $d): ?>
                            <option value="<?= $d['driver_id'] ?>">
                                <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?> (<?= htmlspecialchars($d['phone_number']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="create_destination" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Trip Destination / Itinerary <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="create_destination"
                        name="destination"
                        required
                        placeholder="e.g. Baguio City Heritage Tour"
                        class="w-full px-3.5 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                </div>
            </div>

            <!-- Passengers & Dates (12-Column Grid: 2 / 5 / 5) -->
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                <div class="sm:col-span-2">
                    <label for="create_passengers" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Pax <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="number"
                        id="create_passengers"
                        name="number_of_passengers"
                        value="1"
                        min="1"
                        max="20"
                        required
                        class="w-full px-3 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                </div>

                <div class="sm:col-span-5">
                    <label for="create_start_date_date_display" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Start Date &amp; Time <span class="text-red-500">*</span>
                    </label>
                    <input type="hidden" id="create_start_date" name="start_date" required>
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <input
                                type="text"
                                id="create_start_date_date_display"
                                placeholder="mm/dd/yyyy"
                                maxlength="10"
                                required
                                oninput="formatMmDdYyyyInput(this); syncHiddenFromDisplay('create_start_date', 'create');"
                                onblur="syncDisplayFromHidden('create_start_date');"
                                class="w-full pl-3 pr-8 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                            >
                            <button
                                type="button"
                                onclick="openBookingDatePicker('create_start_date', 'create', this)"
                                title="Pick date"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-red-600 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </button>
                        </div>
                        <input
                            type="time"
                            id="create_start_date_time_display"
                            required
                            onchange="syncHiddenFromDisplay('create_start_date', 'create');"
                            class="w-28 shrink-0 px-2 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>

                <div class="sm:col-span-5">
                    <label for="create_end_date_date_display" class="block text-xs font-bold text-slate-800 mb-1.5">
                        End Date &amp; Time <span class="text-red-500">*</span>
                    </label>
                    <input type="hidden" id="create_end_date" name="end_date" required>
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <input
                                type="text"
                                id="create_end_date_date_display"
                                placeholder="mm/dd/yyyy"
                                maxlength="10"
                                required
                                oninput="formatMmDdYyyyInput(this); syncHiddenFromDisplay('create_end_date', 'create');"
                                onblur="syncDisplayFromHidden('create_end_date');"
                                class="w-full pl-3 pr-8 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                            >
                            <button
                                type="button"
                                onclick="openBookingDatePicker('create_end_date', 'create', this)"
                                title="Pick date"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-red-600 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </button>
                        </div>
                        <input
                            type="time"
                            id="create_end_date_time_display"
                            required
                            onchange="syncHiddenFromDisplay('create_end_date', 'create');"
                            class="w-28 shrink-0 px-2 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>
            </div>

            <div id="create_duration_hint" class="text-[11px] font-semibold text-slate-500"></div>

            <!-- Booking Amount & Status (Generous 1:2 Column Split) -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
                <div>
                    <label for="create_amount" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Total Amount (PHP ₱) <span class="text-red-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center font-bold text-slate-400 text-xs">₱</span>
                        <input
                            type="number"
                            id="create_amount"
                            name="booking_amount"
                            step="0.01"
                            min="0"
                            placeholder="0.00"
                            required
                            class="w-full pl-8 pr-3.5 py-2.5 text-xs font-bold text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-800 mb-1.5">
                        Initial Booking Status <span class="text-red-500">*</span>
                    </label>
                    <div class="grid grid-cols-3 gap-2.5">
                        <!-- Confirmed Radio Card -->
                        <label class="flex items-center gap-2.5 p-2.5 border-2 border-blue-400 bg-blue-50/60 rounded-xl cursor-pointer transition-all status-radio-card" id="label-create-status-Confirmed" onclick="selectStatusRadio('create', 'Confirmed')">
                            <input type="radio" name="booking_status" value="Confirmed" checked class="text-blue-600 focus:ring-blue-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-blue-700">Confirmed</span>
                                <span class="block text-[10px] text-slate-500 truncate">Fleet reserved</span>
                            </div>
                        </label>

                        <!-- Pending Radio Card -->
                        <label class="flex items-center gap-2.5 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-create-status-Pending" onclick="selectStatusRadio('create', 'Pending')">
                            <input type="radio" name="booking_status" value="Pending" class="text-amber-600 focus:ring-amber-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Pending</span>
                                <span class="block text-[10px] text-slate-400 truncate">Unconfirmed</span>
                            </div>
                        </label>

                        <!-- Ongoing Radio Card -->
                        <label class="flex items-center gap-2.5 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-create-status-Ongoing" onclick="selectStatusRadio('create', 'Ongoing')">
                            <input type="radio" name="booking_status" value="Ongoing" class="text-emerald-600 focus:ring-emerald-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Ongoing</span>
                                <span class="block text-[10px] text-slate-400 truncate">Immediate</span>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Custom Reference (Optional) -->
            <div>
                <label for="create_reference" class="block text-xs font-bold text-slate-800 mb-1.5">
                    Booking Reference <span class="text-[10px] font-normal text-slate-400">(leave blank to auto-generate LR-YYYYMM-XXX)</span>
                </label>
                <input
                    type="text"
                    id="create_reference"
                    name="booking_reference"
                    placeholder="e.g. LR-202611-999"
                    class="w-full px-3.5 py-2 text-xs font-mono font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                >
            </div>

            <!-- Modal Footer Buttons -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button
                    type="button"
                    onclick="closeCreateBookingModal()"
                    class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    id="create_booking_submit_btn"
                    class="px-5 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 active:bg-red-800 rounded-lg shadow-sm transition-colors cursor-pointer"
                >
                    Confirm &amp; Save Booking
                </button>
            </div>

        </form>

    </div>
</div>


<!-- 2. QUICK ADD CUSTOMER MODAL -->
<div id="modal-quick-customer" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-md w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Quick Register Customer</h3>
                    <p class="text-[11px] text-slate-500">Add a client profile to directory</p>
                </div>
            </div>
            <button type="button" onclick="closeQuickCustomerModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg font-bold transition-colors">&times;</button>
        </div>

        <form method="POST" action="index.php?view=bookings" class="p-6 space-y-4">
            <input type="hidden" name="action" value="quick_customer">

            <div class="grid grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">First Name *</label>
                    <input type="text" name="first_name" required placeholder="e.g. Juan" class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Last Name *</label>
                    <input type="text" name="last_name" required placeholder="e.g. Dela Cruz" class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Mobile / Phone Number *</label>
                <input type="text" name="phone_number" required placeholder="e.g. 09171234567" class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address</label>
                <input type="email" name="email" placeholder="client@example.com" class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Address / Residence</label>
                <input type="text" name="address" placeholder="e.g. Quezon City, Metro Manila" class="w-full px-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all">
            </div>

            <div class="flex items-center gap-4 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_vip" value="1" class="rounded text-red-600 focus:ring-red-500">
                    <span>Mark as VIP Account</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_returning" value="1" class="rounded text-red-600 focus:ring-red-500">
                    <span>Returning Customer</span>
                </label>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button type="button" onclick="closeQuickCustomerModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition-colors">
                    Save Customer
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 3. VIEW BOOKING DETAILS MODAL (VOUCHER STYLE) -->
<div id="modal-view-booking" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-xl w-full my-auto overflow-hidden" id="booking-voucher-printable">

        <!-- Voucher Hero Car Banner -->
        <div class="relative h-44 w-full bg-slate-100">
            <img id="view-booking-car-photo" src="assets/images/cars/fortuner.jpg" alt="Booked Vehicle" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/20 to-transparent"></div>
            <button
                type="button"
                onclick="closeViewBookingModal()"
                class="w-8 h-8 rounded-full bg-black/40 hover:bg-black/65 text-white flex items-center justify-center absolute top-3 right-3 text-lg leading-none cursor-pointer no-print"
            >&times;</button>
            <div class="absolute bottom-3.5 left-5 right-5 flex items-end justify-between gap-2 text-white">
                <div>
                    <div class="text-[10px] uppercase font-bold tracking-wider text-red-300">Leo Rent-A-Car Booking Voucher</div>
                    <div class="text-lg font-extrabold font-mono leading-tight" id="view-ref">LR-XXXXXX</div>
                </div>
                <div id="view-status-badge"></div>
            </div>
        </div>

        <!-- Voucher Body -->
        <div class="p-6 space-y-4 text-xs">

            <!-- Customer & Vehicle Grid -->
            <div class="grid grid-cols-2 gap-4 pb-4 border-b border-slate-100">
                <div class="bg-slate-50/80 p-3.5 rounded-xl border border-slate-100">
                    <span class="text-[10px] uppercase font-bold text-slate-400">Renter / Customer</span>
                    <div class="font-bold text-slate-900 text-sm mt-0.5" id="view-customer"></div>
                    <div class="text-slate-500 mt-0.5" id="view-customer-phone"></div>
                    <div class="text-slate-400 text-[11px]" id="view-customer-email"></div>
                </div>

                <div class="bg-slate-50/80 p-3.5 rounded-xl border border-slate-100">
                    <span class="text-[10px] uppercase font-bold text-slate-400">Assigned Vehicle</span>
                    <div class="font-bold text-slate-900 text-sm mt-0.5" id="view-vehicle"></div>
                    <div class="font-mono text-slate-600 mt-0.5" id="view-vehicle-plate"></div>
                    <div class="text-slate-400 text-[11px]" id="view-vehicle-meta"></div>
                </div>
            </div>

            <!-- Itinerary Details -->
            <div class="space-y-3 pb-4 border-b border-slate-100">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Destination &amp; Route</span>
                    <div class="font-bold text-slate-800 text-xs mt-0.5" id="view-destination"></div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400">Start Date &amp; Time</span>
                        <div class="font-medium text-slate-800 mt-0.5" id="view-start"></div>
                    </div>
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400">End Date &amp; Time</span>
                        <div class="font-medium text-slate-800 mt-0.5" id="view-end"></div>
                    </div>
                </div>

                <div class="flex items-center gap-6 pt-1">
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400">Rental Duration</span>
                        <div class="font-bold text-slate-800" id="view-duration"></div>
                    </div>
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400">Passenger Count</span>
                        <div class="font-bold text-slate-800" id="view-passengers"></div>
                    </div>
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400">Chauffeur / Driver</span>
                        <div class="font-bold text-slate-800" id="view-driver"></div>
                    </div>
                </div>
            </div>

            <!-- Financials & Audit -->
            <div class="flex items-center justify-between p-4 bg-slate-50 border border-slate-200/80 rounded-xl">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Total Booking Amount</span>
                    <div class="text-lg font-bold text-red-600" id="view-amount">₱ 0.00</div>
                </div>
                <div class="text-right text-[11px] text-slate-500">
                    <div>Created by: <strong id="view-creator" class="text-slate-700"></strong></div>
                    <div id="view-created-at" class="text-[10px] text-slate-400"></div>
                </div>
            </div>

        </div>

        <!-- Voucher Actions -->
        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between no-print">
            <button
                type="button"
                onclick="window.print()"
                class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg shadow-2xs flex items-center gap-1.5 transition-colors"
            >
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                <span>Print Voucher</span>
            </button>

            <button
                type="button"
                onclick="closeViewBookingModal()"
                class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg transition-colors"
            >
                Close
            </button>
        </div>

    </div>
</div>


<!-- 4. EDIT BOOKING MODAL -->
<div id="modal-edit-booking" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-3xl w-full max-h-[90vh] flex flex-col my-auto overflow-hidden">

        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center border border-blue-100/80">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Edit Booking <span id="edit-ref-display" class="font-mono text-red-600 font-semibold"></span></h3>
                    <p class="text-[11px] text-slate-500">Update reservation, schedule, vehicle or pricing</p>
                </div>
            </div>
            <button type="button" onclick="closeEditBookingModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg font-bold transition-colors">&times;</button>
        </div>

        <form method="POST" action="index.php?view=bookings" class="flex-1 overflow-y-auto p-6 space-y-4" id="form-edit-booking">
            <input type="hidden" name="action" value="update_booking">
            <input type="hidden" name="booking_id" id="edit_booking_id" value="">

            <!-- Personalized Customer Selection (Full Width) -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-800">
                        Customer <span class="text-red-500">*</span>
                    </label>
                    <button type="button" onclick="openQuickCustomerModal()" class="text-[11px] font-bold text-red-600 hover:text-red-700 underline">
                        + New Customer
                    </button>
                </div>

                <!-- Hidden Input holding the selected customer ID -->
                <input type="hidden" id="edit_customer_id" name="customer_id" required value="">

                <!-- Empty State Prompt -->
                <div id="edit_customer_empty_state" class="border border-dashed border-slate-200 rounded-xl p-4 bg-slate-50/70 hover:bg-slate-100/80 transition-colors cursor-pointer" onclick="openCustomerPickerModal('edit')">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3.5">
                            <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-slate-400 shadow-2xs">
                                <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-800">No Customer Selected</div>
                                <div class="text-[11px] text-slate-500">Click to search directory by name, mobile, or email</div>
                            </div>
                        </div>
                        <button type="button" onclick="event.stopPropagation(); openCustomerPickerModal('edit');" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg shadow-2xs transition-colors">
                            <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <span>Search Customer</span>
                        </button>
                    </div>
                </div>

                <!-- Personalized Selected Customer Card -->
                <div id="edit_customer_selected_card" class="hidden border border-slate-200 bg-slate-50/80 rounded-xl p-4 flex items-center justify-between shadow-2xs">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-red-50 text-red-600 border border-red-100/80 flex items-center justify-center font-bold text-sm shadow-2xs" id="edit_cust_avatar">
                            --
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-xs text-slate-900" id="edit_cust_name"></span>
                                <span id="edit_cust_vip_badge"></span>
                            </div>
                            <div class="text-[11px] text-slate-500 flex items-center gap-2 mt-0.5">
                                <span class="font-mono text-slate-700 font-semibold" id="edit_cust_phone"></span>
                                <span class="text-slate-300">&bull;</span>
                                <span id="edit_cust_email" class="text-slate-500"></span>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="openCustomerPickerModal('edit')" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg shadow-2xs transition-colors">
                            Change
                        </button>
                    </div>
                </div>
            </div>

            <!-- Personalized Assigned Vehicle (Full Width - No Squishing!) -->
            <div>
                <label class="block text-xs font-bold text-slate-800 mb-1.5">
                    Assigned Vehicle <span class="text-red-500">*</span>
                </label>

                <!-- Hidden Input holding the selected vehicle ID -->
                <input type="hidden" id="edit_vehicle_id" name="vehicle_id" required value="">

                <!-- Empty State Prompt -->
                <div id="edit_vehicle_empty_state" class="border border-dashed border-slate-200 rounded-xl p-4 bg-slate-50/70 hover:bg-slate-100/80 transition-colors cursor-pointer" onclick="openVehiclePickerModal('edit')">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3.5">
                            <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-slate-400 shadow-2xs">
                                <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-800">No Vehicle Assigned</div>
                                <div class="text-[11px] text-slate-500">Click to choose a fleet unit</div>
                            </div>
                        </div>
                        <button type="button" onclick="event.stopPropagation(); openVehiclePickerModal('edit');" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg shadow-2xs transition-colors">
                            <svg class="w-3.5 h-3.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <span>Search Vehicle</span>
                        </button>
                    </div>
                </div>

                <!-- Personalized Selected Vehicle Card -->
                <div id="edit_vehicle_selected_card" class="hidden border border-slate-200 bg-slate-50/80 rounded-xl p-3.5 flex items-center justify-between shadow-2xs">
                    <div class="flex items-center gap-3.5">
                        <img
                            id="edit_veh_photo"
                            src="assets/images/cars/fortuner.jpg"
                            alt="Selected Vehicle"
                            class="w-16 h-12 rounded-xl object-cover border border-slate-200 bg-white shrink-0"
                        >
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-xs text-slate-900" id="edit_veh_name"></span>
                                <span class="font-mono font-semibold text-[11px] bg-white border border-slate-200 px-2 py-0.5 rounded-md text-slate-700" id="edit_veh_plate"></span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-2 flex-wrap">
                                <span id="edit_veh_type"></span> &bull;
                                Max: <strong class="text-slate-700" id="edit_veh_capacity"></strong> Pax &bull;
                                <span class="text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-2 py-0.5 rounded-md font-semibold text-[10px]" id="edit_veh_status">Assigned</span>
                            </div>
                            <div id="edit_veh_rate_note" class="mt-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-red-50 border border-red-100 text-[10px] font-semibold text-red-700"></div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="openVehiclePickerModal('edit')" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg shadow-2xs transition-colors">
                            Change
                        </button>
                    </div>
                </div>

                <p id="edit_vehicle_capacity_hint" class="text-[11px] text-slate-400 mt-1.5 font-medium"></p>
                <div id="edit_schedule_status_box" class="hidden mt-2"></div>
            </div>

            <!-- Driver & Destination (2-Column Grid) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="edit_driver_id" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Assigned Chauffeur / Driver
                    </label>
                    <select
                        id="edit_driver_id"
                        name="driver_id"
                        class="w-full px-3.5 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                        <option value="">Self-Drive (No Staff Driver)</option>
                        <?php foreach ($formData['drivers'] as $d): ?>
                            <option value="<?= $d['driver_id'] ?>">
                                <?= htmlspecialchars($d['first_name'] . ' ' . $d['last_name']) ?> (<?= htmlspecialchars($d['phone_number']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="edit_destination" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Destination *
                    </label>
                    <input
                        type="text"
                        id="edit_destination"
                        name="destination"
                        required
                        class="w-full px-3.5 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                </div>
            </div>

            <!-- Passengers & Rental Dates (12-Column Grid: 2 / 5 / 5) -->
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
                <div class="sm:col-span-2">
                    <label for="edit_passengers" class="block text-xs font-bold text-slate-800 mb-1.5">Pax *</label>
                    <input
                        type="number"
                        id="edit_passengers"
                        name="number_of_passengers"
                        min="1"
                        max="25"
                        required
                        class="w-full px-3 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                </div>

                <div class="sm:col-span-5">
                    <label for="edit_start_date_date_display" class="block text-xs font-bold text-slate-800 mb-1.5">Start Date &amp; Time *</label>
                    <input type="hidden" id="edit_start_date" name="start_date" required>
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <input
                                type="text"
                                id="edit_start_date_date_display"
                                placeholder="mm/dd/yyyy"
                                maxlength="10"
                                required
                                oninput="formatMmDdYyyyInput(this); syncHiddenFromDisplay('edit_start_date', 'edit');"
                                onblur="syncDisplayFromHidden('edit_start_date');"
                                class="w-full pl-3 pr-8 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                            >
                            <button
                                type="button"
                                onclick="openBookingDatePicker('edit_start_date', 'edit', this)"
                                title="Pick date"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-red-600 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </button>
                        </div>
                        <input
                            type="time"
                            id="edit_start_date_time_display"
                            required
                            onchange="syncHiddenFromDisplay('edit_start_date', 'edit');"
                            class="w-28 shrink-0 px-2 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>

                <div class="sm:col-span-5">
                    <label for="edit_end_date_date_display" class="block text-xs font-bold text-slate-800 mb-1.5">End Date &amp; Time *</label>
                    <input type="hidden" id="edit_end_date" name="end_date" required>
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 min-w-0">
                            <input
                                type="text"
                                id="edit_end_date_date_display"
                                placeholder="mm/dd/yyyy"
                                maxlength="10"
                                required
                                oninput="formatMmDdYyyyInput(this); syncHiddenFromDisplay('edit_end_date', 'edit');"
                                onblur="syncDisplayFromHidden('edit_end_date');"
                                class="w-full pl-3 pr-8 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                            >
                            <button
                                type="button"
                                onclick="openBookingDatePicker('edit_end_date', 'edit', this)"
                                title="Pick date"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-red-600 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </button>
                        </div>
                        <input
                            type="time"
                            id="edit_end_date_time_display"
                            required
                            onchange="syncHiddenFromDisplay('edit_end_date', 'edit');"
                            class="w-28 shrink-0 px-2 py-2.5 text-xs font-medium text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>
            </div>

            <!-- Booking Amount & Status (Generous 1:2 Split) -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
                <div>
                    <label for="edit_amount" class="block text-xs font-bold text-slate-800 mb-1.5">Amount (PHP ₱) *</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center font-bold text-slate-400 text-xs">₱</span>
                        <input
                            type="number"
                            id="edit_amount"
                            name="booking_amount"
                            step="0.01"
                            min="0"
                            required
                            class="w-full pl-8 pr-3.5 py-2.5 text-xs font-bold text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                        >
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-800 mb-1.5">Booking Status *</label>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                        <!-- Pending -->
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-edit-status-Pending" onclick="selectStatusRadio('edit', 'Pending')">
                            <input type="radio" name="booking_status" value="Pending" class="text-amber-600 focus:ring-amber-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Pending</span>
                                <span class="block text-[10px] text-slate-400 truncate">Draft / Unconfirmed</span>
                            </div>
                        </label>

                        <!-- Confirmed -->
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-edit-status-Confirmed" onclick="selectStatusRadio('edit', 'Confirmed')">
                            <input type="radio" name="booking_status" value="Confirmed" class="text-blue-600 focus:ring-blue-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Confirmed</span>
                                <span class="block text-[10px] text-slate-400 truncate">Reserved</span>
                            </div>
                        </label>

                        <!-- Ongoing -->
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-edit-status-Ongoing" onclick="selectStatusRadio('edit', 'Ongoing')">
                            <input type="radio" name="booking_status" value="Ongoing" class="text-emerald-600 focus:ring-emerald-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Ongoing</span>
                                <span class="block text-[10px] text-slate-400 truncate">Active trip</span>
                            </div>
                        </label>

                        <!-- Completed -->
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-edit-status-Completed" onclick="selectStatusRadio('edit', 'Completed')">
                            <input type="radio" name="booking_status" value="Completed" class="text-slate-600 focus:ring-slate-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Completed</span>
                                <span class="block text-[10px] text-slate-400 truncate">Returned</span>
                            </div>
                        </label>

                        <!-- Cancelled -->
                        <label class="flex items-center gap-2 p-2.5 border border-slate-200 bg-white rounded-xl cursor-pointer transition-all hover:bg-slate-50 status-radio-card" id="label-edit-status-Cancelled" onclick="selectStatusRadio('edit', 'Cancelled')">
                            <input type="radio" name="booking_status" value="Cancelled" class="text-red-600 focus:ring-red-400">
                            <div class="min-w-0">
                                <span class="block text-xs font-bold text-slate-700">Cancelled</span>
                                <span class="block text-[10px] text-slate-400 truncate">Void</span>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
                <button
                    type="button"
                    onclick="closeEditBookingModal()"
                    class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    id="edit_booking_submit_btn"
                    class="px-5 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm transition-colors cursor-pointer"
                >
                    Update Booking
                </button>
            </div>
        </form>

    </div>
</div>


<!-- 5. DELETE / CANCEL CONFIRMATION MODAL -->
<div id="modal-delete-booking" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="p-6 text-center space-y-3.5">
            <div class="w-12 h-12 mx-auto rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
            </div>
            <h3 class="text-sm font-bold text-slate-900">Delete Booking Record</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Are you sure you want to permanently delete booking <strong id="delete-ref-display" class="font-mono text-slate-900 font-bold"></strong>? If the vehicle was rented, it will be restored to available.
            </p>

            <form method="POST" action="index.php?view=bookings" class="pt-2 flex items-center justify-center gap-2.5">
                <input type="hidden" name="action" value="delete_booking">
                <input type="hidden" name="booking_id" id="delete_booking_id" value="">

                <button
                    type="button"
                    onclick="closeDeleteBookingModal()"
                    class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors"
                >
                    No, Keep
                </button>
                <button
                    type="submit"
                    class="px-5 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition-colors"
                >
                    Yes, Delete
                </button>
            </form>
        </div>
    </div>
</div>


<!-- 6. QUICK STATUS CHANGE MODAL -->
<div id="modal-status-change" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-xs w-full my-auto overflow-hidden">
        <div class="px-5 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Update Trip Status</h4>
            <button type="button" onclick="closeStatusModal()" class="w-7 h-7 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center transition-colors">&times;</button>
        </div>

        <form method="POST" action="index.php?view=bookings" class="p-5 space-y-4">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="booking_id" id="status_booking_id" value="">

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Booking Reference</label>
                <div id="status_ref_display" class="font-mono font-bold text-xs text-slate-900"></div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">New Status</label>
                <select
                    id="status_select_value"
                    name="booking_status"
                    required
                    class="w-full px-3.5 py-2.5 text-xs font-semibold text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500"
                >
                    <option value="Pending">Pending (Draft / Unconfirmed)</option>
                    <option value="Confirmed">Confirmed (Reserved)</option>
                    <option value="Ongoing">Ongoing (Active Trip)</option>
                    <option value="Completed">Completed (Returned)</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2.5">
                <button type="button" onclick="closeStatusModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition-colors">
                    Save Status
                </button>
            </div>
        </form>
    </div>
</div>


<!-- =========================================================================
     7. PERSONALIZED CUSTOMER PICKER MODAL
     ========================================================================= -->
<div id="modal-customer-picker" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[85vh] flex flex-col my-auto overflow-hidden">
        
        <!-- Header -->
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-red-50 text-red-600 rounded-xl flex items-center justify-center border border-red-100/80">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 tracking-tight">Select Customer for Reservation</h3>
                    <p class="text-[11px] text-slate-500">Search directory by name, mobile number, or email</p>
                </div>
            </div>
            <button type="button" onclick="closeCustomerPickerModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg font-bold transition-colors">&times;</button>
        </div>

        <!-- Search Bar Toolbar -->
        <div class="p-4 bg-slate-50/60 border-b border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="relative w-full sm:w-80">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </span>
                <input
                    type="text"
                    id="customer_picker_search"
                    oninput="filterCustomerPicker()"
                    placeholder="Type name, phone, or email to filter..."
                    class="w-full pl-9 pr-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                >
            </div>
            <div class="flex items-center gap-2.5 w-full sm:w-auto justify-between sm:justify-end">
                <span class="text-xs text-slate-500 font-medium" id="customer_picker_count">
                    <?= count($formData['customers']) ?> customers
                </span>
                <button
                    type="button"
                    onclick="closeCustomerPickerModal(); openQuickCustomerModal();"
                    class="px-3 py-1.5 text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 border border-red-200/80 rounded-lg transition-colors"
                >
                    + Register New
                </button>
            </div>
        </div>

        <!-- Scrollable Customer Cards List -->
        <div class="flex-1 overflow-y-auto p-4 space-y-2.5 max-h-[55vh]" id="customer_picker_list">
            <?php foreach ($formData['customers'] as $c): 
                $fullName = trim($c['first_name'] . ' ' . $c['last_name']);
                $initials = strtoupper(substr($c['first_name'], 0, 1) . substr($c['last_name'], 0, 1));
                $searchIndex = strtolower($fullName . ' ' . ($c['phone_number'] ?? '') . ' ' . ($c['email'] ?? ''));
            ?>
            <div
                class="customer-card-item border border-slate-200/80 bg-white rounded-xl p-3.5 hover:border-slate-300 hover:shadow-xs transition-all flex items-center justify-between gap-3 cursor-pointer group"
                data-search="<?= htmlspecialchars($searchIndex) ?>"
                data-id="<?= (int)$c['customer_id'] ?>"
                data-name="<?= htmlspecialchars($fullName) ?>"
                data-phone="<?= htmlspecialchars($c['phone_number'] ?? '') ?>"
                data-email="<?= htmlspecialchars($c['email'] ?? '') ?>"
                data-vip="<?= !empty($c['is_vip']) ? '1' : '0' ?>"
                data-initials="<?= htmlspecialchars($initials) ?>"
                onclick="selectCustomerFromCard(this)"
            >
                <div class="flex items-center gap-3.5 min-w-0">
                    <div class="w-11 h-11 rounded-xl bg-red-50 text-red-600 border border-red-100/80 font-bold flex items-center justify-center text-xs shadow-2xs transition-colors shrink-0">
                        <?= $initials ?>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-xs text-slate-900 group-hover:text-red-600 transition-colors">
                                <?= htmlspecialchars($fullName) ?>
                            </span>
                            <?php if (!empty($c['is_vip'])): ?>
                                <span class="px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200/80 rounded-md">VIP</span>
                            <?php endif; ?>
                            <?php if (!empty($c['is_returning'])): ?>
                                <span class="px-2 py-0.5 text-[9px] font-semibold bg-blue-50 text-blue-700 border border-blue-200/80 rounded-md">Returning</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-[11px] text-slate-500 flex items-center gap-2 mt-1 truncate">
                            <span class="font-mono text-slate-700 font-medium"><?= htmlspecialchars($c['phone_number']) ?></span>
                            <?php if (!empty($c['email'])): ?>
                                <span class="text-slate-300">&bull;</span>
                                <span class="text-slate-500 truncate"><?= htmlspecialchars($c['email']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="shrink-0">
                    <button
                        type="button"
                        class="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 group-hover:bg-red-600 group-hover:text-white border border-slate-200 rounded-lg shadow-2xs transition-all"
                    >
                        Select
                    </button>
                </div>
            </div>
            <?php endforeach; ?>

            <div id="customer_picker_no_results" class="hidden py-12 text-center text-slate-400">
                <svg class="w-8 h-8 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <p class="text-xs font-bold text-slate-600">No customers found</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Try searching with a different term or register a new customer.</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-xs text-slate-500">Click anywhere on a customer card to select</span>
            <button
                type="button"
                onclick="closeCustomerPickerModal()"
                class="px-4 py-1.5 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg shadow-2xs"
            >
                Close
            </button>
        </div>

    </div>
</div>


<!-- =========================================================================
     8. PERSONALIZED VEHICLE PICKER MODAL
     ========================================================================= -->
<div id="modal-vehicle-picker" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-3xl w-full max-h-[85vh] flex flex-col my-auto overflow-hidden">

        <!-- Header -->
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-red-50 text-red-600 rounded-xl flex items-center justify-center border border-red-100/80">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900 tracking-tight">Assign Fleet Vehicle</h3>
                    <p class="text-[11px] text-slate-500">Search and select an operational unit for this booking</p>
                </div>
            </div>
            <button type="button" onclick="closeVehiclePickerModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg font-bold transition-colors">&times;</button>
        </div>

        <!-- Search & Category Filter Toolbar -->
        <div class="p-4 bg-slate-50/60 border-b border-slate-100 space-y-3">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="relative w-full sm:w-80">
                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </span>
                    <input
                        type="text"
                        id="vehicle_picker_search"
                        oninput="filterVehiclePicker()"
                        placeholder="Search make, model, plate, or type..."
                        class="w-full pl-9 pr-3.5 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-100 focus:border-red-500 transition-all"
                    >
                </div>
                <div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
                    <span id="vehicle_picker_count"><?= count($formData['vehicles']) ?> vehicles</span>
                </div>
            </div>

            <!-- Type Filter Chips -->
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-[10px] uppercase font-bold text-slate-400 mr-1">Category:</span>
                <button type="button" onclick="filterVehiclePickerByType('All', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-semibold rounded-lg bg-slate-800 text-white shadow-xs transition-colors">
                    All
                </button>
                <button type="button" onclick="filterVehiclePickerByType('SUV', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                    SUV
                </button>
                <button type="button" onclick="filterVehiclePickerByType('Van', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                    Van
                </button>
                <button type="button" onclick="filterVehiclePickerByType('Sedan', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                    Sedan
                </button>
                <button type="button" onclick="filterVehiclePickerByType('MPV', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                    MPV
                </button>
                <button type="button" onclick="filterVehiclePickerByType('Pickup', this)" class="vehicle-filter-chip px-3 py-1.5 text-xs font-medium rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-200 transition-colors">
                    Pickup
                </button>
            </div>
        </div>

        <!-- Scrollable Vehicle Cards List -->
        <div class="flex-1 overflow-y-auto p-4 space-y-2.5 max-h-[55vh]" id="vehicle_picker_list">
            <?php foreach ($formData['vehicles'] as $v): 
                $vehicleName = trim($v['make'] . ' ' . $v['model'] . ' (' . $v['year'] . ')');
                $searchIndex = strtolower($vehicleName . ' ' . ($v['license_plate'] ?? '') . ' ' . ($v['type'] ?? '') . ' ' . ($v['status'] ?? ''));
                $schedules   = $v['schedules'] ?? [];
                $schedulesJson = htmlspecialchars(json_encode($schedules), ENT_QUOTES, 'UTF-8');
                $statusColor = match($v['status']) {
                    'Available'   => 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
                    'Rented'      => 'bg-red-50 text-red-700 border-red-200/80',
                    'Maintenance' => 'bg-amber-50 text-amber-700 border-amber-200/80',
                    default       => 'bg-slate-50 text-slate-600 border-slate-200',
                };
                $statusDot = match($v['status']) {
                    'Available'   => 'bg-emerald-500',
                    'Rented'      => 'bg-red-500',
                    'Maintenance' => 'bg-amber-500',
                    default       => 'bg-slate-400',
                };
            ?>
            <div
                class="vehicle-card-item border border-slate-200/80 bg-white rounded-xl p-3.5 hover:border-red-300 hover:shadow-xs transition-all flex flex-col gap-3 cursor-pointer group"
                data-search="<?= htmlspecialchars($searchIndex) ?>"
                data-type="<?= htmlspecialchars($v['type']) ?>"
                data-status="<?= htmlspecialchars($v['status']) ?>"
                data-id="<?= (int)$v['vehicle_id'] ?>"
                data-name="<?= htmlspecialchars($vehicleName) ?>"
                data-plate="<?= htmlspecialchars($v['license_plate']) ?>"
                data-veh-type="<?= htmlspecialchars($v['type']) ?>"
                data-capacity="<?= (int)$v['seating_capacity'] ?>"
                data-image="<?= htmlspecialchars($v['resolved_image'] ?? 'assets/images/cars/fortuner.jpg') ?>"
                data-rate-note="<?= htmlspecialchars($v['resolved_rate_note'] ?? '') ?>"
                data-next-available="<?= htmlspecialchars($v['next_available_date'] ?? '') ?>"
                data-next-available-fmt="<?= htmlspecialchars($v['next_available_date_fmt'] ?? '') ?>"
                data-schedules="<?= $schedulesJson ?>"
                onclick="selectVehicleFromCard(this)"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3.5">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <img
                            src="<?= htmlspecialchars($v['resolved_image'] ?? 'assets/images/cars/fortuner.jpg') ?>"
                            alt="<?= htmlspecialchars($vehicleName) ?>"
                            class="w-20 h-14 rounded-xl object-cover border border-slate-200/80 bg-slate-100 shrink-0"
                            onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                        >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-xs text-slate-900 group-hover:text-red-600 transition-colors">
                                    <?= htmlspecialchars($vehicleName) ?>
                                </span>
                                <span class="font-mono font-semibold text-[11px] bg-slate-50 border border-slate-200 px-2 py-0.5 rounded-md text-slate-700">
                                    <?= htmlspecialchars($v['license_plate']) ?>
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-500 flex items-center gap-2 mt-1 flex-wrap">
                                <span class="font-medium text-slate-600">Max <?= (int)$v['seating_capacity'] ?> Pax</span>
                                <span class="text-slate-300">&bull;</span>
                                <span><?= number_format((int)($v['mileage'] ?? 0)) ?> km</span>
                                <span class="text-slate-300">&bull;</span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-semibold border rounded-md <?= $statusColor ?>">
                                    <span class="w-1.5 h-1.5 rounded-full <?= $statusDot ?>"></span>
                                    <span><?= htmlspecialchars($v['status']) ?></span>
                                </span>
                            </div>
                            <div class="text-[10px] font-semibold text-red-700 mt-1">
                                Suggested Rate: <?= htmlspecialchars($v['resolved_rate_note'] ?? '') ?>
                            </div>
                        </div>
                    </div>

                    <div class="shrink-0 flex flex-col items-end gap-1.5">
                        <span class="picker-availability-pill"></span>
                        <button
                            type="button"
                            class="picker-select-btn px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 group-hover:bg-red-600 group-hover:text-white border border-slate-200 group-hover:border-red-600 rounded-lg shadow-2xs transition-all"
                        >
                            Select Unit
                        </button>
                    </div>
                </div>

                <!-- Existing Schedules & Conflict Prevention Timeline -->
                <div class="pt-2.5 border-t border-slate-100 flex flex-col gap-1.5">
                    <?php if (empty($schedules)): ?>
                        <div class="flex items-center justify-between text-[11px] text-emerald-700 bg-emerald-50/70 border border-emerald-100 rounded-lg px-2.5 py-1.5">
                            <span class="font-semibold">No existing rental or maintenance schedules</span>
                            <span class="text-[10px] font-bold uppercase tracking-wider">Open for Booking</span>
                        </div>
                    <?php else: ?>
                        <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-400">
                            <span>Existing Schedules (<?= count($schedules) ?>)</span>
                            <?php if (!empty($v['is_busy_today'])): ?>
                                <span class="text-emerald-700">Next Available: <?= htmlspecialchars($v['next_available_date_fmt']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($schedules as $sc):
                                $scClass = $sc['kind'] === 'maintenance'
                                    ? 'bg-amber-50 text-amber-800 border-amber-200/80'
                                    : 'bg-red-50 text-red-700 border-red-200/80';
                            ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[10px] font-semibold <?= $scClass ?>">
                                <span><?= htmlspecialchars($sc['status_badge_label']) ?>:</span>
                                <span class="font-mono"><?= htmlspecialchars($sc['date_range_fmt']) ?></span>
                            </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <div id="vehicle_picker_no_results" class="hidden py-12 text-center text-slate-400">
                <svg class="w-8 h-8 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                </svg>
                <p class="text-xs font-bold text-slate-600">No vehicles match filters</p>
                <p class="text-[11px] text-slate-400 mt-0.5">Try searching with a different keyword or select "All" categories.</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs">
            <span class="text-xs text-slate-500">Click anywhere on a vehicle to select</span>
            <button
                type="button"
                onclick="closeVehiclePickerModal()"
                class="px-4 py-1.5 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg shadow-2xs"
            >
                Close
            </button>
        </div>

    </div>
</div>

<!-- Shared Small Calendar Date Picker Popover -->
<div id="booking_date_picker_popover" style="z-index: 99999;" class="hidden fixed w-64 bg-white border border-slate-200 rounded-xl shadow-2xl p-3 select-none"></div>
