<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Versioned Android APK release catalog backed by GitHub Releases (`shamimwhois/shamim`)
 * with cached lookup, graceful offline fallback, download tracking, and strict
 * open-redirect URL validation.
 */
class MobileReleaseService
{
    private const string DEFAULT_GITHUB_REPO = 'shamimwhois/shamim';

    private const string FALLBACK_VERSION = '4.3.0';

    private const string CACHE_KEY = 'mobile.android.github_releases.v1';

    public function __construct(
        private readonly SiteSettings $settings,
    ) {}

    public function githubRepo(): string
    {
        $configured = trim($this->settings->get('mobile.github_repo', self::DEFAULT_GITHUB_REPO));

        return preg_match('/^[A-Za-z0-9._-]+\/[A-Za-z0-9._-]+$/', $configured) === 1
            ? $configured
            : self::DEFAULT_GITHUB_REPO;
    }

    public function githubReleasesPageUrl(): string
    {
        return "https://github.com/{$this->githubRepo()}/releases";
    }

    /**
     * Return the latest Android APK release along with version history for the Website Download Center
     * and native mobile version check endpoint.
     *
     * @return array{
     *     repo: string,
     *     github_releases_url: string,
     *     site_download_count: int,
     *     latest: array{
     *         tag: string,
     *         version: string,
     *         title: string,
     *         apk_name: string,
     *         apk_download_url: string,
     *         direct_download_url: string,
     *         github_release_url: string,
     *         size_bytes: int,
     *         size_label: string,
     *         sha256: string|null,
     *         min_android: string,
     *         published_at: string|null,
     *         release_notes: string,
     *         github_download_count: int,
     *         has_apk: bool
     *     },
     *     versions: list<array{
     *         tag: string,
     *         version: string,
     *         title: string,
     *         apk_name: string,
     *         apk_download_url: string,
     *         direct_download_url: string,
     *         github_release_url: string,
     *         size_bytes: int,
     *         size_label: string,
     *         sha256: string|null,
     *         min_android: string,
     *         published_at: string|null,
     *         release_notes: string,
     *         github_download_count: int,
     *         has_apk: bool
     *     }>
     * }
     */
    public function catalog(): array
    {
        $repo = $this->githubRepo();
        /** @var list<array{
         *     tag: string,
         *     version: string,
         *     title: string,
         *     apk_name: string,
         *     apk_download_url: string,
         *     direct_download_url: string,
         *     github_release_url: string,
         *     size_bytes: int,
         *     size_label: string,
         *     sha256: string|null,
         *     min_android: string,
         *     published_at: string|null,
         *     release_notes: string,
         *     github_download_count: int,
         *     has_apk: bool
         * }> $versions */
        $versions = Cache::remember(self::CACHE_KEY.'.'.$repo, now()->addMinutes(15), function () use ($repo): array {
            return $this->fetchGitHubReleases($repo);
        });

        if ($versions === []) {
            $versions = [$this->fallbackRelease($repo)];
        }

        $siteDownloads = max(0, (int) $this->settings->get('mobile.android_download_count', '0'));

        return [
            'repo' => $repo,
            'github_releases_url' => $this->githubReleasesPageUrl(),
            'site_download_count' => $siteDownloads,
            'latest' => $versions[0],
            'versions' => $versions,
        ];
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY.'.'.$this->githubRepo());
    }

    /**
     * Resolve a strictly validated HTTPS GitHub release APK download URL (preventing open redirects)
     * and increment the site download counter.
     */
    public function resolveVerifiedDownloadTarget(?string $requestedVersion = null): string
    {
        $repo = $this->githubRepo();
        $catalog = $this->catalog();

        $selected = $catalog['latest'];
        $cleanVersion = trim((string) $requestedVersion);
        if ($cleanVersion !== '') {
            $needle = ltrim(strtolower($cleanVersion), 'v');
            foreach ($catalog['versions'] as $item) {
                if (
                    strtolower($item['tag']) === strtolower($cleanVersion)
                    || ltrim(strtolower($item['version']), 'v') === $needle
                ) {
                    $selected = $item;
                    break;
                }
            }
        }

        $target = $selected['apk_download_url'];
        $expectedPrefix = "https://github.com/{$repo}/releases/download/";

        if (! str_starts_with($target, $expectedPrefix) || ! str_ends_with(strtolower($target), '.apk')) {
            return $this->githubReleasesPageUrl();
        }

        $nextCount = max(0, (int) $this->settings->get('mobile.android_download_count', '0')) + 1;
        $this->settings->set('mobile.android_download_count', (string) $nextCount, 'mobile');

        return $target;
    }

    /**
     * @return list<array{
     *     tag: string,
     *     version: string,
     *     title: string,
     *     apk_name: string,
     *     apk_download_url: string,
     *     direct_download_url: string,
     *     github_release_url: string,
     *     size_bytes: int,
     *     size_label: string,
     *     sha256: string|null,
     *     min_android: string,
     *     published_at: string|null,
     *     release_notes: string,
     *     github_download_count: int,
     *     has_apk: bool
     * }>
     */
    private function fetchGitHubReleases(string $repo): array
    {
        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'DevFolio-MobileReleaseSync/4.1',
                ])
                ->get("https://api.github.com/repos/{$repo}/releases", [
                    'per_page' => 12,
                ]);

            if (! $response->successful()) {
                return [];
            }

            $rows = $response->json();
            if (! is_array($rows)) {
                return [];
            }

            $expectedPrefix = "https://github.com/{$repo}/releases/download/";
            $parsed = [];

            foreach ($rows as $row) {
                if (! is_array($row) || ! empty($row['draft'])) {
                    continue;
                }

                $tag = trim((string) ($row['tag_name'] ?? ''));
                if ($tag === '') {
                    continue;
                }

                $assets = is_array($row['assets'] ?? null) ? $row['assets'] : [];
                $apkAsset = null;
                foreach ($assets as $asset) {
                    if (! is_array($asset)) {
                        continue;
                    }
                    $name = trim((string) ($asset['name'] ?? ''));
                    $url = trim((string) ($asset['browser_download_url'] ?? ''));
                    if (
                        str_ends_with(strtolower($name), '.apk')
                        && str_starts_with($url, $expectedPrefix)
                    ) {
                        $apkAsset = $asset;
                        break;
                    }
                }

                if ($apkAsset === null) {
                    continue;
                }

                $apkName = trim((string) ($apkAsset['name'] ?? "shamim-mobile-{$tag}.apk"));
                $apkUrl = trim((string) ($apkAsset['browser_download_url'] ?? ''));
                $sizeBytes = max(0, (int) ($apkAsset['size'] ?? 0));
                $body = trim((string) ($row['body'] ?? ''));
                $sha256 = $this->extractSha256($body);
                $version = ltrim($tag, 'vV');

                $parsed[] = [
                    'tag' => $tag,
                    'version' => $version,
                    'title' => trim((string) ($row['name'] ?? "Shamim Mobile {$tag}")) ?: "Shamim Mobile {$tag}",
                    'apk_name' => $apkName,
                    'apk_download_url' => $apkUrl,
                    'direct_download_url' => '/download/android?version='.rawurlencode($tag),
                    'github_release_url' => trim((string) ($row['html_url'] ?? "https://github.com/{$repo}/releases/tag/{$tag}")),
                    'size_bytes' => $sizeBytes,
                    'size_label' => $this->formatBytes($sizeBytes),
                    'sha256' => $sha256,
                    'min_android' => 'Android 8.0+ (API 26)',
                    'published_at' => isset($row['published_at']) && is_string($row['published_at']) ? $row['published_at'] : null,
                    'release_notes' => $body !== '' ? mb_substr($body, 0, 2000) : 'Signed native Android APK release with AI Brain, verified client reviews, marketplace checkout, and dark/light themes.',
                    'github_download_count' => max(0, (int) ($apkAsset['download_count'] ?? 0)),
                    'has_apk' => true,
                ];
            }

            return $parsed;
        } catch (Throwable $e) {
            Log::warning('GitHub mobile releases fetch skipped; using fallback metadata.', [
                'repo' => $repo,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return array{
     *     tag: string,
     *     version: string,
     *     title: string,
     *     apk_name: string,
     *     apk_download_url: string,
     *     direct_download_url: string,
     *     github_release_url: string,
     *     size_bytes: int,
     *     size_label: string,
     *     sha256: string|null,
     *     min_android: string,
     *     published_at: string|null,
     *     release_notes: string,
     *     github_download_count: int,
     *     has_apk: bool
     * }
     */
    private function fallbackRelease(string $repo): array
    {
        $version = trim($this->settings->get('mobile.latest_version', self::FALLBACK_VERSION)) ?: self::FALLBACK_VERSION;
        $tag = str_starts_with(strtolower($version), 'v') ? $version : "v{$version}";
        $cleanVersion = ltrim($tag, 'vV');
        $apkName = "shamim-mobile-{$tag}.apk";

        return [
            'tag' => $tag,
            'version' => $cleanVersion,
            'title' => "Shamim Mobile {$tag}",
            'apk_name' => $apkName,
            'apk_download_url' => "https://github.com/{$repo}/releases/download/{$tag}/{$apkName}",
            'direct_download_url' => '/download/android?version='.rawurlencode($tag),
            'github_release_url' => "https://github.com/{$repo}/releases/tag/{$tag}",
            'size_bytes' => 0,
            'size_label' => '~1.9 MB',
            'sha256' => $this->settings->get('mobile.latest_sha256') ?: null,
            'min_android' => 'Android 8.0+ (API 26)',
            'published_at' => null,
            'release_notes' => 'Native Kotlin + Jetpack Compose Android app featuring auth-aware AI Brain & live Telegram support, multi-role hiring, verified client reviews, marketplace checkout, Account sidebar drawer, and 6 accent themes in Dark & Light modes.',
            'github_download_count' => 0,
            'has_apk' => true,
        ];
    }

    private function extractSha256(string $body): ?string
    {
        if (preg_match('/\b([a-f0-9]{64})\b/i', $body, $matches) === 1) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '~1.9 MB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }

        return max(1, (int) round($bytes / 1024)).' KB';
    }
}
