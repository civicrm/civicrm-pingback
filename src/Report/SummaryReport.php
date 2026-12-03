<?php
namespace Pingback\Report;

use Pingback\E as E;
use Pingback\ExtensionSecurity;
use Pingback\PingbackSubmission;
use Pingback\Responses;
use Pingback\Severity;
use Pingback\VersionAnalyzer;
use Pingback\VersionNumber;
use Symfony\Component\HttpFoundation\Request;

class SummaryReport extends ReportBase {

  /**
   * Send an HTML document with the executive summary.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   * @param array{pingback: \Pingback\PingbackSubmission} $options
   * @return \Symfony\Component\HttpFoundation\Response
   */
  public static function generate(Request $request, array $options = []) {
    try {
      $sr = new SummaryReport($request, NULL, $options['pingback'] ?? NULL);
      return $sr->handleRequest();
    }
    catch (\Exception $e) {
      error_log(sprintf("SummaryReport failed (%s): %s\n%s", get_class($e), $e->getMessage(), $e->getTraceAsString()));
      $response = Responses::json([
        'malformed' => [
          'name' => 'malformed',
          'severity' => 'warning',
          'title' => 'Version Check Failed',
          'message' => 'The server failed to report on available versions. Perhaps the request was malformed.',
        ],
      ], 500);
      return $response;
    }
  }

  /**
   * @var \Pingback\VersionAnalyzer
   */
  protected $va;

  /**
   * @var string
   *   Ex: '4.7.29'
   */
  protected $userVer;

  /**
   * @var \Pingback\E
   */
  protected $e;

  /**
   * @var \Pingback\PingbackSubmission|null
   */
  protected $pingback;

  public function __construct(Request $request, ?string $fileName = NULL, ?PingbackSubmission $pingback = NULL) {
    $this->va = new VersionAnalyzer(\Pingback\VersionsFile::read($fileName));
    $this->userVer = VersionNumber::getPatch($request->get('version', ''));
    $this->e = new E(dirname(dirname(__DIR__)) . '/messages', ['en_US']);
    VersionNumber::assertWellFormed($this->userVer);
    $this->pingback = $pingback;
  }

  public function handleRequest() {
    $msgs = [];

    if ($msg = $this->createPatchMessage()) {
      $msgs[$msg['name']] = $msg;
    }

    if ($msg = $this->createUpgradeMessage()) {
      $msgs[$msg['name']] = $msg;
    }

    foreach ($this->createExtensionMessages() as $msg) {
      $msgs[$msg['name']] = $msg;
    }

    return Responses::json($msgs);
  }

  /**
   * Create advice about whether to upgrade to the next X.Y.Z.
   *
   * @return array
   */
  public function createPatchMessage() {
    $e = $this->e;
    $va = $this->va;
    $userVer = $this->userVer;
    $tsVars = [
      '{userVer}' => htmlentities($userVer),
      '{userBranch}' => htmlentities(VersionNumber::getMinor($userVer)),
      '{patchList}' => $this->createPatchList(),
    ];

    if ($va->isCurrentInBranch($userVer)) {
      return NULL;
      //      return [
      //        'name' => 'patch',
      //        'severity' => 'info',
      //        'title' => $this->e->ts('CiviCRM Up-to-Date'),
      //        'message' => _para($this->e->ts('The site is running {userVer}.', $tsVars)),
      //      ];
    }
    elseif (!$va->isSecureVersion($userVer)) {
      return [
        'name' => 'patch',
        'severity' => 'critical',
        'title' => $e->ts('{patch_insecure_title}'),
        'message' => $e->ts('{patch_insecure_message}', $tsVars),
      ];
    }
    else {
      return [
        'name' => 'patch',
        'severity' => $va->findHighestPatchSeverity($userVer),
        'title' => $e->ts('{patch_normal_title}'),
        'message' => $e->ts('{patch_normal_message}', $tsVars),
      ];
    }
  }

  /**
   * @return array|NULL
   */
  public function createUpgradeMessage() {
    $e = $this->e;
    $va = $this->va;
    $userVer = $this->userVer;
    $userBranch = VersionNumber::getMinor($userVer);
    $latestStableBranch = $va->findLatestBranchByStatus('stable');
    $latestStableVer = $va->findLatestRelease($latestStableBranch);

    $tsVars = [
      '{userVer}' => htmlentities($userVer),
      '{userBranch}' => htmlentities($userBranch),
      '{latestStableVer}' => htmlentities($latestStableVer['version']),
      '{latestStableBranch}' => htmlentities($latestStableBranch),
      '{branchList}' => $this->createBranchList(),
    ];

    if ($userBranch === $latestStableBranch) {
      return NULL;
    }

    switch ($va->findBranchStatus($userBranch)) {
      case 'testing':
        return NULL;

      case 'eol':
        $result = [
          'name' => 'upgrade',
          'severity' => 'warning',
          'title' => $e->ts('{branch_eol_title}'),
          'message' => $e->ts('{branch_eol_message}', $tsVars),
        ];
        $this->checkLaterSecurity($result, $tsVars, TRUE);
        break;

      case 'deprecated':
        $result = [
          'name' => 'upgrade',
          'severity' => 'warning',
          'title' => $e->ts('{branch_deprecated_title}'),
          'message' => $e->ts('{branch_deprecated_message}', $tsVars),
        ];
        $this->checkLaterSecurity($result, $tsVars);
        break;

      case 'stable':
      default:
        $result = [
          'name' => 'upgrade',
          'severity' => 'notice',
          'title' => $e->ts('{branch_stable_title}'),
          'message' => $e->ts('{branch_stable_message}', $tsVars),
        ];
        break;
    }
    return $result;
  }

