<?php
namespace Pingback\Report;

use Pingback\PingbackSubmission;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class ReportBase {

  final public static function run(Request $request): Response {
    $request->attributes->set('pingback', PingbackSubmission::createFromRequest($request));
    return static::generate($request);
  }

  abstract public static function generate(Request $request): ?Response;

}
