<?php

namespace Pingback;

use GeoIp2\Database\Reader;

class GeoIP {

  /**
   * Simulate a REQUEST parameter called `geoip_isoCode`.
   *
   * @return void
   */
  public static function injectIsoCode(): void {
    try {
      $reader = new Reader('../country.mmdb');
      $geoloc = $reader->country($_SERVER['REMOTE_ADDR']);
      $_REQUEST['geoip_isoCode'] = $geoloc->country->isoCode;
    } catch (\Exception $e) {
      // Nothing to do, we just don't want a fatal error.
    }
  }

}
