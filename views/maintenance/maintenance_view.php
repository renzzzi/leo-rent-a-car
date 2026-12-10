<?php
use App\Maintenance\MaintenanceService;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$maintenanceService = new MaintenanceService();

$flashSuccess = '';
$flashError   = '';

if (!empty($_GET['msg'])) {
    $flashSuccess = match ($_GET['msg']) {
        'created' => 'Maintenance record logged successfully.',
        'updated' => 'Maintenance log updated successfully.',
        'deleted' => 'Maintenance record removed.',
        default   => ''
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'create_maintenance') {
            $maintenanceService->createLog($_POST);
            header('Location: index.php?view=maintenance&msg=created');
            exit;
        }

        if ($action === 'update_maintenance') {
            $logId = (int)($_POST['maintenance_id'] ?? 0);
            $maintenanceService->updateLog($logId, $_POST);
            header('Location: index.php?view=maintenance&msg=updated');
            exit;
        }

        if ($action === 'delete_maintenance') {
            $logId = (int)($_POST['maintenance_id'] ?? 0);
            $maintenanceService->deleteLog($logId);
            header('Location: index.php?view=maintenance&msg=deleted');
            exit;
        }
    } catch (\Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$selectedVehicle = $_GET['vehicle_id'] ?? 'all';
$searchTerm      = trim($_GET['search'] ?? '');
$dateFrom        = trim($_GET['date_from'] ?? '');
$dateTo          = trim($_GET['date_to'] ?? '');
$currentPage     = max(1, (int)($_GET['page'] ?? 1));

$filterParams = [
    'vehicle_id' => $selectedVehicle,
    'search'     => $searchTerm,
    'date_from'  => $dateFrom,
    'date_to'    => $dateTo,
];

$stats = [
    'total_maintenance_logs'  => 0,
    'vehicles_in_maintenance' => 0,
    'logs_this_month'         => 0,
];
$allLogs  = [];
$vehicles = [];

try {
    $stats    = $maintenanceService->getStats();
    $allLogs  = $maintenanceService->getLogs($filterParams);
    $vehicles = $maintenanceService->getVehicles();
} catch (\Throwable $e) {
    $flashError = 'Database error: ' . $e->getMessage();
}

$perPage       = 10;
$totalFiltered = count($allLogs);
$totalPages    = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) $currentPage = $totalPages;
$offset   = ($currentPage - 1) * $perPage;
$logs     = array_slice($allLogs, $offset, $perPage);
$showFrom = $totalFiltered > 0 ? $offset + 1 : 0;
$showTo   = min($offset + $perPage, $totalFiltered);

$buildMaintUrl = function (array $overrides = []) use ($selectedVehicle, $searchTerm, $dateFrom, $dateTo, $currentPage): string {
    $params = array_merge([
        'view'       => 'maintenance',
        'vehicle_id' => $selectedVehicle,
        'search'     => $searchTerm,
        'date_from'  => $dateFrom,
        'date_to'    => $dateTo,
        'page'       => $currentPage,
    ], $overrides);
    foreach (['vehicle_id' => 'all', 'search' => '', 'date_from' => '', 'date_to' => '', 'page' => 1] as $k => $def) {
        if ($params[$k] === $def || $params[$k] === '') unset($params[$k]);
    }
    return 'index.php?' . http_build_query($params);
};
$hasExtraFilters = ($selectedVehicle !== 'all' || $dateFrom !== '' || $dateTo !== '');
?>

