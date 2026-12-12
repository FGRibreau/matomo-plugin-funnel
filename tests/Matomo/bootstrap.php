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

// Matomo reads config/config.ini.php under PIWIK_USER_PATH: a throwaway one, outside .matomo. The
// tests never connect to it, they hand Db a fake connection.
$userPath = sys_get_temp_dir() . '/funnelinsights-matomo-tests';
if (!is_dir($userPath . '/config') && !mkdir($userPath . '/config', 0777, true)) {
    throw new \RuntimeException("Cannot create $userPath/config");
}
$config = "[database]\nhost = \"127.0.0.1\"\nusername = \"unused\"\npassword = \"unused\"\n"
    . "dbname = \"unused\"\ntables_prefix = \"matomo_\"\n";
if (file_put_contents($userPath . '/config/config.ini.php', $config) === false) {
    throw new \RuntimeException("Cannot write $userPath/config/config.ini.php");
}

define('PIWIK_INCLUDE_PATH', $matomoPath);
define('PIWIK_USER_PATH', $userPath);
define('PIWIK_DOCUMENT_ROOT', $matomoPath);

require_once $matomoPath . '/vendor/autoload.php';

// Builds the DI container: Config and DatabaseConfig read global.ini.php, then the file above.
$environment = new \Piwik\Application\Environment(null);
$environment->init();
