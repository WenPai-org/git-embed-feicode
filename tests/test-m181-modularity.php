<?php
declare(strict_types=1);

/**
 * Offline regression test suite for Wave 41 M-181 (assets/block.js modularity split).
 * Verifies <=500L line budgets, php -l syntax, node --check on all JS files,
 * zero eval(), and enqueue dependency order for git-embed-feicode-editor.
 */

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function m181_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

$js_targets = [
    'assets/block.js' => 150,
    'assets/block-parts/preview.js' => 320,
    'assets/block-parts/inspector.js' => 320,
];

foreach ($js_targets as $rel => $budget) {
    $abs = $root . '/' . $rel;
    m181_assert(is_file($abs), "{$rel} exists");
    if (!is_file($abs)) {
        continue;
    }
    $lines = count(file($abs) ?: []);
    m181_assert($lines <= $budget, "{$rel} <= {$budget}L (actual: {$lines}L)");
    $src = (string) file_get_contents($abs);
    m181_assert(preg_match('/\beval\s*\(/', $src) === 0, "No eval() in {$rel}");
    $out = [];
    $rc = 0;
    exec('node --check ' . escapeshellarg($abs) . ' 2>&1', $out, $rc);
    m181_assert($rc === 0, "node --check clean for {$rel}");
}

$php_targets = [
    'includes/trait-block.php' => 320,
    'tests/test-m181-modularity.php' => 320,
];

foreach ($php_targets as $rel => $budget) {
    $abs = $root . '/' . $rel;
    m181_assert(is_file($abs), "{$rel} exists");
    $lines = count(file($abs) ?: []);
    m181_assert($lines <= $budget, "{$rel} <= {$budget}L (actual: {$lines}L)");
    $out = [];
    $rc = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($abs) . ' 2>&1', $out, $rc);
    m181_assert($rc === 0, "php -l clean for {$rel}");
}

// Repo-wide check: zero >550L JS or PHP files in plugin source directories.
foreach (['assets', 'includes'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir));
    foreach ($it as $info) {
        if (!$info->isFile() || !in_array($info->getExtension(), ['js', 'php'], true)) {
            continue;
        }
        $rel = ltrim(str_replace($root, '', $info->getPathname()), '/');
        $lines = count(file($info->getPathname()) ?: []);
        m181_assert($lines <= 550, "{$rel} <= 550L (actual: {$lines}L)");
    }
}

// Offline WP stubs verifying script registration and dependency ordering.
define('ABSPATH', $root . '/');
define('WP_DEBUG', false);
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('WEEK_IN_SECONDS', 604800);

$GLOBALS['m181_scripts'] = [];
$GLOBALS['m181_translations'] = [];

function add_action(string $hook, $callback): void {}
function register_deactivation_hook(string $file, $callback): void {}
function load_plugin_textdomain(string $domain, $deprecated, string $path): void {}
function plugin_basename(string $file): string { return basename(dirname($file)) . '/' . basename($file); }
function plugin_dir_url(string $file): string { return 'https://example.com/wp-content/plugins/' . basename(dirname($file)) . '/'; }
function plugin_dir_path(string $file): string { return dirname($file) . '/'; }
function admin_url(string $path = ''): string { return 'https://example.com/wp-admin/' . ltrim($path, '/'); }
function register_block_type(string $name, array $args = []): void {}
function wp_register_script(string $handle, string $src, array $deps = [], $ver = false): void
{
    $GLOBALS['m181_scripts'][$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver];
}
function wp_register_style(string $handle, string $src, array $deps = [], $ver = false): void {}
function wp_set_script_translations(string $handle, string $domain = '', string $path = ''): void
{
    $GLOBALS['m181_translations'][] = $handle;
}
function wp_enqueue_style(string $handle): void {}
function wp_create_nonce(string $action): string { return 'nonce-' . $action; }
function wp_localize_script(string $handle, string $object_name, array $l10n): void {}
function is_user_logged_in(): bool { return false; }
function current_user_can(string $cap): bool { return false; }

require_once $root . '/git-embed-feicode.php';

$plugin = new GitEmbedFeiCode();
$plugin->init();

$preview = $GLOBALS['m181_scripts']['git-embed-feicode-editor-preview'] ?? null;
$inspector = $GLOBALS['m181_scripts']['git-embed-feicode-editor-inspector'] ?? null;
$editor = $GLOBALS['m181_scripts']['git-embed-feicode-editor'] ?? null;

m181_assert(is_array($preview) && str_ends_with($preview['src'], '/assets/block-parts/preview.js'), 'Preview helper registered at assets/block-parts/preview.js');
m181_assert(is_array($inspector) && str_ends_with($inspector['src'], '/assets/block-parts/inspector.js'), 'Inspector helper registered at assets/block-parts/inspector.js');
m181_assert(is_array($editor) && str_ends_with($editor['src'], '/assets/block.js'), 'Main editor entry remains assets/block.js');
m181_assert(
    is_array($editor)
        && in_array('git-embed-feicode-editor-preview', $editor['deps'], true)
        && in_array('git-embed-feicode-editor-inspector', $editor['deps'], true),
    'git-embed-feicode-editor declares preview and inspector helpers as explicit deps'
);
m181_assert(
    in_array('git-embed-feicode-editor-preview', $GLOBALS['m181_translations'], true)
        && in_array('git-embed-feicode-editor-inspector', $GLOBALS['m181_translations'], true)
        && in_array('git-embed-feicode-editor', $GLOBALS['m181_translations'], true),
    'Script translations bound for main editor script and both block-parts helpers'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
