<?php
// Isolated installer fixture. No HTTP, disk changes or real WordPress options.
define('ABSPATH', __DIR__);
define('WP_CONTENT_DIR', '/test/wp-content');
define('DFG_SLUG', 'dfg');
function get_template() { return 'ugolini-group'; }
function get_template_directory() { return WP_CONTENT_DIR . '/themes/' . get_template(); }
function untrailingslashit($value) { return rtrim($value, '/'); }
function add_filter($name, $handler, $priority) { $GLOBALS['filters'][$name] = $handler; }
function check_direct($ok) { if (!$ok) throw new Exception('Unexpected installer settings or destination'); }
require __DIR__ . '/../inc/repository-update.php';
$direct = 'https://github.com/errpenk/storefront-block-theme';
$rewrite = $filters['upgrader_package_options'];
$options = array('package'=>$direct . '/archive/refs/heads/main.zip', 'destination'=>WP_CONTENT_DIR . '/themes/storefront-block-theme',
    'hook_extra'=>array('type'=>'theme', 'action'=>'install'));
check_direct($rewrite($options) === array_replace($options, array('destination'=>get_template_directory())));
foreach (array('package'=>'https://example.test/main.zip','destination'=>'/test/other','hook_extra'=>array('type'=>'plugin','action'=>'install')) as $k=>$v) {
    $foreign = array_replace($options, array($k=>$v));
    check_direct($rewrite($foreign) === $foreign);
}
echo "Direct repository and active theme directory verified.\n";
