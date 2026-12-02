<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Gutenberg block registration, asset enqueuing, and server-side block rendering.
 */
trait GitEmbedFeiCode_Block_Trait
{
    private function register_block(): void
    {
        register_block_type(self::BLOCK_NAME, [
            "editor_script" => "git-embed-feicode-editor",
            "editor_style" => "git-embed-feicode-style",
            "style" => "git-embed-feicode-style",
            "render_callback" => [$this, "render_block"],
            "attributes" => [
                "platform" => [
                    "type" => "string",
                    "default" => "github",
                ],
                "customDomain" => [
                    "type" => "string",
                    "default" => "",
                ],
                "customSiteName" => [
                    "type" => "string",
                    "default" => "",
                ],
                "owner" => [
                    "type" => "string",
                    "default" => "",
                ],
                "repo" => [
                    "type" => "string",
                    "default" => "",
                ],
                "showDescription" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showStats" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showLanguage" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showActions" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showViewButton" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showCloneButton" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showDownloadButton" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "cardStyle" => [
                    "type" => "string",
                    "default" => "default",
                ],
                "buttonStyle" => [
                    "type" => "string",
                    "default" => "default",
                ],
                "buttonSize" => [
                    "type" => "string",
                    "default" => "medium",
                ],
                "showIssuesButton" => [
                    "type" => "boolean",
                    "default" => false,
                ],
                "showForksButton" => [
                    "type" => "boolean",
                    "default" => false,
                ],
                "showAvatar" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "showSiteInfo" => [
                    "type" => "boolean",
                    "default" => true,
                ],
                "avatarSize" => [
                    "type" => "string",
                    "default" => "medium",
                ],
                "alignment" => [
                    "type" => "string",
                    "default" => "none",
                ],
            ],
        ]);

        wp_register_script(
            "git-embed-feicode-editor-preview",
            plugin_dir_url(GIT_EMBED_FEICODE_FILE) . "assets/block-parts/preview.js",
            ["wp-element", "wp-components", "wp-i18n"],
            self::PLUGIN_VERSION,
        );

        wp_register_script(
            "git-embed-feicode-editor-inspector",
            plugin_dir_url(GIT_EMBED_FEICODE_FILE) . "assets/block-parts/inspector.js",
            ["wp-element", "wp-block-editor", "wp-components", "wp-i18n"],
            self::PLUGIN_VERSION,
        );

        wp_register_script(
            "git-embed-feicode-editor",
            plugin_dir_url(GIT_EMBED_FEICODE_FILE) . "assets/block.js",
            [
                "wp-blocks",
                "wp-element",
                "wp-editor",
                "wp-components",
                "wp-i18n",
                "git-embed-feicode-editor-preview",
                "git-embed-feicode-editor-inspector",
            ],
            self::PLUGIN_VERSION,
        );

        wp_register_style(
            "git-embed-feicode-style",
            plugin_dir_url(GIT_EMBED_FEICODE_FILE) . "assets/style.css",
            [],
            self::PLUGIN_VERSION,
        );

        foreach (
            [
                "git-embed-feicode-editor-preview",
                "git-embed-feicode-editor-inspector",
                "git-embed-feicode-editor",
            ]
            as $script_handle
        ) {
            wp_set_script_translations(
                $script_handle,
                self::TEXT_DOMAIN,
                plugin_dir_path(GIT_EMBED_FEICODE_FILE) . "languages",
            );
        }

        if (is_user_logged_in() && current_user_can("edit_posts")) {
            wp_localize_script("git-embed-feicode-editor", "gitEmbedAjax", [
                "url" => admin_url("admin-ajax.php"),
                "nonce" => wp_create_nonce("git_embed_nonce"),
                "cache_nonce" => current_user_can("manage_options")
                    ? wp_create_nonce("git_embed_cache_nonce")
                    : "",
            ]);
        }
    }

    public function render_block(array $attributes): string
    {
        $owner = sanitize_text_field($attributes["owner"] ?? "");
        $repo = sanitize_text_field($attributes["repo"] ?? "");
        $platform = sanitize_text_field($attributes["platform"] ?? "github");
        $custom_domain = sanitize_text_field($attributes["customDomain"] ?? "");
        $custom_site_name = sanitize_text_field(
            $attributes["customSiteName"] ?? "",
        );

        if (empty($owner) || empty($repo)) {
            return '<div class="git-embed-error">' .
                esc_html__(
                    "Repository information required",
                    self::TEXT_DOMAIN,
                ) .
                "</div>";
        }

        if (
            in_array($platform, ["gitea", "forgejo", "gitlab", "custom"]) &&
            empty($custom_domain)
        ) {
            return '<div class="git-embed-error">' .
                esc_html(
                    sprintf(
                        __("Custom domain required for %s", self::TEXT_DOMAIN),
                        ucfirst($platform),
                    ),
                ) .
                "</div>";
        }

        $repo_data = $this->fetch_repository_data(
            $platform,
            $owner,
            $repo,
            $custom_domain,
            $custom_site_name,
        );

        if (!$repo_data) {
            return '<div class="git-embed-error">' .
                esc_html__(
                    "Failed to fetch repository data",
                    self::TEXT_DOMAIN,
                ) .
                "</div>";
        }

        return $this->render_repository_card($repo_data, $attributes);
    }
}
