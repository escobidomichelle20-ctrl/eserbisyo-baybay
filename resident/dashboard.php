<?php
session_start();
require '../database/db.php';
require_once '../database/portal_highlight_helpers.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    header("Location: ../public/index.php");
    exit();
}
require '../database/document_fee_helpers.php';
$document_fees = get_document_fee_catalog($conn);
$portal_highlights = get_portal_highlights($conn);
$default_request_fee = (float) $document_fees['Barangay Clearance'];
$default_request_fee_label = $default_request_fee === 0.0
    ? 'Free of charge'
    : '₱' . number_format($default_request_fee, 2);
if (empty($_SESSION['resident_csrf_token'])) {
    $_SESSION['resident_csrf_token'] = bin2hex(random_bytes(32));
}
$profile_lookup = $conn->prepare(
    'SELECT u.full_name, u.purok, u.profile_full_name, u.date_of_birth, u.civil_status,
            u.mobile_number, u.email, u.profile_purok, u.years_residency, u.voter_status,
            u.profile_picture,
            h.household_name, hc.house_code, h.address AS household_address
     FROM users u
     LEFT JOIN households h ON h.id = u.household_id
     LEFT JOIN household_codes hc
       ON hc.id = u.household_code_id AND hc.household_id = u.household_id
     WHERE u.id = ? AND u.role = \'resident\''
);
$profile_user_id = (int) ($_SESSION['user_id'] ?? 0);
$profile_lookup->bind_param('i', $profile_user_id);
$profile_lookup->execute();
$profile_data = $profile_lookup->get_result()->fetch_assoc();

if (!$profile_data) {
    http_response_code(404);
    exit('Resident account not found.');
}

$resident_name = trim((string) $profile_data['full_name']);
$resident_purok = trim((string) $profile_data['purok']);
$_SESSION['full_name'] = $resident_name;
$_SESSION['purok'] = $resident_purok;
$resident_first_name = preg_split('/\s+/', $resident_name)[0] ?? 'Resident';
$resident_id = (string) ($_SESSION['resident_id'] ?? '');
$profile_full_name = (string) ($profile_data['profile_full_name'] ?? '');
$profile_date_of_birth = (string) ($profile_data['date_of_birth'] ?? '');
$profile_civil_status = (string) ($profile_data['civil_status'] ?? '');
$profile_mobile_number = (string) ($profile_data['mobile_number'] ?? '');
$profile_email = (string) ($profile_data['email'] ?? '');
$profile_purok = (string) ($profile_data['profile_purok'] ?? '');
$profile_years_residency = $profile_data['years_residency'] === null ? '' : (string) $profile_data['years_residency'];
$profile_voter_status = (string) ($profile_data['voter_status'] ?? '');
$profile_picture_path = (string) ($profile_data['profile_picture'] ?? '');
$profile_picture_url = preg_match(
    '/^assets\/uploads\/resident_profiles\/[a-f0-9]{32}\.(jpg|png|webp)$/',
    $profile_picture_path
)
    ? '../' . $profile_picture_path
    : '../assets/img/profile.png';
$profile_household_name = (string) ($profile_data['household_name'] ?? '');
$profile_house_code = (string) ($profile_data['house_code'] ?? '');
$profile_household_address = (string) ($profile_data['household_address'] ?? '');
$resident_name_html = htmlspecialchars($resident_name, ENT_QUOTES, 'UTF-8');
$resident_first_name_html = htmlspecialchars($resident_first_name, ENT_QUOTES, 'UTF-8');
$resident_id_html = htmlspecialchars($resident_id, ENT_QUOTES, 'UTF-8');
$resident_purok_html = htmlspecialchars($resident_purok, ENT_QUOTES, 'UTF-8');
$profile_full_name_html = htmlspecialchars($profile_full_name, ENT_QUOTES, 'UTF-8');
$profile_date_of_birth_html = htmlspecialchars($profile_date_of_birth, ENT_QUOTES, 'UTF-8');
$profile_civil_status_html = htmlspecialchars($profile_civil_status, ENT_QUOTES, 'UTF-8');
$profile_mobile_number_html = htmlspecialchars($profile_mobile_number, ENT_QUOTES, 'UTF-8');
$profile_email_html = htmlspecialchars($profile_email, ENT_QUOTES, 'UTF-8');
$profile_purok_html = htmlspecialchars($profile_purok, ENT_QUOTES, 'UTF-8');
$profile_years_residency_html = htmlspecialchars($profile_years_residency, ENT_QUOTES, 'UTF-8');
$profile_voter_status_html = htmlspecialchars($profile_voter_status, ENT_QUOTES, 'UTF-8');
$profile_household_name_html = htmlspecialchars($profile_household_name, ENT_QUOTES, 'UTF-8');
$profile_house_code_html = htmlspecialchars($profile_house_code, ENT_QUOTES, 'UTF-8');
$profile_household_address_html = htmlspecialchars($profile_household_address, ENT_QUOTES, 'UTF-8');
$profile_picture_url_html = htmlspecialchars($profile_picture_url, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Serbisyo Baybay - Resident Portal</title>
    <link rel="stylesheet" href="../assets/css/escobido.css">
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Merriweather:ital,wght@0,300;0,400;0,700;1,300&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        brandGreenSoft: '#dcfce7',
                        brandGreenDark: '#123b4a',
                        brandBlueButton: '#0369a1',
                        brandSkyBg: '#f0f9ff',
                        brandGreenBorder: '#bbf7d0',
                        badgeReady: '#72e0a2',
                        badgeProcessing: '#52e1db',
                        badgePayment: '#f2cb63',
                        badgeReview: '#f0c375',
                        badgeReleased: '#52e0a2',
                        badgeRejected: '#f87171',
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        serif: ['Merriweather', 'serif']
                    }
                }
            }
        }
    </script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f0f9ff;
            color: #222;
            transition: background-color 0.3s, color 0.3s;
        }
        body.dark {
            background-color: #0b1f33;
            color: #e2e8f0;
            color-scheme: dark;
        }
        .serif-text {
            font-family: 'Merriweather', serif;
        }
        .pill-input {
            width: 100%;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 9999px;
            padding: 8px 18px;
            font-size: 0.875rem;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.04);
            outline: none;
            transition: all 0.2s;
        }
        body.dark .pill-input {
            background-color: #102a43;
            border-color: #24556a;
            color: #f1f5f9;
        }
        body.dark .pill-input:disabled {
            color: #cbd5e1;
            opacity: 1;
        }
        .pill-input:focus {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.25);
        }
        .pill-select {
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%206b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.75rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
        }
        .soft-card {
            background-color: #ffffff;
            border: 1px solid #bbf7d0;
            border-radius: 1.25rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.02);
            transition: all 0.3s ease;
        }
        body.dark .soft-card {
            background-color: #102a43;
            border-color: #1e3a5f;
        }
        .brand-primary-btn {
            background-color: #0369a1;
            color: #ffffff;
            border: 1px solid #075985;
            border-radius: 9999px;
            font-weight: 700;
            transition: all 0.2s;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            cursor: pointer;
        }
        .brand-primary-btn:hover {
            background-color: #075985;
            transform: translateY(-1px);
        }
        .brand-primary-btn:active {
            transform: translateY(0);
        }
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col antialiased" width="full" height="full">
     <!-- System Maintenance Announcement Bar -->
<div class="announcement-bar" id="maintenanceBar">
    <div class="announcement-content">
        <span class="announcement-text">
            📢 <strong>System Maintenance scheduled for Sunday at 10:00 PM.</strong>
        </span>
        <button class="btn-dismiss" onclick="dismissBanner()">Dismiss Notice</button>
    </div>
