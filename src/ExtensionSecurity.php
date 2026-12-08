<?php
namespace Pingback;

class ExtensionSecurity {

  const OPERATORS = ['>', '>=', '<', '<=', '=', '!=', 'BETWEEN'];

  public static function read(?string $jsonFile = NULL): array {
    $jsonFile ??= dirname(__DIR__) . '/extension-advisories.json';
    $advisories = json_decode(file_get_contents($jsonFile), TRUE);
    if (!$advisories) {
      throw new \Exception("Failed to read $jsonFile");
    }
    return $advisories;
  }

  /**
   * FIXME: Document array shapes
   *
   * @param array $extensionPing
   * @param array $advisory
   * @return bool
   *   TRUE if $advisory is relevant to $extensionPing.
   */
  public static function matchAdvisory(array $extensionPing, array $advisory): bool {
    // FIXME: Allow advisories to indicate they apply to "enabled" vs "disabled" extensions.
    if (empty($extensionPing['enabled']) || empty($extensionPing['version']) || empty($extensionPing['name'])) {
      return FALSE;
    }
    if ($extensionPing['name'] !== $advisory['extensionKey']) {
      return FALSE;
    }
    return static::matchVersion($extensionPing['version'], $advisory['affectVersion'] ?? []);
  }

  /**
   * FIXME: Document array shapes
   *
   * @param string $version
   * @param array $affectVersions
   * @return bool
   */
  public static function matchVersion(string $version, array $affectVersions): bool {
    if (!VersionNumber::isWellFormed($version)) {
      return FALSE;
    }
    foreach ($affectVersions as $constraint) {
      $op = strtoupper($constraint[0] ?? '');

      if ($op === 'BETWEEN') {
        if (count($constraint) !== 3) {
          throw new \RuntimeException("Malformed extension-advisory. Constraints with BETWEEN require two parameters.");
        }
        if (version_compare($version, $constraint[1], '>=') && version_compare($version, $constraint[2], '<=')) {
          return TRUE;
        }
      }
      elseif (in_array($op, static::OPERATORS)) {
        if (count($constraint) !== 2) {
          throw new \RuntimeException("Malformed extension-advisory. Constraints require one parameter.");
        }
        if (version_compare($version, $constraint[1], $constraint[0])) {
          return TRUE;
        }
      }
      else {
        throw new \RuntimeException("Malformed extension-advisory. Unknown operator.");
      }
    }
    return FALSE;
  }

  public static function checkAdvisory(string $advisoryId, array $advisory): string {
    if (!preg_match('/^CIVI-(CONTRIB|SA)-\d{4}-\d{2}$/', $advisoryId)) {
      return 'invalid-id';
    }
    if (empty($advisory['extensionKey']) || !is_string($advisory['extensionKey'])) {
      return 'invalid-extensionKey';
    }
    if (empty($advisory['extensionTitle']) || !is_string($advisory['extensionTitle'])) {
      return 'invalid-extensionTitle';
    }
    if (empty($advisory['securityRisk']) || !is_string($advisory['securityRisk'])) {
      return 'invalid-securityRisk';
    }
    if (!isset($advisory['affectVersion']) || !is_array($advisory['affectVersion'])) {
      return 'invalid-affectVersion';
    }
    foreach ($advisory['affectVersion'] as $constraint) {
      if (!is_array($constraint)) {
        return 'invalid-affectVersion';
      }
      $op = strtoupper($constraint[0] ?? '');
      if ($op === 'BETWEEN') {
        if (count($constraint) !== 3 || !is_string($constraint[1]) || !is_string($constraint[2])) {
          return 'invalid-affectVersion';
        }
      }
      elseif (in_array($op, static::OPERATORS)) {
        if (count($constraint) !== 2 || !is_string($constraint[1])) {
          return 'invalid-affectVersion';
        }
      }
      else {
        return 'invalid-affectVersion';
      }
    }
    if (isset($advisory['fixVersion'])) {
      if (!is_string($advisory['fixVersion']) && !is_array($advisory['fixVersion'])) {
        return 'invalid-fixVersion';
      }
    }
    if (empty($advisory['publicationDate']) || !is_string($advisory['publicationDate']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $advisory['publicationDate'])) {
      return 'invalid-publicationDate';
    }

    return 'valid';
  }

}
