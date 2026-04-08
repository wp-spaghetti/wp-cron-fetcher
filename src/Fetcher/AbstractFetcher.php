<?php

declare(strict_types=1);

/*
 * This file is part of the WP Cron Fetcher WordPress plugin.
 *
 * (ɔ) Frugan <dev@frugan.it>
 *
 * This source file is subject to the GNU GPLv3 or later license that is bundled
 * with this source code in the file LICENSE.
 */

namespace WpSpaghetti\WPCF\Fetcher;

use WpSpaghetti\WPCF\Contract\FetcherInterface;
use WpSpaghetti\WPCF\Deps\Psr\Log\LoggerInterface;
use WpSpaghetti\WpEnv\Environment;

abstract class AbstractFetcher implements FetcherInterface
{
    public function __construct(protected ?LoggerInterface $logger = null) {}

    // ── FetcherInterface defaults ────────────────────────────────

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    public function getLogger(): ?LoggerInterface
    {
        return $this->logger;
    }

    public function getSchedule(): string
    {
        return 'daily';
    }

    public function getShortcodes(): array
    {
        return [];
    }

    public function getPurgePaths(): array
    {
        return [home_url('/')];
    }

    // ── HTTP helpers ─────────────────────────────────────────────

    /**
     * Fetch a remote URL via wp_remote_get() and return the trimmed body.
     *
     * @param array<string,mixed> $args extra arguments forwarded to wp_remote_get()
     *
     * @throws RuntimeException on network error or non-2xx HTTP status
     */
    protected function remoteGet(string $url, array $args = []): string
    {
        $timeout = (int) (Environment::get('WP_CRON_FETCHER_TIMEOUT') ?? 10);

        $args = wp_parse_args($args, ['timeout' => $timeout]);

        $this->logger->debug('Remote GET', ['url' => $url]);

        $response = wp_remote_get($url, $args);

        if (is_wp_error($response)) {
            throw new RuntimeException(\sprintf(
                'wp_remote_get failed for "%s": %s',
                $url,
                $response->get_error_message()
            ));
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);

        if ($statusCode < 200 || $statusCode >= 300) {
            throw new RuntimeException(\sprintf(
                'Remote GET returned HTTP %d for "%s"',
                $statusCode,
                $url
            ));
        }

        return trim(wp_remote_retrieve_body($response));
    }

    // ── Transient helpers ────────────────────────────────────────

    /**
     * Store a value in a transient, prefixed with the fetcher ID.
     *
     * @param int $expiration seconds until expiry; defaults to DAY_IN_SECONDS
     */
    protected function storeTransient(string $key, mixed $value, int $expiration = DAY_IN_SECONDS): void
    {
        set_transient($this->prefixKey($key), $value, $expiration);
        $this->logger->debug('Transient stored', ['key' => $this->prefixKey($key)]);
    }

    /**
     * Read a transient value by key (automatically prefixed with the fetcher ID).
     */
    protected function readTransient(string $key): mixed
    {
        return get_transient($this->prefixKey($key));
    }

    /**
     * Delete a transient (automatically prefixed with the fetcher ID).
     */
    protected function deleteTransient(string $key): void
    {
        delete_transient($this->prefixKey($key));
    }

    // ── Internals ────────────────────────────────────────────────

    private function prefixKey(string $key): string
    {
        return 'wpcf_'.$this->getId().'_'.$key;
    }
}
