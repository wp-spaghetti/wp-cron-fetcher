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

namespace WpSpaghetti\WPCF\Contract;

interface FetcherInterface
{
    /**
     * Unique identifier used to build the WP-Cron hook name and to namespace transient keys.
     * Use lowercase letters, digits and underscores only (e.g. 'evangelizo', 'my_feed').
     */
    public function getId(): string;

    /**
     * WP-Cron schedule name: 'hourly', 'twicedaily', 'daily',
     * or any custom interval registered via the 'cron_schedules' filter.
     */
    public function getSchedule(): string;

    /**
     * Perform the remote fetch and persist the results (e.g. via set_transient()).
     * Should throw a \RuntimeException on unrecoverable errors so Plugin can catch and log them.
     */
    public function fetch(): void;

    /**
     * Return an associative array of shortcodes to register: ['tag' => callable].
     * Each callable receives the standard WordPress shortcode arguments ($atts, $content, $tag).
     * Return an empty array if this fetcher exposes no shortcodes.
     */
    public function getShortcodes(): array;

    /**
     * Return the full URLs whose W3TC page cache entry should be purged after a successful fetch.
     * AbstractFetcher defaults to [home_url('/')].
     */
    public function getPurgePaths(): array;
}
