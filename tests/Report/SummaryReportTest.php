<?php

namespace Pingback\Report;

use Pingback\PingbackSubmission;
use Symfony\Component\HttpFoundation\Request;

class SummaryReportTest extends \PHPUnit\Framework\TestCase {

  public function getExamples() {
    $es = [];

    // $es[] = ['mockDataFile.json', 'userVersion', 'msgName', 'expectedSeverity', 'expectedTitle'];

    $es[] = ['ex1.json', '5.0.0', 'patch', NULL, NULL];
    $es[] = ['ex1.json', '5.0.alpha1', 'patch', 'notice', 'CiviCRM Patch Available'];

    $es[] = ['ex1.json', '4.7.32', 'patch', NULL, NULL];
    $es[] = ['ex1.json', '4.7.31', 'patch', 'notice', 'CiviCRM Patch Available'];
    $es[] = ['ex1.json', '4.7.29', 'patch', 'warning', 'CiviCRM Patch Available'];
    $es[] = ['ex1.json', '4.7.25', 'patch', 'critical', 'CiviCRM Security Patch Needed'];

    $es[] = ['ex1.json', '4.6.36', 'patch', NULL, NULL];
    $es[] = ['ex1.json', '4.6.34', 'patch', 'notice', 'CiviCRM Patch Available'];
    $es[] = ['ex1.json', '4.6.32', 'patch', 'critical', 'CiviCRM Security Patch Needed'];

    $es[] = ['ex1.json', '5.0.0', 'upgrade', NULL, NULL];
    $es[] = ['ex1.json', '5.0.alpha1', 'upgrade', NULL, NULL];

    $es[] = ['ex1.json', '4.7.31', 'upgrade', 'notice', 'CiviCRM Upgrade Available'];
    $es[] = ['ex1.json', '4.7.29', 'upgrade', 'notice', 'CiviCRM Upgrade Available'];
    $es[] = ['ex1.json', '4.6.36', 'upgrade', 'notice', 'CiviCRM Upgrade Available'];
    $es[] = ['ex1.json', '4.5.10', 'upgrade', 'critical', 'CiviCRM Security Upgrade Needed'];

    $es[] = ['ex3.json', '5.9.1', 'upgrade', 'critical', 'CiviCRM Security Upgrade Needed'];
    $es[] = ['ex3.json', '5.10.4', 'upgrade', 'warning', 'CiviCRM Version End-of-Life'];
    $es[] = ['ex3.json', '5.11.0', 'upgrade', 'warning', 'CiviCRM Upgrade Available'];

    return $es;
  }

  /**
   * @param string $jsonFile
   * @param string $version
   * @param string $msgName
   * @param string $expectSeverity
   * @param string $expectTitle
   * @dataProvider getExamples
   */
  public function testSeverityAndTitle($jsonFile, $version, $msgName, $expectSeverity, $expectTitle) {
    $pingback = PingbackSubmission::createMock([
      'version' => $version,
    ]);
    $report = new SummaryReport($pingback, dirname(__DIR__) . DIRECTORY_SEPARATOR . $jsonFile);
    $response = $report->handleRequest();
    $output = json_decode($response->getContent(), 1);

    $msg = sprintf('(fullResponse=%s)', $response->getContent());

    if ($expectSeverity === NULL && $expectTitle === NULL) {
      $this->assertTrue(!isset($output[$msgName]));
    }
    else {
      $this->assertEquals($msgName, $output[$msgName]['name'], $msg);
      $this->assertEquals($expectSeverity, $output[$msgName]['severity'], $msg);
      $this->assertEquals($expectTitle, $output[$msgName]['title'], $msg);
    }
  }

  /**
   * @return array
   */
  public function getVersionNumbers() {
    return [
      ['4.5.beta1'],
      ['4.5.0'],
      ['4.5.10'],
      ['4.6.alpha1'],
      ['4.6.0'],
      ['4.6.99'],
      ['4.7.alpha2'],
      ['4.7.0'],
      ['4.7.28'],
      ['5.0.beta1'],
      ['5.0.0'],
      ['5.0.1'],
      ['5.999.beta1'],
      ['5.999.0'],
    ];
  }

  /**
   * This is a superficial test to ensure that everything is well-formed
   * and not crashy (when using the default `versions.json` config).
   *
   * @param string $version
   * @dataProvider getVersionNumbers
   */
  public function testWellFormedWithDefaultData($version) {
    $validSeverities = ['info', 'notice', 'warning', 'critical'];

    $pingback = PingbackSubmission::createMock([
      'version' => $version,
    ]);
    $report = new SummaryReport($pingback);
    $response = $report->handleRequest();
    $this->assertTrue(!empty($response->getContent()));
    $this->assertEquals(200, $response->getStatusCode());
    $msgs = json_decode($response->getContent(), 1);
    $this->assertTrue(is_array($msgs));
    foreach ($msgs as $msgName => $msg) {
      $this->assertEquals($msgName, $msg['name']);
      $this->assertTrue(!empty($msg['title']));
      $this->assertTrue(!empty($msg['message']));
      $this->assertTrue(in_array($msg['severity'], $validSeverities));
    }
  }

  /**
   * @param string $extVersion
   * @param bool $expectMessage
   * @dataProvider getExtensionMessageExamples
   */
  public function testExtensionMessages(string $extVersion, bool $expectMessage) {
    $stats = [
      'version' => '5.0.0',
    ];

    $request = new Request(['format' => 'summary', ...$stats]);
    $pingback = PingbackSubmission::createMock($stats, extensions: [
      [
        'name' => 'action-provider',
        'enabled' => 1,
        'version' => $extVersion,
      ],
    ]);

    $response = SummaryReport::generate($request, ['pingback' => $pingback]);
    $output = json_decode($response->getContent(), TRUE);

    if ($expectMessage) {
      $this->assertArrayHasKey('extension-advisory', $output);
      $this->assertEquals('extension-advisory', $output['extension-advisory']['name']);
      $this->assertEquals('Extension Security Advisory', $output['extension-advisory']['title']);
      $this->assertEquals('critical', $output['extension-advisory']['severity']);
      $this->assertStringContainsString('https://civicrm.org/advisory/civi-contrib-2026-01', $output['extension-advisory']['message']);
      $this->assertStringContainsString('CIVI-CONTRIB-2026-01', $output['extension-advisory']['message']);
      $this->assertStringContainsString('Action Provider', $output['extension-advisory']['message']);
      $this->assertStringContainsString('critical; fixed in v1.204 on 2026-12-02', $output['extension-advisory']['message']);
    }
    else {
      $this->assertArrayNotHasKey('extension-advisory', $output);
    }
  }

  public function getExtensionMessageExamples() {
    return [
      'v1.200 (vulnerable, <= 1.203)' => ['1.200', TRUE],
      'v1.204 (fixed, at fixVersion)' => ['1.204', FALSE],
    ];
  }

}
