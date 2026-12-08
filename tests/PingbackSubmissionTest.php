<?php

namespace Pingback;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class PingbackSubmissionTest extends TestCase {

  public function testParsePostRequestWithRequestObject(): void {
    $request = Request::create(
      '/stable.php',
      'POST',
      [
        'sid' => 'test_sid_123',
        'hash' => 'test_hash_456',
        'uf' => 'Standalone',
        'version' => '5.70.0',
        'entities' => [
          ['name' => 'Contact', 'size' => 500],
        ],
        'extensions' => [
          ['name' => 'org.civicrm.flexmailer', 'enabled' => 1, 'version' => '1.0.0'],
        ],
      ]
    );

    $submission = PingbackSubmission::parsePostRequest($request);

    $this->assertInstanceOf(PingbackSubmission::class, $submission);
    $this->assertEquals('Standalone', $submission->stats['uf']);
    $this->assertEquals('5.70.0', $submission->stats['version']);
    $this->assertEquals('test_sid_123', $submission->stats['sid']);
    $this->assertEquals('test_hash_456', $submission->stats['hash']);
    $this->assertCount(1, $submission->entities);
    $this->assertEquals('Contact', $submission->entities[0]['name']);
    $this->assertCount(1, $submission->extensions);
    $this->assertEquals('org.civicrm.flexmailer', $submission->extensions[0]['name']);
  }

  public function testParseGetRequestWithRequestObject(): void {
    $request = Request::create(
      '/stable.php?uf=Drupal&version=4.7.0&Contact=1000&Contribution=500&ext_foo.bar=1.2.3'
    );

    $submission = PingbackSubmission::parseGetRequest($request);

    $this->assertInstanceOf(PingbackSubmission::class, $submission);
    $this->assertEquals('Drupal', $submission->stats['uf']);
    $this->assertEquals('4.7.0', $submission->stats['version']);

    $entityNames = array_column($submission->entities, 'name');
    $this->assertContains('Contact', $entityNames);
    $this->assertContains('Contribution', $entityNames);

    $this->assertCount(1, $submission->extensions);
    $this->assertEquals('foo.bar', $submission->extensions[0]['name']);
    $this->assertEquals('1.2.3', $submission->extensions[0]['version']);
  }

  public function testCreateFromRequestSelectsPostWhenSidOrHashPresent(): void {
    $_POST = [
      'sid' => 'global_sid_789',
      'hash' => 'global_hash_101',
      'uf' => 'WordPress',
      'version' => '5.65.0',
    ];
    $_GET = [];
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
    $submission = PingbackSubmission::createFromRequest($request);

    $this->assertInstanceOf(PingbackSubmission::class, $submission);
    $this->assertEquals('WordPress', $submission->stats['uf']);
    $this->assertEquals('global_sid_789', $submission->stats['sid']);

    // Clean up globals
    $_POST = [];
    $_GET = [];
  }

}
