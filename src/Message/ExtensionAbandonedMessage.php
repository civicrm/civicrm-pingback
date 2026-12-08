<?php
namespace Pingback\Message;

use Pingback\Arrays;
use Pingback\E;
use Pingback\HTML;
use Pingback\PingbackSubmission;
use Pingback\VersionAnalyzer;

class ExtensionAbandonedMessage implements MessageInterface {

  public function __construct(protected E $e, protected ?VersionAnalyzer $va, protected ?PingbackSubmission $pingback) {
  }

  /**
   * Generate a status-message to identify any abandoned extensions.
   *
   * @return array
   */
  public function createMessages(): array {
    if (!$this->pingback || empty($this->pingback->extensions)) {
      return [];
    }

    $allAbandoned = require dirname(__DIR__, 2) . '/data/extension-abandoned.php';
    $abandoned = [];
    foreach ($this->pingback->extensions as $extensionPing) {
      if (!empty($extensionPing['enabled']) && isset($allAbandoned[$extensionPing['name']])) {
        $abandoned[$extensionPing['name']] = $allAbandoned[$extensionPing['name']];
      }
    }
    ksort($abandoned);

    if (empty($abandoned)) {
      return [];
    }

    $parts = [];
    $parts[] = HTML::p(raw: $this->e->ts('{extension_abandoned_intro}'));
    $parts[] = HTML::ul(raw: Arrays::mapImplodeKV($abandoned,
      fn($k, $v) => HTML::li(raw: sprintf('<em>%s</em> (<code>%s</code>)', htmlentities($v['title']), htmlentities($k))))
    );
    $parts[] = HTML::p(raw: $this->e->ts('{extension_abandoned_footer}'));

    // Ideally, the following usage note can be deprecated or replaced when a future version of CiviCRM provides nicer UX.
    $parts[] = HTML::p(raw: $this->e->ts('{message_staleness_warning}'));

    return [
      [
        'name' => 'extAbandoned',
        'severity' => 'warning',
        'title' => $this->e->ts('{extension_abandoned_title}'),
        'message' => implode("", $parts),
      ],
    ];
  }

}
