<?php
session_start();
require_once 'db.php';
require_once 'csrf.php';

// 2. LOGIN LOGIC
$error = "";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Rate limiting: max 5 attempts per session
    csrf_verify();
    if (($_SESSION['login_attempts'] ?? 0) >= 5 && time() - ($_SESSION['last_attempt_time'] ?? 0) < 300) {
        $error = "Too many failed attempts. Please try again in 5 minutes.";
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!empty($username) && !empty($password)) {
            $stmt = $conn->prepare("SELECT id, username, password, role FROM ExamPortal_engine_user WHERE username = ?");
            if ($stmt) {
                $stmt->bind_param("s", $username);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    $storedHash = $row['password'];
                    $authenticated = false;

                    // Check if stored password is a bcrypt hash
                    if (str_starts_with($storedHash, '$2y$') || str_starts_with($storedHash, '$2b$')) {
                        $authenticated = password_verify($password, $storedHash);
                    } else {
                        // Legacy plaintext: verify and auto-upgrade to bcrypt
                        if ($password === $storedHash) {
                            $authenticated = true;
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $upd = $conn->prepare("UPDATE ExamPortal_engine_user SET password = ? WHERE id = ?");
                            $upd->bind_param("si", $newHash, $row['id']);
                            $upd->execute();
                            $upd->close();
                        }
                    }

                    if ($authenticated) {
                        // Prevent session fixation
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $row['id'];
                        $_SESSION['username'] = $row['username'];
                        $_SESSION['role'] = $row['role'];
                        $_SESSION['login_attempts'] = 0;

                        if ($row['role'] == 'admin')
                            header("Location: admin_dashboard.php");
                        elseif ($row['role'] == 'trainer')
                            header("Location: trainer_dashboard.php");
                        else
                            header("Location: student_dashboard.php");
                        exit();
                    } else {
                        $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
                        $_SESSION['last_attempt_time'] = time();
                        $error = "Incorrect password.";
                    }
                } else {
                    $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
                    $_SESSION['last_attempt_time'] = time();
                    $error = "Account not found.";
                }
                $stmt->close();
            } else {
                $error = "Database error.";
            }
        } else {
            $error = "Please enter all credentials.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ENGINE</title>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .login-wrapper {
            width: 100%;
            max-width: 400px;
            padding: 20px;
        }

        .brand {
            text-align: center;
            margin-bottom: 40px;
        }

        .brand h1 {
            font-size: 2rem;
            margin-bottom: 5px;
        }

        .brand p {
            color: var(--text-secondary);
        }

        .btn-full {
            width: 100%;
            margin-top: 20px;
            padding: 12px;
        }

        .error-msg {
            color: var(--danger);
            font-size: 0.9rem;
            text-align: center;
            margin-bottom: 20px;
        }

        .footer-link {
            text-align: center;
            margin-top: 30px;
            font-size: 0.9rem;
        }
    </style>
</head>

<body>
    <div class="login-wrapper">
        <div class="brand">
            <h1>ENGINE</h1>
            <p>Sign in to your account</p>
        </div>

        <div class="card">
            <?php if ($error): ?>
                <div class="error-msg"><?php echo $error; ?></div>
            <?php endif; ?>

            <form method="POST">
                <?php csrf_field(); ?>
                <div style="margin-bottom: 20px;">
                    <label>Username</label>
                    <input type="text" name="username" required>
                </div>
                <div style="margin-bottom: 10px;">
                    <label>Password</label>
                    <input type="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-full">Sign In</button>
            </form>
        </div>

        <div class="footer-link">
            <a href="index.php" style="color: var(--text-secondary);">Back to Home</a>
        </div>
    </div>

    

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