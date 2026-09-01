<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

require __DIR__ . '/vendor/autoload.php';

$app = AppFactory::create();
$app->setBasePath('/GIROAPI');
$dotenv = Dotenv\Dotenv::createMutable(__DIR__);
$dotenv->load();

$app->get('/', function (Request $request, Response $response, $args) {
    $response->getBody()->write("Hello world! ".$_ENV["APP_TIMEZONE"]);
    return $response;
});

$app->run();