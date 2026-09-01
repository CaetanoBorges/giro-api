<?php

// public/index.php

use App\Core\Application;

require_once __DIR__ . '/../vendor/autoload.php';

// Carregar .env
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

// Configurar CORS (antes da aplicação)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET,POST,PUT,PATCH,DELETE,OPTIONS');
header('Access-Control-Allow-Headers: Content-Type,Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Iniciar aplicação
$app = Application::getInstance();

// Registrar rotas
$router = $app->getRouter();
$routes = require __DIR__ . '/../src/Routes/api.php';
$routes($router);

// Executar
$app->run();