<?php
namespace Pingback\Report;

use Pingback\E as E;
use Pingback\PingbackSubmission;
use Pingback\Responses;
use Pingback\VersionsFile;
use Pingback\VersionNumber;
use Symfony\Component\HttpFoundation\Request;

/**
 * Class DevPreviewReport
 * @package Pingback\Report
 *
 * This report provides a developer-oriented preview of how the upgrade messages
 * are rendered across many different versions.
 */
class DevPreviewReport extends ReportBase {

  /**
   * Send an HTML document with the executive summary.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   * @param array{pingback: \Pingback\PingbackSubmission} $options
   * @return \Symfony\Component\HttpFoundation\Response
   */
  public static function generate(Request $request, array $options = []) {
    $report = new static($request, $options['pingback'] ?? NULL);
    return $report->handleRequest();
  }

  /**
   * @var \Symfony\Component\HttpFoundation\Request
   */
  protected $request;

  /**
   * @var \Pingback\PingbackSubmission|null
   */
  protected $pingback;

  public function __construct(Request $request, ?PingbackSubmission $pingback = NULL) {
    $this->request = $request;
    $this->pingback = $pingback ?? \Pingback\PingbackSubmission::parseGetRequest($request->getQueryString());
    // $this->pingback = $pingback;
  }

  public function handleRequest() {
    $versions = explode(',', $this->request->get('versions', '5.0.0,5.0.beta1,4.7.32,4.7.29,4.6.36,4.6.32,4.5.10'));

    $msgs = [];
    foreach ($versions as $version) {
      VersionNumber::assertWellFormed($version);
      $fakeRequest = new Request([
        'format' => 'summary',
        'version' => $version,
      ]);

      $sr = new SummaryReport($fakeRequest, VersionsFile::getFileName($this->request->get('versionsFile', '')), $this->pingback);
      $msgs[$version] = json_decode($sr->handleRequest()->getContent(), 1);
    }

    switch ($this->request->get('format')) {
      case 'devPreview':
      case 'devPreviewHtml':
        $buf = [];
        foreach ($msgs as $version => $verMsgs) {
          $buf[] = self::renderMessages($version, $verMsgs);
        }
        return Responses::basicHtml(implode("\n<br/><hr/><br/>\n", $buf));

      case 'devPreviewJson':
        return Responses::json($msgs);

      case 'devPreviewCsv':
        return Responses::csv(self::buildTable($msgs));

      default:
        throw new \RuntimeException('Unrecognized format');
    }
  }

  public static function renderMessages($version, $msgs) {
    $title = "Preview perspective of $version";
    $rows = [];

    if (empty($msgs)) {
      $rows[] = strtr("<tr><td>{version}</td><td><em>(No messages found)</em></td></tr>\n", [
        '{version}' => htmlentities($version),
      ]);
    }
    foreach ($msgs as $msg) {
      $fields = [];
      foreach ($msg as $k => $v) {
        $fields[] = strtr("<tr><td valign='top'><code>{version}:{msgName}:{key}</code></td><td valign='top'>{value}</td></tr>\n", [
          '{version}' => htmlentities($version),
          '{msgName}' => htmlentities($msg['name']),
          '{key}' => htmlentities($k),
          '{value}' => $v,
        ]);
      }
      $rows[] = implode('', $fields);
    }

    return strtr("<h1>{title}</h1>\n<table><tbody>\n{fields}</tbody></table>\n", [
      '{title}' => htmlentities($title),
      '{fields}' => implode('', $rows),
    ]);
  }

  /**
   * @param array $msgs
   *   Array(string $version => array $msgList)
   * @return array
   */
  public static function buildTable($msgs) {
    $rows = [];
    $rows[] = ['tgt.version', 'msg.name', 'msg.severity', 'msg.title', 'msg.message'];
    foreach ($msgs as $version => $verMsgs) {
      foreach ($verMsgs as $msg) {
        $rows[] = [$version, $msg['name'], $msg['severity'], $msg['title'], $msg['message']];
      }
    }
    return $rows;
  }

}
