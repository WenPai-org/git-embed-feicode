<?php
declare(strict_types=1);

/**
 * Plugin Name: Git Embed for feiCode
 * Description: Embed Git repositories from GitHub/Gitlab/Gitea/Forgejo and Self-hosted Git service with beautiful cards
 * Version: 1.1.0
 * Author: feiCode
 * Author URI: https://feicode.com
 * Text Domain: git-embed-feicode
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined("ABSPATH")) {
    exit();
}

if (!defined("GIT_EMBED_FEICODE_FILE")) {
    define("GIT_EMBED_FEICODE_FILE", __FILE__);
}

require_once __DIR__ . "/includes/trait-security.php";
require_once __DIR__ . "/includes/trait-block.php";
require_once __DIR__ . "/includes/trait-api-client.php";
require_once __DIR__ . "/includes/trait-repo-normalizer.php";
require_once __DIR__ . "/includes/trait-renderer.php";
require_once __DIR__ . "/includes/trait-ajax-cache.php";

class GitEmbedFeiCode
{
    use GitEmbedFeiCode_Security_Trait;
    use GitEmbedFeiCode_Block_Trait;
    use GitEmbedFeiCode_Api_Client_Trait;
    use GitEmbedFeiCode_Repo_Normalizer_Trait;
    use GitEmbedFeiCode_Renderer_Trait;
    use GitEmbedFeiCode_Ajax_Cache_Trait;

    private const PLUGIN_VERSION = "1.1.0";
    private const BLOCK_NAME = "git-embed-feicode/repository";
    private const TEXT_DOMAIN = "git-embed-feicode";

    public function __construct()
    {
        add_action("init", [$this, "init"]);
        add_action("wp_ajax_git_embed_fetch", [$this, "ajax_fetch_repo"]);
        add_action("wp_ajax_git_embed_clear_cache", [
            $this,
            "ajax_clear_cache",
        ]);
        register_deactivation_hook(__FILE__, [$this, "clear_all_cache"]);

        add_action("plugins_loaded", [$this, "load_textdomain"]);
        add_action("wp_enqueue_scripts", [$this, "dashicons_style_front_end"]);
    }

    public function init(): void
    {
        $this->register_block();
    }

    public function load_textdomain(): void
    {
        load_plugin_textdomain(
            self::TEXT_DOMAIN,
            false,
            dirname(plugin_basename(__FILE__)) . "/languages",
        );
    }

    public function dashicons_style_front_end(): void
    {
        wp_enqueue_style('dashicons');
    }

    /**
     * Execute a hardened outbound GET request using wp_safe_remote_get() with redirection disabled.
     *
     * @return array<string, mixed>|null
     */
    private function safe_remote_get(string $url, array $headers = [], int $timeout = 10, ?callable $dns_resolver = null)
    {
        $validated_url = self::validate_remote_url($url, $dns_resolver);
        if ($validated_url === null) {
            $this->log_debug("Blocked remote request by SSRF policy");
            return null;
        }

        $clamped_timeout = max(1, min(10, $timeout));
        $merged_headers = array_merge(
            [
                "User-Agent" => "Git-Embed-FeiCode/" . self::PLUGIN_VERSION,
            ],
            $headers,
        );

        $response = wp_safe_remote_get($validated_url, [
            "timeout" => $clamped_timeout,
            "redirection" => 0,
            "sslverify" => true,
            "headers" => $merged_headers,
        ]);

        if (is_wp_error($response)) {
            $this->log_debug("Remote request failed");
            return null;
        }

        return $response;
    }

    private function log_debug(string $message): void
    {
        if (WP_DEBUG) {
            error_log("Git Embed Debug: {$message}");
        }
    }
}

new GitEmbedFeiCode();