</div>

    
    <!-- Main Application Container -->
    <div class="flex-1 flex mx-2 md:mx-8 mb-8 bg-brandSkyBg dark:bg-gray-900 rounded-2xl border border-gray-200 dark:border-gray-800 overflow-hidden shadow-xl min-h-[85vh]">
        
        <!-- SIDEBAR NAVIGATION -->
        <aside class="w-64 bg-brandGreenSoft dark:bg-brandGreenDark flex flex-col justify-between py-6 border-r border-sky-200 dark:border-sky-900/40 flex-shrink-0 select-none">
            <div>
                <!-- Brand Header -->
                <div class="flex items-center gap-3 px-5 pb-6 border-b border-sky-200/60 dark:border-sky-800/40">
                    <img src="../assets/img/barangay-baybay-seal.png" width="56" height="56" alt="Barangay Baybay seal" class="object-contain rounded-full bg-white flex-shrink-0">
                    <div>
                        <h2 class="font-extrabold text-gray-900 dark:text-sky-100 text-base leading-tight">E-Serbisyo Baybay</h2>
                        <p class="text-[10px] text-gray-600 dark:text-sky-200/70 font-medium">E Certificate Management System</p>
                    </div>
                </div>

                <!-- Vertical Navigation Links -->
                <nav class="mt-4">
                    <ul class="space-y-1">
                        <li>
                            <button onclick="switchTab('dashboard')" id="nav-dashboard" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-chart-pie w-4"></i> Dashboard
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('profile')" id="nav-profile" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-user w-4"></i> My Profile
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('request-doc')" id="nav-request-doc" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-file-circle-plus w-4"></i> Request Document
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('my-request')" id="nav-my-request" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-folder-open w-4"></i> My Request
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('track-request')" id="nav-track-request" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-location-crosshairs w-4"></i> Track Request
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('notifications')" id="nav-notifications" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center justify-between hover:bg-white/40 dark:hover:bg-white/10">
                                <span class="flex items-center gap-3"><i class="fa-solid fa-bell w-4"></i> Notifications</span>
                                <span id="nav-badge-notif" class="bg-amber-500 text-white text-[10px] px-1.5 py-0.5 rounded-full font-bold" style="display:none;">0</span>
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('payments')" id="nav-payments" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-wallet w-4"></i> Payments
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('appointments')" id="nav-appointments" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-calendar-check w-4"></i> Appointments
                            </button>
                        </li>
                        <li>
                            <button onclick="switchTab('download-docs')" id="nav-download-docs" class="nav-btn w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 transition-colors flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10">
                                <i class="fa-solid fa-file-arrow-down w-4"></i> Download Documents
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>

            <!-- Sidebar Bottom Controls -->
            <div class="pt-4 border-t border-sky-200/60 dark:border-sky-800/40 space-y-1">
                <button onclick="toggleTheme()" class="w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10 transition">
                    <i id="theme-icon" class="fa-solid fa-moon text-base w-4"></i> <span id="theme-text">Dark Mode</span>
                </button>
                <button onclick="triggerSignOut()" class="w-full text-left px-6 py-2.5 font-bold text-sm text-gray-900 dark:text-sky-100 flex items-center gap-3 hover:bg-white/40 dark:hover:bg-white/10 transition">
                    <i class="fa-solid fa-right-from-bracket text-base w-4"></i> Sign out
                </button>
            </div>
        </aside>

        <!-- MAIN CONTENT CONTAINER -->
        <div class="flex-1 flex flex-col bg-brandSkyBg dark:bg-gray-900 overflow-x-hidden">
            
            <!-- Global Top Bar Header -->
            <header class="bg-white dark:bg-gray-800 px-8 py-4 flex justify-between items-center border-b border-emerald-100 dark:border-gray-700 shadow-sm transition-colors">
                <div>
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">Barangay Baybay</h3>
                    <h1 class="text-xl font-extrabold text-gray-900 dark:text-white tracking-tight">Resident Portal</h1>
                </div>
                <div class="flex items-center gap-5">
                    <button onclick="switchTab('notifications')" class="relative text-gray-800 dark:text-gray-200 hover:text-sky-600 dark:hover:text-sky-400 transition text-2xl" title="Notifications">
                        <i class="fa-solid fa-bell"></i>
                        <span id="header-badge-notif" class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-amber-500 rounded-full border-2 border-white dark:border-gray-800"></span>
                    </button>
                    <div class="text-right hidden sm:block">
                        <h4 id="header-user-name" class="font-extrabold text-gray-900 dark:text-white text-base leading-snug"><?php echo $resident_name_html; ?></h4>
                        <p id="header-user-purok" class="text-xs text-gray-500 dark:text-gray-400 font-medium"><?php echo $resident_purok_html; ?> - Baybay</p>
                    </div>
                    <button type="button" onclick="switchTab('profile'); document.getElementById('headerImageInput').click()" aria-label="Change profile picture" title="Change profile picture" class="relative w-12 h-12 rounded-full border-2 border-sky-300 dark:border-sky-600 shadow-sm hover:scale-105 transition">
                        <img id="headerAvatar" src="<?php echo $profile_picture_url_html; ?>" alt="<?php echo $resident_name_html; ?> profile photo" class="w-full h-full rounded-full object-cover">
                        <span class="absolute -bottom-1 -right-1 w-5 h-5 bg-sky-600 text-white rounded-full flex items-center justify-center text-[9px] border-2 border-white dark:border-gray-800">
                            <i class="fa-solid fa-camera"></i>
                        </span>
                    </button>
                    <input type="file" id="headerImageInput" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="updateProfilePhoto(event)">
                </div>
            </header>

            <!-- Dynamic Screens Container -->
            <div class="p-6 md:p-8 flex-1 overflow-y-auto">

                <!-- 1. DASHBOARD SCREEN -->
                <section id="screen-dashboard" class="screen-view space-y-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-3xl font-black text-gray-900 dark:text-white">Kumusta <span id="dash-user-firstname"><?php echo $resident_first_name_html; ?></span>!</h2>
                            <p class="text-sm text-gray-600 dark:text-gray-400 font-medium mt-1"><span id="dash-res-purok"><?php echo $resident_purok_html; ?></span> · Resident ID <span id="dash-res-id"><?php echo $resident_id_html; ?></span></p>
                        </div>
                        <button onclick="switchTab('request-doc')" class="brand-primary-btn px-6 py-2.5 text-base flex items-center justify-center gap-2">
                            <i class="fa-solid fa-plus"></i> New Document Request
                        </button>
                    </div>

                    <!-- Metric Cards Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <!-- Active Requests -->
                        <div onclick="switchTab('my-request')" class="soft-card p-5 text-center flex flex-col justify-between h-36 cursor-pointer hover:border-sky-300 transition">
                            <span class="text-xs font-extrabold text-gray-400 dark:text-gray-300 uppercase tracking-wider">ACTIVE REQUESTS</span>
                            <div id="metric-active-requests" class="text-4xl font-black text-sky-400 my-1">3</div>
                            <span class="text-xs text-gray-500 dark:text-gray-400 font-medium serif-text">1 ready for claiming</span>
                        </div>
                        <!-- Unpaid Fees -->
                        <div onclick="switchTab('payments')" class="soft-card p-5 text-center flex flex-col justify-between h-36 cursor-pointer hover:border-sky-300 transition">
                            <span class="text-xs font-extrabold text-gray-400 dark:text-gray-300 uppercase tracking-wider">UNPAID FEES</span>
                            <div id="metric-unpaid-fees" class="text-4xl font-black text-sky-400 my-1">₱300</div>
                            <span class="text-xs text-gray-500 dark:text-gray-400 font-medium serif-text">Business permit</span>
                        </div>
                        <!-- Appointments -->
                        <div onclick="switchTab('appointments')" class="soft-card p-5 text-center flex flex-col justify-between h-36 cursor-pointer hover:border-sky-300 transition">
                            <span class="text-xs font-extrabold text-gray-400 dark:text-gray-300 uppercase tracking-wider">APPOINTMENTS</span>
                            <div id="metric-appointments" class="text-4xl font-black text-sky-400 my-1">2</div>
                            <span class="text-xs text-gray-500 dark:text-gray-400 font-medium serif-text">Next: Aug 18</span>
                        </div>
                        <!-- Documents on File -->
                        <div onclick="switchTab('download-docs')" class="soft-card p-5 text-center flex flex-col justify-between h-36 cursor-pointer hover:border-sky-300 transition">
                            <span class="text-xs font-extrabold text-gray-400 dark:text-gray-300 uppercase tracking-wider">DOCUMENTS ON FILE</span>
                            <div id="metric-docs-count" class="text-4xl font-black text-sky-400 my-1">7</div>
                            <span class="text-xs text-gray-500 dark:text-gray-400 font-medium serif-text">Downloadable</span>
                        </div>
                    </div>

                    <!-- Tables Grid -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <!-- Recent Request Card -->
                        <div class="soft-card overflow-hidden">
                            <div class="p-5 flex justify-between items-center border-b border-gray-100 dark:border-gray-800">
                                <div>
                                    <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">Recent request</h3>
                                    <p class="text-xs text-gray-400">Latest submissions to your barangay</p>
                                </div>
                                <button onclick="switchTab('my-request')" class="brand-primary-btn px-3 py-1 text-xs">View all</button>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-emerald-50/50 dark:bg-emerald-950/30 text-gray-500 dark:text-gray-400 font-bold uppercase border-b border-emerald-100 dark:border-gray-800">
                                        <tr>
                                            <th class="p-3">REF</th>
                                            <th class="p-3">DOCUMENT</th>
                                            <th class="p-3">FILED</th>
                                            <th class="p-3">STATUS</th>
                                        </tr>
                                    </thead>
                                    <tbody id="dash-recent-table-body" class="divide-y divide-emerald-50 dark:divide-gray-800">
                                        <!-- Populated via JS -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Notifications Card Preview -->
                        <div class="soft-card overflow-hidden">
                            <div class="p-5 flex justify-between items-center border-b border-gray-100 dark:border-gray-800">
                                <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">Notifications</h3>
                                <button onclick="switchTab('notifications')" class="brand-primary-btn px-3 py-1 text-xs">Open</button>
                            </div>
                            <div id="dash-notif-preview" class="divide-y divide-emerald-50 dark:divide-gray-800">
                                <!-- Dynamic notifications -->
                            </div>
                        </div>
                    </div>
                    <section class="portal-highlights">
                        <h2 class="section-title">Portal Highlights</h2>

                        <div class="carousel-container">
                            <?php foreach ($portal_highlights as $index => $highlight): ?>
                            <div class="carousel-slide<?php echo $index === 0 ? ' active' : ''; ?>">
                                <img
                                    src="../assets/img/<?php echo rawurlencode((string) $highlight['image_file']); ?>"
                                    alt="<?php echo htmlspecialchars((string) $highlight['image_alt'], ENT_QUOTES, 'UTF-8'); ?>"
                                >
                                <div class="carousel-caption">
                                    <h3><?php echo htmlspecialchars((string) $highlight['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <p><?php echo htmlspecialchars((string) $highlight['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                                </div>
                            </div>
                            <?php endforeach; ?>

                            <button class="carousel-btn prev-btn" onclick="prevSlide()">&#10094;</button>
                            <button class="carousel-btn next-btn" onclick="nextSlide()">&#10095;</button>

                            <div class="carousel-indicators">
                                <?php foreach ($portal_highlights as $index => $highlight): ?>
                                <span class="indicator<?php echo $index === 0 ? ' active' : ''; ?>" onclick="goToSlide(<?php echo $index; ?>)"></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </section>

                    <div class="checklist-card">
                        <!-- Title Section -->
                        <h3 class="checklist-title">
                            📌 Requirements Checklist for First-Time Applicants
                        </h3>

                        <!-- Hidden Content Box -->
                        <div class="guidelines-box" id="guidelinesBox">
                            <p class="guidelines-intro"><strong>Please prepare the following before submitting a inquiry:</strong></p>
                            <ul class="guidelines-list">
                                <li>1 Valid Government-issued Identification Card.</li>
                                <li>Barangay Tax Clearance / Cedula (Current Year).</li>
                                <li>Proof of Residency inside Barangay Baybay limits.</li>
                            </ul>
                        </div>

                        <!-- Toggle Button -->
                        <div class="btn-container">
                            <button class="toggle-btn" id="toggleBtn" onclick="toggleGuidelines()">
                                Show Guidelines
                            </button>
                        </div>
                    </div>

                </section>

<!-- Back to Top Button -->
<button id="backToTopBtn" class="back-to-top" onclick="scrollToTop()">
    <i class="fa-solid fa-arrow-up"></i>
</button>

                <!-- 2. MY PROFILE SCREEN -->
                <section id="screen-profile" class="screen-view hidden space-y-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-3xl font-black text-gray-900 dark:text-white">My Profile</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">Complete your personal details and save them to update your barangay record.</p>
                        </div>
                        <button id="save-profile-button" onclick="saveProfileChanges()" class="brand-primary-btn px-6 py-2.5 text-sm">
                            Save Changes
                        </button>
                    </div>
                    <p id="profile-save-message" class="hidden text-sm font-bold" role="status"></p>
                    <input type="file" id="profileImageInput" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="updateProfilePhoto(event)">

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Personal Information Form -->
                        <div class="soft-card p-6 space-y-4">
                            <div>
                                <h3 class="font-black text-gray-900 dark:text-white text-sm">Personal information</h3>
                                <p class="text-[10px] text-gray-400">Used to auto-fill every document request</p>
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Full name</label>
                                    <input type="text" id="prof-fullname" value="<?php echo $profile_full_name_html; ?>" maxlength="100" class="pill-input text-xs font-semibold" required>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Date of birth</label>
                                    <input type="date" id="prof-dob" value="<?php echo $profile_date_of_birth_html; ?>" max="<?php echo date('Y-m-d'); ?>" class="pill-input text-xs font-semibold">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Civil Status</label>
                                    <select id="prof-civil" class="pill-input pill-select text-xs font-semibold">
                                        <option value="" <?php echo $profile_civil_status === '' ? 'selected' : ''; ?>>Select civil status</option>
                                        <option value="Single" <?php echo $profile_civil_status === 'Single' ? 'selected' : ''; ?>>Single</option>
                                        <option value="Married" <?php echo $profile_civil_status === 'Married' ? 'selected' : ''; ?>>Married</option>
                                        <option value="Widowed" <?php echo $profile_civil_status === 'Widowed' ? 'selected' : ''; ?>>Widowed</option>
                                        <option value="Separated" <?php echo $profile_civil_status === 'Separated' ? 'selected' : ''; ?>>Separated</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Mobile Number</label>
                                    <input type="tel" id="prof-mobile" value="<?php echo $profile_mobile_number_html; ?>" maxlength="30" class="pill-input text-xs font-semibold">
                                </div>
                            </div>
                        </div>

                        <!-- Residency Details -->
                        <div class="soft-card p-6 space-y-4">
                            <div>
                                <h3 class="font-black text-gray-900 dark:text-white text-sm">Residency Details</h3>
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Email</label>
                                    <input type="email" id="prof-email" value="<?php echo $profile_email_html; ?>" maxlength="254" class="pill-input text-xs font-semibold">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">House/Purok</label>
                                    <select id="prof-purok" class="pill-input pill-select text-xs font-semibold" required>
                                        <option value="" <?php echo $profile_purok === '' ? 'selected' : ''; ?>>Select purok</option>
                                        <?php for ($purok_number = 1; $purok_number <= 6; $purok_number++): ?>
                                            <?php $purok_option = 'Purok ' . $purok_number; ?>
                                            <option value="<?php echo $purok_option; ?>" <?php echo $profile_purok === $purok_option ? 'selected' : ''; ?>><?php echo $purok_option; ?>, Baybay</option>
                                        <?php endfor; ?>

                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Years of residency</label>
                                    <input type="number" id="prof-years" value="<?php echo $profile_years_residency_html; ?>" min="0" max="150" class="pill-input text-xs font-semibold">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Voter Status</label>
                                    <select id="prof-voter" class="pill-input pill-select text-xs font-semibold">
                                        <option value="" <?php echo $profile_voter_status === '' ? 'selected' : ''; ?>>Select voter status</option>
                                        <option value="Registered" <?php echo $profile_voter_status === 'Registered' ? 'selected' : ''; ?>>Registered</option>
                                        <option value="Not registered" <?php echo $profile_voter_status === 'Not registered' ? 'selected' : ''; ?>>Not registered</option>
                                        <option value="Not sure" <?php echo $profile_voter_status === 'Not sure' ? 'selected' : ''; ?>>Not sure</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Verification & Household Cards -->
                        <div class="space-y-6">
                            <div class="soft-card p-6 space-y-4">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm">Profile picture</h3>
                                <div class="flex items-center gap-4">
                                    <img id="profileAvatar" src="<?php echo $profile_picture_url_html; ?>" alt="<?php echo $resident_name_html; ?> profile photo" class="w-20 h-20 rounded-full object-cover border-2 border-sky-300 dark:border-sky-600">
                                    <div class="space-y-2">
                                        <button type="button" onclick="document.getElementById('profileImageInput').click()" class="brand-primary-btn px-3 py-1.5 text-xs">
                                            Change picture
                                        </button>
                                        <p class="text-[10px] text-gray-500 dark:text-gray-400">JPG, PNG, or WebP; up to 5 MB.</p>
                                    </div>
                                </div>
                                <p id="profile-photo-message" class="hidden text-xs font-bold" role="status"></p>
                            </div>
                            <div class="soft-card p-6 space-y-3">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm">Household</h3>
                                <div class="space-y-2 text-xs">
                                    <div>
                                        <span class="font-bold text-gray-500 dark:text-gray-400">Household Name</span>
                                        <p class="font-semibold text-gray-900 dark:text-white"><?php echo $profile_household_name_html !== '' ? $profile_household_name_html : 'Not linked'; ?></p>
                                    </div>
                                    <div>
                                        <span class="font-bold text-gray-500 dark:text-gray-400">House Code</span>
                                        <p class="font-semibold text-gray-900 dark:text-white"><?php echo $profile_house_code_html !== '' ? $profile_house_code_html : 'Not linked'; ?></p>
                                    </div>
                                    <div>
                                        <span class="font-bold text-gray-500 dark:text-gray-400">Address</span>
                                        <p class="font-semibold text-gray-900 dark:text-white"><?php echo $profile_household_address_html !== '' ? $profile_household_address_html : 'Not linked'; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="soft-card p-6 space-y-3">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm mb-2">Verification</h3>
                                <div class="flex justify-between items-center py-2 border-b border-gray-100 dark:border-gray-800">
                                    <span class="text-xs font-medium serif-text">Residency</span>
                                    <span class="px-3 py-0.5 rounded-full bg-badgeReady text-emerald-900 font-bold text-[10px]">Verified</span>
                                </div>
                                <div class="flex justify-between items-center py-2 border-b border-gray-100 dark:border-gray-800">
                                    <span class="text-xs font-medium serif-text">Valid ID (PhilSys)</span>
                                    <span class="px-3 py-0.5 rounded-full bg-badgeReady text-emerald-900 font-bold text-[10px]">Verified</span>
                                </div>
                                <div class="flex justify-between items-center py-2">
                                    <span class="text-xs font-medium serif-text">Proof of billing</span>
                                    <span class="px-3 py-0.5 rounded-full bg-amber-200 text-amber-900 font-bold text-[10px]">Pending</span>
                                </div>
                            </div>

                            <div class="soft-card p-6 space-y-4">
                                <div class="flex justify-between items-center">
                                    <h3 class="font-black text-gray-900 dark:text-white text-sm">Household Members</h3>
                                    <button onclick="openAddMemberModal()" class="brand-primary-btn px-3 py-1 text-xs">
                                        + Add Member
                                    </button>
                                </div>
                                <ul id="household-members-list" class="space-y-2 text-xs text-gray-700 dark:text-gray-300 serif-text pl-2 list-disc">
                                    <li class="household-empty-message">No household members added yet.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 3. REQUEST DOCUMENT SCREEN -->
                <section id="screen-request-doc" class="screen-view hidden space-y-6">
                    <div>
                        <h2 class="text-3xl font-black text-gray-900 dark:text-white">Request Document</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">Requests are routed to your barangay secretary for verification.</p>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="lg:col-span-2 space-y-6">
                            <!-- Step 1: Select Document -->
                            <div class="soft-card p-6 space-y-4">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm border-b border-gray-100 dark:border-gray-800 pb-2">1. Choose Document Type</h3>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" id="doc-options-grid">
                                    <!-- Populated dynamically -->
                                </div>
                            </div>

                            <!-- Step 2: Request Details -->
                            <div class="soft-card p-6 space-y-4">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm border-b border-gray-100 dark:border-gray-800 pb-2">2. Request Details</h3>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-900 dark:text-gray-200 mb-1">Issuing Purok</label>
                                        <select id="req-purok-select" class="pill-input pill-select text-xs font-semibold" disabled>
                                            <?php for ($purok_number = 1; $purok_number <= 6; $purok_number++): ?>
                                                <?php $request_purok = 'Purok ' . $purok_number; ?>
                                                <option value="<?php echo $request_purok; ?> - Baybay" <?php echo $resident_purok === $request_purok ? 'selected' : ''; ?>><?php echo $request_purok; ?> - Baybay</option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-900 dark:text-gray-200 mb-1">Number of Copies</label>
                                        <input type="number" id="req-copies" value="1" min="1" max="10" oninput="updateSummary()" class="pill-input text-xs font-semibold">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-900 dark:text-gray-200 mb-1">Planned Claim Date</label>
                                        <input type="date" id="req-claim-date" min="<?php echo date('Y-m-d'); ?>" class="pill-input text-xs font-semibold" required>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-xs font-bold text-gray-900 dark:text-gray-200 mb-1">Purpose of Request</label>
                                        <input type="text" id="req-purpose" placeholder="e.g. Employment, Business requirement, Bank account opening" class="pill-input text-xs font-semibold">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Summary Sidebar -->
                        <div class="soft-card p-6 flex flex-col justify-between space-y-6 h-fit">
                            <div class="space-y-4">
                                <h3 class="font-black text-gray-900 dark:text-white text-base border-b border-gray-100 dark:border-gray-800 pb-2">Summary</h3>
                                <div class="space-y-3 text-xs">
                                    <div class="flex justify-between">
                                        <span class="text-gray-500 dark:text-gray-400">Document</span>
                                        <span id="summary-doc-name" class="font-black text-gray-900 dark:text-white text-right">Barangay Clearance</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-500 dark:text-gray-400">Processing</span>
                                        <span id="summary-processing" class="text-gray-700 dark:text-gray-300">1 - 2 days</span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-500 dark:text-gray-400">Fee per copy</span>
                                        <span id="summary-fee" class="text-gray-700 dark:text-gray-300"><?php echo htmlspecialchars($default_request_fee_label, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div class="border-t border-gray-100 dark:border-gray-800 pt-3 flex justify-between items-baseline">
                                        <span class="font-extrabold text-gray-900 dark:text-white text-sm">Total Due</span>
                                        <span id="summary-total" class="font-black text-2xl text-gray-900 dark:text-white"><?php echo htmlspecialchars($default_request_fee_label, ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-3 text-center">
                                <button onclick="submitNewRequest()" class="brand-primary-btn w-full py-3 text-sm">
                                    Submit Request
                                </button>
                                <p class="text-[10px] text-gray-500 dark:text-gray-400 serif-text leading-tight">
                                    You may pay online after the barangay verifies your record.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 4. MY REQUEST SCREEN -->
                <section id="screen-my-request" class="screen-view hidden space-y-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-3xl font-black text-gray-900 dark:text-white">My Request</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">All recent filings across your household.</p>
                        </div>
                        <button onclick="switchTab('request-doc')" class="brand-primary-btn px-6 py-2.5 text-sm">
                            New Request
                        </button>
                    </div>

                    <div class="soft-card overflow-hidden">
                        <div class="p-5 border-b border-gray-100 dark:border-gray-800 flex justify-between items-center">
                            <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">Request History</h3>
                            <span class="text-xs text-gray-400 font-medium" id="history-count-text">6 records found</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 font-bold">
                                    <tr>
                                        <th class="p-4">Ref</th>
                                        <th class="p-4">Document</th>
                                        <th class="p-4">Barangay</th>
                                        <th class="p-4">Filed</th>
                                        <th class="p-4">Fee</th>
                                        <th class="p-4">Status</th>
                                        <th class="p-4 text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800" id="history-table-body">
                                    <!-- Dynamically filled -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- 5. TRACK REQUEST SCREEN -->
                <section id="screen-track-request" class="screen-view hidden space-y-6">
                    <div>
                        <h2 class="text-3xl font-black text-gray-900 dark:text-white">Track Request</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">Track your document request and see when it is ready to pick up.</p>
                    </div>

                    <div class="soft-card p-4 flex gap-3 max-w-xl">
                        <select id="track-ref-input" class="pill-input text-sm font-semibold" onchange="performTrackSearch()">
                            <option value="">Loading your requests...</option>
                        </select>
                        <button onclick="performTrackSearch()" class="brand-primary-btn px-8 py-2 text-sm flex-shrink-0">Track</button>
                    </div>

                    <p id="track-message" class="hidden text-sm font-bold" role="status"></p>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="lg:col-span-2 soft-card p-6 space-y-6">
                            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center border-b border-gray-100 dark:border-gray-800 pb-4 gap-2">
                                <div>
                                    <h3 id="track-ref-title" class="font-black text-gray-900 dark:text-white text-base">Track a document request</h3>
                                    <p id="track-ref-sub" class="text-xs text-gray-500 dark:text-gray-400">Request details will appear here.</p>
                                </div>
                                <span id="track-status-pill" class="brand-primary-btn px-6 py-1.5 text-xs text-gray-900 font-extrabold cursor-default">No request selected</span>
                            </div>

                            <!-- Dynamic Timeline -->
                            <div id="track-timeline-container" class="relative pl-6 space-y-6 before:absolute before:left-2.5 before:top-2 before:bottom-2 before:w-0.5 before:bg-gray-200 dark:before:bg-gray-700">
                                <!-- Timeline Steps Injected by JS -->
                            </div>
                        </div>

                        <!-- Claiming Details Sidebar -->
                        <div class="soft-card p-6 flex flex-col justify-between space-y-6 h-fit">
                            <div class="space-y-4">
                                <h3 class="font-black text-gray-900 dark:text-white text-sm border-b border-gray-100 dark:border-gray-800 pb-2">Claiming details</h3>
                                <div class="space-y-3 text-xs serif-text text-gray-700 dark:text-gray-300">
                                    <p class="font-semibold text-gray-900 dark:text-white">Baybay Barangay Hall</p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">Mon-Fri, 8:00 AM - 5:00 PM</p>
                                    <p class="text-[11px] text-gray-600 dark:text-gray-400">Planned claim date: <strong id="track-claim-date" class="text-gray-900 dark:text-white">Not selected</strong></p>
                                    <p id="track-pickup-message" class="text-[11px] font-bold text-amber-700 dark:text-amber-300">Select one of your requests to see its pickup status.</p>
                                    <p class="text-[11px] text-gray-600 dark:text-gray-400">Bring a valid ID and payment reference <strong id="claiming-pay-ref" class="text-gray-900 dark:text-white">N/A</strong>.</p>
                                </div>
                            </div>

                            <button id="download-track-document" onclick="downloadActiveTrackDoc()" class="brand-primary-btn w-full py-3 text-sm flex items-center justify-center gap-2" disabled>
                                <i class="fa-solid fa-file-pdf"></i> Download digital copy
                            </button>
                        </div>
                    </div>
                </section>

                <!-- 6. NOTIFICATIONS SCREEN -->
                <section id="screen-notifications" class="screen-view hidden space-y-6">
                    <div class="flex justify-between items-center">
                        <div>
                            <h2 class="text-3xl font-black text-gray-900 dark:text-white">Notifications</h2>
                            <p id="notif-subtitle" class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">2 unread messages</p>
                        </div>
                        <button onclick="markAllNotifsRead()" class="brand-primary-btn px-4 py-2 text-xs">Mark all as read</button>
                        
                    </div>

                    <div class="soft-card overflow-hidden max-w-4xl">
                        <div class="p-5 border-b border-gray-100 dark:border-gray-800">
                            <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">Inbox</h3>
                        </div>
                        <div id="notifications-list" class="divide-y divide-gray-100 dark:divide-gray-800">
                            <!-- Injected dynamically -->
                        </div>
                    </div>
                </section>

                <!-- 7. PAYMENTS SCREEN -->
                <section id="screen-payments" class="screen-view hidden space-y-6">
                    <div>
                        <h2 class="text-3xl font-black text-gray-900 dark:text-white">Payments</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">Fees collected by the barangay treasurer of Baybay.</p>
                    </div>

                    <!-- Payment Summary Metrics -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="soft-card p-5 text-center flex flex-col justify-between h-36">
                            <span class="text-xs font-bold text-gray-400">Outstanding</span>
                            <div id="payment-metric-unpaid" class="text-3xl font-black text-sky-400 my-1">₱0.00</div>
                            <span class="text-xs text-gray-500 dark:text-gray-400 serif-text">Unpaid request fees</span>
                        </div>
                        <div class="soft-card p-5 text-center flex flex-col justify-between h-36">
                            <span class="text-xs font-bold text-gray-400">Paid this year</span>
                            <div id="payment-metric-total" class="text-3xl font-black text-sky-400 my-1">₱0.00</div>
                            <span class="text-xs text-emerald-500 font-bold">Admin-verified payments</span>
                        </div>
                        <div class="soft-card p-5 text-center flex flex-col justify-between h-36">
                            <span class="text-xs font-bold text-gray-400 font-bold">Receipts issued</span>
                            <div id="payment-metric-receipts" class="text-4xl font-black text-sky-400 my-1">0</div>
                            <span class="text-xs text-gray-400">Verified transactions</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Transaction History Table -->
                        <div class="lg:col-span-2 soft-card overflow-hidden">
                            <div class="p-5 border-b border-gray-100 dark:border-gray-800">
                                <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">Transaction History</h3>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-[11px]">
                                    <thead class="bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-300 font-bold uppercase">
                                        <tr>
                                            <th class="p-3">DOCUMENT</th>
                                            <th class="p-3">Method</th>
                                            <th class="p-3">Amount</th>
                                            <th class="p-3">Date</th>
                                            <th class="p-3">Status</th>
                                            <th class="p-3 text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="payment-transactions-body" class="divide-y divide-gray-100 dark:divide-gray-800">
                                        <!-- Injected via JS -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Select Payment Method Card -->
                        <div class="soft-card p-6 space-y-4">
                            <h3 class="font-black text-gray-900 dark:text-white text-xs">Payment Method Selection</h3>
                            <div class="space-y-3" id="payment-methods-group">
                                <button onclick="selectPaymentMethod('GCash')" class="pay-method-btn w-full bg-sky-100 dark:bg-sky-950 border border-sky-300 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4">
                                    <span>GCash</span> <i class="fa-solid fa-circle-check text-sky-600"></i>
                                </button>
                                <button onclick="selectPaymentMethod('PayMaya')" class="pay-method-btn w-full bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4">
                                    <span>PayMaya</span> <i class="fa-regular fa-circle text-gray-400"></i>
                                </button>
                                <button onclick="selectPaymentMethod('Landbank')" class="pay-method-btn w-full bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4">
                                    <span>Landbank</span> <i class="fa-regular fa-circle text-gray-400"></i>
                                </button>
                                <button onclick="selectPaymentMethod('Over-the-counter/Personal Cash')" class="pay-method-btn w-full bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4">
                                    <span>Over-the-counter / Personal cash</span> <i class="fa-regular fa-circle text-gray-400"></i>
                                </button>
                            </div>
                            <div class="p-3 bg-emerald-50 dark:bg-emerald-950/40 rounded-xl border border-emerald-100 dark:border-emerald-900 text-[10px] text-emerald-800 dark:text-emerald-300 font-medium leading-relaxed">
                                Selected: <span id="active-payment-method-name" class="font-bold">GCash</span>. Transfers and cash claims remain pending until an administrator verifies receipt.
                            </div>
                        </div>
                    </div>
                    <div id="payment-submit-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="payment-modal-title">
                        <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl dark:bg-slate-900">
                            <div class="mb-5 flex items-start justify-between gap-4">
                                <div>
                                    <h3 id="payment-modal-title" class="text-lg font-black text-gray-900 dark:text-white">Submit payment for verification</h3>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Do not submit until you have sent the transfer or paid in person.</p>
                                </div>
                                <button type="button" onclick="closePaymentModal()" class="text-2xl leading-none text-gray-500" aria-label="Close payment dialog">&times;</button>
                            </div>
                            <div class="mb-4 rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100">
                                <div id="payment-modal-request" class="font-bold"></div>
                                <div id="payment-modal-amount" class="mt-1"></div>
                            </div>
                            <form onsubmit="submitPayment(event)" class="space-y-4">
                                <div id="payment-reference-field">
                                    <label for="payment-reference-input" class="mb-1 block text-sm font-bold text-gray-700 dark:text-gray-200">Provider transaction reference</label>
                                    <input id="payment-reference-input" type="text" maxlength="100" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-700 dark:bg-slate-800 dark:text-white" autocomplete="off">
                                    <p id="payment-method-instructions" class="mt-1 text-xs text-gray-500 dark:text-gray-400">Enter the reference shown by your payment provider.</p>
                                </div>
                                <p id="cash-payment-instructions" class="hidden rounded-lg bg-amber-50 p-3 text-xs leading-relaxed text-amber-900 dark:bg-amber-950 dark:text-amber-100">Pay at the barangay office first. Submit this only after handing the cash to staff; it will remain pending until an administrator confirms receipt.</p>
                                <div class="flex justify-end gap-3">
                                    <button type="button" onclick="closePaymentModal()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-bold text-gray-700 dark:border-gray-700 dark:text-gray-200">Cancel</button>
                                    <button id="payment-submit-button" type="submit" class="brand-primary-btn px-4 py-2 text-sm">Submit for verification</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>

                <!-- 8. APPOINTMENTS SCREEN -->
                <section id="screen-appointments" class="screen-view hidden space-y-6">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-3xl font-black text-gray-900 dark:text-white">Appointments</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">Book schedules for on-site hearing, permits, or document verification.</p>
                        </div>
                        <button onclick="switchTab('request-doc')" class="brand-primary-btn px-6 py-2.5 text-sm">
                            New Document Request
                        </button>
                    </div>

                    <!-- Appointments Table -->
                    <div class="soft-card overflow-hidden">
                        <div class="p-5 border-b border-gray-100 dark:border-gray-800 flex justify-between items-center">
                            <h3 class="font-extrabold text-gray-900 dark:text-white text-sm">My Scheduled Appointments</h3>
                            <span class="text-xs text-gray-400" id="appointments-count-text">Loading appointments...</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 font-bold uppercase">
                                    <tr>
                                        <th class="p-3">REF / OFFICE</th>
                                        <th class="p-3">PURPOSE</th>
                                        <th class="p-3">DATE & TIME</th>
                                        <th class="p-3">STATUS</th>
                                        <th class="p-3 text-center">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody id="appointments-table-body" class="divide-y divide-gray-100 dark:divide-gray-800">
                                    <!-- Dynamic rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Book Slot Form -->
                    <div class="flex justify-center pt-2">
                        <div class="soft-card p-6 w-full max-w-lg space-y-4">
                            <h3 class="font-extrabold text-center text-gray-900 dark:text-white text-base">Book a New Slot</h3>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase mb-1">Office</label>
                                    <select id="app-office" class="pill-input pill-select text-xs font-semibold">
                                        <option value="Barangay Captain's Desk">Barangay Captain's Desk</option>
                                        <option value="Barangay Secretary Office">Barangay Secretary Office</option>
                                        <option value="Barangay Treasurer Office">Barangay Treasurer Office</option>
                                        <option value="Lupong Tagapamayapa Office">Lupong Tagapamayapa Office</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase mb-1">Purpose</label>
                                    <input type="text" id="app-purpose" placeholder="e.g. Business Permit Interview / Hearing" class="pill-input text-xs font-semibold">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase mb-1">Date</label>
                                        <input type="date" id="app-date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d', strtotime('next weekday')); ?>" class="pill-input text-xs font-semibold">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase mb-1">Time</label>
                                        <select id="app-time" class="pill-input pill-select text-xs font-semibold">
                                            <option value="09:00 AM">09:00 AM</option>
                                            <option value="10:30 AM">10:30 AM</option>
                                            <option value="01:30 PM">01:30 PM</option>
                                            <option value="03:00 PM">03:00 PM</option>
                                        </select>
                                    </div>
                                </div>
                                <p id="appointment-capacity-note" class="text-xs text-gray-500 dark:text-gray-400">Loading appointment availability...</p>
                                <button onclick="bookNewAppointment()" class="brand-primary-btn w-full py-3 text-sm mt-2">
                                    Request Slot
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- 9. DOWNLOAD DOCUMENTS SCREEN -->
                <section id="screen-download-docs" class="screen-view hidden space-y-6">
                    <div>
                        <h2 class="text-3xl font-black text-gray-900 dark:text-white">Download Documents</h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 serif-text mt-1">All available document types are listed below. Print or save a PDF when your request is marked Ready or Released.</p>
                    </div>
                    <div id="download-documents-summary" class="text-sm font-bold text-gray-600 dark:text-gray-300" aria-live="polite">Loading your document requests...</div>
                    <div id="download-documents-list" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5 max-w-6xl">
                    </div>
                </section>

            </div>
        </div>
    </div>

    <!-- ADD HOUSEHOLD MEMBER MODAL -->
    <div id="modal-add-member" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50 opacity-0 pointer-events-none transition-opacity duration-200">
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl transform scale-95 transition-transform duration-200" id="modal-add-member-box">
            <div class="flex justify-between items-center border-b border-gray-100 dark:border-gray-700 pb-3">
                <h3 class="font-black text-gray-900 dark:text-white text-base">Add Household Member</h3>
                <button onclick="closeAddMemberModal()" class="text-gray-400 hover:text-gray-600"><i class="fa-solid fa-xmark text-lg"></i></button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Full Name</label>
                    <input type="text" id="new-mem-name" placeholder="e.g. Escobido, Juan S." class="pill-input text-xs font-semibold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Relationship</label>
                    <input type="text" id="new-mem-rel" placeholder="e.g. Brother, Son, Spouse" class="pill-input text-xs font-semibold">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button onclick="closeAddMemberModal()" class="px-4 py-2 rounded-full border border-gray-300 text-xs font-bold text-gray-600 dark:text-gray-300">Cancel</button>
                <button onclick="confirmAddHouseholdMember()" class="brand-primary-btn px-5 py-2 text-xs">Save Member</button>
            </div>
        </div>
    </div>

    <!-- SIGN OUT CONFIRMATION MODAL -->
    <div id="modal-signout" class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50 opacity-0 pointer-events-none transition-opacity duration-200">
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-sm w-full p-6 text-center space-y-4 shadow-2xl">
            <div class="w-12 h-12 rounded-full bg-sky-100 dark:bg-sky-900/50 text-sky-600 dark:text-sky-300 flex items-center justify-center text-xl mx-auto">
                <i class="fa-solid fa-right-from-bracket"></i>
            </div>
            <h3 class="font-black text-gray-900 dark:text-white text-base">Sign Out of Resident Portal?</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">You will need to sign back in with your Resident ID and password.</p>
            <div class="flex justify-center gap-3 pt-2">
                <button onclick="closeSignOutModal()" class="px-5 py-2 rounded-full border border-gray-300 text-xs font-bold text-gray-600 dark:text-gray-300">Cancel</button>
                <a href="../public/logout.php" class="px-5 py-2 rounded-full border border-gray-300 text-xs font-bold text-gray-600 dark:text-gray-300">
    <span> Sign out</span></a> 
            </div>
        </div>
    </div>

    <!-- Interactive Toast Notification -->
    <div id="toast-message" class="fixed bottom-6 right-6 bg-gray-900 dark:bg-sky-100 text-white dark:text-gray-900 text-xs font-bold px-5 py-3.5 rounded-2xl shadow-2xl transition-all duration-300 opacity-0 pointer-events-none translate-y-3 z-50 flex items-center gap-3">
        <i class="fa-solid fa-circle-info text-sky-400 dark:text-sky-600"></i>
        <span id="toast-text">Notification</span>
    </div>

    

    <!-- JAVASCRIPT LOGIC & STATE ENGINE -->
    <script>
        const residentCsrfToken = <?php echo json_encode($_SESSION['resident_csrf_token']); ?>;
        const documentFees = <?php echo json_encode($document_fees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        // Document catalog state
        const documentMetadata = [
            { id: 'bc', name: 'Barangay Clearance', days: '1 - 2 days' },
            { id: 'cr', name: 'Certificate of Residency', days: '1 day' },
            { id: 'ci', name: 'Certificate of Indigency', days: '1 day' },
            { id: 'bp', name: 'Barangay Business Permit', days: '3 - 5 days' },
            { id: 'gm', name: 'Certificate of Good Moral', days: '2 days' },
            { id: 'ct', name: 'Community Tax Certificate (Cedula)', days: 'Same day' },
            { id: 'ph', name: 'PhilHealth Certificate', days: '1 - 2 days' },
        ];
        const documentTypes = documentMetadata
            .filter(item => Object.prototype.hasOwnProperty.call(documentFees, item.name))
            .map(item => {
                const price = Number(documentFees[item.name]);
                return { ...item, price, free: price === 0 };
            });

        let selectedDocId = documentTypes.length ? documentTypes[0].id : '';
        let currentPaymentMethod = 'GCash';

        let requestsData = [];

        let notificationsData = [];

        let appointmentsData = [];
        let appointmentSlotsPerHour = null;

        // TAB NAVIGATION SYSTEM
        function switchTab(tabKey) {
            document.querySelectorAll('.screen-view').forEach(s => s.classList.add('hidden'));
            document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('bg-white/50', 'dark:bg-white/20', 'shadow-sm'));

            const targetScreen = document.getElementById(`screen-${tabKey}`);
            const targetBtn = document.getElementById(`nav-${tabKey}`);

            if (targetScreen) targetScreen.classList.remove('hidden');
            if (targetBtn) targetBtn.classList.add('bg-white/50', 'dark:bg-white/20', 'shadow-sm');

            const topLabel = document.getElementById('top-view-label');
            if (topLabel) topLabel.textContent = tabKey.replace('-', ' ').toUpperCase();

            if (tabKey === 'profile') loadHouseholdMembers();
            if (tabKey === 'track-request') loadRequests();
            if (tabKey === 'payments') loadRequests();
            if (tabKey === 'notifications') loadNotifications();
            if (tabKey === 'appointments') loadAppointments();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        // PROFILE EDITING
        async function saveProfileChanges() {
            const fullname = document.getElementById('prof-fullname').value.trim();
            const purok = document.getElementById('prof-purok').value.trim();
            const message = document.getElementById('profile-save-message');
            const saveButton = document.getElementById('save-profile-button');

            if (!fullname || !purok) {
                message.textContent = 'Please enter your full name and select your purok.';
                message.className = 'text-sm font-bold text-red-600 dark:text-red-400';
                return;
            }

            saveButton.disabled = true;
            message.textContent = '';
            message.className = 'hidden';
            try {
                const response = await fetch('../resident/save_profile.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        csrf_token: residentCsrfToken,
                        full_name: fullname,
                        date_of_birth: document.getElementById('prof-dob').value,
                        civil_status: document.getElementById('prof-civil').value,
                        mobile_number: document.getElementById('prof-mobile').value.trim(),
                        email: document.getElementById('prof-email').value.trim(),
                        purok,
                        years_residency: document.getElementById('prof-years').value,
                        voter_status: document.getElementById('prof-voter').value
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to save profile changes.');

                document.getElementById('header-user-name').textContent = result.full_name;
                document.getElementById('header-user-purok').textContent = `${result.purok} - Baybay`;
                document.getElementById('dash-user-firstname').textContent = result.full_name.trim().split(/\s+/)[0];
                document.getElementById('dash-res-purok').textContent = result.purok;
                message.textContent = result.message;
                message.className = 'text-sm font-bold text-emerald-700 dark:text-emerald-300';
                showToast(result.message);
            } catch (error) {
                message.textContent = error.message || 'Unable to save profile changes. Please try again.';
                message.className = 'text-sm font-bold text-red-600 dark:text-red-400';
                showToast(message.textContent);
            } finally {
                saveButton.disabled = false;
            }
        }

        async function updateProfilePhoto(event) {
            const input = event.target;
            const file = input.files[0];
            const message = document.getElementById('profile-photo-message');
            if (!file) return;

            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                message.textContent = 'Choose a JPG, PNG, or WebP image up to 5 MB.';
                message.className = 'text-xs font-bold text-red-600 dark:text-red-400';
                input.value = '';
                return;
            }

            const formData = new FormData();
            formData.append('csrf_token', residentCsrfToken);
            formData.append('profile_picture', file);
            message.textContent = 'Uploading profile picture...';
            message.className = 'text-xs font-bold text-gray-500 dark:text-gray-400';

            try {
                const response = await fetch('../resident/save_profile.php', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to update your profile picture.');
                }

                document.getElementById('headerAvatar').src = result.profile_picture;
                document.getElementById('profileAvatar').src = result.profile_picture;
                message.textContent = result.message;
                message.className = 'text-xs font-bold text-emerald-700 dark:text-emerald-300';
                showToast(result.message);
            } catch (error) {
                message.textContent = error.message || 'Unable to update your profile picture. Please try again.';
                message.className = 'text-xs font-bold text-red-600 dark:text-red-400';
                showToast(message.textContent);
            } finally {
                input.value = '';
            }
        }

        // HOUSEHOLD MODAL LOGIC
        function openAddMemberModal() {
            const modal = document.getElementById('modal-add-member');
            const box = document.getElementById('modal-add-member-box');
            modal.classList.remove('opacity-0', 'pointer-events-none');
            box.classList.remove('scale-95');
        }

        function closeAddMemberModal() {
            const modal = document.getElementById('modal-add-member');
            const box = document.getElementById('modal-add-member-box');
            modal.classList.add('opacity-0', 'pointer-events-none');
            box.classList.add('scale-95');
        }

        async function confirmAddHouseholdMember() {
            const name = document.getElementById('new-mem-name').value.trim();
            const rel = document.getElementById('new-mem-rel').value.trim();

            if (!name || !rel) {
                showToast('Please enter both name and relationship.');
                return;
            }

            try {
                const response = await fetch('../resident/household_members.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        csrf_token: residentCsrfToken,
                        full_name: name,
                        relationship: rel
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to save household member.');
                }

                renderHouseholdMembers([...householdMembersData, result.member]);
                document.getElementById('new-mem-name').value = '';
                document.getElementById('new-mem-rel').value = '';
                closeAddMemberModal();
                showToast(`${name} added to household members.`);
            } catch (error) {
                showToast(error.message || 'Unable to save household member.');
            }
        }

        let householdMembersData = [];

        function renderHouseholdMembers(members) {
            householdMembersData = members;
            const list = document.getElementById('household-members-list');
            list.replaceChildren();

            if (members.length === 0) {
                const emptyMessage = document.createElement('li');
                emptyMessage.textContent = 'No household members added yet.';
                list.appendChild(emptyMessage);
                return;
            }

            members.forEach(member => {
                const item = document.createElement('li');
                item.textContent = `${member.full_name} — ${member.relationship}`;
                list.appendChild(item);
            });
        }

        async function loadHouseholdMembers() {
            try {
                const response = await fetch('../resident/household_members.php', {
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to load household members.');
                }
                renderHouseholdMembers(result.members);
            } catch (error) {
                showToast(error.message || 'Unable to load household members.');
            }
        }

        // REQUEST DOCUMENT LOGIC
        function renderDocumentTypeOptions() {
            const grid = document.getElementById('doc-options-grid');
            if (!grid) return;
            grid.innerHTML = '';

            documentTypes.forEach(item => {
                const isSelected = item.id === selectedDocId;
                const card = document.createElement('div');
                card.className = `p-4 rounded-2xl border text-left cursor-pointer transition-all ${
                    isSelected 
                    ? 'bg-emerald-50 dark:bg-emerald-950/60 border-sky-400 dark:border-sky-500 ring-2 ring-sky-300 dark:ring-sky-600 shadow-sm' 
                    : 'bg-white dark:bg-gray-800 border-emerald-100 dark:border-gray-700 hover:border-sky-300'
                }`;
                card.onclick = () => {
                    selectedDocId = item.id;
                    renderDocumentTypeOptions();
                    updateSummary();
                };

                const priceStr = item.free ? 'Free of charge' : `₱${item.price.toFixed(2)}`;

                card.innerHTML = `
                    <div class="flex justify-between items-start">
                        <h4 class="font-extrabold text-xs text-gray-900 dark:text-white">${item.name}</h4>
                        ${isSelected ? '<i class="fa-solid fa-circle-check text-sky-500 text-sm"></i>' : ''}
                    </div>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-2 font-medium">${priceStr} · ${item.days}</p>
                `;
                grid.appendChild(card);
            });
        }

        function updateSummary() {
            const currentDoc = documentTypes.find(d => d.id === selectedDocId);
            if (!currentDoc) return;

            const copiesInput = document.getElementById('req-copies');
            const copies = copiesInput ? parseInt(copiesInput.value) || 1 : 1;

            document.getElementById('summary-doc-name').textContent = currentDoc.name;
            document.getElementById('summary-processing').textContent = currentDoc.days;

            if (currentDoc.free) {
                document.getElementById('summary-fee').textContent = 'Free of charge';
                document.getElementById('summary-total').textContent = '₱0.00';
            } else {
                const total = currentDoc.price * copies;
                document.getElementById('summary-fee').textContent = `₱${currentDoc.price.toFixed(2)}`;
                document.getElementById('summary-total').textContent = `₱${total.toFixed(2)}`;
            }
        }

        async function submitNewRequest() {
            const currentDoc = documentTypes.find(d => d.id === selectedDocId);
            if (!currentDoc) {
                showToast('Please select a document type.');
                return;
            }
            const purok = document.getElementById('req-purok-select').value;
            const purpose = document.getElementById('req-purpose').value.trim() || 'General Purpose';
            const copies = parseInt(document.getElementById('req-copies').value) || 1;
            const claimDate = document.getElementById('req-claim-date').value;
            if (!claimDate) {
                showToast('Please choose your planned claim date.');
                return;
            }

            let response;
            let result;
            try {
                response = await fetch('../resident/submit_request.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: residentCsrfToken,
                        document_type: currentDoc.name,
                        purok,
                        purpose,
                        copies,
                        claim_date: claimDate
                    })
                });
                result = await response.json();
            } catch (error) {
                showToast('Unable to contact the server. Please try again.');
                return;
            }
            if (!response.ok || !result.success) {
                showToast(result.message || 'Unable to submit your request. Please try again.');
                return;
            }

            const feeVal = Number(result.fee);
            const newRequest = {
                id: Number(result.request_id),
                ref: `REQ-${result.request_id}`,
                doc: currentDoc.name,
                barangay: purok,
                filed: new Date().toISOString().split('T')[0],
                claimDate,
                fee: feeVal,
                status: 'New',
                paid: false,
                paymentId: null,
                paymentStatus: 'Unpaid',
                paymentAmount: null,
                paymentMethod: '',
                paymentReference: '',
                paymentSubmittedAt: '',
                paymentReviewedAt: '',
                paymentRejectionReason: ''
            };

            requestsData.unshift(newRequest);
            renderRequestTables();
            updateDashboardMetrics();

            showToast(`Request ${newRequest.ref} submitted successfully!`);
            document.getElementById('req-purpose').value = '';
            document.getElementById('req-claim-date').value = '';

            setTimeout(() => {
                switchTab('my-request');
            }, 600);
        }

        // REQUEST TABLES & HISTORIES
        function renderRequestTables() {
            const historyBody = document.getElementById('history-table-body');
            const recentBody = document.getElementById('dash-recent-table-body');
            
            if (historyBody) historyBody.innerHTML = '';
            if (recentBody) recentBody.innerHTML = '';

            document.getElementById('history-count-text').textContent = `${requestsData.length} records found`;

            requestsData.forEach((item, index) => {
                const feeStr = item.fee === 0 ? 'Free' : `₱${item.fee.toFixed(2)}`;
                const badgeClass = getRequestBadgeClass(item.status);

                if (historyBody) {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-emerald-50/30 dark:hover:bg-gray-800/40 transition';
                    tr.innerHTML = `
                        <td class="p-4 font-extrabold text-gray-900 dark:text-white">${escapeHtml(item.ref)}</td>
                        <td class="p-4 font-bold text-gray-800 dark:text-gray-200">${escapeHtml(item.doc)}</td>
                        <td class="p-4 text-gray-600 dark:text-gray-400">${escapeHtml(item.barangay)}</td>
                        <td class="p-4 text-gray-500 dark:text-gray-400 font-medium">${escapeHtml(item.filed)}</td>
                        <td class="p-4 font-semibold text-gray-800 dark:text-gray-200">${feeStr}</td>
                        <td class="p-4"><span class="px-3 py-1 rounded-full text-[10px] font-extrabold ${badgeClass}">${escapeHtml(item.status)}</span></td>
                        <td class="p-4 text-center">
                            <button onclick="trackSpecificRef('${escapeHtml(item.ref)}')" class="brand-primary-btn px-3 py-1 text-[11px]">Track</button>
                        </td>
                    `;
                    historyBody.appendChild(tr);
                }

                if (recentBody && index < 4) {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="p-3 font-semibold text-gray-600 dark:text-gray-300">${escapeHtml(item.ref)}</td>
                        <td class="p-3 font-bold text-gray-800 dark:text-white">${escapeHtml(item.doc)}</td>
                        <td class="p-3 text-gray-500 dark:text-gray-400">${escapeHtml(item.filed)}</td>
                        <td class="p-3"><span class="px-3 py-0.5 rounded-full ${badgeClass} font-bold text-[10px]">${escapeHtml(item.status.toLowerCase())}</span></td>
                    `;
                    recentBody.appendChild(tr);
                }
            });

            renderDownloadDocuments();
            renderPaymentTransactions();
        }

        function renderDownloadDocuments() {
            const list = document.getElementById('download-documents-list');
            const summary = document.getElementById('download-documents-summary');
            if (!list || !summary) return;
            list.replaceChildren();

            const documentNames = Array.from(new Set([
                ...documentTypes.map(document => document.name),
                ...requestsData.map(request => request.doc)
            ])).sort((first, second) => first.localeCompare(second));
            const readyCount = requestsData.filter(request => ['Ready', 'Released'].includes(request.status)).length;
            summary.textContent = readyCount > 0
                ? `${readyCount} printable request${readyCount === 1 ? '' : 's'} available · ${documentNames.length} document types`
                : `No printable documents yet · ${documentNames.length} document types`;

            documentNames.forEach(documentName => {
                const matchingRequests = requestsData.filter(request => request.doc === documentName);
                const readyRequests = matchingRequests.filter(request => ['Ready', 'Released'].includes(request.status));
                const inProgressRequests = matchingRequests.filter(request => !['Ready', 'Released', 'Rejected'].includes(request.status));
                const card = document.createElement('article');
                card.className = 'soft-card p-5 flex flex-col min-h-52 border border-gray-200 dark:border-gray-800';

                const details = document.createElement('div');
                details.className = 'space-y-3';
                const heading = document.createElement('h3');
                heading.className = 'font-extrabold text-gray-900 dark:text-white text-base serif-text min-h-12';
                heading.textContent = documentName;
                card.appendChild(details);
                details.appendChild(heading);

                if (readyRequests.length > 0) {
                    const availableLabel = document.createElement('p');
                    availableLabel.className = 'text-xs font-bold text-emerald-700 dark:text-emerald-300';
                    availableLabel.textContent = 'Ready to print';
                    card.appendChild(availableLabel);

                    readyRequests.forEach(request => {
                        const printLink = document.createElement('a');
                        printLink.className = 'brand-primary-btn w-full px-3 py-2 mt-2 text-xs font-black flex items-center justify-center gap-2';
                        printLink.href = `../admin/print_pending_documents.php?request_id=${encodeURIComponent(request.id)}`;
                        printLink.target = '_blank';
                        printLink.rel = 'noopener';
                        printLink.innerHTML = `<i class="fa-solid fa-print" aria-hidden="true"></i> Print ${escapeHtml(request.ref)}`;
                        card.appendChild(printLink);
                    });
                } else if (inProgressRequests.length > 0) {
                    inProgressRequests.forEach(request => {
                        const pendingLabel = document.createElement('p');
                        pendingLabel.className = 'text-xs text-amber-700 dark:text-amber-300';
                        pendingLabel.textContent = `${request.ref} · ${request.status} — not ready to print`;
                        card.appendChild(pendingLabel);
                    });
                } else {
                    const unavailableMessage = document.createElement('p');
                    unavailableMessage.className = 'text-xs text-gray-500 dark:text-gray-400';
                    unavailableMessage.textContent = matchingRequests.length > 0
                        ? 'No printable copy is available for this request.'
                        : 'No request submitted for this document yet.';
                    card.appendChild(unavailableMessage);

                    if (matchingRequests.length === 0) {
                        const requestLink = document.createElement('button');
                        requestLink.type = 'button';
                        requestLink.className = 'brand-primary-btn w-full px-3 py-2 mt-auto text-xs font-black';
                        requestLink.textContent = 'Request this document';
                        requestLink.addEventListener('click', () => startDocumentRequest(documentName));
                        card.appendChild(requestLink);
                    }
                }

                list.appendChild(card);
            });
        }

        function openPrintableDocument(requestId) {
            window.open(`../admin/print_pending_documents.php?request_id=${encodeURIComponent(requestId)}`, '_blank', 'noopener');
        }

        function startDocumentRequest(documentName) {
            const document = documentTypes.find(item => item.name === documentName);
            if (document) {
                selectedDocId = document.id;
                renderDocumentTypeOptions();
                updateSummary();
            }
            switchTab('request-doc');
        }

        // TRACK REQUEST SEARCH & TIMELINE
        function escapeHtml(value) {
            return String(value).replace(/[&<>"']/g, character => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[character]);
        }

        function getRequestBadgeClass(status) {
            const classes = {
                New: 'bg-badgePayment text-amber-900',
                'In Review': 'bg-badgeReview text-amber-900',
                'For Payment': 'bg-badgePayment text-amber-900',
                Processing: 'bg-badgeProcessing text-teal-900',
                Ready: 'bg-badgeReady text-emerald-900',
                Released: 'bg-badgeReleased text-emerald-900',
                Rejected: 'bg-badgeRejected text-white'
            };
            return classes[status] || 'bg-gray-200 text-gray-800';
        }

        async function loadRequests() {
            try {
                const response = await fetch('../resident/requests.php', {
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load your document requests.');
                const requestSelector = document.getElementById('track-ref-input');
                const selectedRef = requestSelector.value;
                requestsData = result.requests;
                requestSelector.replaceChildren();
                if (requestsData.length === 0) {
                    const emptyOption = document.createElement('option');
                    emptyOption.value = '';
                    emptyOption.textContent = 'No document requests yet';
                    requestSelector.appendChild(emptyOption);
                } else {
                    requestsData.forEach(request => {
                        const option = document.createElement('option');
                        option.value = request.ref;
                        option.textContent = `${request.ref} · ${request.doc}`;
                        requestSelector.appendChild(option);
                    });
                    requestSelector.value = requestsData.some(request => request.ref === selectedRef)
                        ? selectedRef
                        : requestsData[0].ref;
                }
                renderRequestTables();
                updateDashboardMetrics();

                const trackScreen = document.getElementById('screen-track-request');
                if (requestsData.length > 0) {
                    performTrackSearch(false);
                } else if (trackScreen && !trackScreen.classList.contains('hidden')) {
                    document.getElementById('track-message').textContent = 'You have not submitted any document requests yet.';
                    document.getElementById('track-message').className = 'text-sm font-bold text-gray-500 dark:text-gray-400';
                    resetTrackDetails();
                }
            } catch (error) {
                showToast(error.message || 'Unable to load your document requests.');
            }
        }

        async function trackSpecificRef(ref) {
            await loadRequests();
            document.getElementById('track-ref-input').value = ref;
            performTrackSearch();
            switchTab('track-request');
        }

        function performTrackSearch(showFeedback = true) {
            const inputVal = document.getElementById('track-ref-input').value.trim().toUpperCase();
            const message = document.getElementById('track-message');
            const found = requestsData.find(r => r.ref.toUpperCase() === inputVal);

            if (!inputVal) {
                message.textContent = 'Enter one of your request reference numbers to track it.';
                message.className = 'text-sm font-bold text-gray-500 dark:text-gray-400';
                resetTrackDetails();
                return;
            }
            if (!found) {
                message.textContent = 'No request with that reference number was found in your account.';
                message.className = 'text-sm font-bold text-red-600 dark:text-red-400';
                resetTrackDetails();
                return;
            }

            message.textContent = '';
            message.className = 'hidden';

            document.getElementById('track-ref-title').textContent = `${found.ref} · ${found.doc}`;
            document.getElementById('track-ref-sub').textContent = `${found.barangay} · Filed ${found.filed || 'date unavailable'}`;
            const statusPill = document.getElementById('track-status-pill');
            statusPill.textContent = found.status;
            statusPill.className = `px-6 py-1.5 text-xs font-extrabold cursor-default rounded-full ${getRequestBadgeClass(found.status)}`;
            document.getElementById('download-track-document').disabled = !['Ready', 'Released'].includes(found.status);
            document.getElementById('track-claim-date').textContent = found.claimDate || 'Not selected';
            document.getElementById('claiming-pay-ref').textContent = found.payRef;
            const pickupMessage = document.getElementById('track-pickup-message');
            if (found.status === 'Ready') {
                pickupMessage.textContent = found.claimDate
                    ? `Your document is ready to pick up. Planned claim date: ${found.claimDate}.`
                    : 'Your document is ready to pick up.';
                pickupMessage.className = 'text-[11px] font-bold text-emerald-700 dark:text-emerald-300';
            } else if (found.status === 'Released') {
                pickupMessage.textContent = 'This document has already been claimed.';
                pickupMessage.className = 'text-[11px] font-bold text-gray-600 dark:text-gray-300';
            } else if (found.status === 'Rejected') {
                pickupMessage.textContent = 'This request was rejected. Contact the barangay office for details.';
                pickupMessage.className = 'text-[11px] font-bold text-red-600 dark:text-red-400';
            } else {
                pickupMessage.textContent = `Your document is not ready for pickup yet. Current status: ${found.status}.`;
                pickupMessage.className = 'text-[11px] font-bold text-amber-700 dark:text-amber-300';
            }

            const timeline = document.getElementById('track-timeline-container');
            timeline.innerHTML = '';
            const processingStarted = ['Processing', 'Ready', 'Released'].includes(found.status);
            const ready = ['Ready', 'Released'].includes(found.status);
            const steps = [
                { title: 'Request submitted', date: found.filed || 'Submitted', done: true },
                { title: 'Under barangay review', date: found.status === 'New' ? 'Waiting for review' : 'Reviewed / action taken', done: found.status !== 'New' },
                { title: 'Document processing', date: processingStarted ? 'In progress or complete' : 'Waiting for review', done: processingStarted },
                { title: 'Ready for pickup', date: found.status === 'Ready' ? 'Available for pickup now' : (found.status === 'Released' ? 'Already claimed' : 'Not ready yet'), done: ready }
            ];

            steps.forEach(step => {
                const stepEl = document.createElement('div');
                stepEl.className = 'relative flex items-start gap-4';
                const dotBg = step.done ? 'bg-sky-400 dark:bg-sky-500' : 'bg-gray-300 dark:bg-gray-700';
                const dot = document.createElement('div');
                dot.className = `absolute -left-6 top-1 w-5 h-5 rounded-full ${dotBg} border-2 border-white dark:border-gray-800 shadow`;
                const content = document.createElement('div');
                const title = document.createElement('h4');
                title.className = 'font-extrabold text-xs text-gray-900 dark:text-white';
                title.textContent = step.title;
                const date = document.createElement('p');
                date.className = 'text-[10px] text-gray-400';
                date.textContent = step.date;
                content.append(title, date);
                stepEl.append(dot, content);
                timeline.appendChild(stepEl);
            });

            if (showFeedback) showToast(`Loaded details for ${found.ref}`);
        }

        function resetTrackDetails() {
            document.getElementById('track-ref-title').textContent = 'Track a document request';
            document.getElementById('track-ref-sub').textContent = 'Request details will appear here.';
            document.getElementById('track-status-pill').textContent = 'No request selected';
            document.getElementById('track-status-pill').className = 'brand-primary-btn px-6 py-1.5 text-xs text-gray-900 font-extrabold cursor-default';
            document.getElementById('download-track-document').disabled = true;
            document.getElementById('track-claim-date').textContent = 'Not selected';
            document.getElementById('track-pickup-message').textContent = 'Select one of your requests to see its pickup status.';
            document.getElementById('claiming-pay-ref').textContent = 'N/A';
            document.getElementById('track-timeline-container').replaceChildren();
        }

        function downloadActiveTrackDoc() {
            const title = document.getElementById('track-ref-title').textContent;
            const ref = title.split('·')[0].trim();
            const request = requestsData.find(item => item.ref === ref);
            if (request && ['Ready', 'Released'].includes(request.status)) {
                openPrintableDocument(request.id);
            }
        }

        // NOTIFICATIONS SYSTEM
        function renderNotifications() {
            const list = document.getElementById('notifications-list');
            const preview = document.getElementById('dash-notif-preview');
            
            if (list) list.innerHTML = '';
            if (preview) preview.innerHTML = '';

            const unreadCount = notificationsData.filter(n => !n.read).length;
            
            const navBadge = document.getElementById('nav-badge-notif');
            navBadge.textContent = unreadCount;
            navBadge.style.display = unreadCount > 0 ? 'inline-block' : 'none';
            document.getElementById('notif-subtitle').textContent = `${unreadCount} unread notifications`;
            document.getElementById('header-badge-notif').style.display = unreadCount > 0 ? 'block' : 'none';

            notificationsData.forEach((n, idx) => {
                if (list) {
                    const item = document.createElement('div');
                    item.className = `p-5 flex items-start gap-4 hover:bg-emerald-50/40 dark:hover:bg-gray-800/50 transition ${n.read ? 'opacity-70' : ''}`;
                    const indicator = document.createElement('span');
                    indicator.className = `w-3 h-3 rounded-full ${n.read ? 'bg-transparent' : 'bg-amber-500'} mt-1 flex-shrink-0`;
                    const content = document.createElement('div');
                    content.className = 'space-y-1 flex-1';
                    const heading = document.createElement('div');
                    heading.className = 'flex justify-between items-center';
                    const title = document.createElement('h4');
                    title.className = 'font-bold text-gray-900 dark:text-white text-sm';
                    title.textContent = n.title;
                    const time = document.createElement('span');
                    time.className = 'text-[10px] text-gray-400 font-semibold';
                    time.textContent = n.time;
                    const description = document.createElement('p');
                    description.className = 'text-xs text-gray-600 dark:text-gray-300 serif-text';
                    description.textContent = n.desc;
                    heading.append(title, time);
                    content.append(heading, description);
                    item.append(indicator, content);
                    list.appendChild(item);
                }

                if (preview && idx < 3) {
                    const prevItem = document.createElement('div');
                    prevItem.className = 'p-4 hover:bg-emerald-50/30 dark:hover:bg-gray-800/30 transition cursor-pointer';
                    prevItem.onclick = () => switchTab('notifications');
                    const title = document.createElement('h4');
                    title.className = 'font-bold text-gray-900 dark:text-white text-xs serif-text';
                    title.textContent = n.title;
                    const description = document.createElement('p');
                    description.className = 'text-[11px] text-gray-600 dark:text-gray-400 mt-1 serif-text line-clamp-1';
                    description.textContent = n.desc;
                    const time = document.createElement('span');
                    time.className = 'text-[10px] text-gray-400 font-semibold block mt-1';
                    time.textContent = n.time;
                    prevItem.append(title, description, time);
                    preview.appendChild(prevItem);
                }
            });

            if (list && notificationsData.length === 0) {
                const emptyMessage = document.createElement('p');
                emptyMessage.className = 'p-5 text-sm text-gray-500 dark:text-gray-400';
                emptyMessage.textContent = 'You have no notifications yet.';
                list.appendChild(emptyMessage);
            }
        }

        async function loadNotifications() {
            try {
                const response = await fetch('../resident/notifications.php', {
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load notifications.');
                notificationsData = result.notifications;
                renderNotifications();
            } catch (error) {
                showToast(error.message || 'Unable to load notifications.');
            }
        }

        async function markAllNotifsRead() {
            try {
                const response = await fetch('../resident/notifications.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ csrf_token: residentCsrfToken })
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to update notifications.');
                notificationsData = result.notifications;
                renderNotifications();
                showToast('Marked all notifications as read');
            } catch (error) {
                showToast(error.message || 'Unable to update notifications.');
            }
        }

        // PAYMENTS SYSTEM
        function selectPaymentMethod(method) {
            currentPaymentMethod = method;
            document.getElementById('active-payment-method-name').textContent = method;
            updatePaymentMethodInstructions();

            const btns = document.querySelectorAll('.pay-method-btn');
            btns.forEach(btn => {
                const label = btn.querySelector('span').textContent;
                const icon = btn.querySelector('i');
                if (label === method) {
                    btn.className = 'pay-method-btn w-full bg-sky-100 dark:bg-sky-950 border border-sky-300 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4';
                    icon.className = 'fa-solid fa-circle-check text-sky-600';
                } else {
                    btn.className = 'pay-method-btn w-full bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 py-3 rounded-xl text-xs font-bold text-gray-800 dark:text-gray-100 transition flex items-center justify-between px-4';
                    icon.className = 'fa-regular fa-circle text-gray-400';
                }
            });

            showToast(`Selected payment method: ${method}`);
        }

        function renderPaymentTransactions() {
            const tbody = document.getElementById('payment-transactions-body');
            if (!tbody) return;
            tbody.innerHTML = '';

            let unpaidSum = 0;
            let paidThisYear = 0;
            let receiptCount = 0;
            const currentYear = new Date().getFullYear();

            requestsData.forEach(req => {
                const fee = Number(req.fee) || 0;
                const paymentStatus = req.paymentStatus || 'Unpaid';
                const paid = paymentStatus === 'Paid';
                const paymentId = Number(req.paymentId) || 0;
                const paymentDate = req.paymentReviewedAt || req.paymentSubmittedAt || req.filed || '';
                const paymentYear = paymentDate ? new Date(paymentDate.replace(' ', 'T')).getFullYear() : 0;

                if (paid) {
                    paidThisYear += Number(req.paymentAmount) || fee;
                    receiptCount += 1;
                } else if (req.status !== 'Rejected' && req.status !== 'Released' && fee > 0) {
                    unpaidSum += fee;
                }

                let statusClass = 'text-gray-500 dark:text-gray-400';
                let statusLabel = paymentStatus;
                if (paid) {
                    statusClass = 'text-emerald-600 dark:text-emerald-400';
                    statusLabel = 'Paid · Verified';
                } else if (paymentStatus === 'Pending Verification') {
                    statusClass = 'text-amber-600 dark:text-amber-400';
                } else if (paymentStatus === 'Rejected') {
                    statusClass = 'text-red-600 dark:text-red-400';
                } else if (fee <= 0) {
                    statusClass = 'text-emerald-600 dark:text-emerald-400';
                    statusLabel = 'No fee due';
                } else if (req.status === 'Rejected' || req.status === 'Released') {
                    statusLabel = req.status;
                } else {
                    statusLabel = 'Unpaid';
                }

                let actionHtml = '<span class="text-gray-400">—</span>';
                if (paid && paymentId) {
                    actionHtml = `<a href="../payment_receipt.php?id=${paymentId}" target="_blank" rel="noopener" class="inline-block rounded-full border border-gray-300 px-3 py-1 text-[10px] font-bold text-sky-700 dark:border-gray-600 dark:text-sky-300">Receipt</a>`;
                } else if (paymentStatus === 'Pending Verification') {
                    actionHtml = '<span class="text-[10px] font-semibold text-amber-700 dark:text-amber-300">Awaiting admin verification</span>';
                } else if (fee > 0 && req.status !== 'Rejected' && req.status !== 'Released') {
                    actionHtml = `<button onclick="payRequest('${escapeHtml(req.ref)}')" class="brand-primary-btn px-3 py-1 text-[10px]">${paymentStatus === 'Rejected' ? 'Resubmit' : 'Submit payment'}</button>`;
                }

                const rejectionNotice = paymentStatus === 'Rejected' && req.paymentRejectionReason
                    ? `<span class="mt-1 block max-w-[180px] text-[10px] font-normal text-red-600 dark:text-red-400">${escapeHtml(req.paymentRejectionReason)}</span>`
                    : '';

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td class="p-3"><span class="block text-[10px] text-gray-400">${escapeHtml(req.ref)}</span><strong class="text-gray-800 dark:text-gray-200">${escapeHtml(req.doc)}</strong></td>
                    <td class="p-3 text-gray-600 dark:text-gray-400">${escapeHtml(req.paymentMethod || '—')}${req.paymentReference ? `<span class="mt-1 block text-[10px] text-gray-400">Ref: ${escapeHtml(req.paymentReference)}</span>` : ''}</td>
                    <td class="p-3 font-semibold text-gray-800 dark:text-gray-200">₱${fee.toFixed(2)}</td>
                    <td class="p-3 text-gray-500 dark:text-gray-400">${escapeHtml(paymentDate || req.filed || '—')}</td>
                    <td class="p-3 font-bold ${statusClass}">${escapeHtml(statusLabel)}${rejectionNotice}</td>
                    <td class="p-3 text-center">${actionHtml}</td>
                `;
                tbody.appendChild(tr);

                if (paid && paymentYear !== currentYear) {
                    paidThisYear -= Number(req.paymentAmount) || fee;
                }
            });

            document.getElementById('payment-metric-unpaid').textContent = `₱${unpaidSum.toFixed(2)}`;
            document.getElementById('metric-unpaid-fees').textContent = `₱${unpaidSum.toFixed(0)}`;
            document.getElementById('payment-metric-total').textContent = `₱${paidThisYear.toFixed(2)}`;
            document.getElementById('payment-metric-receipts').textContent = receiptCount;
        }

        function payRequest(ref) {
            const req = requestsData.find(r => r.ref === ref);
            if (!req || Number(req.fee) <= 0) {
                showToast('No payable request was found.');
                return;
            }
            if (req.paymentStatus === 'Pending Verification' || req.paymentStatus === 'Paid') {
                showToast('This request already has a payment awaiting verification or marked paid.');
                return;
            }

            currentPaymentRequestId = Number(req.id);
            document.getElementById('payment-modal-request').textContent = `${req.ref} · ${req.doc}`;
            document.getElementById('payment-modal-amount').textContent = `Amount due: ₱${Number(req.fee).toFixed(2)}`;
            document.getElementById('payment-reference-input').value = '';
            updatePaymentMethodInstructions();
            const modal = document.getElementById('payment-submit-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            if (currentPaymentMethod !== 'Over-the-counter/Personal Cash') {
                document.getElementById('payment-reference-input').focus();
            }
        }

        let currentPaymentRequestId = null;

        function updatePaymentMethodInstructions() {
            const isCash = currentPaymentMethod === 'Over-the-counter/Personal Cash';
            const referenceField = document.getElementById('payment-reference-field');
            const cashInstructions = document.getElementById('cash-payment-instructions');
            const referenceInput = document.getElementById('payment-reference-input');
            referenceField.classList.toggle('hidden', isCash);
            cashInstructions.classList.toggle('hidden', !isCash);
            referenceInput.required = !isCash;
            document.getElementById('payment-method-instructions').textContent =
                `Enter the transaction reference shown by ${currentPaymentMethod}.`;
        }

        function closePaymentModal() {
            const modal = document.getElementById('payment-submit-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            currentPaymentRequestId = null;
        }

        async function submitPayment(event) {
            event.preventDefault();
            if (!currentPaymentRequestId) {
                showToast('Select a request before submitting payment.');
                return;
            }

            const submitButton = document.getElementById('payment-submit-button');
            submitButton.disabled = true;
            try {
                const response = await fetch('submit_payment.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        csrf_token: residentCsrfToken,
                        request_id: currentPaymentRequestId,
                        payment_method: currentPaymentMethod,
                        payment_reference: document.getElementById('payment-reference-input').value.trim()
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to submit payment for verification.');
                }

                closePaymentModal();
                showToast(result.message);
                await loadRequests();
            } catch (error) {
                showToast(error.message || 'Unable to submit payment for verification.');
            } finally {
                submitButton.disabled = false;
            }
        }

        // APPOINTMENTS SYSTEM
        function renderAppointments() {
            const tbody = document.getElementById('appointments-table-body');
            if (!tbody) return;
            tbody.innerHTML = '';

            appointmentsData.forEach(app => {
                const tr = document.createElement('tr');
                const officeCell = document.createElement('td');
                officeCell.className = 'p-3 font-bold text-gray-800 dark:text-white';
                const reference = document.createElement('span');
                reference.className = 'block text-[10px] text-gray-400';
                reference.textContent = app.ref;
                officeCell.append(reference, document.createTextNode(app.office));

                const purposeCell = document.createElement('td');
                purposeCell.className = 'p-3 text-gray-600 dark:text-gray-300';
                purposeCell.textContent = app.purpose;
                const dateCell = document.createElement('td');
                dateCell.className = 'p-3 text-gray-800 dark:text-gray-200 font-semibold';
                dateCell.textContent = app.datetime;

                const statusCell = document.createElement('td');
                statusCell.className = 'p-3';
                const statusBadge = document.createElement('span');
                statusBadge.className = app.status === 'Confirmed'
                    ? 'px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]'
                    : 'px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]';
                statusBadge.textContent = app.status;
                statusCell.appendChild(statusBadge);

                const actionCell = document.createElement('td');
                actionCell.className = 'p-3 text-center';
                if (['Pending Review', 'Confirmed'].includes(app.status)) {
                    const cancelButton = document.createElement('button');
                    cancelButton.type = 'button';
                    cancelButton.className = 'text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 font-bold text-[11px]';
                    cancelButton.textContent = 'Cancel';
                    cancelButton.addEventListener('click', () => cancelAppointment(app.id, app.ref));
                    actionCell.appendChild(cancelButton);
                } else {
                    actionCell.textContent = '—';
                }
                tr.append(officeCell, purposeCell, dateCell, statusCell, actionCell);
                tbody.appendChild(tr);
            });

            if (appointmentsData.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 5;
                cell.className = 'p-5 text-center text-gray-500 dark:text-gray-300';
                cell.textContent = 'No appointment records yet.';
                row.appendChild(cell);
                tbody.appendChild(row);
            }

            const activeCount = appointmentsData.filter(app => ['Pending Review', 'Confirmed'].includes(app.status)).length;
            document.getElementById('appointments-count-text').textContent = `${activeCount} active appointment(s)`;
            document.getElementById('metric-appointments').textContent = activeCount;
            document.getElementById('appointment-capacity-note').textContent = appointmentSlotsPerHour === null
                ? 'Appointment capacity is unavailable.'
                : `${appointmentSlotsPerHour} appointments are accepted per hour, subject to availability.`;
        }

        async function loadAppointments() {
            try {
                const response = await fetch('appointments.php', {
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Appointments could not be loaded.');
                }
                appointmentsData = result.appointments;
                appointmentSlotsPerHour = result.slots_per_hour;
                renderAppointments();
            } catch (error) {
                document.getElementById('appointments-count-text').textContent = 'Appointments unavailable';
                document.getElementById('appointment-capacity-note').textContent = error.message || 'Appointment availability could not be loaded.';
                showToast(error.message || 'Appointments could not be loaded.');
            }
        }

        async function bookNewAppointment() {
            const button = document.querySelector('#screen-appointments button[onclick="bookNewAppointment()"]');
            button.disabled = true;
            try {
                const response = await fetch('appointments.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        action: 'book',
                        csrf_token: residentCsrfToken,
                        office: document.getElementById('app-office').value,
                        purpose: document.getElementById('app-purpose').value.trim(),
                        date: document.getElementById('app-date').value,
                        time: document.getElementById('app-time').value
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Appointment could not be booked.');
                }
                document.getElementById('app-purpose').value = '';
                await loadAppointments();
                showToast(`Appointment ${result.appointment_ref} requested successfully.`);
            } catch (error) {
                showToast(error.message || 'Appointment could not be booked.');
            } finally {
                button.disabled = false;
            }
        }

        async function cancelAppointment(id, ref) {
            try {
                const response = await fetch('appointments.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({
                        action: 'cancel',
                        csrf_token: residentCsrfToken,
                        appointment_id: id
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Appointment could not be cancelled.');
                }
                await loadAppointments();
                showToast(`Cancelled appointment ${ref}.`);
            } catch (error) {
                showToast(error.message || 'Appointment could not be cancelled.');
            }
        }

        // METRICS UPDATE ENGINE
        function updateDashboardMetrics() {
            const activeReqs = requestsData.filter(r => r.status !== 'Released' && r.status !== 'Rejected').length;
            document.getElementById('metric-active-requests').textContent = activeReqs;
        }

        // THEME TOGGLE
        let isDarkMode = false;
        function toggleTheme() {
            isDarkMode = !isDarkMode;
            if (isDarkMode) {
                document.body.classList.add('dark');
                document.getElementById('theme-icon').className = 'fa-solid fa-sun text-base w-4';
                document.getElementById('theme-text').textContent = 'Light Mode';
                showToast('Switched to Dark Mode');
            } else {
                document.body.classList.remove('dark');
                document.getElementById('theme-icon').className = 'fa-solid fa-moon text-base w-4';
                document.getElementById('theme-text').textContent = 'Dark Mode';
                showToast('Switched to Light Mode');
            }
        }

        // SIGN OUT MODAL
        function triggerSignOut() {
            const modal = document.getElementById('modal-signout');
            modal.classList.remove('opacity-0', 'pointer-events-none');
        }

        function closeSignOutModal() {
            const modal = document.getElementById('modal-signout');
            modal.classList.add('opacity-0', 'pointer-events-none');
        }

        function confirmSignOut() {
            closeSignOutModal();
            showToast('You have signed out. Redirecting to login...');
            setTimeout(() => {
                location.reload();
            }, 1500);
        }

        // TOAST ENGINE
        function showToast(msg) {
            const toast = document.getElementById('toast-message');
            document.getElementById('toast-text').textContent = msg;
            toast.classList.remove('opacity-0', 'pointer-events-none', 'translate-y-3');
            setTimeout(() => {
                toast.classList.add('opacity-0', 'pointer-events-none', 'translate-y-3');
            }, 2800);
        }

        // INITIALIZATION
        window.onload = function() {
            renderDocumentTypeOptions();
            updateSummary();
            loadHouseholdMembers();
            renderRequestTables();
            performTrackSearch();
            loadRequests();
            window.setInterval(loadRequests, 30000);
            loadNotifications();
            window.setInterval(loadNotifications, 30000);
            renderAppointments();
            loadAppointments();
            window.setInterval(loadAppointments, 30000);
            const appointmentDateInput = document.getElementById('app-date');
            appointmentDateInput.min = new Date().toISOString().slice(0, 10);
            switchTab('dashboard');
        };

        function dismissBanner() {
        const banner = document.getElementById('maintenanceBar');
        if (banner) {
            banner.style.display = 'none';
        }
    }

    let currentSlideIndex = 0;
const slides = document.querySelectorAll('.carousel-slide');
const indicators = document.querySelectorAll('.indicator');
const autoSlideInterval = 4000; // Lilipat bawat 4 seconds (4000ms)
let slideTimer;

// Function para maipakita ang partikular na slide
function showSlide(index) {
    if (index >= slides.length) {
        currentSlideIndex = 0;
    } else if (index < 0) {
        currentSlideIndex = slides.length - 1;
    } else {
        currentSlideIndex = index;
    }

    // Tanggalin ang 'active' class sa lahat ng slides at indicators
    slides.forEach(slide => slide.classList.remove('active'));
    indicators.forEach(ind => ind.classList.remove('active'));

    // Idagdag ang 'active' class sa kasalukuyang slide at indicator
    slides[currentSlideIndex].classList.add('active');
    indicators[currentSlideIndex].classList.add('active');
}

// Next Slide
function nextSlide() {
    showSlide(currentSlideIndex + 1);
    resetAutoSlide();
}

// Previous Slide
function prevSlide() {
    showSlide(currentSlideIndex - 1);
    resetAutoSlide();
}


function goToSlide(index) {
    showSlide(index);
    resetAutoSlide();
}


function startAutoSlide() {
    slideTimer = setInterval(() => {
        showSlide(currentSlideIndex + 1);
    }, autoSlideInterval);
}


function resetAutoSlide() {
    clearInterval(slideTimer);
    startAutoSlide();
}


document.addEventListener('DOMContentLoaded', () => {
    startAutoSlide();
});

function toggleGuidelines() {
    const box = document.getElementById('guidelinesBox');
    const btn = document.getElementById('toggleBtn');


    if (box.style.display === "block") {
       
        box.style.display = "none";
        btn.textContent = "Show Guidelines";
        btn.classList.remove('active');
    } else {
       
        box.style.display = "block";
        btn.textContent = "Hide Guidelines"
        btn.classList.add('active');
    }
}


const backToTopBtn = document.getElementById('backToTopBtn');


window.addEventListener('scroll', () => {
    if (window.scrollY > 300) { 
    } else {
        backToTopBtn.classList.remove('show');
    }
});


function scrollToTop() {
    window.scrollTo({
        top: 0,
        behavior: 'smooth'
    });
}
    </script>
</body>
</html>