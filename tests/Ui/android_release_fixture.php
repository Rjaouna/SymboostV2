<?php

// Local browser-test fixture only. It deliberately bypasses authentication.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(404);
    exit;
}

use App\Controller\AndroidReleaseController;
use App\Service\AndroidRelease;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\{RequestContext, Route, RouteCollection};
use Twig\{Environment, TwigFunction};
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$root = dirname(__DIR__, 2);
$request = Request::createFromGlobals();
$path = $request->getPathInfo();
if ($path === '/commercial/pointage') {
    echo '<!doctype html><html><body><pre id="test-result">PASS: retour automatique aux commandes</pre></body></html>';
    exit;
}
// Simulate a scan in a workspace panel without modifying any real order.
if ($path === '/commercial/pointage/42' && $request->isMethod('POST')) {
    $valid = $request->request->getString('_token') === 'test-token'
        && $request->request->getString('code') === 'test-code';
    (new Symfony\Component\HttpFoundation\JsonResponse($valid
        ? ['complete' => true, 'lines' => [['name' => 'SIM test', 'validated' => 6, 'quantity' => 6]]]
        : ['error' => 'Données invalides.'], $valid ? 200 : 400))->send();
    exit;
}
if (preg_match('#^/assets/[A-Za-z0-9_@./-]+\.(?:js|css)$#D', $path) && !str_contains($path, '..')) {
    $asset = $root.'/public'.$path;
    if (is_file($asset)) {
        header('Content-Type: '.(str_ends_with($path, '.js') ? 'text/javascript' : 'text/css'));
        readfile($asset);
        exit;
    }
}
$scripts = [
    '/stimulus.js' => '/assets/vendor/@hotwired/stimulus/stimulus.index.js',
    '/controller.js' => '/assets/controllers/android_release_controller.js',
];
if (isset($scripts[$path])) {
    header('Content-Type: text/javascript');
    readfile($root.$scripts[$path]);
    exit;
}

$routes = new RouteCollection();
foreach ([
    'android_release_qr' => '/admin/android-release/qr',
    'android_release_qr_image' => '/admin/android-release/qr-image/{token}',
    'android_release_mobile' => '/android-release/mobile/{token}',
    'android_release_download' => '/admin/android-release/download',
] as $name => $route) {
    $routes->add($name, new Route($route));
}
$context = new RequestContext();
$context->fromRequest($request);
$urls = new UrlGenerator($routes, $context);
$releases = new AndroidRelease($root.'/private/android-releases', 'browser-test-secret', $request->getSchemeAndHttpHost(), $urls);
$controller = new AndroidReleaseController();
$container = new Container();
$container->set('router', $urls);
$controller->setContainer($container);
if ($path === '/admin/android-release/qr') {
    $controller->qr($releases, $request)->send();
    exit;
}
if (preg_match('#^/admin/android-release/qr-image/([^/]+)$#', $path, $match)) {
    $controller->qrImage($match[1], $releases)->send();
    exit;
}
if ($path !== '/') {
    http_response_code(404);
    exit;
}
$twig = new Environment(new FilesystemLoader($root.'/templates'), ['autoescape' => 'html']);
$twig->addFunction(new TwigFunction('android_current_release', $releases->current(...)));
$twig->addFunction(new TwigFunction('path', $urls->generate(...)));
header('Content-Type: text/html; charset=UTF-8');
$compiled = $request->query->getBoolean('compiled');
$imports = ['@hotwired/stimulus' => '/stimulus.js'];
$styles = '';
if ($compiled) {
    $entries = json_decode(file_get_contents($root.'/public/assets/importmap.json'), true);
    $eager = json_decode(file_get_contents($root.'/public/assets/entrypoint.app.json'), true);
    foreach ($entries as $name => $entry) {
        $imports[$name] = $entry['path'];
        if ($entry['type'] === 'css') {
            if (in_array($name, $eager, true)) {
                $styles .= '<link rel="stylesheet" href="'.htmlspecialchars($entry['path']).'">';
                $imports[$name] = 'data:application/javascript,';
            } else {
                $loader = 'document.head.appendChild(Object.assign(document.createElement(`link`),{rel:`stylesheet`,href:`'.$entry['path'].'`}))';
                $imports[$name] = 'data:application/javascript,'.rawurlencode($loader);
            }
        }
    }
}
echo '<!doctype html><html><head><link rel="icon" href="data:,">'.$styles.'<script type="importmap">'.json_encode(['imports' => $imports], JSON_HEX_TAG).'</script></head><body>';
echo $twig->render('_nav/_android_release_modal.html.twig');
?>
<?php if ($request->query->getBoolean('scan')): ?>
<main data-controller="commercial-order-scan" data-commercial-order-scan-list-url-value="/commercial/pointage">
<form method="post" action="/commercial/pointage/42" data-sb-submit-owned data-commercial-order-scan-target="form" data-action="submit->commercial-order-scan#scan">
    <input type="hidden" name="_token" value="test-token">
    <input name="code" data-commercial-order-scan-target="code" value="test-code">
    <button data-commercial-order-scan-target="submit">Pointer</button>
    <p data-commercial-order-scan-target="status"></p>
    <div data-commercial-order-scan-target="lines"></div>
    <a hidden data-commercial-order-scan-target="done">Retour</a>
