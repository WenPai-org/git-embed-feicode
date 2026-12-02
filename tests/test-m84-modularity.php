<?php
declare(strict_types=1);

/**
 * Offline PHP CLI modularity and regression test suite for Wave 22 M-84.
 * Verifies file line budgets, Plugin Header integrity, php -l syntax,
 * security invariants, offline WP stub loading, and pure helper behavior.
 */

$root = dirname(__DIR__);
$main_file = $root . '/git-embed-feicode.php';
$includes_dir = $root . '/includes';

$passed = 0;
$failed = 0;

function m84_assert(bool $cond, string $label): void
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

// 1. Line budget checks
$main_lines = count(file($main_file));
m84_assert($main_lines <= 260, "Main entry git-embed-feicode.php <= 260L (actual: {$main_lines}L)");

$include_files = glob($includes_dir . '/*.php') ?: [];
sort($include_files);
m84_assert(count($include_files) >= 4, 'At least 4 modular PHP files exist under includes/ (actual: ' . count($include_files) . ')');

foreach ($include_files as $inc_file) {
    $rel = 'includes/' . basename($inc_file);
    $lines = count(file($inc_file));
    m84_assert($lines <= 450, "{$rel} <= 450L (actual: {$lines}L)");
}

// 2. Plugin Header integrity
$main_src = (string) file_get_contents($main_file);
$required_headers = [
    'Plugin Name: Git Embed for feiCode',
    'Description: Embed Git repositories from GitHub/Gitlab/Gitea/Forgejo and Self-hosted Git service with beautiful cards',
    'Version: 1.1.0',
    'Author: feiCode',
    'Author URI: https://feicode.com',
    'Text Domain: git-embed-feicode',
    'Domain Path: /languages',
    'Requires at least: 5.0',
    'Tested up to: 6.4',
    'Requires PHP: 7.4',
    'License: GPL v2 or later',
    'License URI: https://www.gnu.org/licenses/gpl-2.0.html',
];
foreach ($required_headers as $header_line) {
    m84_assert(strpos($main_src, $header_line) !== false, "Plugin Header intact: {$header_line}");
}

// 3. ABSPATH guards and security invariants across all plugin source files
$all_plugin_files = array_merge([$main_file], $include_files);
foreach ($all_plugin_files as $php_file) {
    $rel = ltrim(str_replace($root, '', $php_file), '/');
    $src = (string) file_get_contents($php_file);
    m84_assert(strpos($src, 'ABSPATH') !== false, "ABSPATH guard present in {$rel}");
    m84_assert(preg_match('/\beval\s*\(/i', $src) === 0, "No eval() in {$rel}");
    m84_assert(preg_match('/sslverify["\']?\s*=>\s*false/i', $src) === 0, "No sslverify => false in {$rel}");
    m84_assert(strpos($src, 'wp_remote_get(') === false, "No raw wp_remote_get() in {$rel}");
}

// 4. php -l syntax check across all PHP files in the repository (main, includes, tests)
$lint_targets = array_merge(
    [$main_file],
    $include_files,
    glob($root . '/tests/*.php') ?: []
);
foreach ($lint_targets as $target) {
    $rel = ltrim(str_replace($root, '', $target), '/');
    $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($target) . ' 2>&1';
    $out = [];
    $rc = 0;
    exec($cmd, $out, $rc);
    m84_assert($rc === 0, "php -l clean for {$rel}");
}

// 5. Offline WordPress stub environment & plugin bootstrap
define('ABSPATH', $root . '/');
define('WP_DEBUG', false);
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('WEEK_IN_SECONDS', 604800);

$GLOBALS['m84_actions'] = [];
$GLOBALS['m84_blocks'] = [];
$GLOBALS['m84_scripts'] = [];
$GLOBALS['m84_styles'] = [];
$GLOBALS['m84_deactivation'] = [];

