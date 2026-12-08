<?php

namespace Pingback;

class Arrays {

  public static function countWhereKV(array $items, callable $filter): int {
    $count = 0;
    foreach ($items as $key => $value) {
      if ($filter($key, $value)) {
        $count++;
      }
    }
    return $count;
  }

  /**
   * Builds an array-tree which indexes the records in an array.
   *
   * @param string[] $keys
   *   Properties by which to index.
   * @param object|array $records
   *
   * @return array
   *   Multi-dimensional array, with one layer for each key.
   */
  public static function index($keys, $records) {
    $final_key = array_pop($keys);

    $result = [];
    foreach ($records as $record) {
      $node = &$result;
      foreach ($keys as $key) {
        if (is_array($record)) {
          $keyvalue = $record[$key] ?? NULL;
        }
        else {
          $keyvalue = $record->{$key} ?? NULL;
        }
        if (isset($node[$keyvalue]) && !is_array($node[$keyvalue])) {
          $node[$keyvalue] = [];
        }
        $node = &$node[$keyvalue];
      }
      if (is_array($record)) {
        $node[$record[$final_key]] = $record;
      }
      else {
        $node[$record->{$final_key}] = $record;
      }
    }
    return $result;
  }

  /**
   * Evaluate each item in the list. Concatenate the results.
   *
   * @param array $items
   *   Ex: ["a", "b"]
   * @param callable $filter
   *   Ex: fn($item) => "<li>$item</li>"
   * @param string $delimiter
   * @return string
   *   Ex: "<li>a</li><li>b</li>"
   */
  public static function mapImplode(array $items, callable $filter, string $delimiter = ''): string {
    return implode($delimiter, array_map($filter, $items));
  }

  /**
   * Evaluate each item in the list.
   *
   * Similar to array_map(), but the order matches the other variants of map.
   *
   * @param array $array
   * @param callable $func
   *   function($value): mixed
   * @return array
   */
  public static function map(array $array, callable $func): array {
    return array_map($func, $array);
  }

  /**
   * Evaluate each item in the list.
   *
   * Similar to array_map(), but guaranteed to provide two inputs ($key,$value).
   *
   * @param array $array
   * @param callable $func
   *   function($key, $value): mixed
   * @return array
   */
  public static function mapKV(array $array, callable $func): array {
    return array_map($func, array_keys($array), array_values($array));
  }

  /**
   * Evaluate each item in the list (via mapKV). Concatenate the results.
   *
   * @param array $items
   * @param callable $filter
   * @param string $delimiter
   * @return string
   */
  public static function mapImplodeKV(array $items, callable $filter, string $delimiter = '') {
    return implode($delimiter, static::mapKV($items, $filter));
  }

}
