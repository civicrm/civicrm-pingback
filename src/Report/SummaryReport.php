<?php
namespace Pingback\Report;

use Pingback\E as E;
use Pingback\Message\ExtensionSecurityMessage;
use Pingback\Message\PatchMessage;
use Pingback\Message\UpgradeMessage;
use Pingback\PingbackSubmission;
use Pingback\Responses;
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

  protected array $messages;

  public function __construct(Request $request, ?string $fileName = NULL, ?PingbackSubmission $pingback = NULL) {
    $this->va = new VersionAnalyzer(\Pingback\VersionsFile::read($fileName));
    $this->userVer = VersionNumber::getPatch($request->get('version', ''));
    $this->e = new E(dirname(dirname(__DIR__)) . '/messages', ['en_US']);
    VersionNumber::assertWellFormed($this->userVer);
    $this->pingback = $pingback;

    $this->messages = [
      new PatchMessage($this->e, $this->va, $this->userVer),
      new UpgradeMessage($this->e, $this->va, $this->userVer),
      new ExtensionSecurityMessage($this->e, $this->va, $this->pingback),
    ];
  }

  public function handleRequest() {
    $msgs = [];

    foreach ($this->messages as $message) {
      foreach ($message->createMessages() as $msg) {
        $msgs[$msg['name']] = $msg;
      }
    }

    return Responses::json($msgs);
  }

}
