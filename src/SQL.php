<?php

namespace Pingback;

class SQL {

  public static array $cache = [];

  /**
   * Get a reference to the MySQL connection (if available).
   * )
   * @return \mysqli|false
   */
  public static function link(): \mysqli|false {
    global $dbhost, $user, $pass, $dbname, $dbport;
    if (!isset(static::$cache[__FUNCTION__])) {
      static::$cache[__FUNCTION__] = @mysqli_connect($dbhost, $user, $pass, $dbname, $dbport);
    }
    return static::$cache[__FUNCTION__];
  }

  /**
   * Returns available fields and their data type from table schema
   * @param string $table
   * @return array
   *   Ex: ['id' => 'int', 'uf' => 'text']
   */
  public static function getFields(string $table): array {
    if (isset(self::$cache[__FUNCTION__][$table])) {
      return self::$cache[__FUNCTION__][$table];
    }

    $link = static::link();

    $info = [];
    $res = \mysqli_query($link, "DESCRIBE $table");
    while ($row = \mysqli_fetch_array($res)) {
      // Skip autofilled fields
      if ($row['Extra'] == 'auto_increment' || $row['Default'] == 'CURRENT_TIMESTAMP') {
        continue;
      }
      $info[$row['Field']] = strpos($row['Type'], 'int') !== FALSE ? 'int' : 'text';
    }

    self::$cache[__FUNCTION__][$table] = $info;
    return $info;
  }

  /**
   * Filter the values in `$record` to only include kes that are well-defined
   * for the target table.
   *
   * @param string $table
   *   Ex: 'stats'
   * @param array $record
   *   Ex: ['uf' => 'Drupal', 'bogus' => 'foo', 'PHP" => '8.9.10']
   * @return array
   *   Ex: ['uf' => 'Drupal', 'PHP" => '8.9.10'
   */
  public static function filterRecord(string $table, array $record): array {
    $fields = SQL::getFields($table);
    $result = [];
    foreach ($record as $field => $value) {
      if (isset($fields[$field])) {
        $result[$field] = $value;
      }
    }
    return $result;
  }

  /**
   * Insert a record into SQL.
   *
   * NOTE: This has a very peculiar behavior, where it quietly prefilters the `$record`
   * to focus on real SQL fields. If you have other fields, they are ignored.
   *
   * @param string $table
   * @param array $record
   * @return int|string
   */
  public static function insert(string $table, array $record) {
    $link = static::link();

    $fields = SQL::getFields($table);
    $params = SQL::formatParams($fields, $record);
    $sql = SQL::insertClause($table, $params) . 'VALUES (' . implode(', ', $params) . ')';
    if (!\mysqli_query($link, $sql)) {
      file_put_contents('/tmp/latest.log', \mysqli_error($link), FILE_APPEND);
    }
    return \mysqli_insert_id($link);
  }

  public static function insertMultiple(string $table, array $records): void {
    foreach ($records as $record) {
      self::insert($table, $record);
    }
  }

  /**
   * Build the insert clause of the sql query
   * @param string $table
   * @param array $fields
   * @return string
   */
  public static function insertClause($table, $fields) {
    return "INSERT INTO `$table` (`" . implode('`, `', array_keys($fields)) . '`) ';
  }

  /**
   * Build a list of sanitized params ready for insert
   *
   * @param array $fields
   * @param array $input
   * @param bool $pad
   * @return array
   */
  protected static function formatParams($fields, $input, $pad = FALSE) {
    $link = static::link();

    $params = [];
    foreach ($fields as $field => $type) {
      if (isset($input[$field])) {
        if ($type == 'int') {
          $params[$field] = (int) $input[$field];
        }
        else {
          $params[$field] = "'" . \mysqli_real_escape_string($link, $input[$field]) . "'";
        }
      }
      elseif ($pad) {
        $params[$field] = 'NULL';
      }
    }
    return $params;
  }

}
