<?php
session_start();
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] == 'admin') {
        header("Location: admin_dashboard.php");
    } elseif ($_SESSION['role'] == 'trainer') {
        header("Location: trainer_dashboard.php");
    } else {
        header("Location: student_dashboard.php");
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ENGINE - The Exam Portal</title>
    <link rel="stylesheet" href="styles/style.css">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <style>
        /* Landing Page Specific Overrides */
        body {
            background: white;
        }

        .lp-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px 40px;
        }

        .lp-logo {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .lp-hero {
            max-width: 1000px;
            margin: 80px auto;
            text-align: center;
            padding: 0 20px;
        }

        .lp-title {
            font-size: 4rem;
            font-weight: 800;
            line-height: 1.1;
            margin-bottom: 25px;
            background: linear-gradient(135deg, #1D1D1F 0%, #434344 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.02em;
        }

        .lp-subtitle {
            font-size: 1.5rem;
            color: var(--text-secondary);
            margin-bottom: 40px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.4;
        }

        .lp-cta {
            display: inline-flex;
            align-items: center;
            padding: 18px 45px;
            background: var(--accent);
            color: white;
            border-radius: 99px;
            font-weight: 600;
            font-size: 1.1rem;
            text-decoration: none;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(0, 113, 227, 0.3);
        }

        .lp-cta:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 40px rgba(0, 113, 227, 0.4);
            color: white;
        }

        .lp-features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 40px;
            max-width: 1200px;
            margin: 80px auto;
            padding: 0 40px;
        }

        .feature-card {
            padding: 30px;
            background: #F5F5F7;
            border-radius: 24px;
            text-align: left;
            transition: 0.3s;
        }

        .feature-card:hover {
            transform: translateY(-5px);
        }

        .feature-icon {
            font-size: 2.5rem;
            color: var(--accent);
            margin-bottom: 20px;
            display: block;
        }

        .feature-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .feature-desc {
            color: var(--text-secondary);
            line-height: 1.6;
        }

        .lp-footer {
            border-top: 1px solid #E5E5E5;
            padding: 40px;
            text-align: center;
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-top: 80px;
        }
    </style>
</head>

<body>

    <header class="lp-header fade-in">
        <a href="#" class="lp-logo">
            <i class="ph-bold ph-lightning" style="color: var(--accent); font-size: 2rem;"></i>
            SPECANCIENS
        </a>
        <a href="login.php" style="color: var(--text-primary); font-weight: 600; text-decoration: none;">Login</a>
    </header>

    <section class="lp-hero fade-in" style="animation-delay: 0.1s;">
        <h1 class="lp-title">ENGINE<br>The Exam Portal</h1>
        <p class="lp-subtitle">Secure, reliable online assessments for learners and educators. Create, take, and review
            exams with ease.</p>
        <a href="login.php" class="lp-cta">Get Started <i class="ph-bold ph-arrow-right"
                style="margin-left: 10px;"></i></a>
    </section>

    <div class="lp-features fade-in" style="animation-delay: 0.3s;">
        <div class="feature-card">
            <i class="ph-duotone ph-shield-check feature-icon"></i>
            <h3 class="feature-title">Secure Environment</h3>
            <p class="feature-desc">Fullscreen lockdown, tab-switch detection, and anti-cheating measures ensure exam
                integrity.</p>
        </div>
        <div class="feature-card">
            <i class="ph-duotone ph-chart-line-up feature-icon"></i>
            <h3 class="feature-title">Real-time Analytics</h3>
            <p class="feature-desc">Instant sorting and detailed performance breakdowns for students and trainers.</p>
        </div>
        <div class="feature-card">
            <i class="ph-duotone ph-lightning feature-icon"></i>
            <h3 class="feature-title">Fast & Modern</h3>
            <p class="feature-desc">Built with a lightweight, responsive architecture for the best user experience.</p>
        </div>
    </div>

    <footer class="lp-footer">
        <p>&copy; 2026 ENGINE - The Exam Portal. All rights reserved.</p>
    </footer>


    

<style>
/* Safe Sticky Footer Alignment */
html {
    position: relative;
    min-height: 100%;
}
body {
    /* Create space at the bottom of the page for the footer */
    margin-bottom: 100px !important; 
}
</style>
<div style="position: absolute; bottom: 0; left: 0; width: 100%; height: 80px; text-align: center; padding: 25px 0; color: #4b5563; font-family: system-ui, -apple-system, sans-serif; font-size: 0.95rem; border-top: 1px solid rgba(0,0,0,0.05); background: transparent; box-sizing: border-box;">
    Roots at <strong style="color: #002147;">SPEC</strong>, Wings via <strong style="color: #002147;">SPECANCIENS</strong> with ❤️
</div>
</body>

</html>