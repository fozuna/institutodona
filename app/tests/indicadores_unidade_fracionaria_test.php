<?php
require_once __DIR__ . '/../autoload.php';

use App\Database\Database;
use App\Models\IndicadorEventoModel;
use App\Models\IndicadorModel;

function ok(string $m): void { echo "OK: $m\n"; }
function check(bool $c, string $m): void { if (!$c) { echo "FAIL: $m\n"; exit(1); } ok($m); }

/**
 * Item 03: unidade especifica para numeros fracionarios. Cadastro, edicao,
 * persistencia e calculo com decimais; a unidade inteira continua rejeitando
 * decimais. Sem alteracao de schema (apenas dado de catalogo).
 */
$pdo = Database::getConnection();
$suffix = 'frac_' . date('YmdHis') . '_' . random_int(100, 999);
$ind = new IndicadorModel();
$evt = new IndicadorEventoModel();
$cleanup = ['cli' => 0, 'dep' => 0, 'set' => 0, 'indic' => []];

try {
    $frac = $pdo->query("SELECT id, simbolo FROM unidades_medida WHERE nome = 'Número fracionário' AND tipo = 'decimal' AND ativo = 1")->fetch(PDO::FETCH_ASSOC);
    check(!empty($frac), 'Unidade "Número fracionário" (tipo decimal) existe no catálogo');
    $unitFrac = (int)$frac['id'];
    $unitInt = (int)$pdo->query("SELECT id FROM unidades_medida WHERE tipo = 'inteiro' AND ativo = 1 ORDER BY id LIMIT 1")->fetchColumn();

    $cnpj = '97.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99);
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,\'x\',1)')->execute(['n' => "Cli $suffix", 'c' => $cnpj]);
    $cid = $cleanup['cli'] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')->execute(['n' => "Dep $suffix", 'c' => $cid]);
    $dep = $cleanup['dep'] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (:d,:c)')->execute(['d' => $dep, 'c' => $cid]);
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')->execute(['n' => "Set $suffix", 'd' => $dep]);
    $set = $cleanup['set'] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO funcoes (nome, setor_id) VALUES (:n,:s)')->execute(['n' => "Func $suffix", 's' => $set]);
    $fun = $cleanup['fun'] = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO colaboradores (nome, email, funcao_id, lider, cliente_id, ativo) VALUES (:n,:e,:f,'sim',:c,1)")->execute(['n' => "Resp $suffix", 'e' => "r" . str_replace('.', '', $suffix) . "@example.com", 'f' => $fun, 'c' => $cid]);
    $resp = (int)$pdo->lastInsertId();

    $base = static fn(string $nome, int $unit, string $valor) => [
        'cliente_id' => $cid, 'cliente_nome' => "Cli $suffix", 'indicador' => "$nome $suffix",
        'departamento_id' => $dep, 'setor_id' => $set, 'responsavel_ids' => [$resp],
        'periodicidade_tipo' => 'mensal', 'data_inicial' => '2026-01-01', 'data_final' => '2026-03-31',
        'valor' => $valor, 'tipo_meta' => 'minimo', 'unidade_medida_id' => $unit,
        'valor_minimo' => '90', 'valor_maximo' => '100',
    ];

    // Cadastro com fracionario (ponto e virgula)
    check($ind->validate($base('Frac virgula', $unitFrac, '97,5')) === [], 'Cadastro aceita 97,5 com a unidade fracionária');
    check($ind->validate($base('Frac ponto', $unitFrac, '97.5')) === [], 'Cadastro aceita 97.5 com a unidade fracionária');
    $id = $ind->create($base('Frac', $unitFrac, '97,5'), 1);
    check($id > 0, 'Indicador fracionário criado');
    $cleanup['indic'][] = $id;
    $row = $pdo->query("SELECT valor FROM indicadores WHERE id = $id")->fetchColumn();
    check((float)$row === 97.5, 'Persistência: valor 97,5 gravado sem arredondar para inteiro');

    // Edicao
    check($ind->updateValor($id, '98,25', 1), 'Edição do valor com 2 casas aceita');
    check((float)$pdo->query("SELECT valor FROM indicadores WHERE id = $id")->fetchColumn() === 98.25, 'Persistência: 98,25 gravado');
    check($ind->updateValor($id, '98,1234', 1) && (float)$pdo->query("SELECT valor FROM indicadores WHERE id = $id")->fetchColumn() === 98.1234, 'Persistência preserva até 4 casas');

    // Evento / cálculo
    $events = $evt->byIndicador($id);
    check(count($events) === 3, 'Eventos mensais gerados');
    check($evt->updateAchievedValue((int)$events[0]['id'], '91,75', 1, 'frac'), 'Evento aceita valor fracionário');
    $e = $evt->find((int)$events[0]['id']);
    check(abs((float)$e['valor_atingido'] - 91.75) < 0.0001, 'Evento persiste 91,75');
    check(($e['meta_status_key'] ?? '') !== '' && abs((float)($e['percentual_cumprimento'] ?? 0) - round(91.75 / (float)$e['valor_meta'] * 100, 2)) < 0.02, 'Cálculo de cumprimento usa o valor fracionário');

    // Semantica do inteiro preservada
    check($ind->validate($base('Int dec', $unitInt, '97,5')) !== [], 'Unidade inteira continua rejeitando 97,5 (cadastro)');
    check($ind->validate($base('Int ok', $unitInt, '97')) === [], 'Unidade inteira continua aceitando 97');
    $idInt = $ind->create($base('Int', $unitInt, '97'), 1);
    $cleanup['indic'][] = $idInt;
    check($ind->updateValor($idInt, '97,5', 1) === false, 'Unidade inteira rejeita decimal na edição');
    $evI = $evt->byIndicador($idInt);
    check($evt->updateAchievedValue((int)$evI[0]['id'], '1,5', 1, '') === false, 'Unidade inteira rejeita decimal no evento');

    // Rótulo da opção no formulário não exibe parênteses vazios
    $form = (string)file_get_contents(__DIR__ . '/../views/indicadores/_form.php');
    check(strpos($form, "array_filter([(string)\$unidade['simbolo']") !== false, 'Formulário omite símbolo vazio no rótulo da unidade');
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    foreach ($cleanup['indic'] as $i) {
        $pdo->exec("DELETE FROM indicador_eventos WHERE indicador_id = $i");
        $pdo->exec("DELETE FROM indicador_responsavel WHERE indicador_id = $i");
        $pdo->exec("DELETE FROM indicadores WHERE id = $i");
    }
    if ($cleanup['cli']) {
        $pdo->exec("DELETE FROM colaboradores WHERE cliente_id = {$cleanup['cli']}");
        if (!empty($cleanup['fun'])) { $pdo->exec("DELETE FROM funcoes WHERE id = {$cleanup['fun']}"); }
        if ($cleanup['set']) { $pdo->exec("DELETE FROM setores WHERE id = {$cleanup['set']}"); }
        if ($cleanup['dep']) { $pdo->exec("DELETE FROM departamento_clientes WHERE departamento_id = {$cleanup['dep']}"); $pdo->exec("DELETE FROM departamentos WHERE id = {$cleanup['dep']}"); }
        $pdo->exec("DELETE FROM clientes WHERE id = {$cleanup['cli']}");
    }
}
