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

  public static function stalenessWarning($version, E $e): string {
    // Ideally, a future version of CiviCRM improves the built-in UX. When that happens, we can skip this message.
    if (version_compare($version, '6666.fixme', '>=')) {
      return '';
    }

    // How to refresh the message? Give textual notes, or live JS button? Debatable on multiple fronts.
    $refreshNote = 'To check again, please call APIv3\'s <code>Job.versionCheck</code>.';
    $refreshButton = NULL;

//     // This appears to work, but we should roll-out as a distinct change to the messaging ssytem.
//     if (FALSE && version_compare($version, '6.0', '>=')) {
//       // I don't care enough to test JS widget on ancient UI's.
//       $buttonClass = 'system-status-version-check-button';
//       $refreshButton = HTML::a(
//         attrs: ['class' => $buttonClass],
//         text: $e->ts('{refresh_now}')
//       );
//       $refreshButton .= <<<EOSCRIPT
// <script>
//   CRM.$('a.$buttonClass').on('click', function(e) {
//     e.preventDefault();
//     CRM.api3('Job', 'version_check').then(function(r) {
//       window.location.reload();
//     });
//   });
// </script>
// EOSCRIPT;
//     }

    return HTML::p(raw: $e->ts('{message_staleness_warning}', [
      '{now}' => gmdate("Y-m-d H:i:s") . " UTC\n",
      '{refresh_blurb}' => $refreshButton ?? $refreshNote,
    ]));
  }

}
