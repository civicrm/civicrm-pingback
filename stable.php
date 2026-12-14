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
  verbose_log("Received request: " . print_r(['METHOD' => $_SERVER['REQUEST_METHOD'], 'GET' => $_GET, 'POST' => $_POST], 1));

  $request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
  $pingback = PingbackSubmission::createFromRequest($request);
  $request->attributes->set('pingback', $pingback);

  if (!\Pingback\SQL::link()) {
    error_log("Cannot record request: Database not available");
  }
  elseif (!empty($_REQUEST['sid']) || !empty($_REQUEST['hash'])) {
    if (flood_control_check()) {
      verbose_log("Record request");
      $pingback->save();
    }
    else {
      verbose_log("Cannot record request: Recent data already recorded.");
    }
  }
  else {
    // FIXME: Record some kind of nonce/fallback record so we can measure these; then make the log a bit quieter.
    error_log("Cannot record request: No sid or hash provided");
  }

  create_response($request)->send();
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
  $stmt = NULL;
  try {
    $link = \Pingback\SQL::link();
    if (!$link) {
      throw new \RuntimeException('Database connection unavailable');
    }

    $hash = isset($_REQUEST['hash']) && is_scalar($_REQUEST['hash']) ? (string) $_REQUEST['hash'] : NULL;
    $sid = isset($_REQUEST['sid']) && is_scalar($_REQUEST['sid']) ? (string) $_REQUEST['sid'] : NULL;
    $hash = $hash !== '' ? $hash : NULL;
    $sid = $sid !== '' ? $sid : NULL;
    if ($hash === NULL && $sid === NULL) {
      throw new \InvalidArgumentException('No valid site identifier provided');
    }

    $conditions = [];
    if ($hash !== NULL) {
      $conditions[] = '`hash` = ?';
    }
    if ($sid !== NULL) {
      $conditions[] = '`sid` = ?';
    }
    $sql = "SELECT `id`, `time` FROM `stats`
      WHERE (" . implode(' OR ', $conditions) . ")
      AND `time` > ?
      ORDER BY `time` DESC
      LIMIT 1";

    $stmt = mysqli_prepare($link, $sql);
    if (!$stmt) {
      throw new \RuntimeException(mysqli_error($link));
    }
    $cutoff = date_format(date_create('-1 day'), 'Y-m-d H:i:s');
    if ($hash !== NULL && $sid !== NULL) {
      $bound = mysqli_stmt_bind_param($stmt, 'sss', $hash, $sid, $cutoff);
    }
    elseif ($hash !== NULL) {
      $bound = mysqli_stmt_bind_param($stmt, 'ss', $hash, $cutoff);
    }
    else {
      $bound = mysqli_stmt_bind_param($stmt, 'ss', $sid, $cutoff);
    }
    if (!$bound || !mysqli_stmt_execute($stmt) || !mysqli_stmt_store_result($stmt)) {
      throw new \RuntimeException(mysqli_stmt_error($stmt));
    }

    if (mysqli_stmt_num_rows($stmt)) {
      $statId = NULL;
      $statTime = NULL;
      if (!mysqli_stmt_bind_result($stmt, $statId, $statTime) || !mysqli_stmt_fetch($stmt)) {
        throw new \RuntimeException(mysqli_stmt_error($stmt));
      }
      $requestInfo = json_encode([
        'remoteAddr' => $_SERVER['REMOTE_ADDR'] ?? NULL,
        'hash' => $hash,
        'sid' => $sid,
      ], JSON_INVALID_UTF8_SUBSTITUTE);
      error_log("Failed flood_control_check: {$requestInfo}, stat ID={$statId}, time={$statTime}");
      mysqli_stmt_close($stmt);
      return FALSE;
    }

    mysqli_stmt_close($stmt);
    return TRUE;
  }
  catch (\Throwable $e) {
    if ($stmt instanceof \mysqli_stmt) {
      mysqli_stmt_close($stmt);
    }
    error_log('Failed flood_control_check: ' . $e->getMessage());
    return FALSE;
  }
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
    'json' => '\Pingback\Report\FullJsonReport',
    'summary' => '\Pingback\Report\SummaryReport',
    'devPreview' => '\Pingback\Report\DevPreviewReport',
    'devPreviewHtml' => '\Pingback\Report\DevPreviewReport',
    'devPreviewCsv' => '\Pingback\Report\DevPreviewReport',
    'devPreviewJson' => '\Pingback\Report\DevPreviewReport',
    'plain' => '\Pingback\Report\BasicReport',
    '' => '\Pingback\Report\BasicReport',
  ];

  $response = NULL;
  if (isset($formatHandlers[$format])) {
    $response = call_user_func([$formatHandlers[$format], 'generate'], $request);
  }
  if (!$response) {
    $response = \Symfony\Component\HttpFoundation\Response::create('Internal server error: failed to prepare response.', 500);
  }

  return $response;
}
