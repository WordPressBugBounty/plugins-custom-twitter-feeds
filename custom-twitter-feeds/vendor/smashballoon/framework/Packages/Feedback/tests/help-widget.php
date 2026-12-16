<?php

/**
 * Self-check for HelpWidget::client_timeout(), the seconds help-widget.js waits for a feature request:
 * the filtered server timeout (sb_feature_request_timeout) plus 10 s, at least 30 s, at most 120 s.
 *
 * Run: php Packages/Feedback/tests/help-widget.php (exit 1 on any failed check)
 *
 * @package Feedback
 */
// phpcs:disable -- test harness with minimal WordPress stubs.
namespace Smashballoon\TwitterFeed\Vendor\Smashballoon\Framework\Packages\Feedback;

\PHP_SAPI === 'cli' || exit;
define('ABSPATH', __DIR__ . '/');
function apply_filters($hook, $value)
{
    return 'sb_feature_request_timeout' === $hook && isset($GLOBALS['filtered']) ? $GLOBALS['filtered'] : $value;
}
function check($ok, $msg)
{
    if (!$ok) {
        fwrite(\STDERR, "FAIL {$msg}\n");
        exit(1);
    }
}
require dirname(__DIR__) . '/HelpWidget.php';
check(30 === HelpWidget::client_timeout(), 'default 15 s server timeout: the script waits 30 s');
$GLOBALS['filtered'] = 45;
check(55 === HelpWidget::client_timeout(), 'filtered 45 s: the script waits 55 s, not ' . HelpWidget::client_timeout());
$GLOBALS['filtered'] = \PHP_INT_MAX;
// xhr.timeout would overflow
check(120 === HelpWidget::client_timeout(), 'huge filtered value: capped at 120 s, not ' . HelpWidget::client_timeout());
$GLOBALS['filtered'] = -5;
check(30 === HelpWidget::client_timeout(), 'negative filtered value: at least 30 s');
$src = file_get_contents(dirname(__DIR__) . '/HelpWidget.php');
$js = file_get_contents(dirname(__DIR__) . '/assets/help-widget.js');
check(\false !== strpos($src, "'requestTimeout'   => self::client_timeout(),"), 'the script data does not send client_timeout()');
check(\false !== strpos($js, 'xhr.timeout = ( data.requestTimeout > 0 ? data.requestTimeout : 30 ) * 1000;'), 'help-widget.js does not wait requestTimeout seconds');
echo "help-widget: all checks passed\n";
