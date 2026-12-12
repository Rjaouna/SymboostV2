<?php

// Read-only source/route inventory. No application request, database query or mutation.
require dirname(__DIR__).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$kernel = new App\Kernel('test', false);
$kernel->boot();
$root = dirname(__DIR__);
$routes = [];
foreach ($kernel->getContainer()->get('router')->getRouteCollection() as $name => $route) {
    $handler = $route->getDefault('_controller');
    if (!is_string($handler) || !str_starts_with($handler, 'App\\')) continue;
    [$class, $method] = array_pad(explode('::', $handler, 2), 2, '__invoke');
    $reflection = new ReflectionMethod($class, $method);
    $source = file($reflection->getFileName());
    $body = implode('', array_slice($source, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    // Include local response helpers: registration steps and gift wizard fragments are rendered there.
    $visited = [$method => true];
    for ($depth = 0; $depth < 3; ++$depth) {
        preg_match_all('/\$this->([a-zA-Z_][a-zA-Z0-9_]*)\(/', $body, $calls);
        foreach (array_unique($calls[1]) as $helper) {
            if (isset($visited[$helper]) || !$reflection->getDeclaringClass()->hasMethod($helper)) continue;
            $visited[$helper] = true;
            $local = $reflection->getDeclaringClass()->getMethod($helper);
            if ($local->getFileName() !== $reflection->getFileName()) continue;
            $body .= implode('', array_slice($source, $local->getStartLine() - 1, $local->getEndLine() - $local->getStartLine() + 1));
        }
    }
    preg_match_all('/[\'\"]([^\'\"]+\.html\.twig)[\'\"]/', $body, $matches);
    $roles = [];
    foreach ([$reflection->getDeclaringClass(), $reflection] as $element) {
        foreach ($element->getAttributes(Symfony\Component\Security\Http\Attribute\IsGranted::class) as $attribute) {
            $roles[] = (string) ($attribute->getArguments()[0] ?? 'Voter');
        }
    }
    preg_match_all('/denyAccessUnlessGranted\([\'\"]([^\'\"]+)/', $body, $checks);
    $roles = array_unique(array_merge($roles, $checks[1]));
    $routes[] = ['name' => $name, 'path' => $route->getPath(), 'methods' => $route->getMethods() ?: ['ANY'], 'controller' => $handler,
        'file' => str_replace('\\', '/', substr($reflection->getFileName(), strlen($root) + 1)),
        'templates' => array_values(array_unique($matches[1])), 'access' => $roles ?: ['Contexte / ownership / security.yaml'],
        'response' => $matches[1] ? 'HTML' : (str_contains($body, 'json(') || str_contains($body, 'JsonResponse') ? 'JSON' : 'Action / redirection / document')];
}
$templates = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/templates', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'twig') continue;
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root.'/templates/')));
    $text = file_get_contents($file->getPathname());
    preg_match_all('/(?:extends|include|embed|use)\s*\(?\s*[\'\"]([^\'\"]+\.twig)/', $text, $dependencies);
    $isEmail = str_contains($path, 'emails/') || in_array($path, ['reset_password/email.html.twig', 'registration/account_activation_email.html.twig', 'registration/account_approved_credentials_email.html.twig', 'registration/confirmation_email.html.twig', 'registration/email_verification.html.twig']);
    $kind = $isEmail ? 'Email' : (str_contains($path, '/etats/') ? 'PDF' : (str_contains($text, '{% extends') ? 'Écran / layout' : 'Fragment / composant'));
    $templates[$path] = ['kind' => $kind, 'dependencies' => array_values(array_unique($dependencies[1])),
        'inlineStyles' => substr_count($text, 'style='), 'styleBlocks' => substr_count($text, '<style'),
        'controllers' => preg_match_all('/data-controller=[\'\"]([^\'\"]+)/', $text, $controllers) ? array_values(array_unique($controllers[1])) : []];
}
ksort($templates);
$assets = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/assets', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!in_array($file->getExtension(), ['css', 'scss', 'js'])) continue;
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    $assets[$path] = ['bytes' => $file->getSize(), 'vendor' => str_contains($path, '/vendor/') || $path === 'assets/js/charts.js'];
}
ksort($assets);
$inventory = ['routes' => $routes, 'templates' => $templates, 'assets' => $assets];
file_put_contents($root.'/docs/UI_UX_INVENTORY.json', json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
echo count($routes).' routes, '.count($templates).' templates, '.count($assets)." assets inventoriés.\n";
$kernel->shutdown();
