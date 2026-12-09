<?php

namespace Pingback\Report;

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
    $response = DevPreviewReport::run($request);
    $expectHtml = file_get_contents($this->createPath($expectHtmlFile));
    $actualHtml = static::normalizeDateTime($response->getContent());
    $this->assertEquals($expectHtml, $actualHtml);
  }

  /**
   * @param string $extVersion
   * @param bool $expectMessage
   * @dataProvider getExtensionMessageExamples
   */
  public function testExtensionMessages(string $extVersion, bool $expectMessage) {
    $queryString = "format=devPreviewJson&versionsFile=ex1.json&versions=5.0.0&ext_action-provider=" . urlencode($extVersion);
    $request = Request::create('http://localhost/?' . $queryString);

    $response = DevPreviewReport::run($request);
    $this->assertEquals(200, $response->getStatusCode());

    $output = json_decode($response->getContent(), TRUE);
    $this->assertIsArray($output);
    $this->assertArrayHasKey('5.0.0', $output);

    if ($expectMessage) {
      $this->assertArrayHasKey('extAdvisory', $output['5.0.0']);
      $this->assertEquals('extAdvisory', $output['5.0.0']['extAdvisory']['name']);
      $this->assertEquals('Extension Security Advisory', $output['5.0.0']['extAdvisory']['title']);
      $this->assertStringContainsString('https://civicrm.org/advisory/civi-contrib-2026-01', $output['5.0.0']['extAdvisory']['message']);
      $this->assertStringContainsString('Action Provider', $output['5.0.0']['extAdvisory']['message']);
    }
    else {
      $this->assertArrayNotHasKey('extAdvisory', $output['5.0.0']);
    }
  }

  public function testExtensionMessagesHtml() {
    $queryString = "format=devPreviewHtml&versionsFile=ex1.json&versions=5.0.0&ext_action-provider=1.200";
    $request = Request::create('http://localhost/?' . $queryString);

    $response = DevPreviewReport::run($request);
    $this->assertEquals(200, $response->getStatusCode());

    $content = $response->getContent();
    $this->assertStringContainsString('5.0.0:extAdvisory:name', $content);
    $this->assertStringContainsString('Action Provider', $content);
  }

  public function getExtensionMessageExamples() {
    return [
      'v1.200 (vulnerable, <= 1.203)' => ['1.200', TRUE],
      'v1.204 (fixed, at fixVersion)' => ['1.204', FALSE],
    ];
  }

  protected function createPath($file) {
    return __DIR__ . DIRECTORY_SEPARATOR . $file;
  }

  protected function normalizeDateTime(string $blob): string {
    $blob = preg_replace('/\d\d\d\d-\d\d-\d\d \d\d:\d\d:\d\d/', 'YYYY-MM-DD HH:MM:SS', $blob);
    $blob = preg_replace('/\d\d\d\d-\d\d-\d\d \d\d:\d\d/', 'YYYY-MM-DD HH:MM', $blob);
    return $blob;
  }

}
