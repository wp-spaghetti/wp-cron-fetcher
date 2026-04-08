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

namespace WpSpaghetti\WPCF;

use WpSpaghetti\WPCF\Contract\FetcherInterface;
use WpSpaghetti\WPCF\Deps\Psr\Log\LoggerInterface;
use WpSpaghetti\WPCF\Deps\WpSpaghetti\WpLogger\Logger;
use WpSpaghetti\WPCF\Fetcher\AbstractFetcher;
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

class Plugin
{
    private const HOOK_RUN_ALL = 'wp_cron_fetcher_run_all';

    /** @var array<string, FetcherInterface> */
    private array $fetchers = [];

    public function __construct(private readonly Logger $logger) {}

    // ── Bootstrap ────────────────────────────────────────────────

    public function run(): void
    {
        $this->registerUpdateChecker();

        // Fetchers must be registered via add_filter('wp_cron_fetcher_register', ...)
        // in a theme or a dependent plugin before 'init' fires.
        add_action('init', $this->initFetchers(...));
    }

    // ── Lifecycle hooks ──────────────────────────────────────────

    public function onActivation(): void
    {
        // Schedule a one-time event 60 seconds after activation so transients are
        // populated on the very first cron cycle, without blocking the activation request.
        wp_schedule_single_event(time() + 60, self::HOOK_RUN_ALL);

        $this->logger->info('Plugin activated: initial fetch scheduled in 60 seconds');
    }

    public function onDeactivation(): void
    {
        wp_clear_scheduled_hook(self::HOOK_RUN_ALL);

        foreach ($this->fetchers as $fetcher) {
            wp_clear_scheduled_hook($this->buildCronHook($fetcher));
        }

        $this->logger->info('Plugin deactivated: all WP-Cron hooks cleared');
    }

    // ── Fetcher initialisation ───────────────────────────────────

    /**
     * Called on 'init'. Collects fetchers registered via filter, schedules their
     * cron events and registers their shortcodes.
     */
    public function initFetchers(): void
    {
        // Allow external code to register fetcher instances.
        // Example:
        //   add_filter('wp_cron_fetcher_register', function (array $fetchers) use ($logger): array {
        //       $fetchers[] = new MyFetcher($logger);
        //       return $fetchers;
        //   });
        /** @var FetcherInterface[] $registered */
        $registered = apply_filters('wp_cron_fetcher_register', []);

        foreach ($registered as $fetcher) {
            if (!$fetcher instanceof FetcherInterface) {
                $this->logger->warning('Invalid fetcher skipped — must implement FetcherInterface', [
                    'class' => get_debug_type($fetcher),
                ]);

                continue;
            }

            // Inject the plugin logger if the fetcher is an AbstractFetcher
            // and no custom logger was provided at construction time.
            if ($fetcher instanceof AbstractFetcher && !$fetcher->getLogger() instanceof LoggerInterface) {
                $fetcher->setLogger($this->logger);
            }

            $this->fetchers[$fetcher->getId()] = $fetcher;

            $this->scheduleFetcher($fetcher);
            $this->registerShortcodes($fetcher);

            $this->logger->debug('Fetcher initialised', [
                'id' => $fetcher->getId(),
                'schedule' => $fetcher->getSchedule(),
            ]);
        }

        // Wire the "run all" hook used by the activation one-time event.
        add_action(self::HOOK_RUN_ALL, $this->runAll(...));
    }

    // ── Fetch execution ──────────────────────────────────────────

    /**
     * Run all registered fetchers sequentially (used by the "run all" cron hook).
     */
    public function runAll(): void
    {
        $this->logger->info('Running all fetchers', ['count' => \count($this->fetchers)]);

        foreach ($this->fetchers as $fetcher) {
            $this->runFetcher($fetcher);
        }
    }

    /**
     * Execute a single fetcher and, on success, purge the relevant W3TC cache entries.
     * Any exception thrown by the fetcher is caught and logged without interrupting other fetchers.
     */
    public function runFetcher(FetcherInterface $fetcher): void
    {
        $this->logger->info('Running fetcher', ['id' => $fetcher->getId()]);

        try {
            $fetcher->fetch();
            $this->purgeCachePaths($fetcher->getPurgePaths());
            $this->logger->info('Fetcher completed', ['id' => $fetcher->getId()]);
        } catch (\Throwable $throwable) {
            $this->logger->error('Fetcher failed', [
                'id' => $fetcher->getId(),
                'error' => $throwable->getMessage(),
                'file' => $throwable->getFile().':'.$throwable->getLine(),
            ]);
        }
    }

    // ── Cron scheduling ──────────────────────────────────────────

    private function scheduleFetcher(FetcherInterface $fetcher): void
    {
        $hook = $this->buildCronHook($fetcher);

        // Bind the cron hook to this fetcher's run method.
        add_action($hook, function () use ($fetcher): void {
            $this->runFetcher($fetcher);
        });

        if (wp_next_scheduled($hook)) {
            return;
        }

        // Schedule at midnight in the site's configured timezone.
        $tz = \function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
        $next = new \DateTime('tomorrow midnight', $tz);

        wp_schedule_event($next->getTimestamp(), $fetcher->getSchedule(), $hook);

        $this->logger->info('Cron event scheduled', [
            'id' => $fetcher->getId(),
            'schedule' => $fetcher->getSchedule(),
            'next_run' => $next->format('Y-m-d H:i:s T'),
        ]);
    }

    // ── Shortcode registration ───────────────────────────────────

    private function registerShortcodes(FetcherInterface $fetcher): void
    {
        foreach ($fetcher->getShortcodes() as $tag => $callback) {
            add_shortcode($tag, $callback);
            $this->logger->debug('Shortcode registered', ['tag' => $tag, 'fetcher' => $fetcher->getId()]);
        }
    }

    // ── W3TC cache purge ─────────────────────────────────────────

    private function purgeCachePaths(array $paths): void
    {
        if (!\function_exists('w3tc_pgcache_flush_url')) {
            return;
        }

        foreach ($paths as $path) {
            w3tc_pgcache_flush_url($path);
            $this->logger->debug('W3TC cache purged', ['path' => $path]);
        }
    }

    // ── Plugin Update Checker ────────────────────────────────────

    /**
     * Register Plugin Update Checker for the public GitHub repository.
     * Gracefully skipped when PUC is not installed (e.g. WordPress.org version).
     */
    private function registerUpdateChecker(): void
    {
        if (!class_exists(PucFactory::class)) {
            return;
        }

        try {
            $updateChecker = PucFactory::buildUpdateChecker(
                'https://github.com/wp-spaghetti/wp-cron-fetcher/',
                WPSPAGHETTI_WPCF_FILE,
                WPSPAGHETTI_WPCF_NAME
            );

            // Use release assets (zip from CI/CD pipeline) instead of source archives.
            $updateChecker->getVcsApi()->enableReleaseAssets('/\.zip($|[?&#])/i');

            $this->logger->debug('PUC registered');
        } catch (\Throwable $throwable) {
            $this->logger->error('PUC registration failed', ['error' => $throwable->getMessage()]);
        }
    }

    // ── Helpers ──────────────────────────────────────────────────

    private function buildCronHook(FetcherInterface $fetcher): string
    {
        return 'wp_cron_fetcher_run_'.$fetcher->getId();
    }
}
