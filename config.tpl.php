<?php
/*
 * ATTENTION: You need to copy this file to 'config.php'
 * and personalize it for your environment!
 */

$dbhost = 'mysql_host';
$dbport = 3306;              /* NOTE: If you want to omit, then NULL better than '', but check for yourself. */
$dbname = 'pingbackcm_71whg';
$user   = 'mysql_user';
$pass   = 'mysql_pass';

/**
 * @var $verbose
 *   Enable detailed logging. To track request handling, follow the
 *   PHP error log.
 */
$verbose = FALSE;

// How should we notify web-frontend about new releases
global $clearCache;
$clearCache = 'echo "FIXME: Define clearCache options in config.php"';
// $clearCache = 'curl -H "Content-Type: application/json" -X POST --data \'{"key": "FIXME"}\' https://civicrm.org/flushcache';

// # ========================================================================================
// # Test Setup

// # For end-to-end tests, how can we can pingback to this instance?
// global $testBaseUrl;
// $testBaseUrl = 'https://FIXME.example.com';

# When developing on localhost, you may want to simulate an interesting IP to ensure that GeoIP lookup works.
if (!isset($_SERVER['REMOTE_ADDR']) || $_SERVER['REMOTE_ADDR'] === '127.0.0.1') {
  if (!empty($GLOBALS['testBaseUrl'])) {
    $testHost = parse_url($GLOBALS['testBaseUrl'], PHP_URL_HOST);
    if ($testHost === 'localhost' || $testHost === '127.0.0.1' || preg_match(';local\.civi\.bid$;', $testHost)) {
      $_SERVER['REMOTE_ADDR'] = gethostbyname('civicrm.org');
    }
  }
}
