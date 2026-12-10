<?php
use App\Users\UsersService;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Role gate: Only the Owner can manage user accounts
$currentRole   = $_SESSION['role'] ?? '';
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

if ($currentRole !== 'Owner') {
    echo '<div class="max-w-2xl mx-auto my-16 p-8 bg-white border border-red-200/80 rounded-2xl text-center shadow-sm">
            <div class="w-12 h-12 mx-auto rounded-full bg-red-50 text-red-600 flex items-center justify-center mb-3 border border-red-100">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m0 0v2m0-2h2m-2 0H10m4-11a4 4 0 00-8 0v4h8V4z" />
                </svg>
            </div>
            <h3 class="text-base font-extrabold text-slate-900 mb-1">Access Restricted &bull; Owner Privilege Only</h3>
            <p class="text-xs text-slate-500 max-w-md mx-auto mb-4">
                Managing Manager user accounts is strictly reserved for the business Owner. Your current role is <strong>' . htmlspecialchars($currentRole) . '</strong>.
            </p>
            <a href="index.php?view=bookings" class="inline-block px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-lg shadow-sm transition-colors">
                Return to Bookings
            </a>
          </div>';
    return;
}

$usersService = new UsersService();

$flashSuccess = '';
$flashError   = '';

if (!empty($_GET['msg'])) {
    $flashSuccess = match ($_GET['msg']) {
        'created'          => 'New account created successfully.',
        'updated'          => 'Account updated successfully.',
        'password_reset'  => 'Password successfully updated.',
        'deleted'          => 'User account deleted successfully.',
        default            => ''
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'create_user') {
            $usersService->createUser($_POST);
            header('Location: index.php?view=users&msg=created');
            exit;
        }

        if ($action === 'update_user') {
            $targetId = (int)($_POST['target_user_id'] ?? 0);
            $usersService->updateUser($targetId, $_POST, $currentUserId);
            header('Location: index.php?view=users&msg=updated');
            exit;
        }

        if ($action === 'reset_password') {
            $targetId = (int)($_POST['target_user_id'] ?? 0);
            $newPw    = $_POST['new_password'] ?? '';
            $usersService->resetPassword($targetId, $newPw);
            header('Location: index.php?view=users&msg=password_reset');
            exit;
        }

        if ($action === 'delete_user') {
            $targetId = (int)($_POST['target_user_id'] ?? 0);
            $usersService->deleteUser($targetId, $currentUserId);
            header('Location: index.php?view=users&msg=deleted');
            exit;
        }
    } catch (\Throwable $e) {
        $flashError = $e->getMessage();
    }
}

$selectedRole = $_GET['role'] ?? 'all';
$searchTerm   = trim($_GET['search'] ?? '');

$filterParams = [
    'role'   => $selectedRole,
    'search' => $searchTerm,
];

$stats = [
    'total_users'   => 0,
    'owner_count'   => 0,
    'manager_count' => 0,
];
$users = [];

try {
    $stats = $usersService->getStats();
    $users = $usersService->getUsers($filterParams);
} catch (\Throwable $e) {
    $flashError = 'Database error: ' . $e->getMessage();
}
?>

