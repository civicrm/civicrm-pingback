<?php

namespace Pingback;

class SQL {

  /**
   * Returns available fields and their data type from table schema
   * @param string $table
   * @return array
   */
  public static function getFields(string $table): array {
    global $link;

    $info = [];
    $res = mysqli_query($link, "DESCRIBE $table");
    while ($row = mysqli_fetch_array($res)) {
      // Skip autofilled fields
      if ($row['Extra'] == 'auto_increment' || $row['Default'] == 'CURRENT_TIMESTAMP') {
        continue;
      }
      $info[$row['Field']] = strpos($row['Type'], 'int') !== FALSE ? 'int' : 'text';
    }
    return $info;
  }

}
