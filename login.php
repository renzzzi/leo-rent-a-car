<?php
ob_start();
/**
 * Leo Rent-A-Car – Admin / Manager Login Landing Page
 */
session_start();

// Allow clearing a stale session via ?logout=1
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

// If already authenticated with a valid session, redirect to the operations system
if (!empty($_SESSION['user_id']) && !empty($_SESSION['username'])) {
    header('Location: public/index.php?view=bookings');
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        // Connect to the database
        $authenticated = false;
        if (file_exists(__DIR__ . '/config/database.php')) {
            try {
                $dbConfig = require __DIR__ . '/config/database.php';
                $port     = !empty($dbConfig['port']) ? ";port={$dbConfig['port']}" : '';
                $dsn      = "mysql:host={$dbConfig['host']}{$port};dbname={$dbConfig['dbname']};charset={$dbConfig['charset']}";

                $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT            => 3,
                ]);

                $stmt = $pdo->prepare("SELECT user_id, username, password_hash, role FROM users WHERE username = ? LIMIT 1");
                $stmt->execute([$username]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    $authenticated = true;
                    $_SESSION['user_id']  = $user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role']     = $user['role'];
                }
            } catch (\Throwable $e) {
                $error = 'Database connection failed. Please try again later.';
            }
        } else {
            $error = 'System configuration not found.';
        }

        if ($authenticated) {
            header('Location: public/index.php?view=bookings');
            exit;
        } elseif ($error === '') {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-[#F4F5F7]">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leo Rent-A-Car | Operations Sign In</title>

    <!-- Google Font: Inter (Preserved) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="public/assets/css/tailwind.min.css">
    <script src="public/assets/js/tailwind.js"></script>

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
                            lightred:  '#FEF2F2',
                            redborder: '#FECACA'
                        }
                    }
                }
            }
        };
    </script>

    <style>
        body, * {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        @keyframes cardEntrance {
            0% { opacity: 0; transform: translateY(12px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .login-shell-enter {
            animation: cardEntrance 0.35s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
    </style>
</head>
<body class="min-h-screen bg-[#F4F5F7] flex items-center justify-center p-4 sm:p-6 lg:p-8 text-slate-800 selection:bg-red-600 selection:text-white">

    <!-- Modern Split Dashboard Showcase Login Container -->
    <div class="login-shell-enter w-full max-w-5xl bg-white rounded-3xl border border-slate-200/80 shadow-xl overflow-hidden grid grid-cols-1 lg:grid-cols-12">

        <!-- Left Column: Sign In Form -->
        <div class="lg:col-span-5 p-7 sm:p-10 flex flex-col justify-between bg-white">
            <div>
                <!-- Brand Identity Header (Original Leo-rent-a-car.jpg Logo) -->
                <div class="flex items-center gap-3.5 pb-6 border-b border-slate-100">
                    <div class="w-14 h-14 rounded-2xl border border-red-200/90 bg-white p-1 flex items-center justify-center shadow-xs overflow-hidden shrink-0">
                        <img
                            src="public/assets/images/Leo-rent-a-car.jpg"
                            alt="Leo Rent-A-Car Logo"
                            class="w-full h-full object-contain rounded-xl"
                            onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'font-black text-red-600 text-lg\'>LEO</span>';"
                        >
                    </div>
                    <div>
                        <div class="text-lg font-extrabold tracking-tight text-slate-900 leading-tight">
                            Leo <span class="text-red-600">Rent-A-Car</span>
                        </div>
                        <div class="text-xs font-medium text-slate-400 mt-0.5">
                            Zamboanga City Operations Portal
                        </div>
                    </div>
                </div>

                <!-- Welcome Heading -->
                <div class="mt-7 mb-6">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold bg-red-50 text-red-600 border border-red-100 mb-3">
                        <span class="w-1.5 h-1.5 rounded-full bg-red-600"></span>
                        Admin &amp; Manager Access
                    </span>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Welcome Back</h1>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Sign in to manage fleet listings, check live vehicle availability, and dispatch reservations.
                    </p>
                </div>

                <!-- Error Alert -->
                <?php if ($error !== ''): ?>
                <div class="flex items-start gap-2.5 bg-red-50 border border-red-200 text-red-700 text-xs font-semibold px-4 py-3 rounded-2xl mb-5">
                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="" novalidate class="space-y-4">
                    <div>
                        <label for="username" class="block text-xs font-semibold text-slate-700 mb-1.5">Username</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </span>
                            <input
                                type="text"
                                id="username"
                                name="username"
                                value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                autocomplete="username"
                                required
                                placeholder="Enter operator username"
                                class="w-full pl-10 pr-3.5 py-2.5 text-xs font-medium text-slate-900 bg-slate-50/90 border border-slate-200 rounded-xl placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500 transition-all"
                            >
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-semibold text-slate-700 mb-1.5">Password</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                            </span>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                autocomplete="current-password"
                                required
                                placeholder="Enter your password"
                                class="w-full pl-10 pr-11 py-2.5 text-xs font-medium text-slate-900 bg-slate-50/90 border border-slate-200 rounded-xl placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500 transition-all"
                            >
                            <button
                                type="button"
                                class="cursor-pointer absolute inset-y-0 right-3 flex items-center text-slate-400 hover:text-red-600 transition-colors"
                                onclick="togglePassword()"
                                tabindex="-1"
                                aria-label="Toggle password visibility"
                            >
                                <svg id="eye-open" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg id="eye-closed" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            class="w-full flex items-center justify-center gap-2 bg-red-600 hover:bg-red-700 active:bg-red-800 text-white text-xs font-bold py-3 px-4 rounded-xl shadow-sm transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2"
                        >
                            <span>Sign In to Operations Dashboard</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                            </svg>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Footer Note -->
            <div class="pt-8 mt-6 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                <span>&copy; <?= date('Y') ?> <strong class="text-slate-600">Leo Rent-A-Car</strong></span>
                <a href="index.php" class="font-semibold text-red-600 hover:text-red-700 transition-colors">&larr; Back to Home</a>
            </div>
        </div>

        <!-- Right Column: Visual Fleet Dashboard Preview (Matches Main UI Cards & Red Branding) -->
        <div class="hidden lg:flex lg:col-span-7 bg-[#F6F7F9] p-7 border-l border-slate-100 flex-col justify-between">
            <!-- Top Preview Pill Bar -->
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2" id="preview-tabs">
                    <button type="button" onclick="setPreviewTab('all')" data-tab="all" class="preview-tab px-3.5 py-1.5 text-xs font-semibold bg-red-50 text-red-600 border border-red-200 rounded-xl transition-all cursor-pointer">All Fleet</button>
                    <button type="button" onclick="setPreviewTab('available')" data-tab="available" class="preview-tab px-3.5 py-1.5 text-xs font-medium bg-white text-slate-600 border border-slate-200/80 hover:border-red-200 hover:text-red-600 rounded-xl transition-all cursor-pointer">Available</button>
                    <button type="button" onclick="setPreviewTab('guard')" data-tab="guard" class="preview-tab px-3.5 py-1.5 text-xs font-medium bg-white text-slate-600 border border-slate-200/80 hover:border-red-200 hover:text-red-600 rounded-xl transition-all cursor-pointer">Schedule Guard</button>
                </div>
                <button type="button" id="sync-btn" onclick="triggerFleetSync()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-[11px] font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/80 rounded-xl shadow-2xs transition-all cursor-pointer">
                    <span id="sync-dot" class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                    <span id="sync-label">Live Fleet Sync</span>
                </button>
            </div>

            <!-- Featured Fleet Showcase Cards Grid -->
            <div class="grid grid-cols-2 gap-4 my-5" id="preview-cards-grid">
                <!-- Showcase Card 1 -->
                <div class="preview-card bg-white rounded-2xl p-3 border border-slate-200/70 shadow-sm flex flex-col transition-all" data-status="available">
                    <div class="relative h-40 w-full rounded-xl overflow-hidden bg-slate-100">
                        <img src="public/assets/images/cars/fortuner.jpg" alt="Toyota Fortuner GR-S" class="w-full h-full object-cover">
                        <a href="index.php#fleet" title="View in Public Fleet" class="w-7 h-7 rounded-full bg-black/35 hover:bg-red-600 backdrop-blur-xs text-white flex items-center justify-center absolute top-2.5 right-2.5 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16" /></svg>
                        </a>
                        <span class="absolute bottom-2.5 left-2.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-black/50 text-white backdrop-blur-md">
                            Available
                        </span>
                    </div>
                    <div class="pt-3 px-1">
                        <div class="text-xs font-bold text-slate-900">Toyota Fortuner GR-S 2.8</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Zamboanga Fleet &bull; 2024 Model</div>
                        <div class="grid grid-cols-3 gap-1.5 my-2.5">
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">7 Seats</div>
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">18,500 km</div>
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">4x4 SUV</div>
                        </div>
                        <div class="flex items-center justify-between pt-0.5">
                            <span class="text-sm font-extrabold text-slate-900 font-mono">NGA-8821</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-red-50 text-red-600 rounded-lg">₱3,800/day</span>
                        </div>
                    </div>
                </div>

                <!-- Showcase Card 2 -->
                <div class="preview-card bg-white rounded-2xl p-3 border border-slate-200/70 shadow-sm flex flex-col transition-all" data-status="rented">
                    <div class="relative h-40 w-full rounded-xl overflow-hidden bg-slate-100">
                        <img src="public/assets/images/cars/hiace.jpg" alt="Toyota HiAce Super Grandia" class="w-full h-full object-cover">
                        <a href="index.php#fleet" title="View in Public Fleet" class="w-7 h-7 rounded-full bg-black/35 hover:bg-red-600 backdrop-blur-xs text-white flex items-center justify-center absolute top-2.5 right-2.5 transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16" /></svg>
                        </a>
                        <span class="absolute bottom-2.5 left-2.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-red-600/85 text-white backdrop-blur-md">
                            Rented
                        </span>
                    </div>
                    <div class="pt-3 px-1">
                        <div class="text-xs font-bold text-slate-900">Toyota HiAce Super Grandia</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Executive Charter &bull; 2024 Model</div>
                        <div class="grid grid-cols-3 gap-1.5 my-2.5">
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">10 Seats</div>
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">24,300 km</div>
                            <div class="bg-slate-100 text-slate-600 text-[10px] font-medium py-1 px-1.5 rounded-lg text-center">Luxury Van</div>
                        </div>
                        <div class="flex items-center justify-between pt-0.5">
                            <span class="text-sm font-extrabold text-slate-900 font-mono">CAJ-5512</span>
                            <span class="px-2 py-0.5 text-[10px] font-semibold bg-red-50 text-red-600 rounded-lg">₱4,500/day</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Feature Highlights Banner -->
            <div id="schedule-guard-banner" class="bg-white rounded-2xl p-4 border border-slate-200/70 shadow-2xs flex items-center justify-between gap-4 transition-all">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-slate-900">Smart Schedule Conflict Protection</div>
                        <div id="guard-desc" class="text-[11px] text-slate-500">Automatically checks rental &amp; maintenance schedules and computes next available dates.</div>
                    </div>
                </div>
                <span id="guard-badge" class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full shrink-0">
                    Active
                </span>
            </div>
        </div>

    </div>

    <script>
        function togglePassword() {
            const pwField    = document.getElementById('password');
            const eyeOpen    = document.getElementById('eye-open');
            const eyeClosed  = document.getElementById('eye-closed');
            const isPassword = pwField.type === 'password';
            pwField.type     = isPassword ? 'text' : 'password';
            eyeOpen.classList.toggle('hidden', isPassword);
            eyeClosed.classList.toggle('hidden', !isPassword);
        }

        function setPreviewTab(tab) {
            document.querySelectorAll('.preview-tab').forEach(btn => {
                const active = btn.dataset.tab === tab;
                btn.classList.toggle('bg-red-50', active);
                btn.classList.toggle('text-red-600', active);
                btn.classList.toggle('border-red-200', active);
                btn.classList.toggle('font-semibold', active);
                btn.classList.toggle('bg-white', !active);
                btn.classList.toggle('text-slate-600', !active);
                btn.classList.toggle('border-slate-200/80', !active);
                btn.classList.toggle('font-medium', !active);
            });

            const cards  = document.querySelectorAll('.preview-card');
            const banner = document.getElementById('schedule-guard-banner');
            const desc   = document.getElementById('guard-desc');
            const badge  = document.getElementById('guard-badge');

            if (tab === 'available') {
                cards.forEach(c => {
                    const isAvail = c.dataset.status === 'available';
                    c.classList.toggle('opacity-40', !isAvail);
                    c.classList.toggle('ring-2', isAvail);
                    c.classList.toggle('ring-emerald-400/60', isAvail);
                });
                banner.classList.remove('ring-2', 'ring-red-500/40', 'border-red-300');
                desc.textContent = 'Showing ready-to-dispatch vehicles available for immediate booking.';
                badge.textContent = '1 Ready';
            } else if (tab === 'guard') {
                cards.forEach(c => {
                    c.classList.remove('opacity-40', 'ring-2', 'ring-emerald-400/60');
                });
                banner.classList.add('ring-2', 'ring-red-500/40', 'border-red-300');
                desc.textContent = 'Zero double-bookings: NGA-8821 & CAJ-5512 schedules verified against active trips.';
                badge.textContent = 'Verified';
            } else {
                cards.forEach(c => {
                    c.classList.remove('opacity-40', 'ring-2', 'ring-emerald-400/60');
                });
                banner.classList.remove('ring-2', 'ring-red-500/40', 'border-red-300');
                desc.textContent = 'Automatically checks rental & maintenance schedules and computes next available dates.';
                badge.textContent = 'Active';
            }
        }

        function triggerFleetSync() {
            const label = document.getElementById('sync-label');
            const dot   = document.getElementById('sync-dot');
            label.textContent = 'Syncing...';
            dot.classList.add('animate-ping');
            setTimeout(() => {
                dot.classList.remove('animate-ping');
                label.textContent = 'Synced Now';
                setTimeout(() => {
                    label.textContent = 'Live Fleet Sync';
                }, 2000);
            }, 600);
        }

        document.getElementById('username').focus();
    </script>

</body>
</html>
<?php
if (ob_get_level() > 0) {
    ob_end_flush();
}
?>
