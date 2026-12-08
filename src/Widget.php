<?php

namespace Pingback;

class Widget {

  /**
   * Create an external link.
   *
   * @param string $label
   *   Basic string (non-HTML)
   * @param string $url
   *   Basic string (non-HTML)
   * @param string $target
   * @return string
   */
  public static function extLink($label, $url, $target = '_blank'): string {
    return sprintf("<a href=\"%s\" target=\"%s\">%s</a>", htmlentities($url), htmlentities($target), htmlentities($label));
  }

}
