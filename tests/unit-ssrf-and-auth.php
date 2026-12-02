<?php
declare(strict_types=1);

/**
 * Offline PHP CLI unit tests for GitEmbedFeiCode SSRF and authentication hardening.
 * Requires no WordPress runtime.
 */

define('ABSPATH', __DIR__ . '/');
define('WP_DEBUG', false);
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('WEEK_IN_SECONDS', 604800);

// ---- Lightweight WordPress runtime stubs ----
$GLOBALS['mock_actions'] = [];
$GLOBALS['mock_logged_in'] = false;
$GLOBALS['mock_caps'] = [];
$GLOBALS['mock_localized'] = [];
$GLOBALS['mock_json_responses'] = [];
$GLOBALS['mock_safe_remote_calls'] = [];
$GLOBALS['mock_allowed_domains'] = [];
$GLOBALS['mock_nonce_valid'] = true;

function add_action(string $hook, $callback): void
{
    $GLOBALS['mock_actions'][$hook][] = $callback;
}

function register_deactivation_hook(string $file, $callback): void {}
function load_plugin_textdomain(string $domain, $deprecated, string $path): void {}
function plugin_basename(string $file): string { return basename($file); }
function plugin_dir_url(string $file): string { return 'https://example.com/wp-content/plugins/git-embed-feicode/'; }
function plugin_dir_path(string $file): string { return dirname($file) . '/'; }
function admin_url(string $path = ''): string { return 'https://example.com/wp-admin/' . ltrim($path, '/'); }
function register_block_type(string $name, array $args = []): void {}
function wp_register_script(...$args): void {}
function wp_register_style(...$args): void {}
function wp_set_script_translations(...$args): void {}
function wp_create_nonce(string $action): string { return 'mock-nonce-' . $action; }

function wp_localize_script(string $handle, string $object_name, array $l10n): void
{
    $GLOBALS['mock_localized'][$handle][$object_name] = $l10n;
}

function is_user_logged_in(): bool
{
    return (bool) $GLOBALS['mock_logged_in'];
}

function current_user_can(string $cap): bool
{
    return in_array($cap, $GLOBALS['mock_caps'], true);
}

function check_ajax_referer(string $action, string $query_arg = '_ajax_nonce')
{
    if (!$GLOBALS['mock_nonce_valid']) {
        $GLOBALS['mock_json_responses'][] = ['type' => 'nonce_fail', 'action' => $action];
        throw new RuntimeException('nonce_failed');
    }
    return 1;
}

function sanitize_text_field($str): string
{
    return trim(strip_tags((string) $str));
}

function __(string $text, string $domain = ''): string { return $text; }
function esc_html__(string $text, string $domain = ''): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_url(string $url): string { return $url; }

function wp_send_json_error($data = null, ?int $status_code = null): void
{
    $GLOBALS['mock_json_responses'][] = [
        'success' => false,
        'data' => $data,
        'status' => $status_code,
    ];
}

function wp_send_json_success($data = null, ?int $status_code = null): void
{
    $GLOBALS['mock_json_responses'][] = [
        'success' => true,
        'data' => $data,
        'status' => $status_code ?? 200,
    ];
}

function get_transient(string $key) { return false; }
function set_transient(string $key, $value, int $expiration = 0): bool { return true; }
function delete_transient(string $key): bool { return true; }

function apply_filters(string $tag, $value)
{
    if ($tag === 'git_embed_allowed_domains') {
        return $GLOBALS['mock_allowed_domains'];
    }
    return $value;
}

function is_wp_error($thing): bool { return false; }
function wp_remote_retrieve_response_code(array $response): int { return (int) ($response['code'] ?? 0); }
function wp_remote_retrieve_body(array $response): string { return (string) ($response['body'] ?? ''); }