function add_action(string $hook, $callback): void { $GLOBALS['m84_actions'][$hook][] = $callback; }
function register_deactivation_hook(string $file, $callback): void { $GLOBALS['m84_deactivation'][] = [$file, $callback]; }
function load_plugin_textdomain(string $domain, $deprecated, string $path): void {}
function plugin_basename(string $file): string { return basename(dirname($file)) . '/' . basename($file); }
function plugin_dir_url(string $file): string { return 'https://example.com/wp-content/plugins/' . basename(dirname($file)) . '/'; }
function plugin_dir_path(string $file): string { return dirname($file) . '/'; }
function admin_url(string $path = ''): string { return 'https://example.com/wp-admin/' . ltrim($path, '/'); }
function register_block_type(string $name, array $args = []): void { $GLOBALS['m84_blocks'][$name] = $args; }
function wp_register_script(string $handle, string $src, array $deps = [], $ver = false): void { $GLOBALS['m84_scripts'][$handle] = $src; }
function wp_register_style(string $handle, string $src, array $deps = [], $ver = false): void { $GLOBALS['m84_styles'][$handle] = $src; }
function wp_set_script_translations(...$args): void {}
function wp_enqueue_style(string $handle): void {}
function wp_create_nonce(string $action): string { return 'nonce-' . $action; }
function wp_localize_script(string $handle, string $object_name, array $l10n): void {}
function is_user_logged_in(): bool { return false; }
function current_user_can(string $cap): bool { return false; }
function check_ajax_referer(string $action, string $query_arg = '_ajax_nonce') { return 1; }
function sanitize_text_field($str): string { return trim(strip_tags((string) $str)); }
function __(string $text, string $domain = ''): string { return $text; }
function esc_html__(string $text, string $domain = ''): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr__(string $text, string $domain = ''): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function esc_js(string $text): string { return addslashes($text); }
function number_format_i18n($number): string { return number_format((float) $number); }
function wp_generate_uuid4(): string { return '12345678-1234-4123-8123-123456789abc'; }
function wp_send_json_error($data = null, ?int $status_code = null): void {}
function wp_send_json_success($data = null, ?int $status_code = null): void {}
function get_transient(string $key) { return false; }
function set_transient(string $key, $value, int $expiration = 0): bool { return true; }
function delete_transient(string $key): bool { return true; }
function apply_filters(string $tag, $value) { return $value; }
function is_wp_error($thing): bool { return false; }
function wp_remote_retrieve_response_code(array $response): int { return (int) ($response['code'] ?? 0); }
function wp_remote_retrieve_body(array $response): string { return (string) ($response['body'] ?? ''); }
function wp_safe_remote_get(string $url, array $args = []): array { return ['code' => 200, 'body' => '{}']; }

require_once $main_file;

m84_assert(class_exists('GitEmbedFeiCode'), 'Class GitEmbedFeiCode loads cleanly');
$expected_traits = [
    'GitEmbedFeiCode_Security_Trait',
    'GitEmbedFeiCode_Block_Trait',
    'GitEmbedFeiCode_Api_Client_Trait',
    'GitEmbedFeiCode_Repo_Normalizer_Trait',
    'GitEmbedFeiCode_Renderer_Trait',
    'GitEmbedFeiCode_Ajax_Cache_Trait',
];
foreach ($expected_traits as $trait) {
    m84_assert(trait_exists($trait), "Trait {$trait} loaded");
}

// Verify hook registrations
m84_assert(isset($GLOBALS['m84_actions']['init']), 'init hook registered');
m84_assert(isset($GLOBALS['m84_actions']['wp_ajax_git_embed_fetch']), 'wp_ajax_git_embed_fetch hook registered');
m84_assert(isset($GLOBALS['m84_actions']['wp_ajax_git_embed_clear_cache']), 'wp_ajax_git_embed_clear_cache hook registered');
m84_assert(!isset($GLOBALS['m84_actions']['wp_ajax_nopriv_git_embed_fetch']), 'wp_ajax_nopriv_git_embed_fetch remains absent');
m84_assert(isset($GLOBALS['m84_actions']['plugins_loaded']), 'plugins_loaded hook registered');
m84_assert(isset($GLOBALS['m84_actions']['wp_enqueue_scripts']), 'wp_enqueue_scripts hook registered');
m84_assert(count($GLOBALS['m84_deactivation']) === 1 && $GLOBALS['m84_deactivation'][0][0] === $main_file, 'Deactivation hook points to main plugin file');

// Verify block registration & asset URLs use main plugin file (not includes/)
$plugin = new GitEmbedFeiCode();
$plugin->init();
m84_assert(isset($GLOBALS['m84_blocks']['git-embed-feicode/repository']), 'Block git-embed-feicode/repository registered');
m84_assert(
    strpos($GLOBALS['m84_scripts']['git-embed-feicode-editor'] ?? '', '/includes/') === false &&
    str_ends_with($GLOBALS['m84_scripts']['git-embed-feicode-editor'] ?? '', '/assets/block.js'),
    'Editor script URL resolves to plugin root assets/block.js'
);
m84_assert(
    strpos($GLOBALS['m84_styles']['git-embed-feicode-style'] ?? '', '/includes/') === false &&
    str_ends_with($GLOBALS['m84_styles']['git-embed-feicode-style'] ?? '', '/assets/style.css'),
    'Style URL resolves to plugin root assets/style.css'
);

// 6. Pure helper & renderer tests
$callPrivate = static function (object $obj, string $method, array $args = []) {
    $ref = new ReflectionMethod($obj, $method);
    $ref->setAccessible(true);
    return $ref->invokeArgs($obj, $args);
};

// Repo segment validation
m84_assert(GitEmbedFeiCode::is_valid_repo_segment('feicode-plugin_1.0'), 'Valid repo segment accepted');
m84_assert(!GitEmbedFeiCode::is_valid_repo_segment('../etc'), 'Path traversal repo segment rejected');
m84_assert(!GitEmbedFeiCode::is_valid_repo_segment(''), 'Empty repo segment rejected');

// Archive URL builder
$gh_cfg = ['base_url' => 'https://github.com', 'api_url' => 'https://api.github.com'];
$gl_cfg = ['base_url' => 'https://gitlab.example.com', 'api_url' => 'https://gitlab.example.com/api/v4'];
$gt_cfg = ['base_url' => 'https://git.example.com', 'api_url' => 'https://git.example.com/api/v1'];

