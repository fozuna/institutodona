<?php
// Item 08 (LISTA DE CORREÇÕES - VIVA+): "O sistema não permite configurar
// uma meta de valor zero, necessária para indicadores como acidentes de
// trabalho."
//
// Causa raiz confirmada em dois pontos:
//  1) IndicadorModel::validate()/updateValor() rejeitavam qualquer
//     `valor <= 0` como "informe um valor positivo" - zero chega como float
//     0.0 (não null) via DecimalParser, então era tratado como meta inválida
//     em vez de meta legítima.
//  2) IndicadorEventoModel::performance() tratava QUALQUER `meta <= 0` como
//     "não atingida" incondicional, sem olhar para o valor realmente
//     apurado - ou seja, mesmo um indicador de teto "zero acidentes" com
//     zero acidentes de fato (cumprimento perfeito) aparecia como meta não
//     atingida, e o percentual ficava sempre NULL (excluído da média do
//     Dashboard, que filtra `percentual_cumprimento IS NOT NULL`).
//
// Este teste cobre cadastro, edição, lançamento e cálculo de atingimento
// para meta=0 nos dois tipos de meta (minimo/maximo), confirma ausência de
// divisão por zero, e confirma que valores negativos continuam bloqueados
// (regra preexistente preservada).
require __DIR__ . '/../autoload.php';

use App\Core\Auth;
use App\Database\Database;
use App\Models\IndicadorEventoModel;
use App\Models\IndicadorModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

$pdo = Database::getConnection();
$suffix = 'izero_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteId = 0;
$departamentoId = 0;
$setorId = 0;
$indicadorMaximoId = 0;
$indicadorMinimoId = 0;

