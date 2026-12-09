<?php

namespace Pingback;

class BranchAliases {

  /**
   * Get a list of branch-aliases.
   *
   * @return array
   *   Ex: ['dev' => 'master', 'rc' => '6.22', 'stable' => '6.21',  'esr0' => '6.16']
   */
  public static function read(): array {
    $cacheDir = static::getCacheDir();
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . 'aliases.txt';
    if (!file_exists($cacheFile) || (time() - filemtime($cacheFile) > 86400)) {
      $content = @file_get_contents('https://test.civicrm.org/duderino/feed/aliases.txt');
      if ($content !== FALSE) {
        file_put_contents($cacheFile, $content);
      }
    }

    if (!file_exists($cacheFile)) {
      throw new \RuntimeException('Failed to fetch or find cached aliases.txt');
    }

    $lines = file($cacheFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $branches = [];
    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === '' || $line[0] === '#') {
        continue;
      }
      $parts = explode('=', $line, 2);
      if (count($parts) === 2) {
        $alias = trim($parts[0]);
        $branch = trim($parts[1]);
        $branches[$alias] = $branch;
      }
    }
    return $branches;
  }

  public static function getCacheDir(): ?string {
    global $dbhost, $dbport, $dbname, $user, $pass;
    $parts = [$dbhost, $dbport, $dbname, $user, $pass, getenv('USER') ?: '', function_exists('posix_geteuid') ? posix_geteuid() : ''];
    $runtimeId = md5(implode(' ', $parts));
    $tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pingback-cache-' . $runtimeId;
    if (!is_dir($tmpDir)) {
      if (!mkdir($tmpDir)) {
        throw new \RuntimeException('Failed to prepare cache directory');
      }
    }
    return $tmpDir;
  }

}