<div class="space-y-5">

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

    <!-- Filter Pills & Summary Metrics Row (Sticky) -->
    <div class="sticky-filter-bar flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <a
                href="index.php?view=maintenance"
                class="px-4 py-2 text-xs rounded-xl transition-all <?= ($selectedVehicle === 'all' && !$hasExtraFilters)
                    ? 'bg-red-50 text-red-600 border border-red-300 font-semibold shadow-2xs'
                    : 'bg-white text-slate-700 border border-slate-200/80 hover:border-slate-300 font-medium shadow-2xs' ?>"
            >
                All Logs
            </a>

            <button
                type="button"
                onclick="document.getElementById('maint-more-filters').classList.toggle('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 text-xs rounded-xl border transition-all cursor-pointer shadow-2xs <?= $hasExtraFilters
                    ? 'bg-red-50/70 text-red-600 border-red-200 font-semibold'
                    : 'bg-white text-slate-700 border-slate-200/80 hover:border-slate-300 font-medium' ?>"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                </svg>
                <span>More Filters</span>
            </button>

            <?php if ($searchTerm !== '' || $hasExtraFilters): ?>
            <a
                href="index.php?view=maintenance"
                class="px-3 py-2 text-xs font-semibold text-red-600 hover:text-red-700 hover:bg-red-50 rounded-xl transition-colors"
            >
                Reset
            </a>
            <?php endif; ?>
        </div>

        <!-- Compact Summary Chips -->
        <div class="flex items-center gap-2 flex-wrap text-[11px]">
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-slate-600 font-medium shadow-2xs">
                Total Logs: <strong class="text-slate-900"><?= (int)$stats['total_maintenance_logs'] ?></strong>
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-amber-700 font-medium shadow-2xs">
                In Service Bay: <strong><?= (int)$stats['vehicles_in_maintenance'] ?></strong>
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-red-600 font-medium shadow-2xs">
                This Month: <strong><?= (int)$stats['logs_this_month'] ?></strong>
            </span>
        </div>
    </div>

    <!-- Collapsible Vehicle & Date Filter Drawer -->
    <div id="maint-more-filters" class="<?= $hasExtraFilters ? '' : 'hidden' ?> bg-white border border-slate-200/70 rounded-2xl p-4 shadow-2xs">
        <form method="GET" action="index.php" class="flex flex-wrap items-center gap-2.5">
            <input type="hidden" name="view" value="maintenance">
            <?php if ($searchTerm !== ''): ?><input type="hidden" name="search" value="<?= htmlspecialchars($searchTerm) ?>"><?php endif; ?>

            <select
                name="vehicle_id"
                class="px-3 py-1.5 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl text-slate-700 focus:outline-none focus:border-red-500"
            >
                <option value="all">All Fleet Vehicles</option>
                <?php foreach ($vehicles as $veh): ?>
                    <option value="<?= $veh['vehicle_id'] ?>" <?= (string)$selectedVehicle === (string)$veh['vehicle_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($veh['make'] . ' ' . $veh['model'] . ' [' . $veh['license_plate'] . ']') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-xl">
                <span class="text-[11px] font-bold text-slate-400 uppercase">From</span>
                <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="text-xs bg-transparent text-slate-800 focus:outline-none">
            </div>

            <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-xl">
                <span class="text-[11px] font-bold text-slate-400 uppercase">To</span>
                <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="text-xs bg-transparent text-slate-800 focus:outline-none">
            </div>

            <button type="submit" class="px-4 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-xl transition-colors cursor-pointer">
                Apply Filters
            </button>
        </form>
    </div>

    <!-- Maintenance Data Table Card (With Vehicle Photo Thumbnails) -->
    <div class="bg-white border border-slate-200/70 rounded-2xl shadow-2xs overflow-hidden">
        <?php if (empty($logs)): ?>
        <div class="py-16 text-center">
            <div class="w-12 h-12 mx-auto rounded-2xl bg-red-50 border border-red-100 text-red-600 flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                </svg>
            </div>
            <h3 class="text-sm font-bold text-slate-900">No Service Logs Found</h3>
            <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
                No maintenance records match your search or date criteria.
            </p>
            <div class="mt-4">
                <button type="button" onclick="openCreateMaintenanceModal()" class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors cursor-pointer">
                    + Log Service
                </button>
            </div>
        </div>
        <?php else: ?>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500">
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Log #</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Serviced Vehicle</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Service Type</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Service Date</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Odometer</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Work Notes</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($logs as $l): ?>
                    <tr class="hover:bg-slate-50/80 transition-colors">

                        <!-- ID -->
                        <td class="py-3.5 px-4 whitespace-nowrap font-mono font-semibold text-slate-700">
                            #M-<?= str_pad((string)$l['maintenance_id'], 4, '0', STR_PAD_LEFT) ?>
                        </td>

                        <!-- Serviced Vehicle with Car Photo -->
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <div class="flex items-center gap-3">
                                <img
                                    src="<?= htmlspecialchars($l['vehicle_image'] ?? 'assets/images/cars/fortuner.jpg') ?>"
                                    alt="<?= htmlspecialchars($l['vehicle_name']) ?>"
                                    class="w-14 h-10 rounded-lg object-cover border border-slate-200/80 shrink-0"
                                    onerror="this.onerror=null; this.src='assets/images/cars/fortuner.jpg';"
                                >
                                <div>
                                    <div class="font-bold text-slate-900">
                                        <?= htmlspecialchars($l['vehicle_make'] . ' ' . $l['vehicle_model']) ?>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-[11px] text-slate-400 mt-0.5">
                                        <span class="font-mono font-semibold bg-slate-100 px-1.5 py-0.5 rounded-md text-slate-700">
                                            <?= htmlspecialchars($l['vehicle_plate']) ?>
                                        </span>
                                        <span>&bull; <?= htmlspecialchars($l['vehicle_type']) ?></span>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <!-- Service Type -->
                        <td class="py-3.5 px-4">
                            <span class="font-bold text-slate-900">
                                <?= htmlspecialchars($l['service_type']) ?>
                            </span>
                        </td>

                        <!-- Service Date -->
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-700 font-medium">
                            <?= htmlspecialchars($l['service_date_fmt']) ?>
                        </td>

                        <!-- Mileage -->
                        <td class="py-3.5 px-4 whitespace-nowrap font-mono font-semibold text-slate-800">
                            <?= htmlspecialchars($l['formatted_mileage']) ?>
                        </td>

                        <!-- Notes -->
                        <td class="py-3.5 px-4">
                            <div class="max-w-[220px] truncate text-slate-500" title="<?= htmlspecialchars($l['notes'] ?? '') ?>">
                                <?= !empty($l['notes']) ? htmlspecialchars($l['notes']) : '<span class="text-slate-400">-</span>' ?>
                            </div>
                        </td>

                        <!-- Actions -->
                        <td class="py-3.5 px-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1">
                                <button
                                    type="button"
                                    onclick="viewMaintenanceDetails(<?= htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8') ?>)"
                                    title="View Service Details"
                                    class="p-1.5 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    onclick="openEditMaintenanceModal(<?= htmlspecialchars(json_encode($l), ENT_QUOTES, 'UTF-8') ?>)"
                                    title="Edit Service Record"
                                    class="p-1.5 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    onclick="openDeleteMaintenanceModal(<?= $l['maintenance_id'] ?>, '<?= htmlspecialchars($l['service_type']) ?>', '<?= htmlspecialchars($l['vehicle_plate']) ?>')"
                                    title="Delete Record"
                                    class="p-1.5 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                            </div>
                        </td>

                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($totalFiltered > 0): ?>
    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
        <div class="text-xs font-medium text-slate-600">
            Showing <strong class="text-slate-900"><?= $showFrom ?> - <?= $showTo ?></strong> of <strong class="text-slate-900"><?= $totalFiltered ?></strong> service logs
        </div>
        <div class="flex items-center gap-1.5">
            <a href="<?= $currentPage > 1 ? htmlspecialchars($buildMaintUrl(['page' => $currentPage - 1])) : 'javascript:void(0)' ?>" class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs <?= $currentPage > 1 ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            </a>
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?= htmlspecialchars($buildMaintUrl(['page' => $p])) ?>" class="w-8 h-8 rounded-lg flex items-center justify-center text-xs font-semibold <?= $p === $currentPage ? 'bg-red-600 text-white shadow-xs' : 'bg-white border border-slate-200/80 text-slate-700 hover:border-slate-300' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <a href="<?= $currentPage < $totalPages ? htmlspecialchars($buildMaintUrl(['page' => $currentPage + 1])) : 'javascript:void(0)' ?>" class="w-8 h-8 rounded-lg bg-white border border-slate-200/80 flex items-center justify-center text-xs <?= $currentPage < $totalPages ? 'text-slate-600 hover:border-slate-300' : 'text-slate-300 pointer-events-none' ?>">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
            </a>
        </div>
    </div>
    <?php endif; ?>

</div>


<!-- =========================================================================
     MAINTENANCE MODALS
     ========================================================================= -->

<!-- 1. CREATE MAINTENANCE MODAL -->
<div id="modal-create-maintenance" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-md w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center border border-red-100/80">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Log Vehicle Maintenance</h3>
                    <p class="text-[11px] text-slate-500 font-medium">Schedule service or record completed maintenance</p>
                </div>
            </div>
            <button type="button" onclick="closeCreateMaintenanceModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=maintenance" class="p-6 space-y-4">
            <input type="hidden" name="action" value="create_maintenance">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Vehicle *</label>
                <select name="vehicle_id" id="create_maint_veh_id" required onchange="updateOdometerPlaceholder(this)" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <option value="">-- Choose Serviced Vehicle --</option>
                    <?php foreach ($vehicles as $veh): ?>
                        <option value="<?= $veh['vehicle_id'] ?>" data-mileage="<?= (int)$veh['mileage'] ?>">
                            <?= htmlspecialchars($veh['make'] . ' ' . $veh['model'] . ' [' . $veh['license_plate'] . ']') ?> (Current: <?= number_format($veh['mileage']) ?> km)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Service Type *</label>
                <input type="text" name="service_type" required placeholder="e.g. Periodic Maintenance, Brake Pad Replacement" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Start Date *</label>
                    <input type="date" name="service_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">End Date</label>
                    <input type="date" name="service_end_date" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Mileage (km) *</label>
                    <input type="number" name="mileage" id="create_maint_mileage" min="0" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Update Vehicle Duty Status</label>
                <select name="vehicle_status_after" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <option value="">-- Keep Current Status --</option>
                    <option value="Available">Set Vehicle to Available (Work Finished)</option>
                    <option value="Maintenance">Keep in Maintenance (Still in Bay)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Service Notes &amp; Replaced Parts</label>
                <textarea name="notes" rows="3" placeholder="e.g. Synthetic oil replaced, genuine brake pads installed, tire rotation performed..." class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"></textarea>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeCreateMaintenanceModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition">
                    Save Service Record
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 2. EDIT MAINTENANCE MODAL -->
<div id="modal-edit-maintenance" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-md w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100/80">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Edit Service Record <span id="edit-maint-id-display" class="font-mono text-red-600 text-xs font-semibold"></span></h3>
                    <p class="text-[11px] text-slate-500 font-medium">Update maintenance log details</p>
                </div>
            </div>
            <button type="button" onclick="closeEditMaintenanceModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=maintenance" class="p-6 space-y-4">
            <input type="hidden" name="action" value="update_maintenance">
            <input type="hidden" name="maintenance_id" id="edit_maint_id" value="">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Vehicle *</label>
                <select name="vehicle_id" id="edit_maint_vehicle_id" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <?php foreach ($vehicles as $veh): ?>
                        <option value="<?= $veh['vehicle_id'] ?>">
                            <?= htmlspecialchars($veh['make'] . ' ' . $veh['model'] . ' [' . $veh['license_plate'] . ']') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Service Type *</label>
                <input type="text" name="service_type" id="edit_maint_service_type" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Start Date *</label>
                    <input type="date" name="service_date" id="edit_maint_date" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">End Date</label>
                    <input type="date" name="service_end_date" id="edit_maint_end_date" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Mileage (km) *</label>
                    <input type="number" name="mileage" id="edit_maint_mileage" min="0" required class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes</label>
                <textarea name="notes" id="edit_maint_notes" rows="3" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"></textarea>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeEditMaintenanceModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm transition">
                    Update Record
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 3. VIEW MAINTENANCE MODAL -->
<div id="modal-view-maintenance" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-600 flex items-center justify-center border border-slate-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
                <div>
                    <div class="text-[10px] uppercase font-bold tracking-wider text-slate-400">Service Record Details</div>
                    <div class="text-sm font-extrabold font-mono text-slate-900" id="view-maint-id"></div>
                </div>
            </div>
            <button type="button" onclick="closeViewMaintenanceModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <div class="p-6 space-y-4 text-xs">
            <div class="p-3 bg-slate-50 border border-slate-200/80 rounded-xl flex items-center gap-3">
                <img id="view-maint-photo" src="assets/images/cars/fortuner.jpg" alt="Vehicle" class="w-16 h-12 rounded-lg object-cover border border-slate-200 shrink-0">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Vehicle</span>
                    <div class="font-extrabold text-slate-900 text-sm mt-0.5" id="view-maint-veh"></div>
                    <div class="font-mono text-slate-500 font-semibold text-xs" id="view-maint-plate"></div>
                </div>
            </div>

            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400">Service Type</span>
                <div class="font-bold text-slate-800 text-sm mt-0.5" id="view-maint-type"></div>
            </div>

            <div class="grid grid-cols-2 gap-3 pb-3 border-b border-slate-100">
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Date</span>
                    <div class="text-slate-800 font-medium mt-0.5" id="view-maint-date"></div>
                </div>
                <div>
                    <span class="text-[10px] uppercase font-bold text-slate-400">Odometer</span>
                    <div class="font-mono font-bold text-slate-800 mt-0.5" id="view-maint-mileage"></div>
                </div>
            </div>

            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400">Service Notes</span>
                <div class="p-3 bg-slate-50 border border-slate-200/80 rounded-xl text-slate-600 text-xs mt-1" id="view-maint-notes"></div>
            </div>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex justify-end">
            <button type="button" onclick="closeViewMaintenanceModal()" class="px-4 py-2 text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-lg shadow-sm transition">
                Close
            </button>
        </div>
    </div>
</div>


<!-- 4. DELETE MAINTENANCE MODAL -->
<div id="modal-delete-maintenance" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="p-6 text-center space-y-3">
            <div class="w-12 h-12 mx-auto rounded-full bg-red-50 text-red-600 border border-red-100/80 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
            </div>
            <h3 class="text-sm font-bold text-slate-900">Delete Maintenance Log</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Are you sure you want to delete <strong id="delete-maint-type" class="text-slate-900"></strong> for [<span id="delete-maint-plate" class="font-mono"></span>]?
            </p>

            <form method="POST" action="index.php?view=maintenance" class="pt-3 flex justify-center gap-2.5">
                <input type="hidden" name="action" value="delete_maintenance">
                <input type="hidden" name="maintenance_id" id="delete_maintenance_id" value="">

                <button type="button" onclick="closeDeleteMaintenanceModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition">
                    Confirm Delete
                </button>
            </form>
        </div>
    </div>
</div>

