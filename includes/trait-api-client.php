<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Git platform API configuration and remote repository/release/branch fetching.
 */
trait GitEmbedFeiCode_Api_Client_Trait
{
    private function fetch_repository_data(
        string $platform,
        string $owner,
        string $repo,
        string $custom_domain = "",
        string $custom_site_name = "",
    ): ?array {
        if (!self::is_valid_repo_segment($owner) || !self::is_valid_repo_segment($repo)) {
            return null;
        }

        $cache_key = "git_embed_{$platform}_{$owner}_{$repo}" .
            ($custom_domain ? "_{$custom_domain}" : "") .
            ($custom_site_name ? "_{$custom_site_name}" : "");

        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        $api_config = $this->get_api_config($platform, $custom_domain, $custom_site_name);
        if (!$api_config) {
            $this->log_debug("Failed to get API config for platform: {$platform}");
            return null;
        }

        $repo_data = $this->fetch_repository_info($api_config, $owner, $repo, $platform);
        if (!$repo_data) {
            return null;
        }

        $latest_release = $this->fetch_latest_release($api_config, $owner, $repo, $platform);

        $repo_data["download_info"] = $this->generate_download_info(
            $platform,
            $api_config,
            $owner,
            $repo,
            $repo_data,
            $latest_release
        );

        $repo_data["archive_url"] = $repo_data["download_info"]["url"];

        $this->log_debug("Platform: {$platform}");
        $this->log_debug("API URL: " . $api_config["api_url"]);
        $this->log_debug("Base URL: " . $api_config["base_url"]);
        $this->log_debug("Final download URL: " . $repo_data["archive_url"]);
        $this->log_debug("Download filename: " . $repo_data["download_info"]["filename"]);

        set_transient($cache_key, $repo_data, DAY_IN_SECONDS);

        if (!empty($repo_data["repo_avatar_url"])) {
            $this->cache_avatar($repo_data["repo_avatar_url"]);
        } elseif (!empty($repo_data["owner"]["avatar_url"])) {
            $this->cache_avatar($repo_data["owner"]["avatar_url"]);
        }

        return $repo_data;
    }

    private function fetch_repository_info(array $api_config, string $owner, string $repo, string $platform): ?array
    {
        $url = $api_config["api_url"] . "/repos/{$owner}/{$repo}";

        $this->log_debug("Fetching repo info");

        $response = $this->safe_remote_get($url, [
            "Accept" => "application/json",
        ], 10);

        if ($response === null) {
            return null;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            $this->log_debug("HTTP {$response_code} error");
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!$data) {
            $this->log_debug("Failed to parse JSON response");
            return null;
        }

        return $this->normalize_repository_data($data, $platform, $api_config);
    }

    private function fetch_latest_release(array $api_config, string $owner, string $repo, string $platform): ?array
    {
        if ($platform === "gitlab") {
            $releases_url = $api_config["api_url"] . "/projects/" . urlencode("{$owner}/{$repo}") . "/releases";
        } else {
            $releases_url = $api_config["api_url"] . "/repos/{$owner}/{$repo}/releases/latest";
        }

        $this->log_debug("Fetching latest release");

        $response = $this->safe_remote_get($releases_url, [
            "Accept" => "application/json",
        ], 10);

        if ($response === null) {
            return null;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code === 404) {
            $this->log_debug("No releases found (404)");
            return null;
        }

        if ($response_code !== 200) {
            $this->log_debug("Release API returned {$response_code}");
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!$data) {
            return null;
        }

        if ($platform === "gitlab") {
            if (is_array($data) && !empty($data)) {
                $latest = $data[0];
                return [
                    "tag_name" => $latest["tag_name"],
                    "name" => $latest["name"] ?: $latest["tag_name"],
                ];
            }
            return null;
        }

        if (isset($data["tag_name"])) {
            return [
                "tag_name" => $data["tag_name"],
                "name" => $data["name"] ?: $data["tag_name"],
                "draft" => $data["draft"] ?? false,
            ];
        }

        return null;
    }

