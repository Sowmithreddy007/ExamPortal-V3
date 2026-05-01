<?php
// Determine active page for highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? 'guest';
?>

<!-- Include Phosphor Icons & Tailwind if not already in head -->
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<nav class="bg-indigo-600 text-white shadow-md sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-16">
                        <!-- Logo -->
                        <div class="flex-shrink-0 flex items-center">
                                <a href="#" class="text-xl font-bold flex items-center gap-2">
                                        <i class="ph-fill ph-rocket-launch text-2xl"></i> ENGINE
                                </a>
                        </div>

                        <!-- Links -->
                        <div class="hidden md:block">
                                <div class="ml-10 flex items-baseline space-x-4">
                                        <?php if ($role == 'admin'): ?>
                                                <a href="admin_dashboard.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'admin_dashboard.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-squares-four"></i> Dashboard</a>
                                                <a href="student_list.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'student_list.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-users"></i> Students</a>
                                                <a href="exam_studio.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'exam_studio.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-pencil-simple text-sm"></i> Exam Studio</a>
                                                <a href="question_bank.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'question_bank.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-database"></i> Q-Bank</a>
                                                <a href="admin_leaderboard.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'admin_leaderboard.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-trophy"></i> Leaderboard</a>
                                                <a href="manage_schedules.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'manage_schedules.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-calendar"></i> Schedules</a>
                                        <?php elseif ($role == 'trainer'): ?>
                                                <a href="trainer_dashboard.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'trainer_dashboard.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-squares-four"></i> Dashboard</a>
                                                <a href="exam_studio.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'exam_studio.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-pencil-simple"></i> Exam Studio</a>
                                                <a href="question_bank.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'question_bank.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-database"></i> Q-Bank</a>
                                                <a href="admin_leaderboard.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'admin_leaderboard.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-trophy"></i> Leaderboard</a>
                                        <?php else: ?>
                                                <a href="student_dashboard.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'student_dashboard.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-squares-four"></i> Dashboard</a>
                                                <a href="results_history.php"
                                                        class="px-3 py-2 rounded-md text-sm font-medium hover:bg-indigo-500 hover:text-white transition <?php echo $current_page == 'results_history.php' ? 'bg-indigo-700 text-white' : 'text-indigo-100'; ?>"><i
                                                                class="ph-bold ph-chart-line-up"></i> My Results</a>
                                        <?php endif; ?>
                                </div>
                        </div>

                        <!-- Profile / Logout -->
                        <div class="hidden md:block">
                                <div class="ml-4 flex items-center md:ml-6">
                                        <span class="text-indigo-200 text-sm font-medium mr-4">Hi,
                                                <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
                                        <a href="logout.php"
                                                class="bg-indigo-700 px-4 py-2 rounded-md text-sm font-medium hover:bg-indigo-800 transition text-white border border-indigo-500 flex items-center gap-2">
                                                <i class="ph-bold ph-sign-out"></i> Logout
                                        </a>
                                </div>
                        </div>

                        <!-- Mobile menu button - Can be wired up later if needed -->
                        <div class="-mr-2 flex md:hidden">
                                <button type="button"
                                        class="bg-indigo-600 inline-flex items-center justify-center p-2 rounded-md text-indigo-200 hover:text-white hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-indigo-600 focus:ring-white"
                                        aria-controls="mobile-menu" aria-expanded="false">
                                        <i class="ph-bold ph-list text-2xl"></i>
                                </button>
                        </div>
                </div>
        </div>
</nav>

<!-- Global CSS adjustments to remove old sidebar constraints -->
<style>
        /* Invalidate old sidebar layout rules */
        body {
                display: block !important;
        }

        .sidebar {
                display: none !important;
        }

        .main {
                flex: none !important;
                width: 100% !important;
        }
</style>