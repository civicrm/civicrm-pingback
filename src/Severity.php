<?php

namespace Pingback;

class Severity {

  protected static $weights = [
    'info' => 10,
    'notice' => 20,
    'warning' => 30,
    'critical' => 40,
  ];

  public static function convertNameToWeight(string $severity): int {
    return static::$weights[$severity] ?? 0;
  }

  public static function compare($a, $b): int {
    return static::convertNameToWeight($a) <=> static::convertNameToWeight($b);
  }

  /**
   * @param string[] $names
   * @return string
   */
  public static function max(array $names): string {
    $max = 'info';
    foreach ($names as $name) {
      if (static::compare($name, $max) > 0) {
        $max = $name;
      }
    }
    return $max;
  }

}
