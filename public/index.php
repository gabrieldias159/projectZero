<?php
// Ponto de entrada da aplicação
require_once __DIR__ . '/../src/app.php';
session_start();
require_once __DIR__ . '/../config/config.php';

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$base = '/beta/projectZero/public';
$route = substr($uri, strlen($base));

switch ($route) {
    case '/':
    case '':
        require_once __DIR__ . '/../views/home.php';
        break;
    case '/login':
        require_once __DIR__ . '/../views/login.php';
        break;
    case '/users':
        require_once __DIR__ . '/../views/users.php';
        break;
    case '/processos':
        require_once __DIR__ . '/../views/processos.php';
        break;

    // ── Módulo de Normas Jurídicas ──────────────────────────────────────────
    case '/normas':
        require_once __DIR__ . '/../app/Controllers/NormaController.php';
        (new NormaController())->index();
        break;
    case '/normas/show':
        require_once __DIR__ . '/../app/Controllers/NormaController.php';
        (new NormaController())->show();
        break;
    case '/normas/scrape':
        require_once __DIR__ . '/../app/Controllers/NormaController.php';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            (new NormaController())->scrapeRun();
        } else {
            (new NormaController())->scrapeForm();
        }
        break;
    case '/normas/api/consolidation':
        require_once __DIR__ . '/../app/Controllers/NormaController.php';
        (new NormaController())->apiConsolidation();
        break;
    case '/normas/api/norma':
        require_once __DIR__ . '/../app/Controllers/NormaController.php';
        (new NormaController())->apiNorma();
        break;

    default:
        http_response_code(404);
        require_once __DIR__ . '/../views/404.php';
}
