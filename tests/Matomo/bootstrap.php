<?php
/**
 * Bootstrap of the tests that run on the real Matomo classes, not on the fakes of tests/stubs.php.
 * Matomo comes from scripts/setup-matomo.sh (MATOMO_VERSION=6.0.0), which also links this plugin
 * into .matomo/plugins/FunnelInsights.
 */

$matomoPath = dirname(__DIR__, 2) . '/.matomo';
if (!is_file($matomoPath . '/vendor/autoload.php')) {
    throw new \RuntimeException("Matomo is missing in $matomoPath: run MATOMO_VERSION=6.0.0 ./scripts/setup-matomo.sh");
}

define('PIWIK_INCLUDE_PATH', $matomoPath);
define('PIWIK_USER_PATH', $matomoPath);
define('PIWIK_DOCUMENT_ROOT', $matomoPath);

require_once $matomoPath . '/vendor/autoload.php';

// Builds the DI container from Matomo's global.ini.php: Config and DatabaseConfig read from it.
$environment = new \Piwik\Application\Environment(null);
$environment->init();
