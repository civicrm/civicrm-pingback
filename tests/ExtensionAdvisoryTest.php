<?php

namespace Pingback;

use Pingback\Message\ExtensionAdvisoryMessage;
use PHPUnit\Framework\TestCase;

class ExtensionAdvisoryTest extends TestCase {

  public function testRead() {
    $advisories = ExtensionAdvisories::read();
    $this->assertIsArray($advisories);
    $this->assertArrayHasKey('CIVI-CONTRIB-2026-01', $advisories);
    $this->assertEquals('action-provider', $advisories['CIVI-CONTRIB-2026-01']['extensionKey']);
  }

  /**
   * @dataProvider getVersionMatchExamples
   */
  public function testMatchVersion(string $version, array $affectVersion, bool $expectMatch) {
    $this->assertEquals($expectMatch, ExtensionAdvisories::matchVersion($version, $affectVersion));
  }

  public function getVersionMatchExamples() {
    return [
      '<= match' => ['1.200', [['<=', '1.203']], TRUE],
      '<= boundary match' => ['1.203', [['<=', '1.203']], TRUE],
      '<= no match' => ['1.204', [['<=', '1.203']], FALSE],
      'BETWEEN match' => ['3.0.2', [['BETWEEN', '3.0.0', '3.0.4']], TRUE],
      'BETWEEN lower boundary' => ['3.0.0', [['BETWEEN', '3.0.0', '3.0.4']], TRUE],
      'BETWEEN upper boundary' => ['3.0.4', [['BETWEEN', '3.0.0', '3.0.4']], TRUE],
      'BETWEEN below' => ['2.9.9', [['BETWEEN', '3.0.0', '3.0.4']], FALSE],
      'BETWEEN above' => ['3.0.5', [['BETWEEN', '3.0.0', '3.0.4']], FALSE],
    ];
  }

  public function testCreateMessagesMultipleAdvisories() {
    $pingback = PingbackSubmission::createMock(['version' => '5.0.0'], extensions: [
      ['name' => 'action-provider', 'enabled' => 1, 'version' => '1.200'],
      ['name' => 'searchactiondesigner', 'enabled' => 1, 'version' => '3.0.2'],
      // Fixed version, no advisory
      ['name' => 'form-processor', 'enabled' => 1, 'version' => '3.3.4'],
    ]);

    $e = new E(dirname(__DIR__) . '/messages', ['en_US']);
    $va = new VersionAnalyzer([]);
    $messageGen = new ExtensionAdvisoryMessage($e, $va, $pingback);
    $messages = $messageGen->createMessages();

    $this->assertCount(1, $messages);
    $msg = $messages[0];

    $this->assertEquals('extAdvisory', $msg['name']);
    $this->assertEquals('Extension Security Advisory', $msg['title']);
    $this->assertEquals('critical', $msg['severity']);

    $html = $msg['message'];
    $this->assertStringContainsString('<p>Advisories have been issued for the following extensions:</p>', $html);
    $this->assertStringContainsString('<li><a href="https://civicrm.org/advisory/civi-contrib-2026-01" target="_blank">CIVI-CONTRIB-2026-01</a>: Action Provider (<em>critical; fixed in v1.204 on 2026-12-02</em>)</li>', $html);
    $this->assertStringContainsString('<li><a href="https://civicrm.org/advisory/civi-contrib-2026-06" target="_blank">CIVI-CONTRIB-2026-06</a>: Search Action Designer (<em>moderately critical; fixed in v3.0.5 on 2026-12-02</em>)</li>', $html);
    $this->assertStringNotContainsString('CIVI-CONTRIB-2026-02', $html);
    $this->assertStringContainsString('<p>These extensions have been used recently on your system. Please apply updates or take other steps to limit the effect.</p>', $html);
    $this->assertStringContainsString('<p>(<em>In most systems, this message is updated every 3 days. To update immediately, please call APIv3\'s <code>Job.versionCheck</code>.</em>)</p>', $html);
  }

  public function testCreateMessagesNoMatchingAdvisories() {
    $pingback = PingbackSubmission::createMock(['version' => '5.0.0'], extensions: [
      ['name' => 'action-provider', 'enabled' => 1, 'version' => '1.204'],
    ]);

    $e = new E(dirname(__DIR__) . '/messages', ['en_US']);
    $va = new VersionAnalyzer([]);
    $messageGen = new ExtensionAdvisoryMessage($e, $va, $pingback);
    $messages = $messageGen->createMessages();

    $this->assertEmpty($messages);
  }

  public function testValidJson(): void {
    $advisories = ExtensionAdvisories::read();
    foreach ($advisories as $advisoryId => $advisory) {
      $this->assertEquals('valid', ExtensionAdvisories::checkAdvisory($advisoryId, $advisory));
    }
  }

  /**
   * @dataProvider getCheckAdvisoryExamples
   */
  public function testCheckAdvisory(string $advisoryId, array $advisory, string $expectedResult): void {
    $this->assertEquals($expectedResult, ExtensionAdvisories::checkAdvisory($advisoryId, $advisory));
  }

  public function getCheckAdvisoryExamples(): array {
    $validAdvisory = [
      'extensionKey' => 'my-ext',
      'extensionTitle' => 'My Extension',
      'securityRisk' => 'Critical',
      'affectVersion' => [['<=', '1.0.0']],
      'fixVersion' => ['1.0.1'],
      'publicationDate' => '2026-12-02',
    ];

    return [
      'valid' => ['CIVI-CONTRIB-2026-01', $validAdvisory, 'valid'],
      'invalid id' => ['INVALID-ID', $validAdvisory, 'invalid-id'],
      'missing extensionKey' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['extensionKey' => '']), 'invalid-extensionKey'],
      'missing extensionTitle' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['extensionTitle' => '']), 'invalid-extensionTitle'],
      'missing securityRisk' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['securityRisk' => '']), 'invalid-securityRisk'],
      'invalid affectVersion op' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['affectVersion' => [['INVALID', '1.0.0']]]), 'invalid-affectVersion'],
      'invalid affectVersion between missing param' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['affectVersion' => [['BETWEEN', '1.0.0']]]), 'invalid-affectVersion'],
      'invalid publicationDate' => ['CIVI-CONTRIB-2026-01', array_merge($validAdvisory, ['publicationDate' => '2026/12/02']), 'invalid-publicationDate'],
    ];
  }

}