</form>
</main>
<pre id="test-result">pending</pre>
<script type="module">
await import('app');
await new Promise(resolve => setTimeout(resolve, 200));
document.querySelector('form button').click();
const status = document.querySelector('[data-commercial-order-scan-target="status"]');
for (let i = 0; i < 100 && (!status.textContent || status.textContent === 'Enregistrement…'); i++) await new Promise(resolve => setTimeout(resolve, 50));
document.querySelector('#test-result').textContent = status.textContent.startsWith('Commande entièrement pointée.')
    && !document.querySelector('[data-commercial-order-scan-target="done"]').hidden
    ? 'PASS: pointage AJAX dans un panneau' : 'FAIL: ' + status.textContent;
</script>
</body></html>
<?php exit; endif; ?>
<pre id="test-result">pending</pre>
<script type="module">
if (new URL(location.href).searchParams.has('compiled')) {
    await import('app');
} else {
    const { Application } = await import('@hotwired/stimulus');
    const { default: Controller } = await import('/controller.js');
    const app = Application.start();
    app.register('android-release', Controller);
}
const result = document.getElementById('test-result');
const wait = (ms) => new Promise(resolve => setTimeout(resolve, ms));
try {
    await wait(100);
    if (new URL(location.href).searchParams.has('compiled')) {
        const links = [...document.querySelectorAll('link[rel="stylesheet"]')];
        for (const fragment of ['spacing-', 'commercial_today-', 'commercial_client_card-', 'account_detail-']) {
            const link = links.find(item => item.href.includes(fragment));
            if (!link || !link.sheet) throw new Error('Feuille CSS absente : ' + fragment);
        }
    }
    const modal = document.getElementById('androidReleaseModal');
    const target = name => modal.querySelector('[data-android-release-target="' + name + '"]');
    if (!target('result').hidden) throw new Error('Résultat visible avant le clic');
    target('button').click();
    for (let i = 0; i < 100 && target('result').hidden && target('error').hidden; i++) await wait(100);
    if (!target('error').hidden) throw new Error('Erreur de génération');
    if (target('result').hidden) throw new Error('Résultat absent');
    await target('qr').decode();
    if (target('qr').naturalWidth < 100) throw new Error('Image vide');
    const png = await fetch(target('download').href);
    if (!png.ok || !png.headers.get('content-type').includes('image/png')) throw new Error('Téléchargement invalide');
    modal.dispatchEvent(new Event('hidden.bs.modal'));
    if (!target('result').hidden || target('download').hasAttribute('href')) throw new Error('Réinitialisation invalide');
    result.textContent = 'PASS: QR visible, PNG téléchargeable, réinitialisation';
} catch (error) {
    result.textContent = 'FAIL: ' + error.message;
}
</script>
</body></html>
