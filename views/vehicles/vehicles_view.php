<?php
use App\Vehicles\VehiclesService;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$vehiclesService = new VehiclesService();

$flashSuccess = '';
$flashError   = '';

if (!empty($_GET['msg'])) {
    $flashSuccess = match ($_GET['msg']) {
        'created'        => 'New vehicle added to fleet successfully.',
        'updated'        => 'Vehicle information updated successfully.',
        'status_updated' => 'Vehicle status updated successfully.',
        'deleted'        => 'Vehicle record removed from fleet.',
        default          => ''
    };
}

// Handle incoming POST requests (with $_FILES support for car photos)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'create_vehicle') {
            $vehiclesService->createVehicle($_POST, $_FILES);
            header('Location: index.php?view=vehicles&msg=created');
            exit;
        }

        if ($action === 'update_vehicle') {
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $vehiclesService->updateVehicle($vehicleId, $_POST, $_FILES);
            header('Location: index.php?view=vehicles&msg=updated');
            exit;
        }

        if ($action === 'update_status') {
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $newStatus = trim($_POST['status'] ?? '');
            $vehiclesService->updateStatus($vehicleId, $newStatus);
            header('Location: index.php?view=vehicles&msg=status_updated');
            exit;
        }

        if ($action === 'delete_vehicle') {
            $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
            $vehiclesService->deleteVehicle($vehicleId);
            header('Location: index.php?view=vehicles&msg=deleted');
            exit;
        }
    } catch (\Throwable $e) {
        $flashError = $e->getMessage();
    }
}

// Filters & Sorting
$selectedStatus = $_GET['status'] ?? 'all';
$selectedType   = $_GET['type'] ?? 'all';
$selectedSort   = $_GET['sort'] ?? 'name_asc';
$viewMode       = $_GET['mode'] ?? 'grid';
$searchTerm     = trim($_GET['search'] ?? '');
$currentPage    = max(1, (int)($_GET['page'] ?? 1));

$filterParams = [
    'status' => $selectedStatus,
    'type'   => $selectedType,
    'sort'   => $selectedSort,
    'search' => $searchTerm,
];

$stats = [
    'total_vehicles'      => 0,
    'available_count'     => 0,
    'rented_count'        => 0,
    'maintenance_count'   => 0,
    'inactive_count'      => 0,
    'total_fleet_mileage' => '0 km',
];
$allVehicles = [];

try {
    $stats       = $vehiclesService->getStats();
    $allVehicles = $vehiclesService->getVehicles($filterParams);
} catch (\Throwable $e) {
    $flashError = 'Database error: ' . $e->getMessage();
}

// Pagination (8 cards per page matching reference layout)
$perPage       = ($viewMode === 'table') ? 12 : 8;
$totalFiltered = count($allVehicles);
$totalPages    = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset   = ($currentPage - 1) * $perPage;
$vehicles = array_slice($allVehicles, $offset, $perPage);
$showFrom = $totalFiltered > 0 ? $offset + 1 : 0;
$showTo   = min($offset + $perPage, $totalFiltered);

// Helper to build filter URLs cleanly
$buildVehicleUrl = function (array $overrides = []) use ($selectedStatus, $selectedType, $selectedSort, $viewMode, $searchTerm, $currentPage): string {
    $params = array_merge([
        'view'   => 'vehicles',
        'status' => $selectedStatus,
        'type'   => $selectedType,
        'sort'   => $selectedSort,
        'mode'   => $viewMode,
        'search' => $searchTerm,
        'page'   => $currentPage,
    ], $overrides);

    foreach (['status' => 'all', 'type' => 'all', 'sort' => 'name_asc', 'mode' => 'grid', 'search' => '', 'page' => 1] as $k => $defaultVal) {
        if ($params[$k] === $defaultVal || $params[$k] === '') {
            unset($params[$k]);
        }
    }
    return 'index.php?' . http_build_query($params);
};

$hasExtraFilters = ($selectedType !== 'all' || $searchTerm !== '');
?>

