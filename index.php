<?php

register_shutdown_function(function () {
	ob_get_level() && ob_end_flush();
	session_write_close();
});
// Minify the HTML by collapsing runs of whitespace to one space. Whitespace next to tags is kept
// (removing it glued words to links, e.g. "bawah <a>" became "bawah<a>"), and the contents of
// <pre>, <textarea> and <script> are left untouched. Output handlers must return a string (PHP 8.5+).
ob_start(fn(string $buffer): string => preg_replace_callback(
	'~<(pre|textarea|script)\b.*?</\1>|\s+~is',
	fn(array $m): string => isset($m[1]) ? $m[0] : ' ',
	$buffer,
) ?? $buffer);
$db = new PDO('pgsql:dbname=medanbisser_erp', 'postgres', 'tR1adpass#', [
	PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
	PDO::ATTR_ORACLE_NULLS     => PDO::NULL_EMPTY_STRING,
	PDO::ATTR_PERSISTENT       => true,
	PDO::ATTR_EMULATE_PREPARES => false,
]);
require 'Utilities.php';
require 'Session.php';
require 'Enums.php'; // before session_start(): the session may hold an Alert object
new Session($db);
session_start();
const LOCALES = ['id_ID' => 'Bahasa Indonesia', 'en_US' => 'English'];
$locales = array_keys(LOCALES);
$locale  = &$_SESSION['locale'];
if (!in_array($locale, $locales, true)) {
	$locale = $locales[0];
}
unset($_SESSION['role_permissions']); // stored by older versions; permissions now come from Role
$user_id = $_SESSION['user_id'] ?? null;
if ($user_id) {
	$stmt = $db->prepare('SELECT r.name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.id = ?');
	$stmt->execute([$user_id]);
	define('ROLE', Role::fromName($stmt->fetchColumn()));
} else {
	define('ROLE', Role::Anonymous);
}
$routes         = require 'Routes.php';
$request_method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$request_uri    = Uri\Rfc3986\Uri::parse($_SERVER['REQUEST_URI'] ?? '/')?->getPath() ?: '/';
$route          = ['controller' => 'Posts', 'method' => 'show', 'param' => ['alias' => '404']];
$match          = array_find($routes, fn(array $item): bool => $item['request_method'] === $request_method && preg_match($item['url'], $request_uri));
if ($match) {
	preg_match($match['url'], $request_uri, $param);
	$route = ['controller' => $match['controller'], 'method' => $match['method'], 'param' => $param];
}
$route_locale = $route['param']['locale'] ?? null;
if (in_array($route_locale, $locales, true) && $locale !== $route_locale) {
	$locale = $route_locale;
}
putenv("LANGUAGE={$locale}");
setlocale(LC_ALL, $locale . '.utf8');
bindtextdomain($locale, __DIR__ . '/locales');
bind_textdomain_codeset($locale, 'UTF-8');
textdomain($locale);
if (!ROLE->can($route['controller'], $route['method'])) {
	$route = ['controller' => 'Posts', 'method' => 'show', 'param' => ['alias' => '403']];
}
$file       = "modules/{$route['controller']}.php";
$content    = '';
$javascript = '';
$login_menu = '';
$main_menu  = '';
if (file_exists($file)) {
	require 'Application.php';
	require $file;
	$class  = $route['controller'];
	$method = $route['method'];
	$module = new $class($db, $route);
	if ($module instanceof Application && method_exists($module, $method)) {
		$module->$method($_GET, $_POST, $_FILES);
		$content    = $module->content;
		$javascript = $module->javascript;
		$login_menu = $module->get_right_menu();
	}
}
require 'Menus.php';
foreach ($menus as $menu) {
	$main_menu .= '<li class="nav-item"><a class="nav-link' . ($menu['active'] ? ' active" aria-current="page' : '') . '" href="' . Utilities::link_to($menu['url']) . '"><i class="fa-solid fa-' . $menu['icon'] . ' me-1" aria-hidden="true"></i>' . $menu['title'] . '</a></li>';
}
unset($_SESSION['error_messages'], $_SESSION['alert']);
$template = file_get_contents('template.html');
$html     = sprintf($template, substr($locale, 0, 2), $main_menu, $login_menu, $content, $javascript ? sprintf('<script>%s</script>', $javascript) : '');
// Stamp local CSS/JS URLs with the file's modification time, so browsers fetch new files after a deploy
// instead of reusing a cached copy (CSS is cached for a week, e.g. Bootstrap 3's CSS at the same path).
echo preg_replace_callback(
	'~\b(href|src)="(/(?:styles|js)/[^"?#]+\.(?:css|js))"~',
	fn(array $m): string => sprintf('%s="%s?v=%d"', $m[1], $m[2], is_file(__DIR__ . $m[2]) ? filemtime(__DIR__ . $m[2]) : 0),
	$html,
) ?? $html;
