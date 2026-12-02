<?php

namespace Pingback;

use GeoIp2\Database\Reader;

class GeoIP {

  /**
   * Determine the country-of-origin for current request.
   *
   * @return string|null
   *   Ex: 'US'
   */
  public static function getIsoCode(): ?string {
    try {
      $reader = new Reader('../country.mmdb');
      $geoloc = $reader->country($_SERVER['REMOTE_ADDR']);
      return $geoloc->country->isoCode;
    }
    catch (\Exception $e) {
      // Nothing to do, we just don't want a fatal error.
      return NULL;
    }
  }

}