  /**
   * @return array
   */
  public function createExtensionMessages(): array {
    if (!$this->pingback) {
      return [];
    }

    $extensionSecurity = ExtensionSecurity::read();
    $messages = [];

    foreach ($this->pingback->extensions as $extensionPing) {
      /** @var array{name: string, enabled: int, version: string} $extensionPing */
      if (empty($extensionPing['enabled']) || empty($extensionSecurity[$extensionPing['name']])) {
        continue;
      }
      $extSec = $extensionSecurity[$extensionPing['name']];

      $blurbs = [];
      $severities = [];
      foreach ($extSec['messages'] ?? [] as $message) {
        if (ExtensionSecurity::matchMessage($extensionPing, $message)) {
          $blurb = $message['message'];
          if (!empty($message['detailsUrl'])) {
            $blurb .= sprintf(' (<a href="%s">%s</a>)', $message['detailsUrl'], 'details');
          }
          $blurbs[] = _li($blurb);
          $severities[] = $message['severity'];
        }
      }
      if (!empty($blurbs)) {
        $messages[] = [
          'name' => $extensionPing['name'],
          'title' => $extSec['title'],
          'message' => _list($blurbs),
          'severity' => Severity::max($severities),
        ];
      }
    }

    return $messages;
  }

  /**
   * See if a later version has a security release.
   *
   * Used on deprecated and EOL versions.
   *
   * @param array $result
   *   The system check details to be potentially modified.
   * @param array $tsVars
   *   Prepared variables for the messages.
   * @param bool $eol
   *   Is the version already EOL.
   */
  protected function checkLaterSecurity(&$result, $tsVars, $eol = FALSE) {
    $va = $this->va;
    $e = $this->e;

    $versionDetails = $va->findReleaseByVersion($this->userVer);
    $secDate = $va->findLatestSecurityDate();

    if (is_null($versionDetails)
      || (strtotime($versionDetails['date']) < strtotime($secDate))) {
      $result['severity'] = 'critical';
      $result['title'] = $e->ts('{branch_insecure_title}');
      if (!$eol) {
        $result['message'] = $e->ts('{branch_dep_insecure_message}', $tsVars);
      }
    }
  }

  /**
   * Create an HTML formatted list of patches, starting from userVer
   * [exclusive] up to the latest release in the same X.Y (inclusive).
   *
   * @return string
   *   HTML <UL> listing which identifies each of the patches
   */
  public function createPatchList() {
    $e = $this->e;
    $va = $this->va;
    $userVer = $this->userVer;

    $parts = [];
    foreach ($va->findPatchReleases($userVer) as $release) {
      $tsVars = [
        '{version}' => _link(
          $release['version'] . (empty($release['security']) ? '' : ' ' . $this->e->ts('(security)')),
          'https://download.civicrm.org/about/' . $release['version']
        ),
        '{date}' => isset($release['date']) ? htmlentities($release['date']) : '',
        '{message}' => $release['message'] ?? '',
      ];

      if (empty($release['message'])) {
        $parts[] = _li($e->ts('{version} ({date})', $tsVars));
      }
      else {
        $parts[] = _li($e->ts('{version} ({date}): {message}', $tsVars));
      }
    }
    return _list($parts);
  }

  public function createBranchList() {
    $va = $this->va;
    $userVer = $this->userVer;

    $branchVers = $va->findNewerBranches($userVer);
    if (!$branchVers) {
      return '';
    }

    $branchVerSnippets = [];
    foreach ($branchVers as $branchVer) {
      $firstRelease = $va->findReleaseByVersion($branchVer . ".0");
      $latestRelease = $va->findLatestRelease($branchVer);
      $tsVars = [
        '{branch}' => htmlentities($branchVer),
        '{branchMessage}' => $va->findBranchMessage($branchVer, ''),
        '{firstVersion}' => _link($firstRelease['version'], 'https://download.civicrm.org/about/' . $firstRelease['version']),
        '{firstDate}' => htmlentities($firstRelease['date']),
        '{latestVersion}' => _link($latestRelease['version'], 'https://download.civicrm.org/about/' . $latestRelease['version']),
        '{latestDate}' => isset($latestRelease['date']) ? htmlentities($latestRelease['date']) : '',
      ];

      if ($firstRelease['version'] === $latestRelease['version']) {
        $branchVerSnippets[$branchVer] = _br(trim($this->e->ts('{branch_list_item}', $tsVars)));
      }
      else {
        $branchVerSnippets[$branchVer] = _br(trim($this->e->ts('{branch_list_item_patched}', $tsVars)));
      }
    }

    uksort($branchVerSnippets, function ($a, $b) {
      return version_compare($a, $b);
    });
    return implode('', $branchVerSnippets);
  }

}

function _para($s) {
  if (is_array($s)) {
    $s = implode(' ', $s);
  }
  return "<p>$s</p>";
}

function _list($s) {
  if (is_array($s)) {
    $s = implode(' ', $s);
  }
  return "<ul>\n$s</ul>";
}

function _li($s) {
  if (is_array($s)) {
    $s = implode(' ', $s);
  }
  return "<li>$s</li>";
}

function _br($s) {
  if (is_array($s)) {
    $s = implode(' ', $s);
  }
  return "$s<br/>";
}

function _link($label, $url, $target = '_blank') {
  return sprintf("<a href=\"%s\" target=\"%s\">%s</a>", htmlentities($url), htmlentities($target), htmlentities($label));
}
