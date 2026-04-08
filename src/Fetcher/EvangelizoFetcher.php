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

/**
 * Fetcher for the Evangelizo liturgical daily feed (https://evangelizo.org).
 *
 * ── Registration ─────────────────────────────────────────────────────────────
 * Add this in your theme's functions.php or in a dependent plugin:
 *
 *   add_filter('wp_cron_fetcher_register', function (array $fetchers): array {
 *       $fetchers[] = new \WpSpaghetti\WPCF\Fetcher\EvangelizoFetcher();
 *       return $fetchers;
 *   });
 *
 * ── Shortcodes ────────────────────────────────────────────────────────────────
 *   [evangelizo_liturgic]   — daily liturgical title
 *   [evangelizo_gospel]     — commentary + gospel title
 *
 * ── CSS classes ───────────────────────────────────────────────────────────────
 *   .wpcf-evangelizo-liturgic           — liturgic wrapper
 *   .wpcf-evangelizo-gospel             — gospel wrapper
 *   .wpcf-evangelizo-gospel__comment    — commentary paragraph
 *   .wpcf-evangelizo-gospel__title      — gospel title paragraph
 */
class EvangelizoFetcher extends AbstractFetcher
{
    private const BASE_URL = 'https://feed.evangelizo.org/v2/reader.php';

    private const LANG = 'IT';

    // Transient sub-keys (will be prefixed automatically by AbstractFetcher).
    private const KEY_LITURGIC = 'liturgic';

    private const KEY_COMMENT = 'comment';

    private const KEY_TITLE = 'title';

    public function getId(): string
    {
        return 'evangelizo';
    }

    // ── Fetch ────────────────────────────────────────────────────

    public function fetch(): void
    {
        $date = new \DateTime('now', $this->siteTimezone())->format('Ymd');

        $liturgic = $this->remoteGet(add_query_arg([
            'date' => $date,
            'lang' => self::LANG,
            'type' => 'liturgic_t',
        ], self::BASE_URL));

        $comment = $this->remoteGet(add_query_arg([
            'date' => $date,
            'lang' => self::LANG,
            'type' => 'comment_t',
        ], self::BASE_URL));

        $title = $this->remoteGet(add_query_arg([
            'date' => $date,
            'lang' => self::LANG,
            'type' => 'reading_st',
            'content' => 'GSP',
        ], self::BASE_URL));

        $this->storeTransient(self::KEY_LITURGIC, $liturgic);
        $this->storeTransient(self::KEY_COMMENT, $comment);
        $this->storeTransient(self::KEY_TITLE, $title);
    }

    // ── Shortcodes ───────────────────────────────────────────────

    public function getShortcodes(): array
    {
        return [
            'evangelizo_liturgic' => $this->renderLiturgic(...),
            'evangelizo_gospel' => $this->renderGospel(...),
        ];
    }

    /**
     * [evangelizo_liturgic] — renders the daily liturgical title.
     */
    public function renderLiturgic(array $atts, ?string $content = null, string $tag = ''): string
    {
        $text = $this->getOrFetch(self::KEY_LITURGIC);

        if (!$text) {
            return '';
        }

        return \sprintf(
            '<div class="wpcf-evangelizo-liturgic">%s</div>',
            wp_kses_post($text)
        );
    }

    /**
     * [evangelizo_gospel] — renders the commentary and gospel title.
     */
    public function renderGospel(array $atts, ?string $content = null, string $tag = ''): string
    {
        $comment = $this->getOrFetch(self::KEY_COMMENT);
        $title = $this->getOrFetch(self::KEY_TITLE);

        if (!$comment && !$title) {
            return '';
        }

        return \sprintf(
            '<div class="wpcf-evangelizo-gospel">'
            .'<div class="wpcf-evangelizo-gospel__comment">%s</div>'
            .'<div class="wpcf-evangelizo-gospel__title">%s</div>'
            .'</div>',
            wp_kses_post((string) $comment),
            wp_kses_post((string) $title)
        );
    }

    // ── Helpers ──────────────────────────────────────────────────

    /**
     * Read a transient; if missing (first load after activation or expired),
     * trigger a fresh fetch before returning the value.
     */
    private function getOrFetch(string $key): mixed
    {
        $value = $this->readTransient($key);

        if (false !== $value) {
            return $value;
        }

        $this->logger->info('Transient missing — triggering fallback fetch', [
            'fetcher' => $this->getId(),
            'key' => $key,
        ]);

        try {
            $this->fetch();
        } catch (\Throwable $throwable) {
            $this->logger->error('Fallback fetch failed', [
                'fetcher' => $this->getId(),
                'error' => $throwable->getMessage(),
            ]);

            return '';
        }

        return $this->readTransient($key);
    }

    private function siteTimezone(): \DateTimeZone
    {
        return \function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('Europe/Rome');
    }
}