<!-- Main Container -->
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

    <!-- Role Filter Pills & Summary Chips (Sticky) -->
    <div class="sticky-filter-bar flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <?php
            $roleTabs = [
                'all'     => 'All',
                'Manager' => 'Managers',
                'Owner'   => 'Owners',
            ];
            foreach ($roleTabs as $rVal => $rLabel):
                $isActive = ($selectedRole === $rVal);
            ?>
            <a
                href="index.php?view=users<?= $rVal !== 'all' ? '&role=' . urlencode($rVal) : '' ?><?= $searchTerm !== '' ? '&search=' . urlencode($searchTerm) : '' ?>"
                class="px-4 py-2 text-xs rounded-xl transition-all <?= $isActive
                    ? 'bg-red-50 text-red-600 border border-red-300 font-semibold shadow-2xs'
                    : 'bg-white text-slate-700 border border-slate-200/80 hover:border-slate-300 font-medium shadow-2xs' ?>"
            >
                <?= htmlspecialchars($rLabel) ?>
            </a>
            <?php endforeach; ?>

            <?php if ($searchTerm !== '' || $selectedRole !== 'all'): ?>
            <a
                href="index.php?view=users"
                class="px-3 py-2 text-xs font-semibold text-red-600 hover:text-red-700 hover:bg-red-50 rounded-xl transition-colors"
            >
                Reset
            </a>
            <?php endif; ?>
        </div>

        <div class="flex items-center gap-2 flex-wrap text-[11px]">
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-slate-600 font-medium shadow-2xs">
                Total Accounts: <strong class="text-slate-900"><?= (int)$stats['total_users'] ?></strong>
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-slate-600 font-medium shadow-2xs">
                Managers: <strong class="text-slate-900"><?= (int)$stats['manager_count'] ?></strong>
            </span>
            <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200/80 text-red-600 font-medium shadow-2xs">
                Owners: <strong><?= (int)$stats['owner_count'] ?></strong>
            </span>
        </div>
    </div>

    <!-- Users Table Card -->
    <div class="bg-white border border-slate-200/70 rounded-2xl shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-100 text-slate-500">
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Account ID</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Username</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">System Role</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Bookings Logged</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider">Created Timestamp</th>
                        <th class="py-3.5 px-4 font-bold text-[11px] uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <?php foreach ($users as $u):
                        $isCurrent = ($u['user_id'] === $currentUserId);
                    ?>
                    <tr class="hover:bg-slate-50/80 transition-colors <?= $isCurrent ? 'bg-red-50/20' : '' ?>">

                        <!-- Account ID -->
                        <td class="py-3.5 px-4 whitespace-nowrap font-mono text-slate-600 font-bold">
                            #USR-<?= str_pad((string)$u['user_id'], 3, '0', STR_PAD_LEFT) ?>
                        </td>

                        <!-- Username -->
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-xl bg-red-50 text-red-600 border border-red-100 font-bold text-xs flex items-center justify-center">
                                    <?= htmlspecialchars(strtoupper(substr($u['username'], 0, 2))) ?>
                                </div>
                                <div>
                                    <span class="font-bold text-slate-900 font-mono text-xs">
                                        <?= htmlspecialchars($u['username']) ?>
                                    </span>
                                    <?php if ($isCurrent): ?>
                                        <span class="ml-1.5 px-2 py-0.5 text-[10px] font-semibold bg-red-50 text-red-600 border border-red-200 rounded-full">
                                            Active Session
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>

                        <!-- Role -->
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <?php if ($u['role'] === 'Owner'): ?>
                                <span class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider bg-red-50 text-red-700 border border-red-200/80 rounded-full">
                                    Owner
                                </span>
                            <?php else: ?>
                                <span class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider bg-slate-100 text-slate-700 rounded-full">
                                    Manager
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- Bookings created -->
                        <td class="py-3.5 px-4 whitespace-nowrap">
                            <span class="font-bold text-slate-800"><?= (int)$u['total_created_bookings'] ?></span>
                            <span class="text-slate-400">bookings handled</span>
                        </td>

                        <!-- Created Timestamp -->
                        <td class="py-3.5 px-4 whitespace-nowrap text-slate-500">
                            <?= htmlspecialchars($u['created_at_fmt']) ?>
                        </td>

                        <!-- Actions -->
                        <td class="py-3.5 px-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-1.5">
                                <button
                                    type="button"
                                    onclick="openResetPasswordModal(<?= $u['user_id'] ?>, '<?= htmlspecialchars($u['username']) ?>')"
                                    title="Reset Password"
                                    class="p-1.5 text-slate-500 hover:text-amber-700 hover:bg-amber-50 rounded-lg transition cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                                    </svg>
                                </button>

                                <button
                                    type="button"
                                    onclick="openEditUserModal(<?= $u['user_id'] ?>, '<?= htmlspecialchars($u['username']) ?>', '<?= htmlspecialchars($u['role']) ?>')"
                                    title="Edit Account Details"
                                    class="p-1.5 text-slate-500 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>

                                <?php if (!$isCurrent): ?>
                                <button
                                    type="button"
                                    onclick="openDeleteUserModal(<?= $u['user_id'] ?>, '<?= htmlspecialchars($u['username']) ?>')"
                                    title="Delete Account"
                                    class="p-1.5 text-slate-500 hover:text-red-600 hover:bg-red-50 rounded-lg transition cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>

                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex items-center justify-between pt-2 text-xs font-medium text-slate-600">
        <div>
            Showing <strong class="text-slate-900">1 - <?= count($users) ?></strong> of <strong class="text-slate-900"><?= count($users) ?></strong> accounts
        </div>
        <div class="flex items-center gap-1.5">
            <span class="w-8 h-8 rounded-lg bg-red-600 text-white font-semibold flex items-center justify-center shadow-xs">1</span>
        </div>
    </div>

