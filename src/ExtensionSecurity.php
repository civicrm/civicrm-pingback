<?php
namespace Pingback;

class ExtensionSecurity {

  public static function read(): array {
    $jsonFile = dirname(__DIR__) . '/extension-security.json';
    $extensions = json_decode(file_get_contents($jsonFile), TRUE);
    if (!$extensions) {
      throw new \Exception("Failed to read $jsonFile");
    }
    return self::normalize($extensions);
  }

  public static function normalize(array $extensions): array {
    foreach ($extensions as $extensionKey => &$extension) {
      foreach ($extension['messages'] as &$message) {
        $message['severity'] ??= 'critical';
        $message['startVersion'] ??= '0';
        $message['name'] ??= md5(json_encode([$extensionKey, $message['startVersion'], $message['fixVersion'], $message['severity']]));
      }
    }
    return $extensions;
  }

  /**
   * @param array $extension
   * @param array $message
   * @return bool
   *   TRUE if $alert is relevant to $extension.
   */
  public static function matchMessage(array $extension, array $message): bool {
    if (empty($extension['version'])) {
      return FALSE;
    }
    $currentVer = $extension['version'];
    return version_compare($currentVer, $message['startVersion'], '>=') && version_compare($currentVer, $message['fixVersion'], '<');
  }

}
