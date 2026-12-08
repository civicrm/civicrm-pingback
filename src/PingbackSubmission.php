<?php

namespace Pingback;

use Symfony\Component\HttpFoundation\Request;

class PingbackSubmission {

  public Request $request;

  /**
   * @var array|null
   *   Ex: ['uf' => 'Drupal', 'PHP' => '8.3.4']
   */
  public ?array $stats;

  /**
   * @var array|null
   *   Ex: [0 => ['stat_id' => 100, 'name' => 'Case', 'size' => 10]]
   */
  public ?array $entities;

  /**
   * @var array|null
   *  Ex: [0 => ['stat_id' => 100, 'name' => 'mymodule', 'enabled' => 1, 'version' => '1.2.3']]
   */
  public ?array $extensions;

  public ?int $id;

  public static function createFromRequest(Request $request): PingbackSubmission {
    if (!empty($request->request->get('sid')) || !empty($request->request->get('hash'))) {
      return static::parsePostRequest($request);
    }
    else {
      return static::parseGetRequest($request);
    }
  }

  public static function createMock(array $stats, array $entities = [], array $extensions = []): PingbackSubmission {
    $pingback = new PingbackSubmission();
    $pingback->stats = SQL::filterRecord('stats', $stats);
    $pingback->stats['geoip_isoCode'] = \Pingback\GeoIP::getIsoCode();
    $pingback->entities = $entities;
    $pingback->extensions = $extensions;
    return $pingback;
  }

  /**
   * CiviCRM 4.3 and later sends a POST request in array format
   * Which includes stats on installed components/extensions
   */
  public static function parsePostRequest(Request $request): PingbackSubmission {
    $pingback = new PingbackSubmission();
    $inputParams = array_merge($request->query->all(), $request->request->all());
    $pingback->stats = SQL::filterRecord('stats', $inputParams);
    $pingback->stats['geoip_isoCode'] = \Pingback\GeoIP::getIsoCode();
    $pingback->entities = $request->request->all()['entities'] ?? [];
    $pingback->extensions = $request->request->all()['extensions'] ?? [];
    return $pingback;
  }

  /**
   * CiviCRM 4.2 and earlier sent all params in the url of a GET request
   * It did not report on installed components/extensions
   */
  public static function parseGetRequest(Request $request): PingbackSubmission {
    $pingback = new PingbackSubmission();
    $inputParams = array_merge($request->query->all(), $request->request->all());
    $pingback->stats = SQL::filterRecord('stats', $inputParams);
    $pingback->stats['geoip_isoCode'] = \Pingback\GeoIP::getIsoCode();

    $entityTypes = [
      'Activity', 'Case', 'Contact', 'Contribution', 'ContributionPage',
      'ContributionProduct', 'Discount', 'Event', 'Friend', 'Grant', 'Mailing', 'Membership',
      'MembershipBlock', 'Participant', 'Pledge', 'PledgeBlock', 'PriceSetEntity',
      'Relationship', 'UFGroup', 'Widget',
    ];
    $entityStats = [];
    foreach ($entityTypes as $name) {
      if ($request->query->has($name)) {
        $entityStats[] = [
          'name' => $name,
          'size' => $request->query->get($name),
        ];
      }
    }
    $pingback->entities = $entityStats;
    $pingback->extensions = [];

    // The following notation is not historically used, but it can be handy for devPreview.
    // "?ext_foobar=1.2.3&ext_org.example.whizbang=4.5.6"
    $queryString = $request->getQueryString() ?? $request->server->get('QUERY_STRING') ?? '';
    if (preg_match_all('/(?:^|&)ext_([^=]+)=([^&]*)/', $queryString, $matches, PREG_SET_ORDER)) {
      foreach ($matches as $match) {
        $pingback->extensions[] = [
          'name' => urldecode($match[1]),
          'enabled' => 1,
          'version' => urldecode($match[2]),
        ];
      }
    }

    return $pingback;
  }

  /**
   * Get the CiviCRM version (normalized to `X.Y.Z`);
   *
   * @return string
   *   Ex: '4.5.6', '7.8.beta2'
   */
  public function getVersion(): string {
    if (!isset($this->stats['version'])) {
      throw new \Exception('Pingback to specify "version".');
    }
    return VersionNumber::getPatch($this->stats['version']);
  }

  public function save(): PingbackSubmission {
    $this->id = SQL::insert('stats', $this->stats);
    $addStatId = fn($r) => ['stat_id' => $this->id] + $r;

    if (!empty($this->entities)) {
      SQL::insertMultiple('entities', array_map($addStatId, $this->entities));
    }
    if (!empty($this->extensions)) {
      SQL::insertMultiple('extensions', array_map($addStatId, $this->extensions));
    }

    return $this;
  }

}
