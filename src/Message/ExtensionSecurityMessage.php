<?php
namespace Pingback\Message;

use Pingback\E;
use Pingback\ExtensionSecurity;
use Pingback\PingbackSubmission;
use Pingback\Severity;
use Pingback\VersionAnalyzer;
use function Pingback\Report\_li;
use function Pingback\Report\_list;

class ExtensionSecurityMessage {

  public function __construct(protected E $e, protected ?VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {}

  /**
   * @return array
   */
  public function createMessages(): array {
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

}
