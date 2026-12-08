<?php
namespace Pingback\Message;

use Pingback\E;
use Pingback\HTML;
use Pingback\PingbackSubmission;
use Pingback\VersionAnalyzer;
use Pingback\VersionNumber;
use Pingback\Widget;

class PatchMessage implements MessageInterface {

  public function __construct(protected E $e, protected VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {}

  /**
   * Generate a message about your -patch- version. Are you up-to-date with the current `MAJOR.MINOR.PATCH`? What are you missing out on?
   *
   * @return array
   */
  public function createMessages(): array {
    $e = $this->e;
    $va = $this->va;
    $userVer = $this->pingback->getVersion();
    $tsVars = [
      '{userVer}' => htmlentities($userVer),
      '{userBranch}' => htmlentities(VersionNumber::getMinor($userVer)),
      '{patchList}' => $this->createPatchList(),
    ];

    if ($va->isCurrentInBranch($userVer)) {
      return [];
    }
    elseif (!$va->isSecureVersion($userVer)) {
      return [
        [
          'name' => 'patch',
          'severity' => 'critical',
          'title' => $e->ts('{patch_insecure_title}'),
          'message' => $e->ts('{patch_insecure_message}', $tsVars) . Widget::stalenessWarning($userVer, $e),
        ],
      ];
    }
    else {
      return [
        [
          'name' => 'patch',
          'severity' => $va->findHighestPatchSeverity($userVer),
          'title' => $e->ts('{patch_normal_title}'),
          'message' => $e->ts('{patch_normal_message}', $tsVars) . Widget::stalenessWarning($userVer, $e),
        ],
      ];
    }
  }

  /**
   * Create an HTML formatted list of patches, starting from userVer
   * [exclusive] up to the latest release in the same X.Y (inclusive).
   *
   * @return string
   *   HTML <UL> listing which identifies each of the patches
   */
  protected function createPatchList(): string {
    $e = $this->e;
    $va = $this->va;
    $userVer = $this->pingback->getVersion();

    $parts = [];
    foreach ($va->findPatchReleases($userVer) as $release) {
      $tsVars = [
        '{version}' => Widget::extLink(
          $release['version'] . (empty($release['security']) ? '' : ' ' . $this->e->ts('(security)')),
          'https://download.civicrm.org/about/' . $release['version']
        ),
        '{date}' => isset($release['date']) ? htmlentities($release['date']) : '',
        '{message}' => $release['message'] ?? '',
      ];

      if (empty($release['message'])) {
        $parts[] = HTML::li(raw: $e->ts('{version} ({date})', $tsVars));
      }
      else {
        $parts[] = HTML::li(raw: $e->ts('{version} ({date}): {message}', $tsVars));
      }
    }
    return HTML::ul(raw: $parts);
  }

}
