<?php
namespace Pingback\Message;

use Pingback\Arrays;
use Pingback\E;
use Pingback\ExtensionAdvisories;
use Pingback\HTML;
use Pingback\PingbackSubmission;
use Pingback\Severity;
use Pingback\VersionAnalyzer;
use Pingback\Widget;

class ExtensionAdvisoryMessage implements MessageInterface {

  public function __construct(protected E $e, protected ?VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {}

  /**
   * Generate a status-message to identify recent security-advisories for extensions.
   *
   * This is a slightly particular framing -- when writing, the original aim was to communicate
   * if your system had an old/insecure extension installed. The pingback does tell us about
   * the insecure extension. However, (at time of writing) the pingbacks are updated
   * intermittently (e.g. every 3 days). If the admin intervenes (by upgrading or disabling
   * or deleting the extension), then they will still have the same message(s).
   *
   * This message is -targeted- because you probably need to know about the advisory. But it is
   * somewhat -noncommital- because we don't continuously monitor the state of each downstream system.
   *
   * @return array
   */
  public function createMessages(): array {
    if (!$this->pingback || empty($this->pingback->extensions)) {
      return [];
    }

    $advisories = ExtensionAdvisories::read();
    $matchedAdvisories = [];
    $severities = [];

    foreach ($this->pingback->extensions as $extensionPing) {
      foreach ($advisories as $advisoryId => $advisory) {
        if (ExtensionAdvisories::matchAdvisory($extensionPing, $advisory)) {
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
    $parts[] = HTML::p(raw: $this->e->ts('{message_staleness_warning}'));

    return [
      [
        'name' => 'extAdvisory',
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
