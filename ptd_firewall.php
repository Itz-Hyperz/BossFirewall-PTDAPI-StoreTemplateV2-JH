<?php
/**
 * PTD Firewall for Store System
 * Single-file integration for Protect The Developers API
 *
 * Place this file next to config.php
 * Then either:
 *   A) Set as auto_prepend_file, or
 *   B) require_once it early in any readable page
 */

if (defined('PTD_FIREWALL_LOADED')) return;
define('PTD_FIREWALL_LOADED', true);

// Load config only if it hasn't been loaded yet
if (!isset($db_host)) {
    require_once __DIR__ . '/config.php';
}

// -------------------------------------------------
// Configuration
// -------------------------------------------------
$PTD_CONFIG = [
    'api_url'       => 'https://ptd.boss.software/api/checkuser/',
    'auto_ban'      => true,          // Set banned = 1 in DB
    'force_logout'  => true,          // Destroy session if banned
    'block_message' => 'Your account has been permanently banned by Protect The Developers (PTD).',
    'debug'         => false,         // Log to error_log
    'timeout'       => 4,             // API timeout in seconds
];

// -------------------------------------------------
// Helper: call PTD API
// -------------------------------------------------
function ptd_check_user(string $discordId): ?bool
{
    global $PTD_CONFIG;

    if (empty($discordId) || !ctype_digit($discordId)) {
        return null;
    }

    $url = $PTD_CONFIG['api_url'] . $discordId;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $PTD_CONFIG['timeout'],
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_USERAGENT      => 'StoreSystem-PTD-Firewall/1.0',
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || $response === false) {
        if ($PTD_CONFIG['debug']) {
            error_log("[PTD Firewall] API error for $discordId – HTTP $httpCode");
        }
        return null; // fail-open
    }

    $data = json_decode($response, true);
    if (!is_array($data) || !array_key_exists('active', $data)) {
        return null;
    }

    return (bool) $data['active'];
}

// -------------------------------------------------
// Helper: ban user in the website DB
// -------------------------------------------------
function ptd_ban_user(string $discordId): bool
{
    global $db_host, $db_username, $db_password, $db_name, $PTD_CONFIG;

    // Re-use existing $db connection if available, otherwise create one
    if (isset($GLOBALS['db']) && $GLOBALS['db'] instanceof mysqli) {
        $db = $GLOBALS['db'];
    } else {
        $db = new mysqli($db_host, $db_username, $db_password, $db_name);
        if ($db->connect_error) {
            if ($PTD_CONFIG['debug']) {
                error_log('[PTD Firewall] DB connection failed');
            }
            return false;
        }
    }

    $stmt = $db->prepare("UPDATE users SET banned = 1 WHERE discordID = ?");
    if (!$stmt) return false;

    $stmt->bind_param('s', $discordId);
    $success = $stmt->execute();
    $stmt->close();

    if ($success && $PTD_CONFIG['debug']) {
        error_log("[PTD Firewall] Banned Discord ID $discordId in website DB");
    }

    // Optional: also write to the logs table
    $logMsg = 'Banned by Protect The Developers (PTD) Firewall';
    $logStmt = $db->prepare("INSERT INTO logs (discordID, message) VALUES (?, ?)");
    if ($logStmt) {
        $logStmt->bind_param('ss', $discordId, $logMsg);
        $logStmt->execute();
        $logStmt->close();
    }

    return $success;
}

// -------------------------------------------------
// Main check – tries to detect the current logged-in user
// -------------------------------------------------
function ptd_run_check()
{
    global $PTD_CONFIG;

    // Common session keys used by these store systems
    $possibleKeys = [
        'discordID',
        'discord',
        'user',
        'userid',
        'id',
    ];

    $discordId = null;

    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }

    foreach ($possibleKeys as $key) {
        if (!empty($_SESSION[$key])) {
            $val = $_SESSION[$key];
            // Handle both raw ID and array/object styles
            if (is_string($val) || is_numeric($val)) {
                $discordId = (string) $val;
                break;
            }
            if (is_array($val) && isset($val['id'])) {
                $discordId = (string) $val['id'];
                break;
            }
            if (is_array($val) && isset($val['discordID'])) {
                $discordId = (string) $val['discordID'];
                break;
            }
        }
    }

    // Also check common cookie / GET fallbacks if needed
    if (!$discordId && !empty($_COOKIE['discordID'])) {
        $discordId = (string) $_COOKIE['discordID'];
    }

    if (!$discordId) {
        return; // Not logged in or couldn't detect
    }

    $isActive = ptd_check_user($discordId);

    if ($isActive === true) {
        if ($PTD_CONFIG['auto_ban']) {
            ptd_ban_user($discordId);
        }

        if ($PTD_CONFIG['force_logout']) {
            // Destroy session
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params['path'], $params['domain'],
                    $params['secure'], $params['httponly']
                );
            }
            session_destroy();
        }

        // Hard block
        http_response_code(403);
        die($PTD_CONFIG['block_message']);
    }
}

// Automatically run the check when this file is included / prepended
ptd_run_check();