<?php
namespace Pingback\Report;

use Pingback\E as E;
use Pingback\Message\ExtensionAbandonedMessage;
use Pingback\Message\ExtensionAdvisoryMessage;
use Pingback\Message\PatchMessage;
use Pingback\Message\UpgradeMessage;
use Pingback\PingbackSubmission;
use Pingback\Responses;
use Pingback\VersionAnalyzer;
use Pingback\VersionNumber;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class SummaryReport extends ReportBase {

  /**
   * Send an HTML document with the executive summary.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   * @return \Symfony\Component\HttpFoundation\Response
   */
  public static function generate(Request $request): ?Response {
    try {
      $sr = new SummaryReport($request->attributes->get('pingback'), NULL);
      return $sr->handleRequest();
    }
    catch (\Exception $e) {
      error_log(sprintf("SummaryReport failed (%s): %s\n%s\n\nRequest:\n-GET Query: %s\nPOST Payload: %s\n",
        get_class($e), $e->getMessage(), $e->getTraceAsString(), http_build_query($request->query->all()), http_build_query($request->request->all())));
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
   * @var \Pingback\PingbackSubmission
   */
  protected $pingback;

  protected array $messageClasses = [
    PatchMessage::class,
    UpgradeMessage::class,
    ExtensionAdvisoryMessage::class,
    ExtensionAbandonedMessage::class,
  ];

  public function __construct(PingbackSubmission $pingback, ?string $fileName = NULL) {
    $this->va = new VersionAnalyzer(\Pingback\VersionsFile::read($fileName));
    $this->userVer = $pingback->getVersion();
    $this->e = new E(dirname(dirname(__DIR__)) . '/messages', ['en_US']);
    VersionNumber::assertWellFormed($this->userVer);
    $this->pingback = $pingback;
  }

  public function handleRequest() {
    $msgs = [];

    foreach ($this->messageClasses as $messageClass) {
      /** @var \Pingback\Message\MessageInterface $message */
      $message = new $messageClass($this->e, $this->va, $this->pingback);
      foreach ($message->createMessages() as $msg) {
        $msgs[$msg['name']] = $msg;
      }
    }

    return Responses::json($msgs);
  }

}
