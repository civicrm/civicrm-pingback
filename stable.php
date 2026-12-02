<?php
/**
 * @file: Collect and store site useage stats from pingbacks
 *        Display current stable version
 */
require_once 'vendor/autoload.php';
use Pingback\PingbackSubmission;

// ------ Configuration options ------
$user = $pass = FALSE;
$dbhost = 'localhost';
$dbport = '';
$dbname = 'stats';
$verbose = FALSE;
require_once 'config.php';

// ----- Main ------

try {
  main();
}
catch (\Throwable $e) {
  // Handy spot for a breakpoint when debugging E2E tests.
  throw $e;
}

function main() {
  global $dbhost, $user, $pass, $dbname, $dbport, $link;
  $link = @mysqli_connect($dbhost, $user, $pass, $dbname, $dbport);

  verbose_log("Received request: " . print_r(['METHOD' => $_SERVER['REQUEST_METHOD'], 'GET' => $_GET, 'POST' => $_POST], 1));

  $options = [];
  if (!$link) {
    error_log("Cannot record request: Database not available");
  }
  elseif (!empty($_REQUEST['sid']) || !empty($_REQUEST['hash'])) {
    \Pingback\GeoIP::injectIsoCode();
    if (flood_control_check()) {
      verbose_log("Record request");
      $options['pingback'] = PingbackSubmission::parseRequest()->save();
    }
    else {
      verbose_log("Cannot record request: Recent data already recorded.");
      $options['pingback'] = PingbackSubmission::parseRequest();
    }
  }
  else {
    // FIXME: Record some kind of nonce/fallback record so we can measure these; then make the log a bit quieter.
    error_log("Cannot record request: No sid or hash provided");
  }

  create_response(\Symfony\Component\HttpFoundation\Request::createFromGlobals(), $options)->send();
}

/**
 * Optionally log
 * @param $message
 */
function verbose_log($message) {
  if (!empty($GLOBALS['verbose'])) {
    error_log($message);
  }
}

/**
 * Make sure we don't get pingbacks from a site more than once a day
 *
 * @return bool - true if this site hasn't pinged us today
 */
function flood_control_check() {
  global $link;
  $sid = !empty($_REQUEST['sid']) ? $_REQUEST['sid'] : 'EMPTYSID';
  $sql = "SELECT id, time FROM `stats`
    WHERE (`hash` = '" . mysqli_real_escape_string($link, $_REQUEST['hash']) . "' OR `sid` = '" . mysqli_real_escape_string($link, $sid) . "')
    AND `time` > '" . date_format(date_create('-1 day'), 'Y-m-d H:i:s') . "'
    ORDER BY time DESC
    LIMIT 1";
  $res = mysqli_query($link, $sql);
  if (mysqli_num_rows($res)) {
    $row = $res->fetch_assoc();
    error_log("Failed flood_control_check: {$_SERVER['REMOTE_ADDR']}, hash={$_REQUEST['hash']}, sid={$sid}, stat ID={$row['id']}, time={$row['time']}");
    return FALSE;
  }
  return TRUE;
}

/**
 * Output version info in requested format
 *
 * @param \Symfony\Component\HttpFoundation\Request $request
 * @param array $options
 *   Open-ended set of extra metadata describing the request.
 *   In particular, incldues the 'pingback' object.
 * @return \Symfony\Component\HttpFoundation\Response
 */
function create_response($request, $options = []) {
  \Pingback\Date::set($request->query->get('today', date('Y-m-d')));

  $format = $request->query->getAlnum('format', 'plain');
  $formatHandlers = [
    'json' => ['\Pingback\Report\FullJsonReport', 'generate'],
    'summary' => ['\Pingback\Report\SummaryReport', 'generate'],
    'devPreview' => ['\Pingback\Report\DevPreviewReport', 'generate'],
    'devPreviewHtml' => ['\Pingback\Report\DevPreviewReport', 'generate'],
    'devPreviewCsv' => ['\Pingback\Report\DevPreviewReport', 'generate'],
    'devPreviewJson' => ['\Pingback\Report\DevPreviewReport', 'generate'],
    'plain' => ['\Pingback\Report\BasicReport', 'generate'],
    '' => ['\Pingback\Report\BasicReport', 'generate'],
  ];

  $response = NULL;
  if (isset($formatHandlers[$format])) {
    $response = call_user_func($formatHandlers[$format], $request, $options);
  }
  if (!$response) {
    $response = \Symfony\Component\HttpFoundation\Response::create('Internal server error: failed to prepare response.', 500);
  }

  return $response;
}
