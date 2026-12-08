<?php
namespace Pingback;

class ExtensionSecurity {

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
        if (version_compare($version, $constraint[1], '>=') && version_compare($version, $constraint[2], '<=')) {
          return TRUE;
        }
      }
      elseif (!empty($constraint[0]) && isset($constraint[1])) {
        if (version_compare($version, $constraint[1], $constraint[0])) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

}
