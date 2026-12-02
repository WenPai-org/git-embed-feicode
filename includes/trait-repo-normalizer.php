<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * Repository metadata normalization, owner type resolution, and archive URL/filename builders.
 */
trait GitEmbedFeiCode_Repo_Normalizer_Trait
{
    private function generate_download_info(
        string $platform,
        array $api_config,
        string $owner,
        string $repo,
        array $repo_data,
        ?array $latest_release
    ): array {
        if ($latest_release && (!isset($latest_release["draft"]) || !$latest_release["draft"])) {
            $tag_name = $latest_release["tag_name"];
            $this->log_debug("Using release {$tag_name} for download");

            return [
                "type" => "release",
                "version" => $tag_name,
                "name" => $latest_release["name"] ?: $tag_name,
                "url" => $this->build_archive_url($platform, $api_config, $owner, $repo, $tag_name, true),
                "filename" => $this->generate_filename($repo_data["name"], $tag_name, true)
            ];
        }

        $default_branch = $repo_data["default_branch"] ?: $this->detect_default_branch($api_config, $owner, $repo, $platform);
        $this->log_debug("Using branch '{$default_branch}' for download");

        return [
            "type" => "branch",
            "version" => $default_branch,
            "name" => __("Latest Code", self::TEXT_DOMAIN),
            "url" => $this->build_archive_url($platform, $api_config, $owner, $repo, $default_branch, false),
            "filename" => $this->generate_filename($repo_data["name"], $default_branch, false)
        ];
    }

    private function build_archive_url(
        string $platform,
        array $api_config,
        string $owner,
        string $repo,
        string $ref,
        bool $is_release
    ): string {
        $base_url = $api_config["base_url"];
        $api_url = $api_config["api_url"];

        switch ($platform) {
            case "github":
                $prefix = $is_release ? "refs/tags" : "refs/heads";
                return "https://github.com/{$owner}/{$repo}/archive/{$prefix}/{$ref}.zip";

            case "gitlab":
                return "{$base_url}/{$owner}/{$repo}/-/archive/{$ref}/{$repo}-{$ref}.zip";

            case "gitea":
            case "forgejo":
            case "custom":
                return "{$api_url}/repos/{$owner}/{$repo}/archive/{$ref}.zip";

            default:
                return "";
        }
    }

    private function generate_filename(string $repo_name, string $ref, bool $is_release): string
    {
        $safe_repo = preg_replace('/[^a-zA-Z0-9\-_.]/', '-', $repo_name);

        $clean_ref = $ref;
        if (strpos($ref, 'refs/heads/') === 0) {
            $clean_ref = substr($ref, 11);
        } elseif (strpos($ref, 'refs/tags/') === 0) {
            $clean_ref = substr($ref, 10);
        }

        $safe_ref = preg_replace('/[^a-zA-Z0-9\-_.]/', '-', $clean_ref);

        if ($is_release) {
            $safe_ref = preg_replace('/^v/', '', $safe_ref);
        }

        return "{$safe_repo}-{$safe_ref}.zip";
    }

    private function normalize_repository_data(array $data, string $platform, array $api_config): array
    {
        $base_url = $api_config["base_url"];

        if ($platform === "gitlab") {
            return [
                "name" => $data["name"],
                "full_name" => $data["path_with_namespace"] ?? ($data["namespace"]["name"] . "/" . $data["name"]),
                "description" => $data["description"],
                "html_url" => $data["web_url"],
                "language" => $data["language"] ?? null,
                "stargazers_count" => $data["star_count"] ?? 0,
                "forks_count" => $data["forks_count"] ?? 0,
                "open_issues_count" => $data["open_issues_count"] ?? 0,
                "clone_url" => $data["http_url_to_repo"],
                "default_branch" => $data["default_branch"] ?? null,
                "repo_avatar_url" => $data["avatar_url"] ?? null,
                "owner" => [
                    "login" => $data["namespace"]["name"] ?? $data["owner"]["username"],
                    "avatar_url" => $data["namespace"]["avatar_url"] ?? $data["owner"]["avatar_url"],
                    "html_url" => $base_url . "/" . ($data["namespace"]["name"] ?? $data["owner"]["username"]),
                    "type" => $this->normalize_owner_type($data["namespace"]["kind"] ?? ($data["owner"]["type"] ?? "user")),
                ],
                "site_info" => $api_config["site_info"],
                "platform" => $platform,
            ];
        }

        return [
            "name" => $data["name"],
            "full_name" => $data["full_name"] ?? ($data["owner"]["login"] . "/" . $data["name"]),
            "description" => $data["description"],
            "html_url" => $data["html_url"],
            "language" => $data["language"],
            "stargazers_count" => $data["stargazers_count"] ?? ($data["stars_count"] ?? 0),
            "forks_count" => $data["forks_count"] ?? ($data["forks"] ?? 0),
            "open_issues_count" => $data["open_issues_count"] ?? ($data["open_issues"] ?? 0),
            "clone_url" => $data["clone_url"],
            "default_branch" => $data["default_branch"] ?? null,
            "repo_avatar_url" => $data["avatar_url"] ?? null,
            "owner" => [
                "login" => $data["owner"]["login"],
                "avatar_url" => $data["owner"]["avatar_url"],
                "html_url" => $data["owner"]["html_url"] ?? ($base_url . "/" . $data["owner"]["login"]),
                "type" => $this->normalize_owner_type($this->detect_owner_type($data["owner"], $platform)),
            ],
            "site_info" => $api_config["site_info"],
            "platform" => $platform,
        ];
    }

    private function normalize_owner_type(string $type): string
    {
        $type = strtolower(trim($type));
        switch ($type) {
            case "organization":
            case "org":
            case "group":
            case "team":
                return __("Organization", self::TEXT_DOMAIN);
            case "user":
            case "individual":
            case "person":
            default:
                return __("User", self::TEXT_DOMAIN);
        }
    }

    private function detect_owner_type(array $owner_data, string $platform = ""): string
    {
        // 如果有明确的 type 字段，直接使用
        if (isset($owner_data["type"]) && !empty($owner_data["type"])) {
            return $owner_data["type"];
        }

        // 对于 Gitea/Forgejo 等平台，默认显示为组织
        if (in_array($platform, ["gitea", "forgejo", "custom"])) {
            return "organization";
        }

        // 默认为用户
        return "user";
    }

    private function get_display_avatar_url(array $repo_data): string
    {
        if (!empty($repo_data["repo_avatar_url"])) {
            return $repo_data["repo_avatar_url"];
        }

        if (!empty($repo_data["owner"]["avatar_url"])) {
            return $repo_data["owner"]["avatar_url"];
        }

        return "";
    }
}
