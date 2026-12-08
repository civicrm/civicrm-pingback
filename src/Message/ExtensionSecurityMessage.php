<?php
namespace Pingback\Message;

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

    $lis = [];
    foreach ($matchedAdvisories as $advisoryId => $advisory) {
      $url = 'https://civicrm.org/advisory/' . strtolower($advisoryId);
      $title = $advisory['extensionTitle'];
      $risk = strtolower($advisory['securityRisk']);

      if (!empty($advisory['fixVersion'])) {
        $fixVer = is_array($advisory['fixVersion']) ? implode(', v', $advisory['fixVersion']) : $advisory['fixVersion'];
        $fixStatus = sprintf('fixed in v%s on %s', $fixVer, $advisory['publicationDate']);
      }
      else {
        $fixStatus = sprintf('no fix available as of %s', $advisory['publicationDate']);
      }

      $linkHtml = Widget::extLink($advisoryId, $url);
      $titleHtml = htmlentities($title);
      $metaHtml = HTML::em(text: sprintf('%s; %s', $risk, $fixStatus));

      $lis[] = HTML::li(raw: sprintf('%s: %s (%s)', $linkHtml, $titleHtml, $metaHtml));
    }

    $ulHtml = HTML::ul(raw: $lis);
    $p1 = HTML::p(text: 'Advisories have been issued for the following extensions:');
    $p2 = HTML::p(text: 'These extensions have been used recently on your system. Please apply updates or take other steps to limit the effect.');
    $p3 = HTML::p(raw: sprintf('(%s)', HTML::em(raw: [
      'In most systems, this message is updated every 3 days. To update immediately, please call APIv3\'s ',
      HTML::code(text: 'Job.versionCheck'),
      '.',
    ])));

    $messageHtml = implode('', [$p1, $ulHtml, $p2, $p3]);

    return [
      [
        'name' => 'extension-advisory',
        'severity' => Severity::max($severities),
        'title' => 'Extension Security Advisory',
        'message' => $messageHtml,
      ],
    ];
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
