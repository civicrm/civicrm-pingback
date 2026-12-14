<?php

namespace Pingback;

use PHPUnit\Framework\TestCase;

class DataRecorderTest extends TestCase {

  /**
   * @var string
   */
  protected $testBaseUrl;

  /**
   * @var \PDO
   */
  protected $pdo;

  protected function setUp(): void {
    parent::setUp();

    $baseUrl = $testBaseUrl ?? $GLOBALS['testBaseUrl'] ?? NULL;
    $this->assertNotEmpty($baseUrl, 'testBaseUrl must be defined in config.php');
    $this->testBaseUrl = rtrim($baseUrl, '/');

    $host = $dbhost ?? $GLOBALS['dbhost'] ?? '127.0.0.1';
    $port = $dbport ?? $GLOBALS['dbport'] ?? 3306;
    $db = $dbname ?? $GLOBALS['dbname'] ?? '';
    $dbUser = $user ?? $GLOBALS['user'] ?? '';
    $dbPass = $pass ?? $GLOBALS['pass'] ?? '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port ?: 3306, $db);
    $this->pdo = new \PDO($dsn, $dbUser, $dbPass, [
      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
      \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
    ]);
  }

  public function testPostRequestRecorded(): void {
    $postFile = __DIR__ . '/requests/post.json';
    $this->assertFileExists($postFile);

    $rawJson = file_get_contents($postFile);
    $postData = json_decode($rawJson, TRUE);
    $this->assertIsArray($postData);

    parse_str($postData['content'] ?? '', $params);

    $randomSid = 'test_post_' . bin2hex(random_bytes(10));
    $randomHash = md5($randomSid);
    $params['sid'] = $randomSid;
    $params['hash'] = $randomHash;

    $postBody = http_build_query($params);

    $url = $this->testBaseUrl . '/stable.php?format=summary';
    $response = $this->makeRequest('POST', $url, $postBody, ['Content-Type: application/x-www-form-urlencoded']);

    $this->assertEquals(200, $response['statusCode'], 'POST request to stable.php should return HTTP 200');

    $expectResponseKeys = ['patch', 'upgrade'];
    $parsedResponse = json_decode($response['body'], TRUE, JSON_THROW_ON_ERROR);
    $actualResponseKeys = array_keys($parsedResponse);
    $this->assertEquals([], array_diff($actualResponseKeys, $expectResponseKeys), "Response has unexpected keys");

    // Verify DB recording in stats table
    $stmt = $this->pdo->prepare('SELECT * FROM stats WHERE sid = :sid');
    $stmt->execute([':sid' => $randomSid]);
    $stat = $stmt->fetch();

    $this->assertNotEmpty($stat, 'Stat record should be created in stats table');
    $this->assertEquals('Standalone', $stat['uf']);
    $this->assertEquals('6.16.5', $stat['version']);
    $this->assertEquals('8.3.36', $stat['PHP']);
    $this->assertEquals('8.0.42', $stat['MySQL']);
    $this->assertEquals('en_US', $stat['lang']);

    // FIXME: Find a way to provision country.mmdb. Then make this assertion mandatory.
    if (file_exists('../country.mmdb')) {
      $this->assertNotEmpty($stat['geoip_isoCode'], 'Should resolve a country based on source IP');
    }
    // TIP: For unit-tests, check `config.tpl.php` for suggestions on how to mock GeoIP lookup.

    $statId = (int) $stat['id'];

    // Verify DB recording in entities table
    $stmtEnt = $this->pdo->prepare('SELECT * FROM entities WHERE stat_id = :stat_id');
    $stmtEnt->execute([':stat_id' => $statId]);
    $entities = $stmtEnt->fetchAll();

    $this->assertNotEmpty($entities, 'Entities records should be created in entities table');
    $this->assertCount(21, $entities);

    // Verify DB recording in extensions table
    $stmtExt = $this->pdo->prepare('SELECT * FROM extensions WHERE stat_id = :stat_id');
    $stmtExt->execute([':stat_id' => $statId]);
    $extensions = $stmtExt->fetchAll();

    $this->assertNotEmpty($extensions, 'Extensions records should be created in extensions table');
    $this->assertCount(34, $extensions);

    // Clean up test records
    $this->cleanupStatRecord($statId);
  }

