<?php

declare(strict_types=1);

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/relatorioPDF.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    throw new RuntimeException('A conexão PDO não foi encontrada em init.php.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function voltarFormulario(array $dados, array $erros): never
{
    $_SESSION['registro_form'] = $dados;
    $_SESSION['registro_erros'] = $erros;
    header('Location: registro.php');
    exit;
}

function redirecionarErro(string $mensagem): never
{
    header('Location: registro.php?erro=' . rawurlencode($mensagem));
    exit;
}

function existe(PDO $pdo, string $tabela, string $coluna, int $id): bool
{
    $permitidos = [
        'departamentos' => 'id',
        'funcionarios'  => 'idUsuario',
        'administrador' => 'idUsuario',
        'usuarios'      => 'id',
    ];

    if (($permitidos[$tabela] ?? null) !== $coluna) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT 1 FROM {$tabela} WHERE {$coluna} = ? LIMIT 1");
    $stmt->execute([$id]);

    return (bool) $stmt->fetchColumn();
}

/** Valida data (+ hora opcional) e devolve 'Y-m-d H:i:s' ou null. */
function dataBanco(string $data, string $hora = ''): ?string
{
    $hora = $hora === '' ? '00:00' : $hora;
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$data} {$hora}");

    return ($dt && $dt->format('Y-m-d H:i') === "{$data} {$hora}")
        ? $dt->format('Y-m-d H:i:s')
        : null;
}

function ouNulo(string $valor): ?string
{
    return $valor === '' ? null : $valor;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: registro.php');
    exit;
}

// CSRF
$tokenSessao = (string) ($_SESSION['csrf_registro'] ?? '');
$tokenPost   = (string) ($_POST['csrf_token'] ?? '');
if ($tokenSessao === '' || !hash_equals($tokenSessao, $tokenPost)) {
    redirecionarErro('Sessão expirada. Atualize a página e envie o formulário novamente.');
}

// Usuário logado (o login grava $_SESSION['usuario_id'])
$idUsuario = (int) ($_SESSION['usuario_id'] ?? 0);
if ($idUsuario <= 0 || !existe($pdo, 'usuarios', 'id', $idUsuario)) {
    header('Location: login.php');
    exit;
}

// Campos
$campos = [
    'data_ocorrencia', 'hora_ocorrencia', 'idDepartamento', 'local', 'equipamento',
    'norma_violada', 'status_registro', 'impacto_erro', 'descricao', 'acao_imediata',
    'responsavel_Imediato', 'prazo', 'analise_erro', 'responsavel_acaoFinal',
    'prazo_limite', 'data_verificacao', 'eficacia', 'obs_fechamento',
];

$dados = [];
foreach ($campos as $campo) {
    $dados[$campo] = trim((string) ($_POST[$campo] ?? ''));
}
if ($dados['status_registro'] === '') {
    $dados['status_registro'] = 'AGUARDANDO';
}

// Validação
$erros = [];

$dataOcorrencia = dataBanco($dados['data_ocorrencia'], $dados['hora_ocorrencia']);
if ($dataOcorrencia === null) {
    $erros[] = 'Informe uma data de ocorrência válida.';
}
if ($dados['local'] === '' || mb_strlen($dados['local']) > 100) {
    $erros[] = 'Informe um local com até 100 caracteres.';
}
if ($dados['equipamento'] === '' || mb_strlen($dados['equipamento']) > 95) {
    $erros[] = 'Informe um equipamento ou instalação com até 95 caracteres.';
}
if (mb_strlen($dados['descricao']) < 10) {
    $erros[] = 'A descrição deve ter pelo menos 10 caracteres.';
}
if (mb_strlen($dados['norma_violada']) > 200) {
    $erros[] = 'A norma violada deve ter no máximo 200 caracteres.';
}
if (!in_array($dados['status_registro'], ['AGUARDANDO', 'ANDAMENTO', 'FINALIZADO', 'CANCELADO'], true)) {
    $erros[] = 'Status do registro inválido.';
}
if (!in_array($dados['impacto_erro'], ['LEVE', 'MODERADO', 'CRITICO'], true)) {
    $erros[] = 'Selecione um nível de risco válido.';
}
if (!in_array($dados['eficacia'], ['', 'SIM', 'NÃO'], true)) {
    $erros[] = 'Valor de eficácia inválido.';
}
if ($dados['idDepartamento'] !== '' && !existe($pdo, 'departamentos', 'id', (int) $dados['idDepartamento'])) {
    $erros[] = 'Departamento inválido.';
}
if (!existe($pdo, 'funcionarios', 'idUsuario', (int) $dados['responsavel_Imediato'])) {
    $erros[] = 'Selecione um funcionário válido para a ação imediata.';
}
if (!existe($pdo, 'administrador', 'idUsuario', (int) $dados['responsavel_acaoFinal'])) {
    $erros[] = 'Selecione um administrador válido para a ação final.';
}

