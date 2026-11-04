<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\CronogramaController;
use App\Core\Auth;
use App\Core\CronogramaOrdering;
use App\Database\Database;
use App\Models\CronogramaEventoModel;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }
function invoke_private(object $obj, string $method, array $args = [])
{
    $ref = new ReflectionClass($obj);
    $m = $ref->getMethod($method);
    $m->setAccessible(true);
    return $m->invokeArgs($obj, $args);
}

/**
 * Item 07: sequência das atividades do Cronograma. Etapas numeradas
 * ("1.", "2.", ... "10.") na mesma data eram ordenadas como texto
 * ("10." antes de "2."). A regra única passa a ser: data, numeração natural
 * da atividade e id.
 */

// ---- Parte 1: regra pura ----
if (CronogramaOrdering::compareText('2. Diagnóstico', '10. Plano') >= 0) {
    failFast('"2." deveria vir antes de "10." (ordem natural)');
}
if (CronogramaOrdering::compareText('Etapa 9', 'etapa 10') >= 0) {
    failFast('Comparação deve ignorar maiúsculas e ordenar números naturalmente');
}
ok('compareText: numeração natural e sem diferenciar maiúsculas');

$mesmaData = [];
foreach ([10, 2, 1, 11, 3] as $i => $n) {
    $mesmaData[] = ['id' => 100 + $i, 'data' => '2026-05-01', 'atividade' => $n . '. Etapa'];
}
$names = array_map(static fn($e) => $e['atividade'], CronogramaOrdering::sortEvents($mesmaData));
if ($names !== ['1. Etapa', '2. Etapa', '3. Etapa', '10. Etapa', '11. Etapa']) {
    failFast('Sequência numerada incorreta: ' . implode(' | ', $names));
}
ok('sortEvents: etapas numeradas da mesma data seguem 1,2,3,10,11');

$mixed = [
    ['id' => 5, 'data' => '', 'atividade' => '1. Sem data'],
    ['id' => 4, 'data' => '2026-06-01', 'atividade' => '1. Junho'],
    ['id' => 3, 'data' => '2026-01-01', 'atividade' => '9. Janeiro'],
    ['id' => 2, 'data' => null, 'atividade' => null],
];
$s1 = CronogramaOrdering::sortEvents($mixed);
$s2 = CronogramaOrdering::sortEvents(array_reverse($mixed));
if (array_column($s1, 'id') !== array_column($s2, 'id')) {
    failFast('Ordenação não é determinística para dados incompletos');
}
if (array_column($s1, 'id') !== [3, 4, 2, 5]) {
    failFast('Datas primeiro; sem data no final: ' . implode(',', array_column($s1, 'id')));
}
ok('sortEvents: determinística com registros incompletos (sem data/atividade no final)');

// ---- Parte 2: controller (listagem e grade) ----
$controller = new CronogramaController();
$tie = [
    ['id' => 1, 'data' => '2026-03-01', 'atividade' => '10. B', 'topico' => 'Pilar'],
    ['id' => 2, 'data' => '2026-03-01', 'atividade' => '2. A', 'topico' => 'Pilar'],
];
$byTopico = invoke_private($controller, 'sortEvents', [$tie, ['column' => 'topico', 'direction' => 'asc']]);
if ($byTopico[0]['id'] !== 2) {
    failFast('Ordenação por coluna deve desempatar pela sequência (2. antes de 10.)');
}
$grid = [
    ['serie_id' => 9, 'topico' => 'Pilar', 'atividade' => '10. B', 'primeira_data' => '2026-03-01'],
    ['serie_id' => 8, 'topico' => 'Pilar', 'atividade' => '2. A', 'primeira_data' => '2026-03-01'],
    ['serie_id' => 7, 'topico' => '2 Pilar', 'atividade' => 'X', 'primeira_data' => '2026-09-01'],
    ['serie_id' => 6, 'topico' => '10 Pilar', 'atividade' => 'Y', 'primeira_data' => '2026-01-01'],
];
$g = invoke_private($controller, 'sortGridRows', [$grid, ['column' => 'topico', 'direction' => 'asc']]);
if (array_column($g, 'serie_id') !== [7, 6, 8, 9]) {
    failFast('Grade fora de sequência: ' . implode(',', array_column($g, 'serie_id')));
}
ok('Grade anual: pilares numerados e atividades da mesma série seguem a sequência natural');