<div class="space-y-5">

    <!-- Flash Notifications -->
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
         FILTER PILLS & SORT ROW (Sticky on Scroll)
         ===================================================================== -->
    <div class="sticky-filter-bar flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <!-- Left: Status Filter Pills + More Filters -->
        <div class="flex items-center gap-2 flex-wrap">
            <?php
            $statusPills = [
                'all'         => 'All',
                'Available'   => 'Available',
                'Rented'      => 'Rented',
                'Maintenance' => 'Maintenance',
            ];
            if ((int)$stats['inactive_count'] > 0 || $selectedStatus === 'Inactive') {
                $statusPills['Inactive'] = 'Inactive';
            }
            foreach ($statusPills as $sVal => $sLabel):
                $isActive = ($selectedStatus === $sVal);
            ?>
            <a
                href="<?= htmlspecialchars($buildVehicleUrl(['status' => $sVal, 'page' => 1])) ?>"
                class="filter-pill-tab px-4 py-2 text-xs rounded-xl <?= $isActive
                    ? 'bg-red-50 text-red-600 border border-red-300 font-semibold shadow-2xs'
                    : 'bg-white text-slate-700 border border-slate-200/80 hover:border-slate-300 font-medium shadow-2xs' ?>"
            >
                <?= htmlspecialchars($sLabel) ?>
            </a>
            <?php endforeach; ?>

            <!-- More Filters Toggle Pill -->
            <button
                type="button"
                onclick="document.getElementById('vehicles-more-filters').classList.toggle('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 text-xs rounded-xl border transition-all cursor-pointer shadow-2xs <?= $hasExtraFilters
                    ? 'bg-red-50/70 text-red-600 border-red-200 font-semibold'
                    : 'bg-white text-slate-700 border-slate-200/80 hover:border-slate-300 font-medium' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                </svg>
                <span>More Filters</span>
                <?php if ($selectedType !== 'all'): ?>
                    <span class="px-1.5 py-0.2 bg-red-600 text-white text-[10px] rounded-full font-bold"><?= htmlspecialchars($selectedType) ?></span>
                <?php endif; ?>
            </button>

            <?php if ($selectedStatus !== 'all' || $selectedType !== 'all' || $searchTerm !== ''): ?>
            <a
                href="index.php?view=vehicles<?= $viewMode !== 'grid' ? '&mode=' . urlencode($viewMode) : '' ?>"
                class="px-3 py-2 text-xs font-semibold text-red-600 hover:text-red-700 hover:bg-red-50 rounded-xl transition-colors"
            >
                Reset
            </a>
            <?php endif; ?>
        </div>

        <!-- Right: View Switcher + Sort Dropdown -->
        <div class="flex items-center gap-3 self-end sm:self-auto">
            <!-- Grid / Table View Mode Toggle -->
            <div class="inline-flex items-center bg-white border border-slate-200/80 rounded-xl p-0.5 shadow-2xs">
                <a
                    href="<?= htmlspecialchars($buildVehicleUrl(['mode' => 'grid', 'page' => 1])) ?>"
                    title="Photo Card Grid"
                    class="p-1.5 rounded-lg transition-colors <?= $viewMode === 'grid' ? 'bg-red-50 text-red-600' : 'text-slate-400 hover:text-slate-700' ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                    </svg>
                </a>
                <a
                    href="<?= htmlspecialchars($buildVehicleUrl(['mode' => 'table', 'page' => 1])) ?>"
                    title="Table View"
                    class="p-1.5 rounded-lg transition-colors <?= $viewMode === 'table' ? 'bg-red-50 text-red-600' : 'text-slate-400 hover:text-slate-700' ?>"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </a>
            </div>

            <!-- Sort Dropdown -->
            <form method="GET" action="index.php" class="inline-flex items-center">
                <input type="hidden" name="view" value="vehicles">
                <?php if ($selectedStatus !== 'all'): ?><input type="hidden" name="status" value="<?= htmlspecialchars($selectedStatus) ?>"><?php endif; ?>
                <?php if ($selectedType !== 'all'): ?><input type="hidden" name="type" value="<?= htmlspecialchars($selectedType) ?>"><?php endif; ?>
                <?php if ($viewMode !== 'grid'): ?><input type="hidden" name="mode" value="<?= htmlspecialchars($viewMode) ?>"><?php endif; ?>
                <?php if ($searchTerm !== ''): ?><input type="hidden" name="search" value="<?= htmlspecialchars($searchTerm) ?>"><?php endif; ?>

                <div class="relative inline-flex items-center">
                    <span class="text-xs text-slate-500 font-medium mr-1.5">Sort by</span>
                    <select
                        name="sort"
                        onchange="this.form.submit()"
                        class="text-xs font-semibold text-slate-800 bg-white border border-slate-200/80 rounded-xl px-3 py-2 shadow-2xs focus:outline-none focus:border-red-500 cursor-pointer"
                    >
                        <option value="name_asc" <?= $selectedSort === 'name_asc' ? 'selected' : '' ?>>Make &amp; Model</option>
                        <option value="year_desc" <?= $selectedSort === 'year_desc' ? 'selected' : '' ?>>Newest Year</option>
                        <option value="mileage_asc" <?= $selectedSort === 'mileage_asc' ? 'selected' : '' ?>>Lowest Mileage</option>
                        <option value="seats_desc" <?= $selectedSort === 'seats_desc' ? 'selected' : '' ?>>Seating Capacity</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Collapsible More Filters & Fleet Overview Drawer -->
    <div id="vehicles-more-filters" class="<?= $selectedType !== 'all' ? '' : 'hidden' ?> bg-white border border-slate-200/70 rounded-2xl p-4 shadow-2xs space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Body Type:</span>
                <?php foreach (['all' => 'All Categories', 'SUV' => 'SUV', 'Van' => 'Van', 'Sedan' => 'Sedan', 'MPV' => 'MPV', 'Pickup' => 'Pickup'] as $tKey => $tLabel): ?>
                    <a
                        href="<?= htmlspecialchars($buildVehicleUrl(['type' => $tKey, 'page' => 1])) ?>"
                        class="px-3 py-1.5 text-xs rounded-xl transition-colors <?= $selectedType === $tKey
                            ? 'bg-red-600 text-white font-semibold'
                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200 font-medium' ?>"
                    >
                        <?= htmlspecialchars($tLabel) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Compact Fleet KPI Summary Chips -->
            <div class="flex items-center gap-2 flex-wrap text-[11px]">
                <span class="px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200/80 text-slate-600 font-medium">
                    Total: <strong class="text-slate-900"><?= (int)$stats['total_vehicles'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200/70 text-emerald-700 font-medium">
                    Available: <strong><?= (int)$stats['available_count'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-red-50 border border-red-200/70 text-red-700 font-medium">
                    Rented: <strong><?= (int)$stats['rented_count'] ?></strong>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200/70 text-amber-800 font-medium">
                    Service: <strong><?= (int)$stats['maintenance_count'] ?></strong>
                </span>
            </div>
        </div>
    </div>

    <!-- =====================================================================
         EMPTY STATE
         ===================================================================== -->
    <?php if (empty($vehicles)): ?>
    <div class="bg-white border border-slate-200/70 rounded-2xl py-16 px-4 text-center shadow-2xs">
        <div class="w-12 h-12 mx-auto rounded-2xl bg-red-50 border border-red-100 text-red-600 flex items-center justify-center mb-3">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM19 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM3 12l2-5.5A2 2 0 016.88 5.2h10.24a2 2 0 011.88 1.3L21 12v4a1 1 0 01-1 1h-1m-14 0H4a1 1 0 01-1-1v-4zm0 0h18" />
            </svg>
        </div>
        <h3 class="text-sm font-bold text-slate-900">No Fleet Vehicles Found</h3>
        <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
            No vehicles match your current filter or search keywords.
        </p>
        <div class="mt-4 flex items-center justify-center gap-2">
            <a href="index.php?view=vehicles" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                Clear Filters
            </a>
            <button type="button" onclick="openCreateVehicleModal()" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors cursor-pointer">
                + Add Vehicle
            </button>
        </div>
    </div>

    <?php elseif ($viewMode === 'grid'): ?>
    <!-- =====================================================================
         4-COLUMN PHOTO CARD GRID (Matches Reference UI)
         ===================================================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
        <?php foreach ($vehicles as $v):
            $vJson = htmlspecialchars(json_encode($v), ENT_QUOTES, 'UTF-8');
            $overlayBadgeClass = match ($v['status']) {
                'Rented'      => 'bg-red-600/85 hover:bg-red-600 text-white',
                'Maintenance' => 'bg-amber-600/85 hover:bg-amber-600 text-white',
                'Inactive'    => 'bg-slate-800/80 hover:bg-slate-900 text-slate-200',
                default       => 'bg-black/45 hover:bg-black/65 text-white',
            };
        ?>
        <div class="bg-white rounded-2xl p-3 border border-slate-200/60 shadow-2xs hover:shadow-md transition-all group flex flex-col">

            <!-- Vehicle Photograph Header -->
            <div class="relative h-44 w-full rounded-xl overflow-hidden bg-slate-100">
                <img
                    src="<?= htmlspecialchars($v['resolved_image']) ?>"
                    alt="<?= htmlspecialchars($v['full_name']) ?>"
                    onclick="viewVehicleDetails(<?= $vJson ?>)"
                    class="w-full h-full object-cover car-card-photo cursor-pointer"
                    onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                >

                <!-- Top-Right Circular Diagonal Arrow Button -->
                <button
                    type="button"
                    onclick="viewVehicleDetails(<?= $vJson ?>)"
                    title="View Specifications"
                    class="w-8 h-8 rounded-full bg-black/30 hover:bg-red-600 backdrop-blur-xs text-white flex items-center justify-center absolute top-2.5 right-2.5 transition-colors cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16" />
                    </svg>
                </button>

                <!-- Bottom-Left Frosted Status Pill (Click to Quick-Change Status) -->
                <button
                    type="button"
                    onclick="promptVehicleStatusChange(<?= (int)$v['vehicle_id'] ?>, '<?= htmlspecialchars($v['status']) ?>', '<?= htmlspecialchars($v['make'] . ' ' . $v['model'], ENT_QUOTES) ?>', '<?= htmlspecialchars($v['license_plate'], ENT_QUOTES) ?>')"
                    title="Click to update status"
                    class="absolute bottom-2.5 left-2.5 px-3 py-1 rounded-full text-[11px] font-semibold backdrop-blur-md transition-colors cursor-pointer <?= $overlayBadgeClass ?>"
                >
                    <?= htmlspecialchars($v['status']) ?>
                </button>
            </div>

            <!-- Card Content -->
            <div class="pt-3 px-1 flex-1 flex flex-col justify-between">
                <div>
                    <!-- Make & Model Title -->
                    <h3
                        onclick="viewVehicleDetails(<?= $vJson ?>)"
                        class="text-sm font-bold text-slate-900 group-hover:text-red-600 transition-colors truncate cursor-pointer"
                        title="<?= htmlspecialchars($v['full_name']) ?>"
                    >
                        <?= htmlspecialchars($v['make'] . ' ' . $v['model']) ?>
                    </h3>

                    <!-- Year & Compliance Subtitle -->
                    <div class="flex items-center gap-1.5 text-xs text-slate-400 font-medium mt-1 truncate">
                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span class="truncate"><?= htmlspecialchars((string)$v['year']) ?> Model &bull; Reg <?= htmlspecialchars($v['reg_expiry_info']['text']) ?></span>
                    </div>

                    <!-- 3 Spec Pills (Seats | Mileage | Trips) -->
                    <div class="grid grid-cols-3 gap-1.5 my-2.5">
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= (int)$v['seating_capacity'] ?> Seats
                        </div>
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= number_format((int)$v['mileage']) ?> km
                        </div>
                        <div class="bg-slate-100/90 text-slate-600 text-[11px] font-medium py-1.5 px-2 rounded-lg text-center truncate">
                            <?= (int)$v['total_trips'] ?> <?= (int)$v['total_trips'] === 1 ? 'Trip' : 'Trips' ?>
                        </div>
                    </div>

                    <!-- Suggested Rate Note for Managers -->
                    <div class="mb-2.5 px-2.5 py-1.5 rounded-lg bg-red-50/70 border border-red-100 text-[11px] text-red-700 font-medium truncate" title="<?= htmlspecialchars($v['resolved_rate_note']) ?>">
                        Rate: <?= htmlspecialchars($v['resolved_rate_note']) ?>
                    </div>
                </div>

                <!-- Bottom Row: Bold Plate Identifier + Quick Actions & Category Tag -->
                <div class="flex items-center justify-between gap-2 pt-0.5">
                    <span class="text-base font-extrabold text-slate-900 tracking-tight font-mono">
                        <?= htmlspecialchars($v['license_plate']) ?>
                    </span>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            onclick="openEditVehicleModal(<?= $vJson ?>)"
                            title="Edit Vehicle"
                            class="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </button>
                        <button
                            type="button"
                            onclick="openDeleteVehicleModal(<?= (int)$v['vehicle_id'] ?>, '<?= htmlspecialchars($v['make'] . ' ' . $v['model'], ENT_QUOTES) ?>', '<?= htmlspecialchars($v['license_plate'], ENT_QUOTES) ?>')"
                            title="Delete Vehicle"
                            class="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </button>
                        <span class="px-2.5 py-1 text-[10px] font-semibold bg-slate-100 text-slate-700 rounded-lg">
                            <?= htmlspecialchars($v['type']) ?>
                        </span>
                    </div>
                </div>
            </div>

        </div>
        <?php endforeach; ?>
    </div>

    <?php else: ?>
    <!-- =====================================================================
         COMPACT TABLE VIEW (With Photo Thumbnails)
         ===================================================================== -->
    <div class="bg-white border border-slate-200/70 rounded-2xl shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500">
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Vehicle</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Plate &amp; VIN</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Category</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Odometer</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Reg / Insurance</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Status</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($vehicles as $v):
                        $vJson = htmlspecialchars(json_encode($v), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr class="hover:bg-slate-50/70 transition-colors">
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-3">
                                <img
                                    src="<?= htmlspecialchars($v['resolved_image']) ?>"
                                    alt="<?= htmlspecialchars($v['full_name']) ?>"
                                    class="w-14 h-10 rounded-lg object-cover border border-slate-200/80 shrink-0"
                                    onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                                >
                                <div>
                                    <div class="font-bold text-slate-900"><?= htmlspecialchars($v['make'] . ' ' . $v['model']) ?></div>
                                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string)$v['year']) ?> &bull; <?= (int)$v['total_trips'] ?> trips</div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <span class="font-mono font-bold text-slate-900 bg-slate-100 px-2 py-0.5 rounded-md"><?= htmlspecialchars($v['license_plate']) ?></span>
                            <div class="text-[10px] text-slate-400 font-mono mt-0.5"><?= htmlspecialchars($v['vin']) ?></div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-slate-100 text-slate-700 rounded-md"><?= htmlspecialchars($v['type']) ?></span>
                            <div class="text-[11px] text-slate-500 mt-0.5"><?= (int)$v['seating_capacity'] ?> Seats</div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap font-mono font-semibold text-slate-800">
                            <?= htmlspecialchars($v['formatted_mileage']) ?>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap text-[11px]">
                            <div>Reg: <span class="<?= $v['reg_expiry_info']['class'] ?>"><?= htmlspecialchars($v['reg_expiry_info']['text']) ?></span></div>
                            <div class="mt-0.5">Ins: <span class="<?= $v['ins_expiry_info']['class'] ?>"><?= htmlspecialchars($v['ins_expiry_info']['text']) ?></span></div>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap">
                            <button
                                type="button"
                                onclick="promptVehicleStatusChange(<?= (int)$v['vehicle_id'] ?>, '<?= htmlspecialchars($v['status']) ?>', '<?= htmlspecialchars($v['make'] . ' ' . $v['model'], ENT_QUOTES) ?>', '<?= htmlspecialchars($v['license_plate'], ENT_QUOTES) ?>')"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold border rounded-full cursor-pointer <?= $v['status_badge']['bg'] ?> <?= $v['status_badge']['text'] ?> <?= $v['status_badge']['border'] ?>"
                            >
                                <span class="w-1.5 h-1.5 rounded-full <?= $v['status_badge']['dot'] ?>"></span>
                                <span><?= htmlspecialchars($v['status']) ?></span>
                            </button>
                        </td>
                        <td class="py-3 px-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" onclick="viewVehicleDetails(<?= $vJson ?>)" class="p-1.5 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg></button>
                                <button type="button" onclick="openEditVehicleModal(<?= $vJson ?>)" class="p-1.5 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg></button>
                                <button type="button" onclick="openDeleteVehicleModal(<?= (int)$v['vehicle_id'] ?>, '<?= htmlspecialchars($v['make'] . ' ' . $v['model'], ENT_QUOTES) ?>', '<?= htmlspecialchars($v['license_plate'], ENT_QUOTES) ?>')" class="p-1.5 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-lg"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg></button>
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
            Showing <strong class="text-slate-900"><?= $showFrom ?> - <?= $showTo ?></strong> of <strong class="text-slate-900"><?= $totalFiltered ?></strong> vehicles
        </div>

        <div class="flex items-center gap-1.5">
            <!-- Prev Page -->
            <a
                href="<?= $currentPage > 1 ? htmlspecialchars($buildVehicleUrl(['page' => $currentPage - 1])) : 'javascript:void(0)' ?>"
                class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs transition-colors <?= $currentPage > 1 ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            </a>

            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a
                    href="<?= htmlspecialchars($buildVehicleUrl(['page' => $p])) ?>"
                    class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-semibold transition-colors <?= $p === $currentPage
                        ? 'bg-red-600 text-white shadow-xs'
                        : 'bg-white border border-slate-200/80 text-slate-700 hover:border-slate-300' ?>"
                >
                    <?= $p ?>
                </a>
            <?php endfor; ?>

            <!-- Next Page -->
            <a
                href="<?= $currentPage < $totalPages ? htmlspecialchars($buildVehicleUrl(['page' => $currentPage + 1])) : 'javascript:void(0)' ?>"
                class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs transition-colors <?= $currentPage < $totalPages ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
            </a>
        </div>
    </div>
    <?php endif; ?>

</div>


<!-- =========================================================================
     VEHICLES MODALS (With Vehicle Photo Upload & Preset Picker)
     ========================================================================= -->

<!-- 1. CREATE VEHICLE MODAL -->
<div id="modal-create-vehicle" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-xl w-full max-h-[90vh] flex flex-col my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Register New Fleet Vehicle</h3>
                    <p class="text-xs text-slate-500">Add a vehicle with photo and compliance specs</p>
                </div>
            </div>
            <button type="button" onclick="closeCreateVehicleModal()" class="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg transition-colors text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=vehicles" enctype="multipart/form-data" class="flex-1 overflow-y-auto p-6 space-y-4">
            <input type="hidden" name="action" value="create_vehicle">

            <!-- Vehicle Photo Selector & Upload -->
            <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-xl flex flex-col sm:flex-row items-center gap-4">
                <img
                    id="create_photo_preview"
                    src="assets/images/cars/fortuner.jpg"
                    alt="Car Preview"
                    class="w-28 h-20 rounded-xl object-cover border border-slate-200 bg-white shrink-0"
                >
                <div class="flex-1 w-full space-y-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Upload Car Photo</label>
                        <input
                            type="file"
                            name="vehicle_photo"
                            accept="image/*"
                            onchange="previewUploadedCarPhoto(this, 'create_photo_preview')"
                            class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-red-50 file:text-red-600 hover:file:bg-red-100"
                        >
                    </div>
                    <div>
                        <select
                            name="image_url"
                            id="create_preset_image"
                            onchange="selectPresetCarPhoto(this.value, 'create_photo_preview')"
                            class="w-full px-3 py-1.5 text-xs bg-white border border-slate-200 rounded-lg text-slate-700"
                        >
                            <option value="">Auto-match showroom photo by model/type</option>
                            <option value="assets/images/cars/fortuner.jpg">Showroom Preset: White Sport SUV (Fortuner)</option>
                            <option value="assets/images/cars/everest.jpg">Showroom Preset: Dark Gray 4x4 SUV (Everest)</option>
                            <option value="assets/images/cars/montero.jpg">Showroom Preset: Silver Midsize SUV (Montero)</option>
                            <option value="assets/images/cars/hiace.jpg">Showroom Preset: Executive Grandia Van (HiAce)</option>
                            <option value="assets/images/cars/urvan.jpg">Showroom Preset: Commuter Van (Urvan)</option>
                            <option value="assets/images/cars/innova.jpg">Showroom Preset: Silver MPV Crossover (Innova)</option>
                            <option value="assets/images/cars/vios.jpg">Showroom Preset: Red Compact Sedan (Vios)</option>
                            <option value="assets/images/cars/pickup.jpg">Showroom Preset: 4x4 Double-Cab Pickup</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Make *</label>
                    <input type="text" name="make" required placeholder="e.g. Toyota" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Model *</label>
                    <input type="text" name="model" required placeholder="e.g. Fortuner GR-S" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Year *</label>
                    <input type="number" name="year" value="<?= date('Y') ?>" min="1990" max="<?= date('Y') + 2 ?>" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Type *</label>
                    <select name="type" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        <option value="SUV">SUV</option>
                        <option value="Van">Van</option>
                        <option value="Sedan">Sedan</option>
                        <option value="MPV">MPV</option>
                        <option value="Pickup">Pickup</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Seats (Pax) *</label>
                    <input type="number" name="seating_capacity" value="7" min="1" max="60" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Plate *</label>
                    <input type="text" name="license_plate" required placeholder="e.g. NGA-8821" class="w-full px-3 py-2 text-xs font-mono uppercase bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">VIN / Chassis # *</label>
                    <input type="text" name="vin" required placeholder="e.g. VIN-TOY-FT-2024" class="w-full px-3 py-2 text-xs font-mono uppercase bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Current Mileage (km)</label>
                    <input type="number" name="mileage" value="0" min="0" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Initial Status</label>
                    <select name="status" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        <option value="Available" selected>Available (Ready)</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Registration Expiry *</label>
                    <input type="date" name="registration_expiry" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Insurance Expiry *</label>
                    <input type="date" name="insurance_expiry" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Suggested Rate Note (Manager Pricing Guide)</label>
                <input type="text" name="suggested_rate_note" placeholder="e.g. ₱3,800/day self-drive • ₱4,500/day with driver" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeCreateVehicleModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors shadow-xs cursor-pointer">
                    Register Vehicle
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 2. EDIT VEHICLE MODAL -->
<div id="modal-edit-vehicle" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-xl w-full max-h-[90vh] flex flex-col my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Edit Vehicle <span id="edit-veh-title" class="text-red-600 font-mono text-xs"></span></h3>
                    <p class="text-xs text-slate-500">Update photo, specifications, and compliance records</p>
                </div>
            </div>
            <button type="button" onclick="closeEditVehicleModal()" class="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg transition-colors text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=vehicles" enctype="multipart/form-data" class="flex-1 overflow-y-auto p-6 space-y-4">
            <input type="hidden" name="action" value="update_vehicle">
            <input type="hidden" name="vehicle_id" id="edit_vehicle_id" value="">

            <!-- Vehicle Photo Selector & Upload -->
            <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-xl flex flex-col sm:flex-row items-center gap-4">
                <img
                    id="edit_photo_preview"
                    src="assets/images/cars/fortuner.jpg"
                    alt="Car Preview"
                    class="w-28 h-20 rounded-xl object-cover border border-slate-200 bg-white shrink-0"
                >
                <div class="flex-1 w-full space-y-2">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Replace Car Photo</label>
                        <input
                            type="file"
                            name="vehicle_photo"
                            accept="image/*"
                            onchange="previewUploadedCarPhoto(this, 'edit_photo_preview')"
                            class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-red-50 file:text-red-600 hover:file:bg-red-100"
                        >
                    </div>
                    <div>
                        <select
                            name="image_url"
                            id="edit_image_url"
                            onchange="selectPresetCarPhoto(this.value, 'edit_photo_preview')"
                            class="w-full px-3 py-1.5 text-xs bg-white border border-slate-200 rounded-lg text-slate-700"
                        >
                            <option value="">Keep current / Auto-match showroom photo</option>
                            <option value="assets/images/cars/fortuner.jpg">Showroom Preset: White Sport SUV (Fortuner)</option>
                            <option value="assets/images/cars/everest.jpg">Showroom Preset: Dark Gray 4x4 SUV (Everest)</option>
                            <option value="assets/images/cars/montero.jpg">Showroom Preset: Silver Midsize SUV (Montero)</option>
                            <option value="assets/images/cars/hiace.jpg">Showroom Preset: Executive Grandia Van (HiAce)</option>
                            <option value="assets/images/cars/urvan.jpg">Showroom Preset: Commuter Van (Urvan)</option>
                            <option value="assets/images/cars/innova.jpg">Showroom Preset: Silver MPV Crossover (Innova)</option>
                            <option value="assets/images/cars/vios.jpg">Showroom Preset: Red Compact Sedan (Vios)</option>
                            <option value="assets/images/cars/pickup.jpg">Showroom Preset: 4x4 Double-Cab Pickup</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Make *</label>
                    <input type="text" name="make" id="edit_make" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Model *</label>
                    <input type="text" name="model" id="edit_model" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Year *</label>
                    <input type="number" name="year" id="edit_year" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Type *</label>
                    <select name="type" id="edit_type" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        <option value="SUV">SUV</option>
                        <option value="Van">Van</option>
                        <option value="Sedan">Sedan</option>
                        <option value="MPV">MPV</option>
                        <option value="Pickup">Pickup</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Seats *</label>
                    <input type="number" name="seating_capacity" id="edit_seating_capacity" min="1" max="60" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Plate *</label>
                    <input type="text" name="license_plate" id="edit_license_plate" required class="w-full px-3 py-2 text-xs font-mono uppercase bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">VIN *</label>
                    <input type="text" name="vin" id="edit_vin" required class="w-full px-3 py-2 text-xs font-mono uppercase bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Mileage (km)</label>
                    <input type="number" name="mileage" id="edit_mileage" min="0" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
                    <select name="status" id="edit_status" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        <option value="Available">Available</option>
                        <option value="Rented">Rented</option>
                        <option value="Maintenance">Maintenance</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Registration Expiry *</label>
                    <input type="date" name="registration_expiry" id="edit_registration_expiry" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Insurance Expiry *</label>
                    <input type="date" name="insurance_expiry" id="edit_insurance_expiry" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Suggested Rate Note (Manager Pricing Guide)</label>
                <input type="text" name="suggested_rate_note" id="edit_suggested_rate_note" placeholder="e.g. ₱3,800/day self-drive • ₱4,500/day with driver" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeEditVehicleModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors shadow-xs cursor-pointer">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 3. VIEW VEHICLE DETAILS MODAL (With Hero Car Photo) -->
<div id="modal-view-vehicle" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-md w-full my-auto overflow-hidden">
        <!-- Hero Car Photo Banner -->
        <div class="relative h-52 w-full bg-slate-100">
            <img id="view-veh-photo" src="assets/images/cars/fortuner.jpg" alt="Vehicle Photo" class="w-full h-full object-cover">
            <button
                type="button"
                onclick="closeViewVehicleModal()"
                class="w-8 h-8 rounded-full bg-black/40 hover:bg-black/65 text-white flex items-center justify-center absolute top-3 right-3 text-lg leading-none cursor-pointer"
            >&times;</button>
            <div id="view-veh-badge" class="absolute bottom-3 left-3"></div>
        </div>

        <div class="p-5 space-y-4 text-xs">
            <div>
                <div class="text-[10px] uppercase font-bold tracking-wider text-red-600">Fleet Unit Specification</div>
                <div class="text-base font-extrabold text-slate-900 mt-0.5" id="view-veh-name"></div>
            </div>

            <div class="grid grid-cols-2 gap-3 pb-3 border-b border-slate-100">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">License Plate</span>
                    <div class="font-mono font-bold text-slate-900 text-sm mt-0.5" id="view-veh-plate"></div>
                </div>
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">VIN / Chassis</span>
                    <div class="font-mono text-slate-700 mt-0.5 truncate" id="view-veh-vin"></div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2">
                <div class="bg-slate-50 border border-slate-100 rounded-xl p-2.5 text-center">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block">Body Type</span>
                    <div class="font-bold text-slate-800 mt-0.5" id="view-veh-type"></div>
                </div>
                <div class="bg-slate-50 border border-slate-100 rounded-xl p-2.5 text-center">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block">Seating</span>
                    <div class="font-bold text-slate-800 mt-0.5" id="view-veh-seats"></div>
                </div>
                <div class="bg-slate-50 border border-slate-100 rounded-xl p-2.5 text-center">
                    <span class="text-[10px] uppercase font-bold text-slate-400 block">Odometer</span>
                    <div class="font-bold text-slate-800 mt-0.5" id="view-veh-mileage"></div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-1">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Registration Expiry</span>
                    <div class="mt-0.5" id="view-veh-reg"></div>
                </div>
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Insurance Expiry</span>
                    <div class="mt-0.5" id="view-veh-ins"></div>
                </div>
            </div>

            <div class="p-3 bg-red-50/70 border border-red-100 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-red-600 block">Suggested Rate Note</span>
                <div class="text-xs font-semibold text-slate-900 mt-0.5" id="view-veh-rate-note">-</div>
            </div>

            <div class="p-3 bg-slate-50 border border-slate-200/80 rounded-xl flex items-center justify-between text-[11px] text-slate-600">
                <div>Total Trips: <strong id="view-veh-trips" class="text-slate-900">0</strong></div>
                <div>Service Records: <strong id="view-veh-maint" class="text-slate-900">0</strong></div>
            </div>
        </div>

        <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex justify-end">
            <button type="button" onclick="closeViewVehicleModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-xl transition-colors cursor-pointer">
                Close
            </button>
        </div>
    </div>
</div>


<!-- 4. QUICK STATUS MODAL -->
<div id="modal-veh-status" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-xs w-full my-auto overflow-hidden">
        <div class="px-5 py-4 bg-white border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Change Unit Status</h4>
            <button type="button" onclick="closeVehStatusModal()" class="w-7 h-7 flex items-center justify-center text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg transition-colors">&times;</button>
        </div>

        <form method="POST" action="index.php?view=vehicles" class="p-5 space-y-3.5">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="vehicle_id" id="veh_status_id" value="">

            <div>
                <label class="block text-[11px] font-bold text-slate-400 uppercase mb-0.5">Vehicle</label>
                <div id="veh_status_display" class="font-bold text-xs text-slate-900"></div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">New Fleet Status</label>
                <select name="status" id="veh_status_select" required class="w-full px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <option value="Available">Available (Ready for Dispatch)</option>
                    <option value="Rented">Rented (Active On Trip)</option>
                    <option value="Maintenance">Maintenance (Service Bay)</option>
                    <option value="Inactive">Inactive (Grounded)</option>
                </select>
            </div>

            <div class="pt-2 flex justify-end gap-2">
                <button type="button" onclick="closeVehStatusModal()" class="px-3.5 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors shadow-xs cursor-pointer">
                    Update
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 5. DELETE VEHICLE MODAL -->
<div id="modal-delete-vehicle" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="p-6 text-center space-y-3.5">
            <div class="w-12 h-12 mx-auto rounded-full bg-red-50 border border-red-100 text-red-600 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
            </div>
            <h3 class="text-sm font-extrabold text-slate-900">Delete Fleet Record</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Are you sure you want to delete <strong id="delete-veh-name" class="text-slate-900"></strong> [<span id="delete-veh-plate" class="font-mono font-semibold"></span>]? This cannot be undone.
            </p>

            <form method="POST" action="index.php?view=vehicles" class="pt-2 flex justify-center gap-2">
                <input type="hidden" name="action" value="delete_vehicle">
                <input type="hidden" name="vehicle_id" id="delete_vehicle_id" value="">

                <button type="button" onclick="closeDeleteVehicleModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors shadow-xs cursor-pointer">
                    Confirm Delete
                </button>
            </form>
        </div>
    </div>
</div>
