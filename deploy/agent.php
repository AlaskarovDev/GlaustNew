<?php

/*
 * Glaust MS deploy agent — uploaded to public_html/_deploy.php by CI on every deploy.
 *
 * Shared hosting has no SSH in the pipeline, so CI sends two zips (app + vendor) and the next version of
 * this script here over HTTPS (deploy/upload.sh; FTP when that fails) and calls this script, which unpacks into _app_staging, runs the
 * migrations in-process, then swaps _app_staging <-> _app (previous kept as _app_prev
 * for rollback). Answers are always HTTP 200 + JSON {ok: bool}: the hosting CDN strips
 * the body of 4xx/5xx responses, which would hide the reason of a failure.
 *
 * Auth: header X-Deploy-Token; only its SHA-256 is embedded here (filled in by CI).
 */

const TOKEN_HASH = '__TOKEN_HASH__';
const ARTISAN_ALLOWED = ['glaust:demo', 'glaust:purge-demo', 'glaust:setup-company', 'glaust:cbar-backfill', 'glaust:cbar-fetch', 'glaust:reminders', 'glaust:digest',
    'glaust:sweep-sessions', 'glaust:report-check', 'glaust:cbar-store', 'glaust:book', 'glaust:atf-complete', 'glaust:atf-import', 'glaust:deal-move', 'glaust:exchanges-check', 'glaust:company-group', 'glaust:platform-owner', 'glaust:company-remove', 'glaust:bank-audit', 'glaust:bank-fix', 'glaust:trade-book', 'migrate:status', 'about', 'db:seed', 'schedule:list', 'queue:work'];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function reply(bool $ok, array $data = []): never
{
    echo json_encode(['ok' => $ok] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

$given = (string) ($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '');
if (TOKEN_HASH === '__TOKEN_'.'HASH__' || $given === '' || ! hash_equals(TOKEN_HASH, hash('sha256', $given))) {
    reply(false, ['error' => 'forbidden']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(false, ['error' => 'POST only']);
}

@set_time_limit(900);
@ignore_user_abort(true);
@ini_set('memory_limit', '512M');

$root = __DIR__;
$paths = [
    'app' => $root.'/_app',
    'staging' => $root.'/_app_staging',
    'prev' => $root.'/_app_prev',
    'shared' => $root.'/_app_shared',
    'storage' => $root.'/_app_storage',
    'releases' => $root.'/_releases',
];

/* ---------- helpers ---------- */

function rrmdir(string $dir): void
{
    if (! is_dir($dir) || is_link($dir)) {
        @unlink($dir);

        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

function copydir(string $from, string $to): void
{
    @mkdir($to, 0755, true);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $target = $to.'/'.substr($f->getPathname(), strlen($from) + 1);
        $f->isDir() ? @mkdir($target, 0755, true) : copy($f->getPathname(), $target);
    }
}

function unzip(string $zip, string $dest): void
{
    if (! is_file($zip)) {
        throw new RuntimeException('missing archive '.basename($zip));
    }
    if (class_exists(ZipArchive::class)) {
        $z = new ZipArchive;
        if ($z->open($zip) !== true) {
            throw new RuntimeException('cannot open '.basename($zip));
        }
        if (! $z->extractTo($dest)) {
            throw new RuntimeException('cannot extract '.basename($zip));
        }
        $z->close();

        return;
    }
    (new PharData($zip))->extractTo($dest, null, true);
}

function deny(string $dir): void
{
    @mkdir($dir, 0755, true);
    $src = __DIR__.'/_app/deploy/deny.htaccess';
    file_put_contents($dir.'/.htaccess', is_file($src) ? file_get_contents($src) : "Require all denied\n");
}

/** Boot the Laravel app found in $dir and run artisan commands in this process. */
function artisan(string $dir, array $commands): array
{
    require $dir.'/vendor/autoload.php';
    $app = require $dir.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $out = [];
    foreach ($commands as [$name, $args]) {
        $code = $kernel->call($name, $args);
        // output() fetches (and empties) the buffer: read it once, use it for both the result and the error.
        $text = trim($kernel->output());
        $out[] = ['command' => $name, 'exit' => $code, 'output' => mb_substr($text, -6000)];
        if ($code !== 0) {
            throw new RuntimeException("artisan {$name} exited with {$code}: ".mb_substr($text, -2000));
        }
    }

    return $out;
}

function writeEnv(string $env, array $paths, string $root): void
{
    $env = strtr($env, ['%ROOT%' => $root, '%STORAGE%' => $paths['storage']]);
    file_put_contents($paths['shared'].'/.env', rtrim($env)."\n", LOCK_EX);
    @chmod($paths['shared'].'/.env', 0640);
    if (preg_match('/^DB_CONNECTION=sqlite\s*$/m', $env) && preg_match('/^DB_DATABASE=(.+)$/m', $env, $m)) {
        $db = trim($m[1], " \"'");
        if (! is_file($db)) {
            @mkdir(dirname($db), 0755, true);
            touch($db);
        }
    }
}

function prepareDirs(array $paths): void
{
    foreach (['shared', 'storage', 'releases'] as $k) {
        deny($paths[$k]);
    }
    foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $sub) {
        @mkdir($paths['storage'].'/'.$sub, 0755, true);
    }
}

function publishPublic(array $paths, string $root): void
{
    copy($paths['app'].'/deploy/index.php', $root.'/index.php');
    copy($paths['app'].'/deploy/root.htaccess', $root.'/.htaccess');
    // the PWA's files sit at the site root too: the service worker's scope is its folder
    foreach (['favicon.svg', 'favicon.ico', 'robots.txt', 'manifest.webmanifest', 'sw.js', 'offline.html'] as $f) {
        if (is_file($paths['app'].'/public/'.$f)) {
            copy($paths['app'].'/public/'.$f, $root.'/'.$f);
        }
    }
    foreach (['icons', 'widgets'] as $dir) {   // the PWA icons; the «Birja» widgets' own isolated pages
        if (is_dir($paths['app'].'/public/'.$dir)) {
            rrmdir($root.'/'.$dir);
            copydir($paths['app'].'/public/'.$dir, $root.'/'.$dir);
        }
    }
    rrmdir($root.'/build_prev');
    if (is_dir($root.'/build')) {
        rename($root.'/build', $root.'/build_prev');
    }
    copydir($paths['app'].'/public/build', $root.'/build');
    deny($paths['app']);
    @unlink($root.'/default.php'); // hosting placeholder page
}

/** Where an uploaded file goes; only the names a deploy consists of. */
function uploadTarget(string $name, array $paths, string $root): string
{
    if ($name === '_deploy.php') {
        return $root.'/_deploy.php';
    }
    if (! preg_match('/^(app-[a-f0-9]{7,40}|vendor-[a-f0-9]{8,40})\.zip$/D', $name)) {
        throw new RuntimeException('bad file name');
    }

    return $paths['releases'].'/'.$name;
}

/** The largest piece one request may carry here (4 MB at most, with room for the other fields). */
function uploadPiece(): int
{
    $limits = array_filter([ini_parse_quantity((string) ini_get('upload_max_filesize')), ini_parse_quantity((string) ini_get('post_max_size')) - 65536], fn ($n) => $n > 0);

    return (int) min([4 * 1048576, ...array_values($limits)]);
}

/* ---------- actions ---------- */

$action = $_POST['action'] ?? 'probe';

try {
    if ($action === 'probe') {
        reply(true, [
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'root' => $root,
            'extensions' => get_loaded_extensions(),
            'zip' => class_exists(ZipArchive::class),
            'disabled_functions' => ini_get('disable_functions'),
            'max_execution_time' => ini_get('max_execution_time'),
            'memory_limit' => ini_get('memory_limit'),
            'disk_free_mb' => (int) (@disk_free_space($root) / 1048576),
            'has_app' => is_dir($paths['app']),
            'has_env' => is_file($paths['shared'].'/.env'),
            'releases' => is_dir($paths['releases']) ? array_values(array_diff(scandir($paths['releases']), ['.', '..', '.htaccess'])) : [],
        ]);
    }

    if ($action === 'stat') {
        $file = uploadTarget((string) ($_POST['name'] ?? ''), $paths, $root);
        clearstatcache();
        reply(true, ['sha256' => is_file($file) ? hash_file('sha256', $file) : null, 'piece' => uploadPiece()]);
    }

    // One piece of a file. It grows as <name>.part and takes its place only when whole and its SHA-256 matches.
    if ($action === 'upload') {
        $name = (string) ($_POST['name'] ?? '');
        $file = uploadTarget($name, $paths, $root);
        $offset = (int) ($_POST['offset'] ?? -1);
        $size = (int) ($_POST['size'] ?? 0);
        $sha = (string) ($_POST['sha256'] ?? '');
        $piece = $_FILES['piece'] ?? null;
        if (! $piece || $piece['error'] !== UPLOAD_ERR_OK || $offset < 0 || ! preg_match('/^[a-f0-9]{64}$/D', $sha) || $size < 1 || $offset + $piece['size'] > $size) {
            reply(false, ['error' => 'bad piece']);
        }
        if (is_file($file) && hash_file('sha256', $file) === $sha) {
            reply(true, ['done' => true]);   // sent again because the last answer was lost
        }
        deny($paths['releases']);
        $part = $paths['releases'].'/'.$name.'.part';
        clearstatcache();
        if ($offset > (is_file($part) ? filesize($part) : 0)) {
            reply(false, ['error' => 'a piece is missing']);
        }
        $h = fopen($part, 'c');
        $data = file_get_contents($piece['tmp_name']);
        if (! $h || fseek($h, $offset) !== 0 || fwrite($h, $data) !== strlen($data) || ! ftruncate($h, $offset + strlen($data)) || ! fclose($h)) {
            reply(false, ['error' => 'cannot write (disk full?)']);
        }
        if ($offset + strlen($data) < $size) {
            reply(true, ['done' => false]);
        }
        if (hash_file('sha256', $part) !== $sha) {
            @unlink($part);
            reply(false, ['error' => 'SHA-256 does not match']);
        }
        @chmod($part, 0644);
        if (! rename($part, $file)) {
            reply(false, ['error' => 'cannot put the file in place']);
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        reply(true, ['done' => true]);
    }

    if ($action === 'deploy') {
        $release = basename((string) ($_POST['release'] ?? ''));
        $vendor = basename((string) ($_POST['vendor'] ?? ''));
        if (! preg_match('/^app-[a-f0-9]{7,40}\.zip$/', $release) || ! preg_match('/^vendor-[a-f0-9]{8,40}\.zip$/', $vendor)) {
            reply(false, ['error' => 'bad archive names']);
        }
        if (version_compare(PHP_VERSION, '8.3.0', '<')) {
            reply(false, ['error' => 'PHP '.PHP_VERSION.' — Laravel 13 needs PHP 8.3+. hPanel -> Advanced -> PHP Configuration.']);
        }

        $lock = fopen($root.'/_deploy.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            reply(false, ['error' => 'another deploy is running']);
        }

        $t = microtime(true);
        prepareDirs($paths);
        if (! empty($_POST['env'])) {
            writeEnv((string) $_POST['env'], $paths, $root);
        }
        if (! is_file($paths['shared'].'/.env')) {
            reply(false, ['error' => 'no .env on the server and none sent']);
        }

        rrmdir($paths['staging']);
        mkdir($paths['staging'], 0755, true);
        deny($paths['staging']);
        unzip($paths['releases'].'/'.$release, $paths['staging']);
        unzip($paths['releases'].'/'.$vendor, $paths['staging']);
        touch($paths['staging'].'/.hosting-layout');
        foreach (glob($paths['staging'].'/bootstrap/cache/*.php') as $f) {
            @unlink($f);
        }
        $unpacked = round(microtime(true) - $t, 1);

        // Schema first (old code keeps serving meanwhile), then the swap.
        $out = artisan($paths['staging'], [['migrate', ['--force' => true]], ['db:seed', ['--force' => true]]]);

        rrmdir($paths['prev']);
        if (is_dir($paths['app'])) {
            rename($paths['app'], $paths['prev']);
        }
        rename($paths['staging'], $paths['app']);
        publishPublic($paths, $root);

        // Compiled views are keyed by path and checked by mtime: stale after an unzip.
        foreach (glob($paths['storage'].'/framework/views/*.php') as $f) {
            @unlink($f);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        foreach (glob($paths['releases'].'/*.part') as $left) {   // uploads that never finished
            @unlink($left);
        }
        // Keep the last 3 app archives and the current vendor archive.
        $apps = glob($paths['releases'].'/app-*.zip');
        usort($apps, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($apps, 3) as $old) {
            @unlink($old);
        }
        foreach (glob($paths['releases'].'/vendor-*.zip') as $v) {
            if (basename($v) !== $vendor && filemtime($v) < time() - 86400 * 7) {
                @unlink($v);
            }
        }

        reply(true, ['release' => $release, 'unpack_seconds' => $unpacked, 'seconds' => round(microtime(true) - $t, 1), 'artisan' => $out]);
    }

    if ($action === 'rollback') {
        if (! is_dir($paths['prev'])) {
            reply(false, ['error' => 'no previous release']);
        }
        rrmdir($root.'/_app_failed');
        rename($paths['app'], $root.'/_app_failed');
        rename($paths['prev'], $paths['app']);
        deny($root.'/_app_failed');
        if (is_dir($root.'/build_prev')) {
            rrmdir($root.'/build');
            rename($root.'/build_prev', $root.'/build');
        }
        copy($paths['app'].'/deploy/index.php', $root.'/index.php');
        foreach (glob($paths['storage'].'/framework/views/*.php') as $f) {
            @unlink($f);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        reply(true, ['rolled_back' => true]);
    }

    if ($action === 'artisan') {
        $command = (string) ($_POST['command'] ?? '');
        $args = json_decode((string) ($_POST['args'] ?? '{}'), true) ?: [];
        if (! in_array($command, ARTISAN_ALLOWED, true)) {
            reply(false, ['error' => 'command not allowed']);
        }
        reply(true, ['artisan' => artisan($paths['app'], [[$command, $args]])]);
    }

    if ($action === 'log') {
        $files = glob($paths['storage'].'/logs/*.log');
        rsort($files);
        $tail = $files ? mb_substr((string) file_get_contents($files[0]), -12000) : '';
        reply(true, ['file' => $files ? basename($files[0]) : null, 'tail' => $tail]);
    }

    reply(false, ['error' => 'unknown action']);
} catch (Throwable $e) {
    reply(false, ['error' => get_class($e).': '.$e->getMessage(), 'at' => basename($e->getFile()).':'.$e->getLine()]);
}
