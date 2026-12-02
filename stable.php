<?php
/**
 * @file: Collect and store site useage stats from pingbacks
 *        Display current stable version
 */
require_once 'vendor/autoload.php';
use Pingback\SQL;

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

  if (!$link) {
    error_log("Cannot record request: Database not available");
  }
  elseif (!empty($_REQUEST['sid']) || !empty($_REQUEST['hash'])) {
    \Pingback\GeoIP::injectIsoCode();
    if (flood_control_check()) {
      if (!empty($_POST['sid']) || !empty($_POST['hash'])) {
        verbose_log("Record POST request");
        process_post_request();
      }
      else {
        verbose_log("Record GET request");
        process_get_request();
      }
    }
    else {
      verbose_log("Cannot record request: Recent data already recorded.");
    }
  }
  else {
    // FIXME: Record some kind of nonce/fallback record so we can measure these; then make the log a bit quieter.
    error_log("Cannot record request: No sid or hash provided");
  }

  create_response(\Symfony\Component\HttpFoundation\Request::createFromGlobals())->send();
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
 * CiviCRM 4.3 and later sends a POST request in array format
 * Which includes stats on installed components/extensions
 */
function process_post_request() {
  // Save to stats table
  $stats = SQL::filterRecord('stats', $_REQUEST);
  $id = SQL::insert('stats', $stats);

  // Save to entities and extensions tables
  foreach (['entities', 'extensions'] as $table) {
    if (!empty($_POST[$table])) {
      $entityStats = array_map(fn($r) => ['stat_id' => $id] + $r, $_POST[$table]);
      SQL::insertMultiple($table, $entityStats);
    }
  }
}

/**
 * CiviCRM 4.2 and earlier sent all params in the url of a GET request
 * It did not report on installed components/extensions
 */
function process_get_request() {
  // Save to stats table
  $stats = SQL::filterRecord('stats', $_REQUEST);
  $id = SQL::insert('stats', $stats);

  // Reformat legacy-style params
  $entityTypes = [
    'Activity', 'Case', 'Contact', 'Contribution', 'ContributionPage',
    'ContributionProduct', 'Discount', 'Event', 'Friend', 'Grant', 'Mailing', 'Membership',
    'MembershipBlock', 'Participant', 'Pledge', 'PledgeBlock', 'PriceSetEntity',
    'Relationship', 'UFGroup', 'Widget',
  ];
  $entityStats = [];
  foreach ($entityTypes as $name) {
    if (isset($_GET[$name])) {
      $entityStats[] = [
        'name' => $name,
        'size' => $_GET[$name],
        'stat_id' => $id,
      ];
    }
  }

  SQL::insertMultiple('entities', $entityStats);
}

/**
 * Output version info in requested format
 *
 * @param \Symfony\Component\HttpFoundation\Request $request
 * @return \Symfony\Component\HttpFoundation\Response
 */
function create_response($request) {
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
    $response = call_user_func($formatHandlers[$format], $request);
  }
  if (!$response) {
    $response = \Symfony\Component\HttpFoundation\Response::create('Internal server error: failed to prepare response.', 500);
  }

  return $response;
}
