<?php
// Isolated installer fixture. No HTTP, disk changes or real WordPress options.
define('ABSPATH', __DIR__);
define('WP_CONTENT_DIR', '/test/wp-content');
define('DFG_SLUG', 'dfg');
function get_template() { return 'ugolini-group'; }
function get_template_directory() { return WP_CONTENT_DIR . '/themes/' . get_template(); }
function untrailingslashit($value) { return rtrim($value, '/'); }
function add_filter($name, $handler, $priority) { $GLOBALS['filters'][$name] = $handler; }
function add_action($name, $handler) { $GLOBALS['actions'][$name] = $handler; }
function get_option($key, $fallback) { return $GLOBALS['settings'][$key] ?? $fallback; }
function update_option($key, $value) { $GLOBALS['settings'][$key] = $value; ++$GLOBALS['writes']; }
function check_direct($ok) { if (!$ok) throw new Exception('Unexpected installer settings or destination'); }
require __DIR__ . '/../inc/repository-update.php';
$original = array('slug' => get_template(), 'repo_url' => 'https://github.com/errpenk/ugolini-group',
    'provider' => 'github', 'branch' => 'main', 'is_private_repository' => false, 'options' => array('sample' => 1));
$other = array_replace($original, array('slug' => 'other'));
$settings = array('dfg_themes_list' => array($other, $original));
$writes = 0;
$migrate = $actions['after_setup_theme'];
$migrate();
$migrate();
$direct = 'https://github.com/errpenk/storefront-block-theme';
check_direct($writes === 1 && $settings['dfg_themes_list'] === array($other, array_replace($original, array('repo_url' => $direct))));
foreach (array('provider'=>'gitlab', 'branch'=>'dev', 'repo_url'=>'https://example.test/other', 'is_private_repository'=>true) as $k => $v) {
    $settings['dfg_themes_list'] = array(array_replace($original, array($k => $v)));
    $migrate();
    check_direct($writes === 1);
}
$rewrite = $filters['upgrader_package_options'];
$options = array('package'=>$direct . '/archive/refs/heads/main.zip', 'destination'=>WP_CONTENT_DIR . '/themes/storefront-block-theme',
    'hook_extra'=>array('type'=>'theme', 'action'=>'install'));
check_direct($rewrite($options) === array_replace($options, array('destination'=>get_template_directory())));
foreach (array('package'=>'https://example.test/main.zip','destination'=>'/test/other','hook_extra'=>array('type'=>'plugin','action'=>'install')) as $k=>$v) {
    $foreign = array_replace($options, array($k=>$v));
    check_direct($rewrite($foreign) === $foreign);
}
echo "Direct repository and active theme directory verified.\n";
