<?php
/**
 * Leo Rent-A-Car – Public Landing Page
 */
session_start();

$isLoggedIn = !empty($_SESSION['user_id']) && !empty($_SESSION['username']);

/**
 * Resolve a vehicle's image path from image_url or model/type keywords.
 */
function resolveVehicleImage(array $vehicle): string {
    if (!empty($vehicle['image_url'])) {
        $url = trim((string)$vehicle['image_url']);
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, 'public/')) {
            return $url;
        }
        return 'public/assets/images/cars/' . ltrim($url, '/');
    }

    $model = strtolower((string)($vehicle['model'] ?? ''));
    $type  = strtolower((string)($vehicle['type'] ?? ''));

    $map = [
        'fortuner' => 'fortuner.jpg',
        'hiace'    => 'hiace.jpg',
        'grandia'  => 'hiace.jpg',
        'innova'   => 'innova.jpg',
        'vios'     => 'vios.jpg',
        'everest'  => 'everest.jpg',
        'urvan'    => 'urvan.jpg',
        'montero'  => 'montero.jpg',
        'pickup'   => 'pickup.jpg',
        'hilux'    => 'pickup.jpg',
        'ranger'   => 'pickup.jpg',
    ];

    foreach ($map as $keyword => $file) {
        if (str_contains($model, $keyword) || str_contains($type, $keyword)) {
            return 'public/assets/images/cars/' . $file;
        }
    }

    return 'public/assets/images/cars/fortuner.jpg';
}

/**
 * Normalize corrupted currency (₱) or bullet (•) characters in rate notes.
 */
function sanitizeRateNote(string $note): string {
    $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $note);
    if ($clean === false) {
        $clean = $note;
    }
    $clean = str_replace(['â‚±', 'â€¢'], ['₱', '•'], $clean);
    $clean = preg_replace('/\s*[\x{FFFD}\x00-\x1F\x7F]+\s*/u', ' • ', $clean) ?? $clean;
    $clean = preg_replace('/(?<!\w)\?(?=\d)/u', '₱', $clean) ?? $clean;
    $clean = preg_replace('/\s+\?\s+(?=₱)/u', ' • ', $clean) ?? $clean;
    $clean = preg_replace('/\s{2,}(?=₱)/u', ' • ', $clean) ?? $clean;
    $clean = preg_replace('/\s{2,}/', ' ', $clean) ?? $clean;
    $clean = preg_replace('/\bself[\s-]*drive\b/i', 'city rate', $clean) ?? $clean;
    return trim($clean);
}

// Curated fallback fleet in case the database is not yet initialized
$fallbackFleet = [
    [
        'make'                => 'Toyota',
        'model'               => 'Fortuner GR-S 2.8',
        'year'                => 2024,
        'type'                => 'SUV',
        'seating_capacity'    => 7,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/fortuner.jpg',
        'suggested_rate_note' => '₱3,800/day city rate • ₱4,500/day with driver',
    ],
    [
        'make'                => 'Toyota',
        'model'               => 'HiAce Super Grandia',
        'year'                => 2024,
        'type'                => 'Van',
        'seating_capacity'    => 10,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/hiace.jpg',
        'suggested_rate_note' => '₱4,500/day city • ₱5,500/day provincial tour',
    ],
    [
        'make'                => 'Toyota',
        'model'               => 'Innova 2.8 V',
        'year'                => 2023,
        'type'                => 'MPV',
        'seating_capacity'    => 7,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/innova.jpg',
        'suggested_rate_note' => '₱2,800/day city rate • ₱3,500/day with driver',
    ],
    [
        'make'                => 'Toyota',
        'model'               => 'Vios 1.5 G CVT',
        'year'                => 2024,
        'type'                => 'Sedan',
        'seating_capacity'    => 5,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/vios.jpg',
        'suggested_rate_note' => '₱1,800/day city rate • ₱2,300/day out-of-town',
    ],
    [
        'make'                => 'Ford',
        'model'               => 'Everest Titanium+ 4x4',
        'year'                => 2026,
        'type'                => 'SUV',
        'seating_capacity'    => 7,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/everest.jpg',
        'suggested_rate_note' => '₱4,000/day city rate • ₱4,800/day 4x4 provincial',
    ],
    [
        'make'                => 'Nissan',
        'model'               => 'Urvan NV350 Commuter',
        'year'                => 2023,
        'type'                => 'Van',
        'seating_capacity'    => 15,
        'status'              => 'Available',
        'image_url'           => 'public/assets/images/cars/urvan.jpg',
        'suggested_rate_note' => '₱4,000/day charter • ₱5,000/day provincial',
    ],
];

$fleet = [];
$dbConnected = false;

$configPath = __DIR__ . '/config/database.php';
if (file_exists($configPath)) {
    try {
        $dbConfig = require $configPath;
        $port     = !empty($dbConfig['port']) ? ";port={$dbConfig['port']}" : '';
        $dsn      = "mysql:host={$dbConfig['host']}{$port};dbname={$dbConfig['dbname']};charset={$dbConfig['charset']}";

        $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 2,
        ]);

        $stmt = $pdo->query("
            SELECT make, model, year, type, seating_capacity, status, image_url, suggested_rate_note
            FROM vehicles
            WHERE status = 'Available'
            ORDER BY year DESC, model ASC
        ");
        $fleet = $stmt->fetchAll();
        $dbConnected = true;
    } catch (\Throwable $e) {
        // Gracefully fall back to curated showcase fleet
    }
}