$datasOpcionais = [
    'prazo'            => 'Prazo da ação imediata',
    'prazo_limite'     => 'Prazo limite',
    'data_verificacao' => 'Data da verificação',
];
foreach ($datasOpcionais as $campo => $rotulo) {
    if ($dados[$campo] !== '' && dataBanco($dados[$campo]) === null) {
        $erros[] = "Data inválida em: {$rotulo}.";
    }
}

if ($erros !== []) {
    voltarFormulario($dados, $erros);
}

// Salva no banco, ligado ao usuário logado
try {
    $sql = 'INSERT INTO registros
        (idUsuario, descricao, status_registro, data_ocorrencia, idDepartamento, impacto_erro,
         norma_violada, origem_desvio, acao_imediata, responsavel_Imediato, prazo, analise_erro,
         responsavel_acaoFinal, prazo_limite, data_verificacao, eficacia, obs_fechamento)
        VALUES
        (:idUsuario, :descricao, :status, :data_ocorrencia, :idDepartamento, :impacto,
         :norma, :origem, :acao_imediata, :resp_imediato, :prazo, :analise,
         :resp_final, :prazo_limite, :data_verificacao, :eficacia, :obs)';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':idUsuario'        => $idUsuario,
        ':descricao'        => $dados['descricao'],
        ':status'           => $dados['status_registro'],
        ':data_ocorrencia'  => $dataOcorrencia,
        ':idDepartamento'   => $dados['idDepartamento'] === '' ? null : (int) $dados['idDepartamento'],
        ':impacto'          => $dados['impacto_erro'],
        ':norma'            => ouNulo($dados['norma_violada']),
        ':origem'           => $dados['local'] . ' - ' . $dados['equipamento'],
        ':acao_imediata'    => ouNulo($dados['acao_imediata']),
        ':resp_imediato'    => (int) $dados['responsavel_Imediato'],
        ':prazo'            => $dados['prazo'] === '' ? null : dataBanco($dados['prazo']),
        ':analise'          => ouNulo($dados['analise_erro']),
        ':resp_final'       => (int) $dados['responsavel_acaoFinal'],
        ':prazo_limite'     => $dados['prazo_limite'] === '' ? null : dataBanco($dados['prazo_limite']),
        ':data_verificacao' => $dados['data_verificacao'] === '' ? null : dataBanco($dados['data_verificacao']),
        ':eficacia'         => ouNulo($dados['eficacia']),
        ':obs'              => ouNulo($dados['obs_fechamento']),
    ]);

    $id = (int) $pdo->lastInsertId();
} catch (Throwable $e) {
    error_log('Erro ao inserir não conformidade: ' . $e->getMessage());
    voltarFormulario($dados, ['Não foi possível salvar o registro no banco. Tente novamente.']);
}

// Gera o PDF e guarda em pdfs/registro_ID.pdf
try {
    $registro = buscarRegistro($pdo, $id, $idUsuario);

    $pasta = __DIR__ . '/pdfs';
    if (!is_dir($pasta)) {
        mkdir($pasta, 0755, true);
    }

    file_put_contents($pasta . '/registro_' . $id . '.pdf', gerarPdfBinario($registro));
} catch (Throwable $e) {
    error_log('Erro ao gerar PDF: ' . $e->getMessage());
    header('Location: registro.php?sucesso=' . $id . '&erro=' . rawurlencode('Registro salvo, mas não foi possível gerar o PDF.'));
    exit;
}

unset($_SESSION['registro_form'], $_SESSION['registro_erros']);
header('Location: registro.php?sucesso=' . $id);
exit;