function wp_safe_remote_get(string $url, array $args = []): array
{
    $GLOBALS['mock_safe_remote_calls'][] = ['url' => $url, 'args' => $args];
    return [
        'code' => 200,
        'body' => json_encode([
            'name' => 'demo',
            'full_name' => 'octocat/demo',
            'description' => 'Demo repo',
            'html_url' => 'https://github.com/octocat/demo',
            'language' => 'PHP',
            'stargazers_count' => 10,
            'forks_count' => 2,
            'open_issues_count' => 0,
            'clone_url' => 'https://github.com/octocat/demo.git',
            'default_branch' => 'main',
            'owner' => [
                'login' => 'octocat',
                'avatar_url' => '',
                'html_url' => 'https://github.com/octocat',
                'type' => 'User',
            ],
        ]),
    ];
}

// Load plugin under test
require_once dirname(__DIR__) . '/git-embed-feicode.php';

// ---- Minimal assertion harness ----
$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label): void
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

$public_dns = static fn(string $host): array => ['93.184.216.34'];
$private_dns = static fn(string $host): array => ['10.0.0.15'];
$imds_dns = static fn(string $host): array => ['169.254.169.254'];
$ali_imds_dns = static fn(string $host): array => ['100.100.100.200'];
$mixed_dns = static fn(string $host): array => ['93.184.216.34', '127.0.0.1'];
$ipv6_linklocal_dns = static fn(string $host): array => ['fe80::1'];
$ipv6_mapped_imds_dns = static fn(string $host): array => ['::ffff:169.254.169.254'];

// 1. Hook registration: nopriv removed, authenticated hook kept
assert_true(!isset($GLOBALS['mock_actions']['wp_ajax_nopriv_git_embed_fetch']), '1. wp_ajax_nopriv_git_embed_fetch hook is removed');
assert_true(isset($GLOBALS['mock_actions']['wp_ajax_git_embed_fetch']), '2. wp_ajax_git_embed_fetch authenticated hook is registered');

// 2. Nonce localization gated by login + edit_posts capability
$plugin = new GitEmbedFeiCode();
$GLOBALS['mock_localized'] = [];
$GLOBALS['mock_logged_in'] = false;
$GLOBALS['mock_caps'] = [];
$plugin->init();
assert_true(empty($GLOBALS['mock_localized']), '3. Anonymous visitor does not receive gitEmbedAjax nonces');

$GLOBALS['mock_localized'] = [];
$GLOBALS['mock_logged_in'] = true;
$GLOBALS['mock_caps'] = ['read']; // subscriber
$plugin->init();
assert_true(empty($GLOBALS['mock_localized']), '4. Subscriber without edit_posts does not receive gitEmbedAjax nonces');

$GLOBALS['mock_localized'] = [];
$GLOBALS['mock_logged_in'] = true;
$GLOBALS['mock_caps'] = ['edit_posts'];
$plugin->init();
assert_true(
    isset($GLOBALS['mock_localized']['git-embed-feicode-editor']['gitEmbedAjax']['nonce']) &&
    $GLOBALS['mock_localized']['git-embed-feicode-editor']['gitEmbedAjax']['cache_nonce'] === '',
    '5. Editor receives fetch nonce but not manage_options cache_nonce'
);

// 3. ajax_fetch_repo & ajax_clear_cache reject unauthenticated and low-privilege users
$GLOBALS['mock_json_responses'] = [];
$GLOBALS['mock_logged_in'] = false;
$GLOBALS['mock_caps'] = [];
$_POST = ['platform' => 'github', 'owner' => 'octocat', 'repo' => 'demo', 'nonce' => 'mock-nonce-git_embed_nonce'];
$plugin->ajax_fetch_repo();
assert_true(
    count($GLOBALS['mock_json_responses']) === 1 &&
    $GLOBALS['mock_json_responses'][0]['success'] === false &&
    $GLOBALS['mock_json_responses'][0]['status'] === 403,
    '6. ajax_fetch_repo rejects unauthenticated request with 403'
);

$GLOBALS['mock_json_responses'] = [];
$GLOBALS['mock_logged_in'] = true;
$GLOBALS['mock_caps'] = ['edit_posts'];
$plugin->ajax_clear_cache();
assert_true(
    count($GLOBALS['mock_json_responses']) === 1 &&
    $GLOBALS['mock_json_responses'][0]['success'] === false &&
    $GLOBALS['mock_json_responses'][0]['status'] === 403,
    '7. ajax_clear_cache rejects non-admin user with 403'
);

