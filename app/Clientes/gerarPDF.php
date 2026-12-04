<?php

declare(strict_types=1);

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/relatorioPDF.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$idUsuario  = (int) ($_SESSION['usuario_id'] ?? 0);
$idRegistro = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($idUsuario <= 0) {
    header('Location: login.php');
    exit;
}

if (!$idRegistro) {
    http_response_code(400);
    exit('Registro inválido.');
}

try {
    $registro = buscarRegistro($pdo, $idRegistro, $idUsuario);

    if (!$registro) {
        http_response_code(404);
        exit('Registro não encontrado.');
    }

    $conteudo = gerarPdfBinario($registro);
} catch (Throwable $e) {
    error_log('Erro ao gerar PDF: ' . $e->getMessage());
    http_response_code(500);
    exit('Não foi possível gerar o PDF.');
}

$nome = 'Relatorio_ElectroSafe_' . $idRegistro . '.pdf';

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $nome . '"');
header('Content-Length: ' . strlen($conteudo));
echo $conteudo;