    private function detect_default_branch(array $api_config, string $owner, string $repo, string $platform): string
    {
        $branches_url = $api_config["api_url"] . "/repos/{$owner}/{$repo}/branches";

        $response = $this->safe_remote_get($branches_url, [
            "Accept" => "application/json",
        ], 10);

        if ($response !== null && wp_remote_retrieve_response_code($response) === 200) {
            $branches = json_decode(wp_remote_retrieve_body($response), true);
            if (is_array($branches) && !empty($branches)) {
                foreach ($branches as $branch) {
                    if (isset($branch["name"]) && in_array($branch["name"], ["main", "master"])) {
                        return $branch["name"];
                    }
                }
                if (isset($branches[0]["name"])) {
                    return $branches[0]["name"];
                }
            }
        }

        return "main";
    }

    private function get_api_config(
        string $platform,
        string $custom_domain = "",
        string $custom_site_name = "",
    ): ?array {
        switch ($platform) {
            case "github":
                return [
                    "api_url" => "https://api.github.com",
                    "base_url" => "https://github.com",
                    "site_info" => [
                        "name" => "GitHub",
                        "url" => "https://github.com",
                        "favicon" => "https://cn.cravatar.com/favicon/api/index.php?url=github.com",
                        "color" => "#24292f",
                    ],
                ];

            case "gitea":
                if (empty($custom_domain)) {
                    return null;
                }
                $domain = self::validate_custom_domain($custom_domain);
                if ($domain === null) {
                    return null;
                }
                $site_name = $custom_site_name ?: $this->get_site_name($domain, "Gitea");
                return [
                    "api_url" => "https://{$domain}/api/v1",
                    "base_url" => "https://{$domain}",
                    "site_info" => [
                        "name" => $site_name,
                        "url" => "https://{$domain}",
                        "favicon" => "https://cn.cravatar.com/favicon/api/index.php?url={$domain}",
                        "color" => "#609926",
                    ],
                ];

            case "forgejo":
                if (empty($custom_domain)) {
                    return null;
                }
                $domain = self::validate_custom_domain($custom_domain);
                if ($domain === null) {
                    return null;
                }
                $site_name = $custom_site_name ?: $this->get_site_name($domain, "Forgejo");
                return [
                    "api_url" => "https://{$domain}/api/v1",
                    "base_url" => "https://{$domain}",
                    "site_info" => [
                        "name" => $site_name,
                        "url" => "https://{$domain}",
                        "favicon" => "https://cn.cravatar.com/favicon/api/index.php?url={$domain}",
                        "color" => "#fb923c",
                    ],
                ];

            case "gitlab":
                if (empty($custom_domain)) {
                    return null;
                }
                $domain = self::validate_custom_domain($custom_domain);
                if ($domain === null) {
                    return null;
                }
                $site_name = $custom_site_name ?: $this->get_site_name($domain, "GitLab");
                return [
                    "api_url" => "https://{$domain}/api/v4",
                    "base_url" => "https://{$domain}",
                    "site_info" => [
                        "name" => $site_name,
                        "url" => "https://{$domain}",
                        "favicon" => "https://cn.cravatar.com/favicon/api/index.php?url={$domain}",
                        "color" => "#fc6d26",
                    ],
                ];

            case "custom":
                if (empty($custom_domain)) {
                    return null;
                }
                $domain = self::validate_custom_domain($custom_domain);
                if ($domain === null) {
                    return null;
                }
                $site_name = $custom_site_name ?: $this->get_site_name($domain, __("Git Service", self::TEXT_DOMAIN));
                return [
                    "api_url" => "https://{$domain}/api/v1",
                    "base_url" => "https://{$domain}",
                    "site_info" => [
                        "name" => $site_name,
                        "url" => "https://{$domain}",
                        "favicon" => "https://cn.cravatar.com/favicon/api/index.php?url={$domain}",
                        "color" => "#6366f1",
                    ],
                ];

            default:
                return null;
        }
    }

    private function get_site_name(string $domain, string $fallback): string
    {
        $cache_key = "git_embed_site_name_" . md5($domain);
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            return $cached;
        }

        $response = $this->safe_remote_get("https://{$domain}", [], 10);

        if (
            $response !== null &&
            wp_remote_retrieve_response_code($response) === 200
        ) {
            $body = wp_remote_retrieve_body($response);
            if (preg_match("/<title[^>]*>([^<]+)<\/title>/i", $body, $matches)) {
                $title = trim(html_entity_decode($matches[1], ENT_QUOTES, "UTF-8"));
                if (!empty($title) && strlen($title) < 100) {
                    set_transient($cache_key, $title, DAY_IN_SECONDS);
                    return $title;
                }
            }
        }

        set_transient($cache_key, $fallback, HOUR_IN_SECONDS);
        return $fallback;
    }
}