// 4. SSRF IP blocklist assertions
assert_true(GitEmbedFeiCode::is_ip_blocked('127.0.0.1'), '8. Blocks IPv4 loopback 127.0.0.1');
assert_true(GitEmbedFeiCode::is_ip_blocked('10.20.30.40'), '9. Blocks RFC1918 10.0.0.0/8');
assert_true(GitEmbedFeiCode::is_ip_blocked('172.16.5.1'), '10. Blocks RFC1918 172.16.0.0/12');
assert_true(GitEmbedFeiCode::is_ip_blocked('192.168.1.1'), '11. Blocks RFC1918 192.168.0.0/16');
assert_true(GitEmbedFeiCode::is_ip_blocked('169.254.169.254'), '12. Blocks AWS/GCP/Azure IMDS 169.254.169.254');
assert_true(GitEmbedFeiCode::is_ip_blocked('100.100.100.200'), '13. Blocks Alibaba Cloud IMDS 100.100.100.200');
assert_true(GitEmbedFeiCode::is_ip_blocked('0.0.0.0'), '14. Blocks 0.0.0.0/8');
assert_true(GitEmbedFeiCode::is_ip_blocked('::1'), '15. Blocks IPv6 loopback ::1');
assert_true(GitEmbedFeiCode::is_ip_blocked('fe80::1'), '16. Blocks IPv6 link-local fe80::1');
assert_true(GitEmbedFeiCode::is_ip_blocked('fc00::1'), '17. Blocks IPv6 ULA fc00::1');
assert_true(GitEmbedFeiCode::is_ip_blocked('::ffff:169.254.169.254'), '18. Blocks IPv4-mapped IPv6 IMDS ::ffff:169.254.169.254');
assert_true(!GitEmbedFeiCode::is_ip_blocked('93.184.216.34'), '19. Allows public IPv4 93.184.216.34');

// 5. Domain & URL validation assertions
assert_true(GitEmbedFeiCode::validate_custom_domain('feicode.com', $public_dns) === 'feicode.com', '20. Allows valid public custom domain feicode.com');
assert_true(GitEmbedFeiCode::validate_custom_domain('https://feicode.com/', $public_dns) === 'feicode.com', '21. Normalizes https://feicode.com/ to feicode.com');
assert_true(GitEmbedFeiCode::validate_custom_domain('http://feicode.com', $public_dns) === null, '22. Rejects plaintext http:// custom domain');
assert_true(GitEmbedFeiCode::validate_custom_domain('169.254.169.254', $public_dns) === null, '23. Rejects raw IP literal customDomain');
assert_true(GitEmbedFeiCode::validate_custom_domain('feicode.com@127.0.0.1', $public_dns) === null, '24. Rejects userinfo injection in customDomain');
assert_true(GitEmbedFeiCode::validate_custom_domain('feicode.com/evil/path', $public_dns) === null, '25. Rejects path injection in customDomain');
assert_true(GitEmbedFeiCode::validate_custom_domain('localhost', $public_dns) === null, '26. Rejects localhost customDomain');
assert_true(GitEmbedFeiCode::validate_custom_domain('evil-internal.example.com', $private_dns) === null, '27. Rejects domain resolving to RFC1918 IP');
assert_true(GitEmbedFeiCode::validate_custom_domain('imds.example.com', $imds_dns) === null, '28. Rejects domain resolving to 169.254.169.254');
assert_true(GitEmbedFeiCode::validate_custom_domain('ali-imds.example.com', $ali_imds_dns) === null, '29. Rejects domain resolving to 100.100.100.200');
assert_true(GitEmbedFeiCode::validate_custom_domain('rebind.example.com', $mixed_dns) === null, '30. Rejects domain with mixed public + loopback DNS records');
assert_true(GitEmbedFeiCode::validate_custom_domain('v6ll.example.com', $ipv6_linklocal_dns) === null, '31. Rejects domain resolving to IPv6 fe80::1');
assert_true(GitEmbedFeiCode::validate_custom_domain('v6imds.example.com', $ipv6_mapped_imds_dns) === null, '32. Rejects domain resolving to ::ffff:169.254.169.254');