  public function testGetRequestRecorded(): void {
    $getFile = __DIR__ . '/requests/get.txt';
    $this->assertFileExists($getFile);

    $rawGet = file_get_contents($getFile);
    $this->assertMatchesRegularExpression('/GET\s+(\/stable\.php\?[^\s]+)/', $rawGet);

    preg_match('/GET\s+(\/stable\.php\?[^\s]+)/', $rawGet, $matches);
    $queryString = parse_url($matches[1], PHP_URL_QUERY);
    parse_str($queryString, $params);

    $randomSid = 'test_get_' . bin2hex(random_bytes(10));
    $randomHash = md5($randomSid);
    $params['sid'] = $randomSid;
    $params['hash'] = $randomHash;
    $params['format'] = 'json';
    $params['ext_foo.bar'] = '1.2.3';

    $url = $this->testBaseUrl . '/stable.php?' . http_build_query($params);
    $response = $this->makeRequest('GET', $url);

    $this->assertEquals(200, $response['statusCode'], 'GET request to stable.php should return HTTP 200');

    $parsedResponse = json_decode($response['body'], TRUE, JSON_THROW_ON_ERROR);
    $this->assertEquals('5.75.0', $parsedResponse['5.75']['releases'][0]['version']);

    // Verify DB recording in stats table
    $stmt = $this->pdo->prepare('SELECT * FROM stats WHERE sid = :sid');
    $stmt->execute([':sid' => $randomSid]);
    $stat = $stmt->fetch();

    $this->assertNotEmpty($stat, 'Stat record should be created in stats table');
    $this->assertEquals('Drupal', $stat['uf']);
    $this->assertEquals('4.2.19', $stat['version']);
    $this->assertEquals('8.1.20', $stat['PHP']);
    $this->assertEquals('8.0.30', $stat['MySQL']);
    $this->assertEquals('en_US', $stat['lang']);

    // FIXME: Find a way to provision country.mmdb. Then make this assertion mandatory.
    if (file_exists('../country.mmdb')) {
      $this->assertNotEmpty($stat['geoip_isoCode'], 'Should resolve a country based on source IP');
    }

    $statId = (int) $stat['id'];

    // Verify DB recording in entities table
    $stmtEnt = $this->pdo->prepare('SELECT * FROM entities WHERE stat_id = :stat_id');
    $stmtEnt->execute([':stat_id' => $statId]);
    $entities = $stmtEnt->fetchAll();

    $this->assertNotEmpty($entities, 'Entities records should be created in entities table');
    $this->assertCount(20, $entities);

    // Verify DB recording in extensions table
    $stmtExt = $this->pdo->prepare('SELECT * FROM extensions WHERE stat_id = :stat_id');
    $stmtExt->execute([':stat_id' => $statId]);
    $extensions = $stmtExt->fetchAll();

    $this->assertNotEmpty($extensions, 'Extensions records should be created in extensions table');
    $this->assertCount(1, $extensions);
    $this->assertEquals('foo.bar', $extensions[0]['name']);
    $this->assertEquals(1, $extensions[0]['enabled']);
    $this->assertEquals('1.2.3', $extensions[0]['version']);

    // Clean up test records
    $this->cleanupStatRecord($statId);
  }

  public function testRequestsWithOnlyOneIdentifierAreFloodControlled(): void {
    foreach (['sid', 'hash'] as $identifier) {
      $value = $identifier === 'sid' ? 'test_sid_' . bin2hex(random_bytes(10)) : md5(random_bytes(10));
      $params = [
        $identifier => $value,
        'uf' => 'Standalone',
        'version' => '6.16.5',
      ];
      $url = $this->testBaseUrl . '/stable.php?format=json';
      $postBody = http_build_query($params);

      try {
        for ($i = 0; $i < 2; $i++) {
          $response = $this->makeRequest('POST', $url, $postBody, ['Content-Type: application/x-www-form-urlencoded']);
          $this->assertSame(200, $response['statusCode']);
          json_decode($response['body'], TRUE, 512, JSON_THROW_ON_ERROR);
        }

        $stmt = $this->pdo->prepare("SELECT id FROM stats WHERE `$identifier` = :identifier");
        $stmt->execute([':identifier' => $value]);
        $stat = $stmt->fetch();
        $this->assertNotEmpty($stat, "A request identified by {$identifier} should be recorded");
        $this->assertFalse($stmt->fetch(), "A duplicate request identified by {$identifier} should be blocked");
      }
      finally {
        $stmt = $this->pdo->prepare("SELECT id FROM stats WHERE `$identifier` = :identifier");
        $stmt->execute([':identifier' => $value]);
        while ($stat = $stmt->fetch()) {
          $this->cleanupStatRecord((int) $stat['id']);
        }
      }
    }
  }

  protected function makeRequest(string $method, string $url, ?string $body = NULL, array $headers = []): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
    curl_setopt($ch, CURLOPT_HEADER, TRUE);

    if (strtoupper($method) === 'POST') {
      curl_setopt($ch, CURLOPT_POST, TRUE);
      if ($body !== NULL) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
      }
    }

    if (!empty($headers)) {
      curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $response = curl_exec($ch);
    $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    return [
      'statusCode' => $statusCode,
      'body' => substr($response, $headerSize),
    ];
  }

  protected function cleanupStatRecord(int $statId): void {
    $this->pdo->prepare('DELETE FROM extensions WHERE stat_id = :id')->execute([':id' => $statId]);
    $this->pdo->prepare('DELETE FROM entities WHERE stat_id = :id')->execute([':id' => $statId]);
    $this->pdo->prepare('DELETE FROM stats WHERE id = :id')->execute([':id' => $statId]);
  }

}
