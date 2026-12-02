<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Frontend HTML card renderer and inline copy/download interaction script.
 */
trait GitEmbedFeiCode_Renderer_Trait
{
    private function render_repository_card(array $repo_data, array $attributes): string
    {
        $show_description = $attributes["showDescription"] ?? true;
        $show_stats = $attributes["showStats"] ?? true;
        $show_language = $attributes["showLanguage"] ?? true;
        $show_actions = $attributes["showActions"] ?? true;
        $show_view_button = $attributes["showViewButton"] ?? true;
        $show_clone_button = $attributes["showCloneButton"] ?? true;
        $show_download_button = $attributes["showDownloadButton"] ?? true;
        $show_issues_button = $attributes["showIssuesButton"] ?? false;
        $show_forks_button = $attributes["showForksButton"] ?? false;
        $show_avatar = $attributes["showAvatar"] ?? true;
        $show_site_info = $attributes["showSiteInfo"] ?? true;
        $avatar_size = $attributes["avatarSize"] ?? "medium";
        $card_style = $attributes["cardStyle"] ?? "default";
        $button_style = $attributes["buttonStyle"] ?? "default";
        $button_size = $attributes["buttonSize"] ?? "medium";
        $alignment = $attributes["alignment"] ?? "none";

        $align_class = $alignment !== "none" ? " align{$alignment}" : "";
        $card_class = $card_style !== "default" ? " git-embed-card-{$card_style}" : "";
        $avatar_class = "git-embed-avatar-{$avatar_size}";
        $button_class = "git-embed-button-{$button_size}";

        $download_info = $repo_data["download_info"] ?? null;
        $display_avatar_url = $this->get_display_avatar_url($repo_data);

        $download_url = '';
        $download_filename = '';
        $download_title = '';

        if ($download_info) {
            $download_url = $download_info["url"];
            $download_filename = $download_info["filename"];
            $download_title = sprintf(
                __("Download %s (%s)", self::TEXT_DOMAIN),
                $download_info["name"],
                $download_info["version"]
            );
        } elseif (!empty($repo_data["archive_url"])) {
            $download_url = $repo_data["archive_url"];
            $download_filename = $repo_data["name"] . ".zip";
            $download_title = __("Download ZIP", self::TEXT_DOMAIN);
        }

        $unique_id = 'git-embed-' . wp_generate_uuid4();

        ob_start();
        ?>
        <div class="wp-block-git-embed-feicode-repository<?php echo esc_attr($align_class); ?>" id="<?php echo esc_attr($unique_id); ?>">
            <div class="git-embed-card<?php echo esc_attr($card_class); ?>">
                <?php if ($show_site_info): ?>
                    <div class="git-embed-site-info platform-<?php echo esc_attr($repo_data["platform"] ?? "github"); ?>">
                        <img src="<?php echo esc_url($repo_data["site_info"]["favicon"]); ?>"
                             alt="<?php echo esc_attr($repo_data["site_info"]["name"]); ?>"
                             class="git-embed-site-favicon"
                             loading="lazy"
                             onerror="this.style.display='none'">
                        <span class="git-embed-site-name">
                            <a href="<?php echo esc_url($repo_data["site_info"]["url"]); ?>"
                               target="_blank" rel="noopener">
                                <?php echo esc_html($repo_data["site_info"]["name"]); ?>
                            </a>
                        </span>
                    </div>
                <?php endif; ?>

                <div class="git-embed-header">
                    <div class="git-embed-title-section">
                        <?php if ($show_avatar && $display_avatar_url): ?>
                            <img src="<?php echo esc_url($display_avatar_url); ?>"
                                 alt="<?php echo esc_attr($repo_data["name"]); ?>"
                                 class="git-embed-avatar <?php echo esc_attr($avatar_class); ?>"
                                 loading="lazy"
                                 title="<?php echo !empty($repo_data["repo_avatar_url"])
                                     ? esc_attr__("Repository Avatar", self::TEXT_DOMAIN)
                                     : esc_attr__("Owner Avatar", self::TEXT_DOMAIN); ?>">
                        <?php endif; ?>

                        <div class="git-embed-title-content">
                            <h3 class="git-embed-title">
                                <span class="dashicons dashicons-embed-generic git-embed-repo-icon"></span>
                                <a href="<?php echo esc_url($repo_data["html_url"]); ?>" target="_blank" rel="noopener">
                                    <?php echo esc_html($repo_data["full_name"]); ?>
                                </a>
                            </h3>

                            <?php if ($show_avatar): ?>
                                <div class="git-embed-owner-info">
                                    <?php if (!empty($repo_data["owner"]["type"])): ?>
                                        <span class="git-embed-owner-type"><?php echo esc_html($repo_data["owner"]["type"]); ?></span>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url($repo_data["owner"]["html_url"]); ?>"
                                       target="_blank" rel="noopener" class="git-embed-owner-link">
                                        @<?php echo esc_html($repo_data["owner"]["login"]); ?>
                                    </a>
                                    <?php if (!empty($repo_data["repo_avatar_url"])): ?>
                                        <span class="git-embed-repo-avatar-badge"
                                              title="<?php echo esc_attr__("Repository has custom avatar", self::TEXT_DOMAIN); ?>">
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="git-embed-meta-section">
                        <?php if ($show_language && $repo_data["language"]): ?>
                            <span class="git-embed-language">
                                <span class="dashicons dashicons-editor-code"></span>
                                <?php echo esc_html($repo_data["language"]); ?>
                            </span>
                        <?php endif; ?>

                        <span class="git-embed-platform-badge platform-<?php echo esc_attr($repo_data["platform"] ?? "github"); ?>">
                            <?php echo esc_html(strtoupper($repo_data["platform"] ?? "github")); ?>
                        </span>
                    </div>
                </div>

                <?php if ($show_description && $repo_data["description"]): ?>
                    <p class="git-embed-description">
                        <span class="dashicons dashicons-editor-quote"></span>
                        <?php echo esc_html($repo_data["description"]); ?>
                    </p>
                <?php endif; ?>

                <?php if ($show_stats): ?>
                    <div class="git-embed-stats">
                        <span class="git-embed-stat">
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="git-embed-stat-label"><?php echo esc_html__("Stars:", self::TEXT_DOMAIN); ?></span>
                            <span class="git-embed-stat-value"><?php echo number_format_i18n($repo_data["stargazers_count"]); ?></span>
                        </span>
                        <span class="git-embed-stat">
                            <span class="dashicons dashicons-share"></span>
                            <span class="git-embed-stat-label"><?php echo esc_html__("Forks:", self::TEXT_DOMAIN); ?></span>
                            <span class="git-embed-stat-value"><?php echo number_format_i18n($repo_data["forks_count"]); ?></span>
                        </span>
                        <span class="git-embed-stat">
                            <span class="dashicons dashicons-editor-help"></span>
                            <span class="git-embed-stat-label"><?php echo esc_html__("Issues:", self::TEXT_DOMAIN); ?></span>
                            <span class="git-embed-stat-value"><?php echo number_format_i18n($repo_data["open_issues_count"]); ?></span>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if ($show_actions && ($show_view_button || $show_clone_button || $show_download_button || $show_issues_button || $show_forks_button)): ?>
                    <div class="git-embed-actions">
                        <?php if ($show_view_button): ?>
                            <a href="<?php echo esc_url($repo_data["html_url"]); ?>"
                               class="git-embed-button git-embed-button-<?php echo esc_attr($button_style); ?> <?php echo esc_attr($button_class); ?>"
                               target="_blank" rel="noopener">
                                <span class="dashicons dashicons-external"></span>
                                <?php echo esc_html__("View Repository", self::TEXT_DOMAIN); ?>
                            </a>
                        <?php endif; ?>

                        <?php if ($show_clone_button): ?>
                            <button type="button"
                                    class="git-embed-button git-embed-button-secondary <?php echo esc_attr($button_class); ?> git-embed-clone-btn"
                                    data-clone-url="<?php echo esc_attr($repo_data["clone_url"]); ?>"
                                    data-container="<?php echo esc_attr($unique_id); ?>"
                                    title="<?php echo esc_attr__("Click to copy clone URL", self::TEXT_DOMAIN); ?>">
                                <span class="dashicons dashicons-admin-page"></span>
                                <?php echo esc_html__("Clone", self::TEXT_DOMAIN); ?>
                            </button>
                        <?php endif; ?>

                        <?php if ($show_download_button && !empty($download_url)): ?>
                            <a href="<?php echo esc_url($download_url); ?>"
                               class="git-embed-button git-embed-button-secondary <?php echo esc_attr($button_class); ?> git-embed-download-btn"
                               data-filename="<?php echo esc_attr($download_filename); ?>"
                               data-container="<?php echo esc_attr($unique_id); ?>"
                               title="<?php echo esc_attr($download_title); ?>">
                                <span class="dashicons dashicons-download"></span>
                                <?php if ($download_info && $download_info["type"] === "release"): ?>
                                    <?php echo esc_html(sprintf(__("Download %s", self::TEXT_DOMAIN), $download_info["version"])); ?>
                                <?php else: ?>
                                    <?php echo esc_html__("Download ZIP", self::TEXT_DOMAIN); ?>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>

                        <?php if ($show_issues_button): ?>
                            <a href="<?php echo esc_url($repo_data["html_url"] . "/issues"); ?>"
                               class="git-embed-button git-embed-button-outline <?php echo esc_attr($button_class); ?>"
                               target="_blank" rel="noopener">
                                <span class="dashicons dashicons-editor-help"></span>
                                <?php echo esc_html(sprintf(__("Issues (%s)", self::TEXT_DOMAIN), number_format_i18n($repo_data["open_issues_count"]))); ?>
                            </a>
                        <?php endif; ?>

                        <?php if ($show_forks_button): ?>
                            <a href="<?php echo esc_url($repo_data["html_url"] . "/forks"); ?>"
                               class="git-embed-button git-embed-button-outline <?php echo esc_attr($button_class); ?>"
                               target="_blank" rel="noopener">
                                <span class="dashicons dashicons-networking"></span>
                                <?php echo esc_html(sprintf(__("Forks (%s)", self::TEXT_DOMAIN), number_format_i18n($repo_data["forks_count"]))); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($show_clone_button || $show_download_button): ?>
            <script type="text/javascript">
            (function() {
                'use strict';

                const containerId = '<?php echo esc_js($unique_id); ?>';
                const container = document.getElementById(containerId);
                if (!container) return;

                const cloneBtn = container.querySelector('.git-embed-clone-btn');
                if (cloneBtn && !cloneBtn.hasAttribute('data-initialized')) {
                    cloneBtn.setAttribute('data-initialized', 'true');
                    cloneBtn.addEventListener('click', function() {
                        const cloneUrl = this.getAttribute('data-clone-url');
                        const originalHtml = this.innerHTML;

                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(cloneUrl).then(() => {
                                this.innerHTML = '<span class="dashicons dashicons-yes"></span><?php echo esc_js(__("Copied!", self::TEXT_DOMAIN)); ?>';
                                setTimeout(() => {
                                    this.innerHTML = originalHtml;
                                }, 2000);
                            }).catch(() => {
                                fallbackCopy(cloneUrl, this, originalHtml);
                            });
                        } else {
                            fallbackCopy(cloneUrl, this, originalHtml);
                        }
                    });
                }

                const downloadBtn = container.querySelector('.git-embed-download-btn');
                if (downloadBtn && !downloadBtn.hasAttribute('data-initialized')) {
                    downloadBtn.setAttribute('data-initialized', 'true');
                    downloadBtn.addEventListener('click', function(e) {
                        const filename = this.getAttribute('data-filename');
                        if (filename) {
                            e.preventDefault();
                            const url = this.href;

                            const a = document.createElement('a');
                            a.href = url;
                            a.download = filename;
                            a.style.display = 'none';
                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                        }
                    });
                }

                function fallbackCopy(text, button, originalHtml) {
                    const textarea = document.createElement('textarea');
                    textarea.value = text;
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';
                    document.body.appendChild(textarea);
                    textarea.select();

                    try {
                        document.execCommand('copy');
                        button.innerHTML = '<span class="dashicons dashicons-yes"></span><?php echo esc_js(__("Copied!", self::TEXT_DOMAIN)); ?>';
                        setTimeout(() => {
                            button.innerHTML = originalHtml;
                        }, 2000);
                    } catch(err) {
                        console.error('Copy failed:', err);
                    }

                    document.body.removeChild(textarea);
                }
            })();
            </script>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