// 6. Full URL validator & optional allowlist filter
assert_true(GitEmbedFeiCode::validate_remote_url('https://api.github.com/repos/octocat/demo', $public_dns) !== null, '33. Allows valid HTTPS GitHub API URL');
assert_true(GitEmbedFeiCode::validate_remote_url('http://api.github.com/repos/octocat/demo', $public_dns) === null, '34. Rejects non-HTTPS remote URL');
assert_true(GitEmbedFeiCode::validate_remote_url('https://api.github.com:8443/repos/octocat/demo', $public_dns) === null, '35. Rejects non-443 port in remote URL');

$GLOBALS['mock_allowed_domains'] = ['feicode.com'];
assert_true(GitEmbedFeiCode::validate_custom_domain('feicode.com', $public_dns) === 'feicode.com', '36. Allowlist filter permits listed domain');
assert_true(GitEmbedFeiCode::validate_custom_domain('other.example.com', $public_dns) === null, '37. Allowlist filter blocks unlisted domain');
$GLOBALS['mock_allowed_domains'] = [];

// 7. Verify wp_safe_remote_get is invoked with redirection=0 and timeout<=10
$refMethod = new ReflectionMethod(GitEmbedFeiCode::class, 'safe_remote_get');
$refMethod->setAccessible(true);
$GLOBALS['mock_safe_remote_calls'] = [];
// Use real public DNS-less check? Note safe_remote_get calls validate_remote_url without custom resolver;
// verify via ajax_fetch_repo rejecting SSRF customDomain before any HTTP call
$GLOBALS['mock_json_responses'] = [];
$GLOBALS['mock_logged_in'] = true;
$GLOBALS['mock_caps'] = ['edit_posts'];
$_POST = [
    'platform' => 'forgejo',
    'customDomain' => '169.254.169.254',
    'owner' => 'admin',
    'repo' => 'secret',
    'nonce' => 'mock-nonce-git_embed_nonce',
];
$plugin->ajax_fetch_repo();
assert_true(
    count($GLOBALS['mock_safe_remote_calls']) === 0 &&
    $GLOBALS['mock_json_responses'][0]['success'] === false &&
    $GLOBALS['mock_json_responses'][0]['status'] === 400,
    '38. ajax_fetch_repo blocks IMDS customDomain with 400 and zero outbound HTTP calls'
);

// Runtime invocation assertion: safe_remote_get calls wp_safe_remote_get with redirection=0 and timeout clamped <=10
$GLOBALS['mock_safe_remote_calls'] = [];
$resp = $refMethod->invoke($plugin, 'https://api.github.com/repos/octocat/demo', ['Accept' => 'application/json'], 25, $public_dns);
assert_true(
    is_array($resp) &&
    count($GLOBALS['mock_safe_remote_calls']) === 1 &&
    $GLOBALS['mock_safe_remote_calls'][0]['url'] === 'https://api.github.com/repos/octocat/demo' &&
    ($GLOBALS['mock_safe_remote_calls'][0]['args']['redirection'] ?? -1) === 0 &&
    ($GLOBALS['mock_safe_remote_calls'][0]['args']['timeout'] ?? 99) === 10 &&
    ($GLOBALS['mock_safe_remote_calls'][0]['args']['sslverify'] ?? false) === true,
    '39. safe_remote_get invokes wp_safe_remote_get() with redirection=0, timeout<=10, sslverify=true'
);

// Verify source uses wp_safe_remote_get with redirection => 0 and zero raw wp_remote_get calls
$plugin_src = file_get_contents(dirname(__DIR__) . '/git-embed-feicode.php');
assert_true(
    is_string($plugin_src) &&
    strpos($plugin_src, 'wp_safe_remote_get(') !== false &&
    strpos($plugin_src, '"redirection" => 0') !== false &&
    strpos($plugin_src, 'wp_remote_get(') === false,
    '40. Plugin exclusively uses wp_safe_remote_get() with redirection => 0 and zero wp_remote_get()'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
