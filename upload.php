<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
// API responses must remain valid JSON even when the host emits filesystem
// warnings. Details still go to the server's PHP error log.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

const DATA_DIR = __DIR__ . '/data';
const IMAGE_DIR = DATA_DIR . '/images';
const BACKUP_DIR = __DIR__ . '/backups';
const MAX_IMAGE_BYTES = 5_000_000;

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

// Keep this endpoint compatible with the host's PHP 7.4. `never` was only
// introduced in PHP 8.1; reply() still never returns because it calls exit.
function reply(array $body, int $status = 200) {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function input(): array {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '{}', true);
    return is_array($json) ? $json : $_POST;
}
function requireCsrf(array $body): void {
    $token = (string)($body['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) reply(['error' => 'Sicherheitsprüfung fehlgeschlagen'], 403);
}
// Deliberately untyped: `mixed` is a native type only as of PHP 8.0, while
// request values can legitimately be strings, integers or null.
function validYear($year): int {
    $year = filter_var($year, FILTER_VALIDATE_INT);
    if ($year === false || $year < 1970 || $year > 2100) reply(['error' => 'Ungültiges Jahr'], 422);
    return $year;
}
function yearFile(int $year): string { return DATA_DIR . '/' . $year . '.json'; }
function loadYear(int $year): array {
    $file = yearFile($year);
    if (!is_file($file)) return [];
    $raw = file_get_contents($file);
    $data = json_decode($raw ?: '', true);
    if (!is_array($data)) reply(['error' => 'Datendatei ist beschädigt; keine Änderung wurde vorgenommen'], 500);
    return array_values($data);
}
function backupFile(string $file): void {
    if (!is_file($file)) return;
    if (!is_dir(BACKUP_DIR) && !@mkdir(BACKUP_DIR, 0750, true) && !is_dir(BACKUP_DIR)) throw new RuntimeException('Backup-Ordner konnte nicht erstellt werden');
    if (!is_writable(BACKUP_DIR)) throw new RuntimeException('Backup-Ordner ist nicht beschreibbar');

    // One immutable snapshot per year and local calendar day, created before
    // that day's first change. Further saves on the same day keep it untouched.
    $name = basename($file, '.json') . '-' . date('Y-m-d') . '.json';
    $target = BACKUP_DIR . '/' . $name;
    if (is_file($target)) return;
    $tmp = @tempnam(BACKUP_DIR, 'daily-temp-');
    if ($tmp === false || !@copy($file, $tmp) || !@rename($tmp, $target)) {
        if (isset($tmp) && is_string($tmp) && is_file($tmp)) @unlink($tmp);
        throw new RuntimeException('Tägliches Backup fehlgeschlagen');
    }
    @chmod($target, 0640);
    $files = glob(BACKUP_DIR . '/' . basename($file, '.json') . '-*.json') ?: [];
    rsort($files);
    foreach (array_slice($files, 365) as $old) @unlink($old);
}
function atomicSave(int $year, callable $change): array {
    if (!is_dir(DATA_DIR) && !mkdir(DATA_DIR, 0700, true) && !is_dir(DATA_DIR)) throw new RuntimeException('Datenordner konnte nicht erstellt werden');
    $file = yearFile($year);
    $lock = @fopen(DATA_DIR . '/.write.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Datensperre fehlgeschlagen');
    try {
        $data = loadYear($year);
        $updated = $change($data);
        backupFile($file);
        $json = json_encode(array_values($updated), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmp = @tempnam(DATA_DIR, '.new-');
        if ($tmp === false || @file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $file)) throw new RuntimeException('Atomisches Speichern fehlgeschlagen');
        @chmod($file, 0600);
        return array_values($updated);
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
function cleanTour(array $body): array {
    $id = preg_replace('/[^0-9A-Za-z_-]/', '', (string)($body['id'] ?? ''));
    $name = trim((string)($body['name'] ?? ''));
    $distanceInput = str_replace(',', '.', trim((string)($body['distance'] ?? '')));
    $distance = filter_var($distanceInput, FILTER_VALIDATE_FLOAT);
    $date = filter_var($body['date'] ?? null, FILTER_VALIDATE_INT);
    $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if (!$id || strlen($id) > 40 || $name === '' || $nameLength > 120 || $distance === false || $distance <= 0 || $distance > 10000 || $date === false || $date < 0 || $date > 50000) reply(['error' => 'Bitte gültige Tourdaten eingeben'], 422);
    return ['id' => $id, 'name' => $name, 'distance' => (string)(0 + $distance), 'date' => (string)$date];
}
function saveImage(string $id, string $image): bool {
    if ($image === '') return false;
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,#i', $image, $m)) reply(['error' => 'Ungültiges Bildformat'], 422);
    $binary = base64_decode(substr($image, strpos($image, ',') + 1), true);
    if ($binary === false || strlen($binary) > MAX_IMAGE_BYTES) reply(['error' => 'Bild ist ungültig oder zu groß'], 422);
    $info = @getimagesizefromstring($binary);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) reply(['error' => 'Bildinhalt ist ungültig'], 422);
    if (!is_dir(IMAGE_DIR) && !@mkdir(IMAGE_DIR, 0700, true) && !is_dir(IMAGE_DIR)) throw new RuntimeException('Bildordner konnte nicht erstellt werden');
    $tmp = @tempnam(IMAGE_DIR, '.new-');
    if ($tmp === false || @file_put_contents($tmp, $binary, LOCK_EX) === false || !@rename($tmp, IMAGE_DIR . '/' . $id . '.jpg')) throw new RuntimeException('Bild konnte nicht gespeichert werden');
    return true;
}
function serveImage($id, bool $download = false): void {
    $id = preg_replace('/[^0-9A-Za-z_-]/', '', (string)$id);
    $file = IMAGE_DIR . '/' . $id . '.jpg';
    if ($id === '' || !is_file($file) || !is_readable($file)) reply(['error' => 'Bild nicht gefunden'], 404);
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, no-store, max-age=0');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="tour-' . $id . '.jpg"');
    readfile($file);
    exit;
}

$body = input();
$action = (string)($_GET['action'] ?? $body['action'] ?? 'status');
try {
    if ($action === 'status') {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
        reply(['csrf' => $_SESSION['csrf']]);
    }
    if ($action === 'image') serveImage($_GET['id'] ?? '', !empty($_GET['download']));
    if ($action === 'list') { $year = validYear($_GET['year'] ?? null); reply(['tours' => loadYear($year)]); }
    if ($action === 'years') {
        $years = array_map(fn($f) => (int)basename($f, '.json'), glob(DATA_DIR . '/[0-9][0-9][0-9][0-9].json') ?: []); sort($years); reply(['years' => $years]);
    }
    if ($action === 'diagnostics') {
        reply([
            'php' => PHP_VERSION,
            'data' => ['exists' => is_dir(DATA_DIR), 'writable' => is_writable(DATA_DIR)],
            'images' => ['exists' => is_dir(IMAGE_DIR), 'writable' => is_writable(IMAGE_DIR)],
            'backups' => ['exists' => is_dir(BACKUP_DIR), 'writable' => is_writable(BACKUP_DIR)],
        ]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') reply(['error' => 'Methode nicht erlaubt'], 405);
    requireCsrf($body);
    if ($action === 'save') {
        $year = validYear($body['year'] ?? null); $tour = cleanTour($body); $imageSaved = saveImage($tour['id'], (string)($body['image'] ?? ''));
        $updated = atomicSave($year, function(array $rows) use ($tour): array { $rows = array_values(array_filter($rows, fn($r) => (string)($r['id'] ?? '') !== $tour['id'])); $rows[] = $tour; usort($rows, fn($a,$b) => (int)$b['date'] <=> (int)$a['date']); return $rows; });
        reply(['ok' => true, 'tours' => $updated, 'imageSaved' => $imageSaved]);
    }
    if ($action === 'delete') {
        $year = validYear($body['year'] ?? null); $id = preg_replace('/[^0-9A-Za-z_-]/', '', (string)($body['id'] ?? ''));
        $updated = atomicSave($year, fn(array $rows) => array_values(array_filter($rows, fn($r) => (string)($r['id'] ?? '') !== $id)));
        $image = IMAGE_DIR . '/' . $id . '.jpg';
        if (is_file($image)) {
            $deletedImageDir = BACKUP_DIR . '/deleted-images';
            if (!is_dir($deletedImageDir) && !@mkdir($deletedImageDir, 0750, true) && !is_dir($deletedImageDir)) throw new RuntimeException('Backup-Ordner für gelöschte Bilder konnte nicht erstellt werden');
            if (!@rename($image, $deletedImageDir . '/' . $id . '-' . gmdate('Ymd-His') . '.jpg')) throw new RuntimeException('Bild-Backup fehlgeschlagen');
        }
        reply(['ok' => true, 'tours' => $updated]);
    }
    if ($action === 'export') {
        $all = []; foreach (glob(DATA_DIR . '/[0-9][0-9][0-9][0-9].json') ?: [] as $file) $all[basename($file, '.json')] = loadYear((int)basename($file, '.json'));
        reply(['exportedAt' => gmdate(DATE_ATOM), 'format' => 'Bike23-compatible-v1', 'years' => $all]);
    }
    reply(['error' => 'Unbekannte Aktion'], 404);
} catch (Throwable $e) {
    error_log($e->__toString());
    $message = strpos($e->getMessage(), 'Backup') !== false
        ? 'Backup-Ordner fehlt oder ist nicht beschreibbar. Bitte backups/ mit Schreibrechten für PHP anlegen.'
        : 'Sicheres Speichern fehlgeschlagen; vorhandene Daten wurden nicht verändert';
    reply(['error' => $message], 500);
}