if (!$dbConnected) {
    $fleet = array_values(array_filter($fallbackFleet, fn($v) => ($v['status'] ?? '') === 'Available'));
}

// Collect unique vehicle types for filter tabs
$vehicleTypes = [];
foreach ($fleet as $v) {
    $t = trim((string)($v['type'] ?? ''));
    if ($t !== '' && !in_array($t, $vehicleTypes, true)) {
        $vehicleTypes[] = $t;
    }
}

$availableCount = count(array_filter($fleet, fn($v) => ($v['status'] ?? '') === 'Available'));
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leo Rent-A-Car | Reliable Vehicle Rentals in Zamboanga City</title>
    <meta name="description" content="Book well-maintained SUVs, vans, MPVs, and sedans in Zamboanga City with Leo Rent-A-Car. Professional driver and charter options available.">

    <!-- Google Font: Inter -->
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
    </style>
</head>
<body class="w-full overflow-x-hidden bg-[#F4F5F7] text-slate-800 selection:bg-red-600 selection:text-white">

    <!-- Top Navigation -->
    <header class="sticky top-0 z-40 w-full bg-white/90 backdrop-blur-md border-b border-slate-200/80">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14 h-16 flex items-center justify-between gap-4">
            <!-- Brand -->
            <a href="index.php" class="flex items-center gap-3 shrink-0">
                <div class="w-10 h-10 rounded-xl border border-red-200 bg-white p-0.5 flex items-center justify-center shadow-2xs overflow-hidden">
                    <img
                        src="public/assets/images/Leo-rent-a-car.jpg"
                        alt="Leo Rent-A-Car Logo"
                        class="w-full h-full object-contain rounded-lg"
                        onerror="this.onerror=null; this.parentElement.innerHTML='<span class=\'font-black text-red-600 text-sm\'>LEO</span>';"
                    >
                </div>
                <div>
                    <div class="text-sm sm:text-base font-extrabold tracking-tight text-slate-900 leading-none">
                        Leo <span class="text-red-600">Rent-A-Car</span>
                    </div>
                    <div class="text-[11px] font-medium text-slate-400 mt-0.5">
                        Zamboanga City
                    </div>
                </div>
            </a>

            <!-- Desktop Nav Links -->
            <nav class="hidden md:flex items-center gap-7 text-xs font-semibold text-slate-600">
                <a href="#fleet" class="hover:text-red-600 transition-colors">Our Fleet</a>
                <a href="#services" class="hover:text-red-600 transition-colors">Services</a>
                <a href="#how-it-works" class="hover:text-red-600 transition-colors">How It Works</a>
                <a href="#contact" class="hover:text-red-600 transition-colors">Inquire</a>
                <a href="#about" class="hover:text-red-600 transition-colors">About</a>
            </nav>

            <!-- Action Buttons -->
            <div class="flex items-center gap-2.5">
                <a href="#contact" class="hidden sm:inline-flex items-center px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                    Book a Ride
                </a>
                <?php if ($isLoggedIn): ?>
                    <a href="public/index.php?view=bookings" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-sm transition-colors">
                        <span>Operations Dashboard</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                        </svg>
                    </a>
                <?php else: ?>
                    <a href="login.php" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-sm transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                        </svg>
                        <span>Operator Sign In</span>
                    </a>
                <?php endif; ?>

                <!-- Mobile Menu Toggle -->
                <button
                    type="button"
                    onclick="document.getElementById('mobile-nav').classList.toggle('hidden')"
                    class="md:hidden p-2 rounded-xl text-slate-600 hover:bg-slate-100 transition-colors"
                    aria-label="Toggle navigation"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Dropdown -->
        <div id="mobile-nav" class="hidden md:hidden border-t border-slate-100 bg-white px-4 py-3 space-y-2 text-xs font-semibold text-slate-700">
            <a href="#fleet" onclick="this.parentElement.classList.add('hidden')" class="block py-1.5 hover:text-red-600">Our Fleet</a>
            <a href="#services" onclick="this.parentElement.classList.add('hidden')" class="block py-1.5 hover:text-red-600">Services</a>
            <a href="#how-it-works" onclick="this.parentElement.classList.add('hidden')" class="block py-1.5 hover:text-red-600">How It Works</a>
            <a href="#contact" onclick="this.parentElement.classList.add('hidden')" class="block py-1.5 hover:text-red-600">Inquire</a>
            <a href="#about" onclick="this.parentElement.classList.add('hidden')" class="block py-1.5 hover:text-red-600">About</a>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="relative w-full overflow-hidden bg-white border-b border-slate-200/80 lg:h-[calc(100vh-4rem)] lg:min-h-[540px] flex items-center">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14 py-6 sm:py-8 lg:py-6 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
            <!-- Hero Copy -->
            <div class="lg:col-span-6 space-y-4 lg:space-y-5">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs sm:text-sm font-semibold bg-red-50 text-red-600 border border-red-100">
                    <span class="w-2 h-2 rounded-full bg-red-600 animate-pulse"></span>
                    <span>Zamboanga City &amp; Provincial Rentals</span>
                </div>

                <h1 class="text-3xl sm:text-4xl lg:text-[2.65rem] xl:text-[3.15rem] font-black text-slate-900 tracking-tight leading-[1.1]">
                    <span class="sm:whitespace-nowrap">Drive with Confidence.</span><br class="hidden sm:inline">
                    <span class="sm:whitespace-nowrap"><span class="text-red-600">Anywhere</span> You Need to Go.</span>
                </h1>

                <p class="text-sm sm:text-base lg:text-lg text-slate-500 leading-relaxed max-w-2xl">
                    From executive SUVs and family MPVs to spacious passenger vans, Leo Rent-A-Car delivers clean, regularly serviced vehicles with professional chauffeur and flexible charter options.
                </p>

                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="#fleet" class="inline-flex items-center gap-2 px-6 py-3 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl shadow-sm transition-all">
                        <span>Explore Our Fleet</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </a>
                    <a href="#contact" class="inline-flex items-center gap-2 px-6 py-3 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-bold rounded-xl transition-all">
                        <span>Request a Quote</span>
                    </a>
                </div>

                <!-- Trust Stats -->
                <div class="grid grid-cols-3 gap-4 pt-4 border-t border-slate-100 max-w-xl">
                    <div>
                        <div class="text-2xl sm:text-3xl font-black text-slate-900"><?= count($fleet) ?>+</div>
                        <div class="text-xs font-medium text-slate-500">Fleet Vehicles</div>
                    </div>
                    <div>
                        <div class="text-2xl sm:text-3xl font-black text-emerald-600"><?= $availableCount ?></div>
                        <div class="text-xs font-medium text-slate-500">Ready Today</div>
                    </div>
                    <div>
                        <div class="text-2xl sm:text-3xl font-black text-red-600">24/7</div>
                        <div class="text-xs font-medium text-slate-500">Dispatch Support</div>
                    </div>
                </div>
            </div>

            <!-- Hero Visual Showcase -->
            <div class="lg:col-span-6">
                <div id="hero-showcase" class="bg-[#F6F7F9] rounded-3xl p-4 lg:p-5 border border-slate-200/80 shadow-lg space-y-3">
                    <div id="hero-featured-card" class="relative h-56 sm:h-72 lg:h-[clamp(240px,42vh,380px)] rounded-2xl overflow-hidden bg-slate-200 transition-all duration-300 ease-out">
                        <img
                            id="hero-featured-img"
                            src="public/assets/images/cars/fortuner.jpg"
                            alt="Toyota Fortuner GR-S"
                            class="w-full h-full object-cover transition-transform duration-500"
                        >
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/75 via-slate-900/15 to-transparent"></div>
                        <div id="hero-featured-badge" class="absolute top-3.5 left-3.5 px-3 py-1 rounded-full text-xs font-bold bg-white/95 text-slate-900 shadow-xs">
                            Featured SUV &bull; With Professional Driver
                        </div>
                        <div class="absolute bottom-4 left-4 right-4 flex items-end justify-between gap-3 text-white">
                            <div>
                                <div id="hero-featured-title" class="text-lg sm:text-xl font-extrabold leading-tight">Toyota Fortuner GR-S 2.8</div>
                                <div id="hero-featured-sub" class="text-xs text-slate-200 mt-0.5">7 Seater &bull; Automatic &bull; Provincial Ready</div>
                            </div>
                            <span id="hero-featured-price" class="px-3.5 py-1.5 rounded-xl bg-red-600 text-xs sm:text-sm font-bold shrink-0">
                                From ₱3,800/day
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button
                            type="button"
                            id="hero-mini-0"
                            onclick="swapHeroVehicle(0)"
                            class="group text-left bg-white hover:border-red-300 hover:shadow-md rounded-2xl p-3 border border-slate-200/70 flex items-center justify-between gap-3 transition-all duration-200 cursor-pointer"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <img id="hero-mini-0-img" src="public/assets/images/cars/hiace.jpg" alt="HiAce Super Grandia" class="w-16 h-12 rounded-xl object-cover shrink-0 bg-slate-100">
                                <div class="min-w-0">
                                    <div id="hero-mini-0-title" class="text-xs sm:text-sm font-bold text-slate-900 group-hover:text-red-600 transition-colors truncate">HiAce Super Grandia</div>
                                    <div id="hero-mini-0-sub" class="text-[11px] sm:text-xs text-slate-500 truncate">10 Seats &bull; Charter Van</div>
                                </div>
                            </div>
                            <span class="w-7 h-7 rounded-lg bg-slate-100 group-hover:bg-red-50 text-slate-400 group-hover:text-red-600 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16"/>
                                </svg>
                            </span>
                        </button>

                        <button
                            type="button"
                            id="hero-mini-1"
                            onclick="swapHeroVehicle(1)"
                            class="group text-left bg-white hover:border-red-300 hover:shadow-md rounded-2xl p-3 border border-slate-200/70 flex items-center justify-between gap-3 transition-all duration-200 cursor-pointer"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <img id="hero-mini-1-img" src="public/assets/images/cars/vios.jpg" alt="Toyota Vios 1.5 G" class="w-16 h-12 rounded-xl object-cover shrink-0 bg-slate-100">
                                <div class="min-w-0">
                                    <div id="hero-mini-1-title" class="text-xs sm:text-sm font-bold text-slate-900 group-hover:text-red-600 transition-colors truncate">Toyota Vios 1.5 G</div>
                                    <div id="hero-mini-1-sub" class="text-[11px] sm:text-xs text-slate-500 truncate">5 Seats &bull; City Sedan</div>
                                </div>
                            </div>
                            <span class="w-7 h-7 rounded-lg bg-slate-100 group-hover:bg-red-50 text-slate-400 group-hover:text-red-600 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H8M17 7V16"/>
                                </svg>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fleet Showcase Section -->
    <section id="fleet" class="w-full py-14 sm:py-16">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-8">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-red-600">Our Fleet</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1">
                        Choose the Right Vehicle for Your Trip
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        <?= $dbConnected ? 'Live fleet lineup synced from our operations database.' : 'Explore our lineup of city sedans, family MPVs, SUVs, and group vans.' ?>
                    </p>
                </div>

                <!-- Category Filter Pills -->
                <div class="flex flex-wrap items-center gap-2" id="fleet-filters">
                    <button
                        type="button"
                        data-filter="all"
                        class="fleet-filter-btn px-3.5 py-1.5 text-xs font-semibold rounded-xl border bg-red-600 text-white border-red-600 transition-colors cursor-pointer"
                    >
                        All Fleet
                    </button>
                    <?php foreach ($vehicleTypes as $type): ?>
                        <button
                            type="button"
                            data-filter="<?= htmlspecialchars(strtolower($type)) ?>"
                            class="fleet-filter-btn px-3.5 py-1.5 text-xs font-semibold rounded-xl border bg-white text-slate-600 border-slate-200 hover:border-red-300 hover:text-red-600 transition-colors cursor-pointer"
                        >
                            <?= htmlspecialchars($type) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Vehicle Cards Grid -->
            <?php if (empty($fleet)): ?>
                <div class="bg-white rounded-2xl p-10 border border-slate-200/80 text-center shadow-2xs">
                    <div class="text-sm font-bold text-slate-900">All vehicles are currently booked</div>
                    <p class="text-xs text-slate-500 mt-1">Send us an inquiry below for upcoming schedule availability.</p>
                </div>
            <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" id="fleet-grid">
                <?php foreach ($fleet as $vehicle):
                    $fullName = trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''));
                    $type     = trim((string)($vehicle['type'] ?? 'Vehicle'));
                    $status   = trim((string)($vehicle['status'] ?? 'Available'));
                    $imgSrc   = resolveVehicleImage($vehicle);
                    $rawRateNote = trim((string)($vehicle['suggested_rate_note'] ?? ''));
                    $rateNote    = $rawRateNote !== '' ? sanitizeRateNote($rawRateNote) : 'Contact us for daily & provincial rates';

                    $badgeClass = match ($status) {
                        'Available'   => 'bg-emerald-600/90 text-white',
                        'Rented'      => 'bg-red-600/90 text-white',
                        'Maintenance' => 'bg-amber-500/95 text-white',
                        default       => 'bg-slate-700/90 text-white',
                    };
                ?>
                <div
                    class="fleet-card bg-white rounded-2xl p-3.5 border border-slate-200/80 shadow-sm hover:shadow-md transition-all flex flex-col justify-between"
                    data-type="<?= htmlspecialchars(strtolower($type)) ?>"
                >
                    <div>
                        <div class="relative h-48 w-full rounded-xl overflow-hidden bg-slate-100">
                            <img
                                src="<?= htmlspecialchars($imgSrc) ?>"
                                alt="<?= htmlspecialchars($fullName) ?>"
                                class="w-full h-full object-cover"
                            >
                            <span class="absolute top-3 left-3 px-2.5 py-1 rounded-full text-[11px] font-semibold backdrop-blur-md <?= $badgeClass ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>
                            <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-black/55 text-white backdrop-blur-md">
                                <?= htmlspecialchars((string)($vehicle['year'] ?? '')) ?>
                            </span>
                        </div>

                        <div class="pt-4 px-1">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-900 leading-snug">
                                    <?= htmlspecialchars($fullName) ?>
                                </h3>
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide bg-slate-100 text-slate-600 rounded-lg shrink-0">
                                    <?= htmlspecialchars($type) ?>
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 my-3">
                                <div class="bg-slate-50 border border-slate-100 text-slate-600 text-[11px] font-medium py-1.5 px-2.5 rounded-xl flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span><?= (int)($vehicle['seating_capacity'] ?? 5) ?> Seats</span>
                                </div>
                                <div class="bg-slate-50 border border-slate-100 text-slate-600 text-[11px] font-medium py-1.5 px-2.5 rounded-xl flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span>AC &amp; Insured</span>
                                </div>
                            </div>

                            <div class="text-xs font-semibold text-red-600 bg-red-50/80 border border-red-100 rounded-xl px-3 py-2">
                                <?= htmlspecialchars($rateNote) ?>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3.5 mt-3.5 border-t border-slate-100 px-1">
                        <button
                            type="button"
                            onclick="selectVehicleForInquiry('<?= htmlspecialchars(addslashes($fullName)) ?>')"
                            class="w-full py-2.5 px-4 rounded-xl text-xs font-bold bg-slate-900 hover:bg-red-600 text-white transition-colors cursor-pointer"
                        >
                            Request Booking
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Services Section -->
    <section id="services" class="w-full py-14 sm:py-16 bg-white border-y border-slate-200/80">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14">
            <div class="text-center max-w-2xl mx-auto mb-10">
                <span class="text-xs font-bold uppercase tracking-wider text-red-600">Services Offered</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1">
                    Chauffeur-Driven Services Tailored to You
                </h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-2">
                    Whether you are visiting Zamboanga for business, organizing a family event, or needing a reliable airport transfer, our licensed drivers have you covered.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                <!-- Left Column: Chauffeur-Driven Policy Spotlight -->
                <div class="lg:col-span-5 relative overflow-hidden rounded-3xl bg-slate-900 text-white p-7 sm:p-8 flex flex-col justify-between shadow-lg">
                    <div class="absolute -top-20 -right-20 w-56 h-56 rounded-full bg-red-600/20 blur-3xl pointer-events-none"></div>
                    <div class="relative space-y-5">
                        <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold bg-red-600/20 text-red-300 border border-red-500/30">
                            <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/>
                            </svg>
                            <span>No Self-Drive Allowed</span>
                        </div>

                        <div>
                            <h3 class="text-xl sm:text-2xl font-extrabold tracking-tight leading-snug">
                                Chauffeur-Driven Only &mdash; Every Ride Includes a Driver
                            </h3>
                            <p class="text-xs sm:text-sm text-slate-300 mt-2.5 leading-relaxed">
                                For your safety, convenience, and fleet care, all Leo Rent-A-Car bookings come with an assigned professional driver. Self-drive rentals are not offered.
                            </p>
                        </div>

                        <div class="space-y-3 pt-2 border-t border-white/10">
                            <div class="flex items-center gap-3 text-xs sm:text-sm text-slate-200">
                                <span class="w-6 h-6 rounded-lg bg-red-600/25 text-red-400 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span>Licensed, courteous &amp; route-experienced drivers</span>
                            </div>
                            <div class="flex items-center gap-3 text-xs sm:text-sm text-slate-200">
                                <span class="w-6 h-6 rounded-lg bg-red-600/25 text-red-400 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span>Clean, air-conditioned &amp; insured vehicles</span>
                            </div>
                            <div class="flex items-center gap-3 text-xs sm:text-sm text-slate-200">
                                <span class="w-6 h-6 rounded-lg bg-red-600/25 text-red-400 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span>Punctual city, airport &amp; provincial dispatch</span>
                            </div>
                        </div>
                    </div>

                    <div class="relative pt-6 mt-6 border-t border-white/10">
                        <a href="#contact" class="inline-flex items-center justify-center gap-2 w-full sm:w-auto px-5 py-3 bg-red-600 hover:bg-red-700 text-white text-xs sm:text-sm font-bold rounded-xl shadow-sm transition-colors">
                            <span>Book with a Driver</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Right Column: Services Offered Grid -->
                <div class="lg:col-span-7 bg-[#F6F7F9] rounded-3xl p-6 sm:p-7 border border-slate-200/80 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-3 mb-5">
                        <div class="inline-block bg-gradient-to-r from-red-600 to-red-500 text-white text-xs font-extrabold uppercase tracking-wider px-4 py-1.5 rounded-lg shadow-2xs">
                            Services Offered
                        </div>
                        <span class="text-xs font-medium text-slate-500">8 Specialized Packages</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <?php
                        $servicesOffered = [
                            ['title' => 'Pick Up and Drop Off', 'desc' => 'Convenient point-to-point rides anywhere in the city.'],
                            ['title' => 'Company / Team Building', 'desc' => 'Spacious vans and SUVs for corporate outings.'],
                            ['title' => 'Hotel and Airport Transfer', 'desc' => 'On-time Zamboanga Airport & hotel pickups.'],
                            ['title' => 'Weddings and Other Special Events', 'desc' => 'Polished executive units for milestone occasions.'],
                            ['title' => 'City Tour and Gatherings', 'desc' => 'Comfortable group transport for family & friends.'],
                            ['title' => 'Company Shuttle Service', 'desc' => 'Reliable scheduled transport for staff & teams.'],
                            ['title' => 'Out of Town Tours', 'desc' => 'Provincial charters ready for long-distance travel.'],
                            ['title' => 'VIP Transportation', 'desc' => 'Discreet, executive-grade chauffeur service.'],
                        ];
                        foreach ($servicesOffered as $serviceItem):
                        ?>
                        <div class="group bg-white hover:border-red-300 hover:shadow-sm rounded-2xl p-4 border border-slate-200/70 flex items-start gap-3 transition-all">
                            <span class="w-7 h-7 rounded-full bg-red-600 text-white flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <div class="text-xs sm:text-sm font-bold text-slate-900 group-hover:text-red-600 transition-colors">
                                    <?= htmlspecialchars($serviceItem['title']) ?>
                                </div>
                                <div class="text-[11px] sm:text-xs text-slate-500 mt-0.5 leading-snug">
                                    <?= htmlspecialchars($serviceItem['desc']) ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- How It Works -->
    <section id="how-it-works" class="w-full py-14 sm:py-16">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14">
            <div class="text-center max-w-2xl mx-auto mb-10">
                <span class="text-xs font-bold uppercase tracking-wider text-red-600">Simple Process</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1">
                    Book Your Vehicle in 3 Easy Steps
                </h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-2">
                    Fast, straightforward coordination from vehicle selection to driver dispatch.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="group bg-white rounded-3xl p-7 border border-slate-200/80 shadow-sm hover:-translate-y-1 hover:shadow-md hover:border-red-200 transition-all">
                    <div class="flex items-center justify-between mb-5">
                        <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center group-hover:bg-red-600 group-hover:text-white transition-colors">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 17h8M5 11l1.5-4.5A2 2 0 018.4 5h7.2a2 2 0 011.9 1.5L19 11m-14 0h14m-14 0v5a1 1 0 001 1h1a1 1 0 001-1v-1h8v1a1 1 0 001 1h1a1 1 0 001-1v-5"/>
                            </svg>
                        </div>
                        <span class="text-4xl font-black text-slate-200 group-hover:text-red-100 transition-colors">01</span>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Select Your Vehicle</h3>
                    <p class="text-xs sm:text-sm text-slate-500 mt-2 leading-relaxed">
                        Browse our available fleet above and pick the sedan, MPV, SUV, or van that fits your passenger count and route.
                    </p>
                </div>

                <div class="group bg-white rounded-3xl p-7 border border-slate-200/80 shadow-sm hover:-translate-y-1 hover:shadow-md hover:border-red-200 transition-all">
                    <div class="flex items-center justify-between mb-5">
                        <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center group-hover:bg-red-600 group-hover:text-white transition-colors">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <span class="text-4xl font-black text-slate-200 group-hover:text-red-100 transition-colors">02</span>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Send Dates &amp; Destination</h3>
                    <p class="text-xs sm:text-sm text-slate-500 mt-2 leading-relaxed">
                        Submit your preferred pickup date, return date, service type, and destination details for your trip.
                    </p>
                </div>

                <div class="group bg-white rounded-3xl p-7 border border-slate-200/80 shadow-sm hover:-translate-y-1 hover:shadow-md hover:border-red-200 transition-all">
                    <div class="flex items-center justify-between mb-5">
                        <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center group-hover:bg-red-600 group-hover:text-white transition-colors">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                        <span class="text-4xl font-black text-slate-200 group-hover:text-red-100 transition-colors">03</span>
                    </div>
                    <h3 class="text-base font-bold text-slate-900">Confirm &amp; Hit the Road</h3>
                    <p class="text-xs sm:text-sm text-slate-500 mt-2 leading-relaxed">
                        Our dispatch team verifies schedule availability and assigns your professional driver with a clean, road-ready vehicle.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Contact / Booking Inquiry Section -->
    <section id="contact" class="w-full py-14 sm:py-16 bg-white border-t border-slate-200/80">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14 grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <!-- Left Info -->
            <div class="lg:col-span-5 space-y-5">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-red-600">Reserve Now</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1">
                        Ready to Book Your Trip?
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-500 mt-2 leading-relaxed">
                        Fill out the quick booking request to generate your reservation summary, or reach out directly to our Zamboanga City dispatch desk.
                    </p>
                </div>

                <div class="space-y-3 pt-2">
                    <div class="flex items-start gap-3 p-4 rounded-2xl bg-[#F6F7F9] border border-slate-200/70">
                        <div class="w-9 h-9 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-slate-900">Location</div>
                            <div class="text-xs text-slate-500 mt-0.5">Zamboanga City, Zamboanga Peninsula, Philippines</div>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 p-4 rounded-2xl bg-[#F6F7F9] border border-slate-200/70">
                        <div class="w-9 h-9 rounded-xl bg-red-50 text-red-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs font-bold text-slate-900">Operating Hours</div>
                            <div class="text-xs text-slate-500 mt-0.5">Daily, 6:00 AM &ndash; 10:00 PM (24/7 Airport Pickups by Schedule)</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Quick Inquiry Form -->
            <div class="lg:col-span-7 bg-[#F6F7F9] rounded-3xl p-6 sm:p-8 border border-slate-200/80">
                <form id="inquiry-form" class="space-y-4" onsubmit="handleInquirySubmit(event)">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="inq-name" class="block text-xs font-semibold text-slate-700 mb-1.5">Full Name</label>
                            <input type="text" id="inq-name" required placeholder="Juan Dela Cruz" class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        </div>
                        <div>
                            <label for="inq-phone" class="block text-xs font-semibold text-slate-700 mb-1.5">Mobile Number</label>
                            <input type="tel" id="inq-phone" required placeholder="0917 123 4567" class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="inq-vehicle" class="block text-xs font-semibold text-slate-700 mb-1.5">Preferred Vehicle</label>
                            <select id="inq-vehicle" class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                                <?php foreach ($fleet as $vehicle):
                                    $vName = trim(($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''));
                                ?>
                                    <option value="<?= htmlspecialchars($vName) ?>"><?= htmlspecialchars($vName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="inq-service" class="block text-xs font-semibold text-slate-700 mb-1.5">Service Type</label>
                            <select id="inq-service" class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                                <option value="Pick Up and Drop Off">Pick Up and Drop Off</option>
                                <option value="Hotel and Airport Transfer">Hotel and Airport Transfer</option>
                                <option value="City Tour and Gatherings">City Tour and Gatherings</option>
                                <option value="Out of Town Tours">Out of Town Tours</option>
                                <option value="Company / Team Building">Company / Team Building</option>
                                <option value="Weddings and Other Special Events">Weddings and Other Special Events</option>
                                <option value="Company Shuttle Service">Company Shuttle Service</option>
                                <option value="VIP Transportation">VIP Transportation</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="inq-start" class="block text-xs font-semibold text-slate-700 mb-1.5">Pickup Date</label>
                            <input type="date" id="inq-start" required class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        </div>
                        <div>
                            <label for="inq-end" class="block text-xs font-semibold text-slate-700 mb-1.5">Return Date</label>
                            <input type="date" id="inq-end" required class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                        </div>
                    </div>

                    <div>
                        <label for="inq-destination" class="block text-xs font-semibold text-slate-700 mb-1.5">Destination / Notes</label>
                        <input type="text" id="inq-destination" required placeholder="e.g., Zamboanga City Tour / Pagadian City" class="w-full px-3.5 py-2.5 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500">
                    </div>

                    <button type="submit" class="w-full py-3 px-5 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl shadow-sm transition-colors cursor-pointer">
                        Prepare Booking Request
                    </button>
                </form>

                <!-- Generated Booking Request Summary -->
                <div id="inquiry-result" class="hidden mt-5 p-4 bg-white border border-emerald-200 rounded-2xl space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-emerald-700">Booking Request Ready</span>
                        <button type="button" onclick="copyInquiryText()" class="px-3 py-1 text-[11px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg transition-colors cursor-pointer">
                            Copy Summary
                        </button>
                    </div>
                    <pre id="inquiry-summary" class="text-[11px] text-slate-600 whitespace-pre-wrap font-sans bg-slate-50 p-3 rounded-xl border border-slate-100"></pre>
                </div>
            </div>
        </div>
    </section>

    <!-- About / Development Team Section -->
    <section id="about" class="w-full py-14 sm:py-16 bg-[#F4F5F7] border-t border-slate-200/80">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14">
            <div class="text-center max-w-2xl mx-auto mb-10">
                <span class="text-xs font-bold uppercase tracking-wider text-red-600">About the System</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight mt-1">
                    Meet the Development Team
                </h2>
                <p class="text-xs sm:text-sm text-slate-500 mt-2">
                    Designed and built for Leo Rent-A-Car. Explore each team member&apos;s hosted portfolio below.
                </p>
            </div>

            <?php
            // Replace '#' with each developer's hosted portfolio URL (e.g. 'https://your-portfolio.com')
            $developers = [
                [
                    'name'      => 'Alely Bitun',
                    'role'      => 'QA',
                    'initials'  => 'AB',
                    'portfolio' => '#',
                ],
                [
                    'name'      => 'Xyrille Nuñez',
                    'role'      => 'Project Manager',
                    'initials'  => 'XN',
                    'portfolio' => '#',
                ],
                [
                    'name'      => 'James Benedict Rojas',
                    'role'      => 'Front-End Developer',
                    'initials'  => 'JR',
                    'portfolio' => '#',
                ],
                [
                    'name'      => 'Graziella Marife Saavedra',
                    'role'      => 'Back-End Developer',
                    'initials'  => 'GS',
                    'portfolio' => '#',
                ],
                [
                    'name'      => 'Micah Sedigo',
                    'role'      => 'UI/UX Designer',
                    'initials'  => 'MS',
                    'portfolio' => '#',
                ],
                [
                    'name'      => 'Renz David Espiritu',
                    'role'      => 'Back-End Developer',
                    'initials'  => 'RE',
                    'portfolio' => '#',
                ],
            ];
            ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($developers as $dev):
                    $hasUrl = !empty($dev['portfolio']) && $dev['portfolio'] !== '#';
                ?>
                <div class="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-2xs hover:shadow-md transition-all flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5 min-w-0">
                        <div class="w-11 h-11 rounded-xl bg-red-50 text-red-600 border border-red-100 font-extrabold text-xs flex items-center justify-center shrink-0">
                            <?= htmlspecialchars($dev['initials']) ?>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-slate-900 truncate">
                                <?= htmlspecialchars($dev['name']) ?>
                            </div>
                            <div class="text-xs font-medium text-slate-500 mt-0.5">
                                <?= htmlspecialchars($dev['role']) ?>
                            </div>
                        </div>
                    </div>

                    <a
                        href="<?= htmlspecialchars($dev['portfolio']) ?>"
                        <?= $hasUrl ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold shrink-0 transition-colors <?= $hasUrl ? 'bg-red-600 hover:bg-red-700 text-white' : 'bg-slate-100 hover:bg-red-600 text-slate-700 hover:text-white' ?>"
                    >
                        <span>Portfolio</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="w-full bg-slate-900 text-slate-400 py-8">
        <div class="w-full px-4 sm:px-6 lg:px-10 xl:px-14 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
            <div class="flex items-center gap-2.5">
                <span class="font-extrabold text-white">Leo <span class="text-red-500">Rent-A-Car</span></span>
                <span>&bull;</span>
                <span>&copy; <?= date('Y') ?> All rights reserved.</span>
            </div>
            <div class="flex items-center gap-5">
                <a href="#fleet" class="hover:text-white transition-colors">Fleet</a>
                <a href="#services" class="hover:text-white transition-colors">Services</a>
                <a href="#contact" class="hover:text-white transition-colors">Inquire</a>
                <a href="#about" class="hover:text-white transition-colors">About</a>
                <a href="login.php" class="text-red-400 hover:text-red-300 font-semibold transition-colors">Operator Portal</a>
            </div>
        </div>
    </footer>

    <script>
        // Interactive Hero Showcase Transition
        const heroVehicles = [
            {
                img: 'public/assets/images/cars/fortuner.jpg',
                badge: 'Featured SUV • With Professional Driver',
                title: 'Toyota Fortuner GR-S 2.8',
                sub: '7 Seater • Automatic • Provincial Ready',
                miniSub: '7 Seats • 4x4 SUV',
                price: 'From ₱3,800/day',
            },
            {
                img: 'public/assets/images/cars/hiace.jpg',
                badge: 'Featured Van • Charter & Tours',
                title: 'HiAce Super Grandia',
                sub: '10 Seater • Executive Van • Group Travel',
                miniSub: '10 Seats • Charter Van',
                price: 'From ₱4,500/day',
            },
            {
                img: 'public/assets/images/cars/vios.jpg',
                badge: 'Featured Sedan • City & Airport',
                title: 'Toyota Vios 1.5 G',
                sub: '5 Seater • Automatic • City Transfers',
                miniSub: '5 Seats • City Sedan',
                price: 'From ₱1,800/day',
            }
        ];

        let heroSlots = [0, 1, 2]; // [featured, mini0, mini1]
        let heroAutoTimer = null;

        function renderHeroShowcase() {
            const featured = heroVehicles[heroSlots[0]];
            const mini0    = heroVehicles[heroSlots[1]];
            const mini1    = heroVehicles[heroSlots[2]];

            document.getElementById('hero-featured-img').src         = featured.img;
            document.getElementById('hero-featured-img').alt         = featured.title;
            document.getElementById('hero-featured-badge').textContent = featured.badge;
            document.getElementById('hero-featured-title').textContent = featured.title;
            document.getElementById('hero-featured-sub').textContent   = featured.sub;
            document.getElementById('hero-featured-price').textContent = featured.price;

            document.getElementById('hero-mini-0-img').src         = mini0.img;
            document.getElementById('hero-mini-0-img').alt         = mini0.title;
            document.getElementById('hero-mini-0-title').textContent = mini0.title;
            document.getElementById('hero-mini-0-sub').textContent   = mini0.miniSub;

            document.getElementById('hero-mini-1-img').src         = mini1.img;
            document.getElementById('hero-mini-1-img').alt         = mini1.title;
            document.getElementById('hero-mini-1-title').textContent = mini1.title;
            document.getElementById('hero-mini-1-sub').textContent   = mini1.miniSub;
        }

        function swapHeroVehicle(miniSlotIndex, isAuto = false) {
            const card = document.getElementById('hero-featured-card');
            card.classList.add('opacity-0', 'scale-[0.98]');

            setTimeout(() => {
                const targetSlot = miniSlotIndex === 0 ? 1 : 2;
                const prevFeatured = heroSlots[0];
                heroSlots[0] = heroSlots[targetSlot];
                heroSlots[targetSlot] = prevFeatured;
                renderHeroShowcase();

                card.classList.remove('opacity-0', 'scale-[0.98]');
            }, 220);

            if (!isAuto) {
                resetHeroAutoRotate();
            }
        }

        function resetHeroAutoRotate() {
            if (heroAutoTimer) clearInterval(heroAutoTimer);
            let nextSlot = 0;
            heroAutoTimer = setInterval(() => {
                swapHeroVehicle(nextSlot, true);
                nextSlot = nextSlot === 0 ? 1 : 0;
            }, 5000);
        }

        const heroShowcaseEl = document.getElementById('hero-showcase');
        if (heroShowcaseEl) {
            resetHeroAutoRotate();
            heroShowcaseEl.addEventListener('mouseenter', () => {
                if (heroAutoTimer) clearInterval(heroAutoTimer);
            });
            heroShowcaseEl.addEventListener('mouseleave', () => {
                resetHeroAutoRotate();
            });
        }

        // Fleet category filter
        document.querySelectorAll('.fleet-filter-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const filter = btn.dataset.filter;

                document.querySelectorAll('.fleet-filter-btn').forEach(b => {
                    b.classList.remove('bg-red-600', 'text-white', 'border-red-600');
                    b.classList.add('bg-white', 'text-slate-600', 'border-slate-200');
                });
                btn.classList.remove('bg-white', 'text-slate-600', 'border-slate-200');
                btn.classList.add('bg-red-600', 'text-white', 'border-red-600');

                document.querySelectorAll('.fleet-card').forEach(card => {
                    const match = filter === 'all' || card.dataset.type === filter;
                    card.classList.toggle('hidden', !match);
                });
            });
        });

        // Pre-select vehicle from fleet card and scroll to inquiry form
        function selectVehicleForInquiry(vehicleName) {
            const select = document.getElementById('inq-vehicle');
            for (const opt of select.options) {
                if (opt.value === vehicleName) {
                    opt.selected = true;
                    break;
                }
            }
            document.getElementById('contact').scrollIntoView({ behavior: 'smooth' });
            document.getElementById('inq-name').focus();
        }

        // Generate formatted booking request summary
        function handleInquirySubmit(event) {
            event.preventDefault();
            const name    = document.getElementById('inq-name').value.trim();
            const phone   = document.getElementById('inq-phone').value.trim();
            const vehicle = document.getElementById('inq-vehicle').value;
            const service = document.getElementById('inq-service').value;
            const start   = document.getElementById('inq-start').value;
            const end     = document.getElementById('inq-end').value;
            const dest    = document.getElementById('inq-destination').value.trim();

            const summary =
                `Leo Rent-A-Car Booking Inquiry\n` +
                `Name: ${name}\n` +
                `Contact: ${phone}\n` +
                `Vehicle: ${vehicle}\n` +
                `Service: ${service}\n` +
                `Dates: ${start} to ${end}\n` +
                `Destination: ${dest}`;

            document.getElementById('inquiry-summary').textContent = summary;
            document.getElementById('inquiry-result').classList.remove('hidden');
        }

        function copyInquiryText() {
            const text = document.getElementById('inquiry-summary').textContent;
            navigator.clipboard.writeText(text).then(() => {
                alert('Booking summary copied! You can paste and send it to Leo Rent-A-Car.');
            });
        }
    </script>

</body>
</html>
