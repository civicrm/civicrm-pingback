<?php
namespace Pingback\Message;

use Pingback\E;
use Pingback\PingbackSubmission;
use Pingback\VersionAnalyzer;
use Pingback\VersionNumber;
use Pingback\Widget;

class UpgradeMessage implements MessageInterface {

  public function __construct(protected E $e, protected VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {}

  /**
   *  Generate a message about your -minor- version. Are you up-to-date with the current `MAJOR.MINOR`? What are you missing out on?
   *
   * @return array
   */
  public function createMessages(): array {
    $e = $this->e;
    $va = $this->va;
    $userBranch = VersionNumber::getMinor($this->pingback->getVersion());
    $latestStableBranch = $va->findLatestBranchByStatus('stable');
    $latestStableVer = $va->findLatestRelease($latestStableBranch);

    $tsVars = [
      '{userVer}' => htmlentities($this->pingback->getVersion()),
      '{userBranch}' => htmlentities($userBranch),
      '{latestStableVer}' => htmlentities($latestStableVer['version']),
      '{latestStableBranch}' => htmlentities($latestStableBranch),
      '{branchList}' => $this->createBranchList(),
    ];

    if ($userBranch === $latestStableBranch) {
      return [];
    }

    switch ($va->findBranchStatus($userBranch)) {
      case 'testing':
        return [];

      case 'eol':
        $result = [
          'name' => 'upgrade',
          'severity' => 'warning',
          'title' => $e->ts('{branch_eol_title}'),
          'message' => $e->ts('{branch_eol_message}', $tsVars) . Widget::stalenessWarning($this->pingback->getVersion(), $e),
        ];
        $this->checkLaterSecurity($result, $tsVars, TRUE);
        break;

      case 'deprecated':
        $result = [
          'name' => 'upgrade',
          'severity' => 'warning',
          'title' => $e->ts('{branch_deprecated_title}'),
          'message' => $e->ts('{branch_deprecated_message}', $tsVars) . Widget::stalenessWarning($this->pingback->getVersion(), $e),
        ];
        $this->checkLaterSecurity($result, $tsVars);
        break;

      case 'stable':
      default:
        $result = [
          'name' => 'upgrade',
          'severity' => 'notice',
          'title' => $e->ts('{branch_stable_title}'),
          'message' => $e->ts('{branch_stable_message}', $tsVars) . Widget::stalenessWarning($this->pingback->getVersion(), $e),
        ];
        break;
    }
    return [$result];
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
  protected function checkLaterSecurity(array &$result, array $tsVars, bool $eol = FALSE): void {
    $va = $this->va;
    $e = $this->e;

    $versionDetails = $va->findReleaseByVersion($this->pingback->getVersion());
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

  protected function createBranchList(): string {
    $va = $this->va;

    $branchVers = $va->findNewerBranches($this->pingback->getVersion());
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
        '{firstVersion}' => Widget::extLink($firstRelease['version'], 'https://download.civicrm.org/about/' . $firstRelease['version']),
        '{firstDate}' => htmlentities($firstRelease['date']),
        '{latestVersion}' => Widget::extLink($latestRelease['version'], 'https://download.civicrm.org/about/' . $latestRelease['version']),
        '{latestDate}' => isset($latestRelease['date']) ? htmlentities($latestRelease['date']) : '',
      ];

      if ($firstRelease['version'] === $latestRelease['version']) {
        $branchVerSnippets[$branchVer] = trim($this->e->ts('{branch_list_item}', $tsVars)) . '<br/>';
      }
      else {
        $branchVerSnippets[$branchVer] = trim($this->e->ts('{branch_list_item_patched}', $tsVars)) . '<br/>';
      }
    }

    uksort($branchVerSnippets, function ($a, $b) {
      return version_compare($a, $b);
    });
    return implode('', $branchVerSnippets);
  }

}
