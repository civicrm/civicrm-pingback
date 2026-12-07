<?php

namespace Pingback\Report;

use Pingback\PingbackSubmission;
use Symfony\Component\HttpFoundation\Request;

class DevPreviewReportTest extends \PHPUnit\Framework\TestCase {

  public function getExamples() {
    $es = [];

    $es[] = ['format=devPreview&versionsFile=ex1.json&versions=5.0.0,5.0.beta1,4.7.32,4.7.31,4.7.29,4.6.36,4.6.32,4.5.10', 'DevPreview-ex1-a.html'];

    return $es;
  }

  /**
   * @param string $getArgs
   *   Ex: 'format=devPreview&versions=1.2.3.4'.
   * @param string $expectHtmlFile
   * @dataProvider getExamples
   */
  public function testExampleFile($getArgs, $expectHtmlFile) {
    $request = Request::create('http://localhost/?' . $getArgs);
    // $pingback = new PingbackSubmission(); // TODO, inject sample pingback
    $report = new DevPreviewReport($request);
    $response = $report->handleRequest();
    $expectHtml = file_get_contents($this->createPath($expectHtmlFile));
    $this->assertEquals($expectHtml, $response->getContent());
  }

  /**
   * @param string $extVersion
   * @param bool $expectMessage
   * @dataProvider getExtensionMessageExamples
   */
  public function testExtensionMessages(string $extVersion, bool $expectMessage) {
    $queryString = "format=devPreviewJson&versionsFile=ex1.json&versions=5.0.0&ext_org.example.foobar=" . urlencode($extVersion);
    $request = Request::create('http://localhost/?' . $queryString);
    // $pingback = new PingbackSubmission();
    // $pingback->extensions[] = [];
    // $pingback->extensions[] = ['name' => 'org.example.foobar', 'enabled' => 1, 'versions' => $extVersion];

    $response = DevPreviewReport::generate($request);
    $this->assertEquals(200, $response->getStatusCode());

    $output = json_decode($response->getContent(), TRUE);
    $this->assertIsArray($output);
    $this->assertArrayHasKey('5.0.0', $output);

    if ($expectMessage) {
      $this->assertArrayHasKey('org.example.foobar', $output['5.0.0']);
      $this->assertEquals('org.example.foobar', $output['5.0.0']['org.example.foobar']['name']);
      $this->assertEquals('Extension Security: Foobar', $output['5.0.0']['org.example.foobar']['title']);
      $this->assertMatchesRegularExpression('/Foobar .* is vulnerable to SQL injection./', $output['5.0.0']['org.example.foobar']['message']);
      $this->assertStringContainsString('https://civicrm.org/fixme', $output['5.0.0']['org.example.foobar']['message']);
    }
    else {
      $this->assertArrayNotHasKey('org.example.foobar', $output['5.0.0']);
    }
  }

  public function testExtensionMessagesHtml() {
    $queryString = "format=devPreviewHtml&versionsFile=ex1.json&versions=5.0.0&ext_org.example.foobar=1.8";
    $request = Request::create('http://localhost/?' . $queryString);

    $response = DevPreviewReport::generate($request);
    $this->assertEquals(200, $response->getStatusCode());

    $content = $response->getContent();
    $this->assertStringContainsString('5.0.0:org.example.foobar:name', $content);
    $this->assertMatchesRegularExpression('/Foobar .* is vulnerable to SQL injection./', $content);

  }

  public function getExtensionMessageExamples() {
    return [
      'v1.0.0 (unaffected, before startVersion)' => ['1.0.0', FALSE],
      'v1.8 (vulnerable, within startVersion and fixVersion)' => ['1.8', TRUE],
      'v1.9 (fixed, at fixVersion)' => ['1.9', FALSE],
    ];
  }

  protected function createPath($file) {
    return __DIR__ . DIRECTORY_SEPARATOR . $file;
  }

}

