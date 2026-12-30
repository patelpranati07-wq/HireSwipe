<?php
// Shared helpers for the employer discovery pages.
// Session + database come from the existing session.php and db.php.

// Load the core project files. compat.php is intentionally not included here
// because the server currently denies PHP read access to that file.
// Restore compat.php access and include it separately if your project needs its polyfills.
$requiredFiles = [
    __DIR__ . '/session.php',
    __DIR__ . '/db.php',
];

foreach ($requiredFiles as $requiredFile) {
    if (!is_file($requiredFile)) {
        throw new RuntimeException('Required project file not found: ' . basename($requiredFile));
    }

    if (!is_readable($requiredFile)) {
        throw new RuntimeException(
            'Permission denied: PHP cannot read ' . basename($requiredFile) .
            '. Check file ownership and permissions (typically file 644 and directory 755).'
        );
    }

    require_once $requiredFile;
}

// Time zone used for interview times. Change it here if you are not in India.
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', 'Asia/Kolkata');
}
date_default_timezone_set(APP_TIMEZONE);
try {
    // Keep MySQL's clock in the same time zone so saved times read back correctly.
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (Throwable $ignored) {
}

/** Escape text for safe HTML output. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Only signed-in employers may continue; returns the employer's users.id. */
function require_employer(): int
{
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'employer') {
        header('Location: login.php');
        exit;
    }
    return (int) $_SESSION['user_id'];
}

/** CSRF token stored in the session. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_valid($token): bool
{
    return is_string($token)
        && !empty($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

/** Allow only uploaded images (uploads/...) or http(s) image URLs. */
function safe_image_url($url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (preg_match('#^(https?://|uploads/)#i', $url)) {
        return $url;
    }
    return null;
}

/** Decode a JSON array column into a clean list of strings. */
function json_list($value): array
{
    if ($value === null || $value === '') {
        return [];
    }
    $decoded = json_decode((string) $value, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $item) {
        if (is_string($item) && trim($item) !== '') {
            $out[] = trim($item);
        }
    }
    return $out;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    return $letters !== '' ? $letters : '?';
}

function format_experience($years): string
{
    $years = (float) $years;
    if ($years <= 0) {
        return 'Fresher';
    }
    $text = rtrim(rtrim(number_format($years, 1), '0'), '.');
    return $text . ($years == 1.0 ? ' year' : ' years');
}

function format_salary($amount, $currency): string
{
    if ($amount === null || $amount === '') {
        return 'Not specified';
    }
    return trim(($currency ?: '') . ' ' . number_format((float) $amount));
}

function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . ' min ago';
    if ($diff < 86400)  return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' days ago';
    return date('d M Y', $ts);
}

/** Escape % and _ so user text is matched literally inside LIKE. */
function like_term(string $text): string
{
    return '%' . addcslashes($text, "%_\\") . '%';
}

// ---------------------------------------------------------------------------
// Helpers added for Job posts / Interviews / Profile
// ---------------------------------------------------------------------------

function employment_types(): array
{
    return [
        'full_time'  => 'Full-time',
        'part_time'  => 'Part-time',
        'contract'   => 'Contract',
        'internship' => 'Internship',
        'freelance'  => 'Freelance',
        'remote'     => 'Remote',
    ];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** One-time message shown after a redirect. */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_render(): void
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="flash ' . e($f['type']) . '" role="status">' . e($f['message']) . '</div>';
    }
}

/** "PHP, MySQL, PHP" -> ["PHP", "MySQL"] */
function parse_skills(string $raw, int $max = 15): array
{
    $skills = [];
    foreach (explode(',', $raw) as $skill) {
        $skill = mb_substr(trim($skill), 0, 40);
        if ($skill !== '' && !in_array($skill, $skills, true)) {
            $skills[] = $skill;
        }
    }
    return array_slice($skills, 0, $max);
}

function format_salary_range($min, $max, $currency): string
{
    $hasMin = ($min !== null && $min !== '');
    $hasMax = ($max !== null && $max !== '');
    $cur    = $currency ?: '';
    if ($hasMin && $hasMax) {
        return trim($cur . ' ' . number_format((float) $min)) . ' – ' . number_format((float) $max);
    }
    if ($hasMin) {
        return 'From ' . trim($cur . ' ' . number_format((float) $min));
    }
    if ($hasMax) {
        return 'Up to ' . trim($cur . ' ' . number_format((float) $max));
    }
    return 'Salary not specified';
}

function format_dt(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts ? date('D, d M Y · g:i A', $ts) : '';
}

/** Industries already used by candidates, jobs or employers (for suggestions). */
function known_industries(PDO $pdo): array
{
    $seen = [];
    try {
        foreach ($pdo->query('SELECT industries FROM employees WHERE industries IS NOT NULL LIMIT 5000') as $row) {
            foreach (json_list($row['industries']) as $name) {
                $seen[mb_strtolower($name)] = $name;
            }
        }
    } catch (PDOException $ex) {
    }
    foreach (['SELECT DISTINCT industry FROM job_posts', 'SELECT DISTINCT industry FROM employers'] as $sql) {
        try {
            foreach ($pdo->query($sql) as $row) {
                $name = trim((string) $row['industry']);
                if ($name !== '') {
                    $seen[mb_strtolower($name)] = $name;
                }
            }
        } catch (PDOException $ex) {
        }
    }
    natcasesort($seen);
    return array_values($seen);
}

/** Validates and stores an uploaded image in uploads/<subdir>/. Returns its relative URL or null. */
function save_uploaded_image(array $file, string $subdir, ?string &$error): ?string
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The image could not be uploaded. Try a smaller file.';
        return null;
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        $error = 'The image must be 2 MB or smaller.';
        return null;
    }
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $info    = @getimagesize($file['tmp_name']);
    if (!$info || !isset($allowed[$info[2]])) {
        $error = 'Use a JPG, PNG or WebP image.';
        return null;
    }
    $dir = __DIR__ . '/uploads/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $error = 'The server cannot save images yet (uploads/' . $subdir . ' is not writable).';
        return null;
    }
    // Random name; extension comes from the detected image type, never from the upload.
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$info[2]];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The server cannot save images yet (uploads/' . $subdir . ' is not writable).';
        return null;
    }
    return 'uploads/' . $subdir . '/' . $name;
}

/** Deletes a file we saved earlier (only inside uploads/<subdir>/). */
function delete_uploaded_file(?string $url, string $subdir): void
{
    $url = (string) $url;
    $prefix = 'uploads/' . $subdir . '/';
    if (strpos($url, $prefix) === 0 && strpos($url, '..') === false) {
        @unlink(__DIR__ . '/' . $url);
    }
}