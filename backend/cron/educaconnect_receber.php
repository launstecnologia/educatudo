<?php

use App\Core\Database;
use App\Core\DatabaseManager;
use App\Modulos\EducaConnect\Services\RecepcaoService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/config/app.php';

$master = Database::createMasterPdo();
$servico = new RecepcaoService($master, new DatabaseManager($master));
for ($i = 0; $i < 100 && $servico->processarProximo(); ++$i) {
}
echo "Lotes processados: $i\n";