// ---- Parte 3: banco (cadastro fora de ordem, nova atividade, isolamento) ----
$pdo = Database::getConnection();
$suffix = 'seq_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteIds = [];
$cronogramaIds = [];
try {
    Auth::login(['id' => 9051, 'nome' => 'Instituto Seq', 'email' => 'seq@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
        ->execute(['n' => 'Cliente Seq ' . $suffix, 'c' => '66.666.6' . substr($suffix, -2) . '/0001-66', 't' => 'Contato']);
    $clienteId = (int)$pdo->lastInsertId();
    $clienteIds[] = $clienteId;
    foreach (['A', 'B'] as $label) {
        $pdo->prepare('INSERT INTO cronogramas (id_cliente, nome, ano) VALUES (:c,:n,:a)')
            ->execute(['c' => $clienteId, 'n' => "Cron $label $suffix", 'a' => 2026]);
        $cronogramaIds[$label] = (int)$pdo->lastInsertId();
    }
    $model = new CronogramaEventoModel();
    $mk = static function (int $cron, string $nome, string $data = '2026-04-10') use ($model, $suffix): int {
        return $model->create($cron, [
            'data' => $data, 'periodicidade' => 'unico', 'tipo_evento' => 'Tarefa',
            'topico' => 'Pilar ' . $suffix, 'unidade' => 'Matriz', 'atividade' => $nome,
            'responsavel' => 'R', 'modelo' => 'Presencial', 'status' => 'Planejado',
        ]);
    };
    foreach (['10. Encerramento', '2. Diagnóstico', '1. Kickoff'] as $nome) {
        $mk($cronogramaIds['A'], $nome);
    }
    $mk($cronogramaIds['B'], '1. Outro cronograma');
    $expected = ['1. Kickoff', '2. Diagnóstico', '10. Encerramento'];
    $read = static fn(int $c): array => array_map(static fn($e) => $e['atividade'], $model->byCronograma($c));
    if ($read($cronogramaIds['A']) !== $expected) {
        failFast('byCronograma fora da sequência: ' . implode(' | ', $read($cronogramaIds['A'])));
    }
    ok('byCronograma: atividades cadastradas fora de ordem saem na sequência numérica');
    if ($read($cronogramaIds['A']) !== $read($cronogramaIds['A'])) {
        failFast('Recarregar a listagem alterou a ordem');
    }
    ok('Recarregar a listagem mantém a ordem');

    $kick = $model->byCronograma($cronogramaIds['A'])[0];
    $model->update((int)$kick['id'], [
        'data' => '2026-04-10', 'periodicidade' => 'unico', 'tipo_evento' => 'Tarefa',
        'topico' => $kick['topico'], 'unidade' => 'Matriz', 'atividade' => '1. Kickoff',
        'responsavel' => 'Outro', 'modelo' => 'Presencial', 'status' => 'Andamento',
    ]);
    if ($read($cronogramaIds['A']) !== $expected) {
        failFast('Edição alterou a sequência');
    }
    ok('Sequência persiste após edição');

    $mk($cronogramaIds['A'], '3. Execução');
    if ($read($cronogramaIds['A']) !== ['1. Kickoff', '2. Diagnóstico', '3. Execução', '10. Encerramento']) {
        failFast('Nova atividade em posição incorreta: ' . implode(' | ', $read($cronogramaIds['A'])));
    }
    ok('Nova atividade recebe posição consistente');

    $mk($cronogramaIds['A'], 'Atividade legada', '2026-01-05');
    if ($read($cronogramaIds['A'])[0] !== 'Atividade legada') {
        failFast('Atividade legada com data anterior deveria vir primeiro');
    }
    ok('Atividades legadas continuam acessíveis e ordenadas por data');

    if ($read($cronogramaIds['B']) !== ['1. Outro cronograma']) {
        failFast('Isolamento entre cronogramas violado');
    }
    ok('Isolamento: cronograma B não recebe atividades de A');

    echo "cronograma_sequencia_atividades_test passed.\n";
} catch (Throwable $e) {
    failFast('Exceção: ' . $e->getMessage());
} finally {
    if (!empty($cronogramaIds)) {
        $in = implode(',', array_map('intval', $cronogramaIds));
        $pdo->exec("DELETE FROM cronograma_evento_anexos WHERE evento_id IN (SELECT id FROM cronograma_eventos WHERE id_cronograma IN ($in))");
        $pdo->exec("DELETE FROM cronograma_eventos WHERE id_cronograma IN ($in)");
        $pdo->exec("DELETE FROM cronogramas WHERE id IN ($in)");
    }
    if (!empty($clienteIds)) {
        $in = implode(',', array_map('intval', $clienteIds));
        $pdo->exec("DELETE FROM clientes WHERE id IN ($in)");
    }
    Auth::logout();
}