</div>


<!-- =========================================================================
     USERS MODALS
     ========================================================================= -->

<!-- 1. CREATE USER MODAL -->
<div id="modal-create-user" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-red-50 text-red-600 flex items-center justify-center border border-red-100/80">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Create Manager Account</h3>
                    <p class="text-[11px] text-slate-500 font-medium">Add portal operator credentials</p>
                </div>
            </div>
            <button type="button" onclick="closeCreateUserModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=users" class="p-6 space-y-4">
            <input type="hidden" name="action" value="create_user">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Username *</label>
                <input type="text" name="username" required placeholder="e.g. manager_sarah" class="w-full px-3 py-2 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                <p class="text-[10px] text-slate-400 mt-1">Letters, numbers, underscores (3-30 chars).</p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Password *</label>
                <input type="password" name="password" required minlength="6" placeholder="At least 6 characters" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Account Role *</label>
                <select name="role" class="w-full px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <option value="Manager" selected>Manager (Standard Operational Rights)</option>
                    <option value="Owner">Owner (Full Business Rights)</option>
                </select>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeCreateUserModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition">
                    Create Account
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 2. EDIT USER MODAL -->
<div id="modal-edit-user" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100/80">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Edit Account Details</h3>
                    <p class="text-[11px] text-slate-500 font-medium">Update username and role</p>
                </div>
            </div>
            <button type="button" onclick="closeEditUserModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=users" class="p-6 space-y-4">
            <input type="hidden" name="action" value="update_user">
            <input type="hidden" name="target_user_id" id="edit_user_id" value="">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Username *</label>
                <input type="text" name="username" id="edit_user_username" required class="w-full px-3 py-2 text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Account Role *</label>
                <select name="role" id="edit_user_role" class="w-full px-3 py-2 text-xs font-semibold bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    <option value="Manager">Manager</option>
                    <option value="Owner">Owner</option>
                </select>
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeEditUserModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm transition">
                    Update Account
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 3. RESET PASSWORD MODAL -->
<div id="modal-reset-password" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="px-6 py-4 bg-white text-slate-900 flex items-center justify-between border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100/80">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Reset Account Password</h3>
                    <p class="text-[11px] text-slate-500 font-medium">Assign a new sign-in password</p>
                </div>
            </div>
            <button type="button" onclick="closeResetPasswordModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 flex items-center justify-center text-lg">&times;</button>
        </div>

        <form method="POST" action="index.php?view=users" class="p-6 space-y-4">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="target_user_id" id="reset_user_id" value="">

            <div>
                <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Target Account</label>
                <div id="reset_username_display" class="font-extrabold font-mono text-sm text-slate-900 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg"></div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">New Password *</label>
                <input type="password" name="new_password" required minlength="6" placeholder="Enter new password" class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
            </div>

            <div class="pt-4 border-t border-slate-100 flex justify-end gap-2.5">
                <button type="button" onclick="closeResetPasswordModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-lg shadow-sm transition">
                    Update Password
                </button>
            </div>
        </form>
    </div>
</div>


<!-- 4. DELETE USER MODAL -->
<div id="modal-delete-user" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 modal-backdrop-custom overflow-y-auto">
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xl max-w-sm w-full my-auto overflow-hidden">
        <div class="p-6 text-center space-y-3">
            <div class="w-12 h-12 mx-auto rounded-full bg-red-50 text-red-600 border border-red-100/80 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
            </div>
            <h3 class="text-sm font-bold text-slate-900">Delete User Account</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Are you sure you want to permanently delete account <strong id="delete-username-display" class="font-mono text-slate-900"></strong>?
            </p>

            <form method="POST" action="index.php?view=users" class="pt-3 flex justify-center gap-2.5">
                <input type="hidden" name="action" value="delete_user">
                <input type="hidden" name="target_user_id" id="delete_user_id" value="">

                <button type="button" onclick="closeDeleteUserModal()" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg shadow-sm transition">
                    Confirm Delete
                </button>
            </form>
        </div>
    </div>
</div>

