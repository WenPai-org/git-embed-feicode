<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Authenticated AJAX handlers and transient/avatar cache management.
 */
trait GitEmbedFeiCode_Ajax_Cache_Trait
{
    public function ajax_fetch_repo(): void
    {
        if (!is_user_logged_in() || !current_user_can("edit_posts")) {
            wp_send_json_error(__("Insufficient permissions", self::TEXT_DOMAIN), 403);
            return;
        }

        check_ajax_referer("git_embed_nonce", "nonce");

        $platform = sanitize_text_field($_POST["platform"] ?? "");
        $custom_domain = sanitize_text_field($_POST["customDomain"] ?? "");
        $custom_site_name = sanitize_text_field($_POST["customSiteName"] ?? "");
        $owner = sanitize_text_field($_POST["owner"] ?? "");
        $repo = sanitize_text_field($_POST["repo"] ?? "");

        if (empty($owner) || empty($repo)) {
            wp_send_json_error(__("Please enter repository owner and name", self::TEXT_DOMAIN), 400);
            return;
        }

        if (!self::is_valid_repo_segment($owner) || !self::is_valid_repo_segment($repo)) {
            wp_send_json_error(__("Invalid repository identifier", self::TEXT_DOMAIN), 400);
            return;
        }

        if (in_array($platform, ["gitea", "forgejo", "gitlab", "custom"], true)) {
            if (empty($custom_domain)) {
                wp_send_json_error(sprintf(__("Please enter custom domain for %s", self::TEXT_DOMAIN), ucfirst($platform)), 400);
                return;
            }
            if (self::validate_custom_domain($custom_domain) === null) {
                wp_send_json_error(__("Invalid or disallowed custom domain", self::TEXT_DOMAIN), 400);
                return;
            }
        }

        $repo_data = $this->fetch_repository_data($platform, $owner, $repo, $custom_domain, $custom_site_name);

        if (!$repo_data) {
            wp_send_json_error(__("Failed to fetch repository", self::TEXT_DOMAIN), 502);
            return;
        }

        wp_send_json_success($repo_data);
    }

    public function ajax_clear_cache(): void
    {
        if (!is_user_logged_in() || !current_user_can("manage_options")) {
            wp_send_json_error(__("Insufficient permissions", self::TEXT_DOMAIN), 403);
            return;
        }

        check_ajax_referer("git_embed_cache_nonce", "nonce");

        $platform = sanitize_text_field($_POST["platform"] ?? "");
        $custom_domain = sanitize_text_field($_POST["customDomain"] ?? "");
        $custom_site_name = sanitize_text_field($_POST["customSiteName"] ?? "");
        $owner = sanitize_text_field($_POST["owner"] ?? "");
        $repo = sanitize_text_field($_POST["repo"] ?? "");

        if (empty($owner) || empty($repo)) {
            wp_send_json_error(__("Repository information required", self::TEXT_DOMAIN));
        }

        $this->clear_repository_cache($platform, $owner, $repo, $custom_domain, $custom_site_name);

        wp_send_json_success(__("Cache cleared successfully", self::TEXT_DOMAIN));
    }

    private function cache_avatar(string $avatar_url): void
    {
        if (empty($avatar_url)) {
            return;
        }

        $cache_key = "git_embed_avatar_" . md5($avatar_url);

        if (get_transient($cache_key) !== false) {
            return;
        }

        $response = $this->safe_remote_get($avatar_url, [], 10);

        if (
            $response !== null &&
            wp_remote_retrieve_response_code($response) === 200
        ) {
            set_transient($cache_key, true, WEEK_IN_SECONDS);
        }
    }

    private function clear_repository_cache(
        string $platform,
        string $owner,
        string $repo,
        string $custom_domain = "",
        string $custom_site_name = "",
    ): void {
        $cache_key = "git_embed_{$platform}_{$owner}_{$repo}" .
            ($custom_domain ? "_{$custom_domain}" : "") .
            ($custom_site_name ? "_{$custom_site_name}" : "");
        delete_transient($cache_key);

        if ($custom_domain) {
            $site_cache_key = "git_embed_site_name_" . md5($custom_domain);
            delete_transient($site_cache_key);
        }

        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like("_transient_git_embed_avatar_") . "%",
            ),
        );
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like("_transient_timeout_git_embed_avatar_") . "%",
            ),
        );
    }

    public function clear_all_cache(): void
    {
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like("_transient_git_embed_") . "%",
            ),
        );
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like("_transient_timeout_git_embed_") . "%",
            ),
        );
    }
}
