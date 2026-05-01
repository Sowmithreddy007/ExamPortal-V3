<?php
/**
 * Simple CSRF protection helper.
 * Include this file after session_start() in any page with forms.
 *
 * Usage:
 *   <?php require_once 'csrf.php'; ?>
 *   <form method="POST">
 *       <?php csrf_field(); ?>
 *       ...
 *   </form>
 *
 *   // On POST handler:
 *   if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 *       csrf_verify(); // Dies if invalid
 *   }
 */

function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): void {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_verify(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die('Invalid or missing CSRF token. Please refresh the page and try again.');
    }
}
