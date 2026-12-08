<?php
namespace Pingback\Message;

use Pingback\Arrays;
use Pingback\E;
use Pingback\ExtensionSecurity;
use Pingback\HTML;
use Pingback\PingbackSubmission;
use Pingback\Severity;
use Pingback\VersionAnalyzer;
use Pingback\Widget;

class ExtensionSecurityMessage implements MessageInterface {

  public function __construct(protected E $e, protected ?VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {}

  /**
   * @return array
   */
  public function createMessages(): array {
    if (!$this->pingback || empty($this->pingback->extensions)) {
      return [];
    }

    $advisories = ExtensionSecurity::read();
    $matchedAdvisories = [];
    $severities = [];

    foreach ($this->pingback->extensions as $extensionPing) {
      foreach ($advisories as $advisoryId => $advisory) {
        if (ExtensionSecurity::matchAdvisory($extensionPing, $advisory)) {
          $matchedAdvisories[$advisoryId] = $advisory;
          $severities[] = static::mapSeverity($advisory['securityRisk'] ?? 'Critical');
        }
      }
    }
    ksort($matchedAdvisories);

    if (empty($matchedAdvisories)) {
      return [];
    }

    $parts = [];
    $parts[] = HTML::p(raw: $this->e->ts('{extension_advisory_found}'));
    $parts[] = HTML::ul(raw: Arrays::mapImplodeKV($matchedAdvisories,
      fn($k, $v) => HTML::li(raw: $this->renderAdvisoryItem($k, $v)))
    );
    $parts[] = HTML::p(raw: $this->e->ts('{extension_advisory_cta}'));

    // Ideally, the following usage note can be deprecated or replaced when a future version of CiviCRM provides nicer UX.
    $parts[] = HTML::p(raw: $this->e->ts('{extension_advisory_usage_note}'));

    return [
      [
        'name' => 'extension-advisory',
        'severity' => Severity::max($severities),
        'title' => $this->e->ts('{extension_advisory_title}'),
        'message' => implode("", $parts),
      ],
    ];
  }

  protected function renderAdvisoryItem(string $advisoryId, array $advisory): string {
    if (!empty($advisory['fixVersion'])) {
      $fixVer = is_array($advisory['fixVersion']) ? implode(', v', $advisory['fixVersion']) : $advisory['fixVersion'];
      $fixStatus = $this->e->ts('{extension_advisory_fixed}', [
        '{fixVer}' => $fixVer,
        '{date}' => $advisory['publicationDate'],
      ]);
    }
    else {
      $fixStatus = $this->e->ts('{extension_advisory_nofix}', [
        '{date}' => $advisory['publicationDate'],
      ]);
    }

    return $this->e->ts("{extension_advisory_item}", [
      '{saLink}' => Widget::extLink($advisoryId, 'https://civicrm.org/advisory/' . urlencode(strtolower($advisoryId))),
      '{extTitle}' => htmlentities($advisory['extensionTitle']),
      '{risk}' => htmlentities(strtolower($advisory['securityRisk'])),
      '{fixStatus}' => htmlentities($fixStatus),
    ]);
  }

  /**
   * @param string $securityRisk
   *   'Not Critical', 'Less Critical', 'Moderately Critical', etc
   *   Per https://www.drupal.org/drupal-security-team/security-risk-levels-defined
   * @return string
   *   'info', 'notice', 'warning', 'critical'
   */
  public static function mapSeverity(string $securityRisk): string {
    $risk = preg_replace('/[^a-z0-9]/i', '', strtolower($securityRisk));
    return match($risk) {
      'notcritical' => 'notice',
      default => 'critical',
    };
  }

}