try {
    Auth::login(['id' => 1, 'nome' => 'Instituto', 'email' => 'x@x.com', 'tipo_acesso' => 'instituto', 'allowed_client_ids' => []]);

    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
        ->execute(['n' => 'Cliente Meta Zero ' . $suffix, 'c' => '44.111.111/0001-' . random_int(10, 99), 't' => 'Contato']);
    $clienteId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')
        ->execute(['n' => 'Dep Meta Zero ' . $suffix, 'c' => $clienteId]);
    $departamentoId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')
        ->execute(['n' => 'Setor Meta Zero ' . $suffix, 'd' => $departamentoId]);
    $setorId = (int)$pdo->lastInsertId();
    $unidadeInteiraId = (int)$pdo->query("SELECT id FROM unidades_medida WHERE tipo = 'inteiro' LIMIT 1")->fetchColumn();

    $model = new IndicadorModel();
    $eventos = new IndicadorEventoModel();

    $baseData = [
        'cliente_id' => $clienteId,
        'departamento_id' => $departamentoId,
        'setor_id' => $setorId,
        'periodicidade_tipo' => 'mensal',
        'data_inicial' => '2026-01-01',
        'data_final' => '2026-02-28',
        'unidade_medida_id' => $unidadeInteiraId,
        'valor_minimo' => null,
        'valor_maximo' => null,
    ];

    // --- Cadastro: meta=0 deve ser aceita (não é mais tratada como "valor inválido/ausente").
    $errorsZeroMaximo = $model->validate(array_merge($baseData, [
        'indicador' => 'Acidentes de Trabalho ' . $suffix,
        'valor' => '0',
        'tipo_meta' => 'maximo',
    ]));
    if ($errorsZeroMaximo !== []) {
        failFast('Meta zero (teto) deveria ser aceita no cadastro, erros: ' . json_encode($errorsZeroMaximo, JSON_UNESCAPED_UNICODE));
    }
    ok('Cadastro aceita meta = 0 com tipo_meta=maximo (ex.: zero acidentes de trabalho)');

    $indicadorMaximoId = $model->create(array_merge($baseData, [
        'indicador' => 'Acidentes de Trabalho ' . $suffix,
        'valor' => '0',
        'tipo_meta' => 'maximo',
    ]), 1);
    if ($indicadorMaximoId <= 0) {
        failFast('Falha ao criar indicador com meta=0 (teto).');
    }
    $createdMaximo = $model->find($indicadorMaximoId);
    if ((float)($createdMaximo['valor'] ?? -1) !== 0.0) {
        failFast('Meta zero não foi persistida corretamente (não pode virar NULL/outro valor), obtido: ' . var_export($createdMaximo['valor'] ?? null, true));
    }
    ok('Meta zero é persistida corretamente (distinta de NULL/ausência de informação)');

    $indicadorMinimoId = $model->create(array_merge($baseData, [
        'indicador' => 'Piso Zero ' . $suffix,
        'valor' => '0',
        'tipo_meta' => 'minimo',
    ]), 1);
    if ($indicadorMinimoId <= 0) {
        failFast('Falha ao criar indicador com meta=0 (mínimo).');
    }
    ok('Cadastro aceita meta = 0 com tipo_meta=minimo também');

    // --- Lançamento e cálculo de atingimento.
    $eventosMaximo = $eventos->byIndicador($indicadorMaximoId);
    if (empty($eventosMaximo)) {
        failFast('Indicador de teto zero não gerou eventos mensais.');
    }
    $ev1 = $eventosMaximo[0];
    if (!$eventos->updateAchievedValue((int)$ev1['id'], '0', 1, 'zero acidentes')) {
        failFast('Lançamento de atingido=0 contra meta=0 (teto) deveria ser aceito (sem divisão por zero).');
    }
    $after1 = $eventos->find((int)$ev1['id']);
    if (($after1['meta_status_key'] ?? '') !== 'atingida') {
        failFast('Zero acidentes contra meta "zero acidentes" (teto) deveria ser classificado como meta atingida, obtido: ' . ($after1['meta_status_key'] ?? 'null'));
    }
    if ((float)($after1['percentual_cumprimento'] ?? -1) !== 100.0) {
        failFast('Cumprimento perfeito de meta zero (teto) deveria ser 100%, obtido: ' . var_export($after1['percentual_cumprimento'] ?? null, true));
    }
    ok('Teto zero com zero ocorrências: classificado como "atingida", 100% de cumprimento (não fica NULL/excluído do dashboard)');

    $ev2 = $eventosMaximo[1] ?? $eventosMaximo[0];
    if (!$eventos->updateAchievedValue((int)$ev2['id'], '3', 1, 'ocorreram acidentes')) {
        failFast('Lançamento de atingido=3 contra meta=0 (teto) deveria ser aceito.');
    }
    $after2 = $eventos->find((int)$ev2['id']);
    if (($after2['meta_status_key'] ?? '') !== 'nao_atingida') {
        failFast('Qualquer ocorrência contra um teto zero deveria ser "não atingida", obtido: ' . ($after2['meta_status_key'] ?? 'null'));
    }
    if ((float)($after2['percentual_cumprimento'] ?? -1) !== 0.0) {
        failFast('Violação de teto zero deveria ter cumprimento 0%, obtido: ' . var_export($after2['percentual_cumprimento'] ?? null, true));
    }
    ok('Teto zero com ocorrências: classificado como "não atingida", 0% de cumprimento (sem crash de divisão por zero)');

    $eventosMinimo = $eventos->byIndicador($indicadorMinimoId);
    $evMin = $eventosMinimo[0];
    if (!$eventos->updateAchievedValue((int)$evMin['id'], '5', 1, 'piso zero, qualquer valor cumpre')) {
        failFast('Lançamento contra piso=0 (mínimo) deveria ser aceito.');
    }
    $afterMin = $eventos->find((int)$evMin['id']);
    if (($afterMin['meta_status_key'] ?? '') !== 'atingida') {
        failFast('Qualquer valor não-negativo contra um piso zero deveria ser "atingida", obtido: ' . ($afterMin['meta_status_key'] ?? 'null'));
    }
    ok('Piso zero (mínimo): qualquer valor não-negativo cumpre a meta, sem divisão por zero');

    // --- Regra de valores negativos preservada (fora do escopo do Item 08).
    $errorsNegativo = $model->validate(array_merge($baseData, [
        'indicador' => 'Negativo ' . $suffix,
        'valor' => '-5',
        'tipo_meta' => 'minimo',
    ]));
    if (!isset($errorsNegativo['valor'])) {
        failFast('Meta negativa deveria continuar sendo bloqueada (regra preexistente, fora do escopo do Item 08).');
    }
    ok('Meta negativa continua bloqueada (regra preexistente preservada)');

    if ($model->updateValor($indicadorMaximoId, '0', 1) !== true) {
        failFast('updateValor (edição rápida inline) deveria aceitar 0.');
    }
    ok('Edição rápida inline (updateValor) também aceita meta = 0');

    echo "indicadores_meta_zero_regression_test passed.\n";
} finally {
    foreach ([$indicadorMaximoId, $indicadorMinimoId] as $indId) {
        if ($indId) {
            $pdo->prepare('DELETE FROM indicador_responsavel WHERE indicador_id = :id')->execute(['id' => $indId]);
            $pdo->prepare('DELETE FROM indicador_eventos WHERE indicador_id = :id')->execute(['id' => $indId]);
            $pdo->prepare('DELETE FROM indicadores WHERE id = :id')->execute(['id' => $indId]);
        }
    }
    if ($setorId) {
        $pdo->prepare('DELETE FROM setores WHERE id = :id')->execute(['id' => $setorId]);
    }
    if ($departamentoId) {
        $pdo->prepare('DELETE FROM departamentos WHERE id = :id')->execute(['id' => $departamentoId]);
    }
    if ($clienteId) {
        $pdo->prepare('DELETE FROM clientes WHERE id = :id')->execute(['id' => $clienteId]);
    }
}