m84_assert(
    $callPrivate($plugin, 'build_archive_url', ['github', $gh_cfg, 'feicode', 'demo', 'v1.2.0', true]) === 'https://github.com/feicode/demo/archive/refs/tags/v1.2.0.zip',
    'build_archive_url builds GitHub release archive URL'
);
m84_assert(
    $callPrivate($plugin, 'build_archive_url', ['github', $gh_cfg, 'feicode', 'demo', 'main', false]) === 'https://github.com/feicode/demo/archive/refs/heads/main.zip',
    'build_archive_url builds GitHub branch archive URL'
);
m84_assert(
    $callPrivate($plugin, 'build_archive_url', ['gitlab', $gl_cfg, 'feicode', 'demo', 'main', false]) === 'https://gitlab.example.com/feicode/demo/-/archive/main/demo-main.zip',
    'build_archive_url builds GitLab archive URL'
);
m84_assert(
    $callPrivate($plugin, 'build_archive_url', ['forgejo', $gt_cfg, 'feicode', 'demo', 'v2.0.0', true]) === 'https://git.example.com/api/v1/repos/feicode/demo/archive/v2.0.0.zip',
    'build_archive_url builds Forgejo archive URL'
);

// Filename generator
m84_assert(
    $callPrivate($plugin, 'generate_filename', ['my repo', 'refs/tags/v1.2.3', true]) === 'my-repo-1.2.3.zip',
    'generate_filename strips refs/tags/ and leading v for releases'
);
m84_assert(
    $callPrivate($plugin, 'generate_filename', ['demo', 'refs/heads/main', false]) === 'demo-main.zip',
    'generate_filename strips refs/heads/ for branches'
);

// Owner type & normalization
m84_assert($callPrivate($plugin, 'normalize_owner_type', ['Organization']) === 'Organization', 'normalize_owner_type maps Organization');
m84_assert($callPrivate($plugin, 'detect_owner_type', [[], 'forgejo']) === 'organization', 'detect_owner_type defaults Forgejo to organization');
m84_assert($callPrivate($plugin, 'detect_owner_type', [[], 'github']) === 'user', 'detect_owner_type defaults GitHub to user');

$normalized = $callPrivate($plugin, 'normalize_repository_data', [
    [
        'name' => 'demo',
        'full_name' => 'feicode/demo',
        'description' => 'Sample <script>x</script>',
        'html_url' => 'https://github.com/feicode/demo',
        'language' => 'PHP',
        'stargazers_count' => 1234,
        'forks_count' => 56,
        'open_issues_count' => 7,
        'clone_url' => 'https://github.com/feicode/demo.git',
        'default_branch' => 'main',
        'avatar_url' => 'https://example.com/repo.png',
        'owner' => [
            'login' => 'feicode',
            'avatar_url' => 'https://example.com/owner.png',
            'html_url' => 'https://github.com/feicode',
            'type' => 'Organization',
        ],
    ],
    'github',
    [
        'base_url' => 'https://github.com',
        'site_info' => [
            'name' => 'GitHub',
            'url' => 'https://github.com',
            'favicon' => 'https://cn.cravatar.com/favicon/api/index.php?url=github.com',
            'color' => '#24292f',
        ],
    ],
]);
m84_assert($normalized['full_name'] === 'feicode/demo' && $normalized['owner']['type'] === 'Organization', 'normalize_repository_data normalizes GitHub payload');
m84_assert(
    $callPrivate($plugin, 'get_display_avatar_url', [$normalized]) === 'https://example.com/repo.png',
    'get_display_avatar_url prefers repository avatar over owner avatar'
);

// Block error handling & HTML card rendering
$err_missing = $plugin->render_block(['platform' => 'github', 'owner' => '', 'repo' => '']);
m84_assert(strpos($err_missing, 'Repository information required') !== false, 'render_block returns error when owner/repo missing');

$err_domain = $plugin->render_block(['platform' => 'gitea', 'owner' => 'feicode', 'repo' => 'demo', 'customDomain' => '']);
m84_assert(strpos($err_domain, 'Custom domain required for Gitea') !== false, 'render_block returns error when customDomain missing for Gitea');

$normalized['download_info'] = [
    'type' => 'release',
    'version' => 'v1.1.0',
    'name' => 'v1.1.0',
    'url' => 'https://github.com/feicode/demo/archive/refs/tags/v1.1.0.zip',
    'filename' => 'demo-1.1.0.zip',
];
$html = $callPrivate($plugin, 'render_repository_card', [$normalized, ['cardStyle' => 'modern', 'alignment' => 'wide']]);
m84_assert(
    strpos($html, 'wp-block-git-embed-feicode-repository alignwide') !== false &&
    strpos($html, 'git-embed-card git-embed-card-modern') !== false &&
    strpos($html, 'feicode/demo') !== false &&
    strpos($html, 'Sample &lt;script&gt;x&lt;/script&gt;') !== false &&
    strpos($html, '1,234') !== false &&
    strpos($html, 'Download v1.1.0') !== false,
    'render_repository_card outputs expected escaped HTML card structure'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
