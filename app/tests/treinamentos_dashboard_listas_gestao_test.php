<?php
// Item 14 / P3.4: listas de gestao do Dashboard de Treinamentos + exportacao XLSX.
require_once __DIR__ . '/../autoload.php';

use App\Controllers\TreinamentosController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\TreinamentoAgendaModel;
use App\Models\TreinamentoModel;

function ok(string $m): void { fwrite(STDOUT, "OK: $m\n"); }
function failFast(string $m): void { fwrite(STDOUT, "FAIL: $m\n"); exit(1); }

$pdo = Database::getConnection();
$sfx = 'dl_' . date('His') . random_int(100, 999);
$ids = ['cli' => [], 'dep' => [], 'set' => [], 'fun' => [], 'col' => [], 'tre' => [], 'age' => []];
register_shutdown_function(function () use ($pdo, &$ids) {
    try {
        $in = static fn(array $a): string => implode(',', array_map('intval', $a));
        if ($ids['age']) { $pdo->exec('DELETE FROM treinamento_participantes WHERE agenda_id IN (' . $in($ids['age']) . ')'); $pdo->exec('DELETE FROM treinamentos_agenda WHERE id IN (' . $in($ids['age']) . ')'); }
        if ($ids['tre']) {
            foreach (['treinamento_colaboradores', 'treinamento_funcoes', 'treinamento_setores'] as $t) { $pdo->exec("DELETE FROM $t WHERE treinamento_id IN (" . $in($ids['tre']) . ')'); }
            $pdo->exec('DELETE FROM treinamentos WHERE id IN (' . $in($ids['tre']) . ')');
        }
        if ($ids['col']) { $pdo->exec('DELETE FROM colaboradores WHERE id IN (' . $in($ids['col']) . ')'); }
        if ($ids['fun']) { $pdo->exec('DELETE FROM funcoes WHERE id IN (' . $in($ids['fun']) . ')'); }
        if ($ids['set']) { $pdo->exec('DELETE FROM setores WHERE id IN (' . $in($ids['set']) . ')'); }
        if ($ids['dep']) { $pdo->exec('DELETE FROM departamento_clientes WHERE departamento_id IN (' . $in($ids['dep']) . ')'); $pdo->exec('DELETE FROM departamentos WHERE id IN (' . $in($ids['dep']) . ')'); }
        if ($ids['cli']) { $pdo->exec('DELETE FROM clientes WHERE id IN (' . $in($ids['cli']) . ')'); }
    } catch (\Throwable $e) {
    }
});

$empresa = function (string $tag) use ($pdo, $sfx, &$ids): array {
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (?,?,?)')->execute(["Cli Dash $tag $sfx", '66.666.' . random_int(100, 999) . '/0001-66', 'T']);
    $cli = (int)$pdo->lastInsertId(); $ids['cli'][] = $cli;
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (?,?)')->execute(["Dep $tag $sfx", $cli]);
    $dep = (int)$pdo->lastInsertId(); $ids['dep'][] = $dep;
    $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (?,?)')->execute([$dep, $cli]);
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (?,?)')->execute(["Setor $tag $sfx", $dep]);
    $set = (int)$pdo->lastInsertId(); $ids['set'][] = $set;
    $pdo->prepare('INSERT INTO funcoes (nome, setor_id) VALUES (?,?)')->execute(["Funcao $tag $sfx", $set]);
    $fun = (int)$pdo->lastInsertId(); $ids['fun'][] = $fun;
    $cols = [];
    foreach (['Ana', 'Beto'] as $n) {
        $pdo->prepare('INSERT INTO colaboradores (nome, email, funcao_id, cliente_id) VALUES (?,?,?,?)')->execute(["$n $tag $sfx", strtolower($n) . ".$tag.$sfx@test.local", $fun, $cli]);
        $cols[$n] = (int)$pdo->lastInsertId(); $ids['col'][] = $cols[$n];
    }
    return [$cli, $dep, $set, $fun, $cols];
};

[$cliA, $depA, $setA, $funA, $colA] = $empresa('A');
[$cliB, $depB, $setB, $funB, $colB] = $empresa('B');

Auth::login(['id' => 9091, 'nome' => 'Inst Dash', 'email' => 'dash@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
$model = new TreinamentoModel();
$agenda = new TreinamentoAgendaModel();
$mkTre = function (string $nome, int $cli, int $dep, int $set, int $fun, array $colabs) use ($model, &$ids): int {
    $id = $model->create(['nome' => $nome, 'objetivo' => 'x', 'publico' => 'x', 'carga_horaria' => '2', 'cliente_id' => $cli, 'departamento_id' => $dep,
        'periodicidade' => 'anual', 'fornecedor' => 'F', 'tipo_treinamento' => 'Interno', 'template_certificado' => '', 'assinatura_responsavel' => 'G',
        'setor_ids' => [$set], 'funcao_ids' => [$fun]]);
    $ids['tre'][] = $id;
    $model->syncColaboradores($id, $colabs);
    return $id;
};
$mkAgenda = function (int $tre, int $cli, string $data) use ($agenda, &$ids): int {
    $id = $agenda->create(['treinamento_id' => $tre, 'data' => $data . ' 09:00:00', 'data_fim' => $data . ' 11:00:00', 'unidade_id' => $cli, 'responsavel_id' => null, 'instrutor' => 'Instr', 'local' => 'Sala', 'observacoes' => '']);
    $ids['age'][] = $id;
    return $id;
};

$futuro = date('Y-m-d', strtotime('+30 days'));
$passado = date('Y-m-d', strtotime('-30 days'));
$trFut = $mkTre("Trein Futuro $sfx", $cliA, $depA, $setA, $funA, [$colA['Ana'], $colA['Beto']]);
$agFut = $mkAgenda($trFut, $cliA, $futuro);
$agenda->syncParticipants($agFut, [$colA['Ana'], $colA['Beto']]);
$trSem = $mkTre("Trein Sem Turma $sfx", $cliA, $depA, $setA, $funA, [$colA['Ana']]);
$trPas = $mkTre("Trein Realizado $sfx", $cliA, $depA, $setA, $funA, [$colA['Beto']]);
$agPas = $mkAgenda($trPas, $cliA, $passado);
$agenda->syncParticipants($agPas, [$colA['Beto']]);
$pdo->prepare('UPDATE treinamento_participantes SET presenca = 1, certificado_emitido = 1 WHERE agenda_id = ? AND colaborador_id = ?')->execute([$agPas, $colA['Beto']]);
$trB = $mkTre("Trein Outra Empresa $sfx", $cliB, $depB, $setB, $funB, [$colB['Ana']]);
$agB = $mkAgenda($trB, $cliB, $futuro);
$agenda->syncParticipants($agB, [$colB['Ana']]);

$f = ['cliente_id' => $cliA];
$dash = $model->dashboard($f);
$listas = $model->dashboardListasGestao($f);
$nomes = static fn(array $l, string $k): array => array_map(static fn($r) => (string)$r[$k], $l);

// pendentes futuros: so treinamento com turma futura
$futuros = $listas['pendentes_futuros'];
$tf = $nomes($futuros, 'treinamento_nome');
if (!in_array("Trein Futuro $sfx", $tf, true) || in_array("Trein Sem Turma $sfx", $tf, true)) failFast('Pendentes futuros incorreta: ' . implode(' | ', $tf));
foreach ($futuros as $r) { if (strtotime((string)$r['proxima_data']) < time() - 60) failFast('Pendente futuro com data passada'); }
ok('Pendentes em treinamentos futuros: só treinamentos com turma agendada a partir de hoje');

// pendentes por colaborador: soma bate com o dashboard existente
$soma = array_sum(array_map(static fn($r) => (int)$r['total_pendentes'], $listas['pendentes_colaborador']));
if ($soma !== count($dash['pendentes'])) failFast("Total por colaborador ($soma) difere do dashboard existente (" . count($dash['pendentes']) . ')');
$ana = array_values(array_filter($listas['pendentes_colaborador'], static fn($r) => (int)$r['colaborador_id'] === $colA['Ana']))[0] ?? null;
if (!$ana || (int)$ana['total_pendentes'] !== 2) failFast('Ana deveria ter 2 pendências');
ok('Pendentes por colaborador: soma confere com o dashboard existente e agrupa por pessoa');

// historico
$hist = $listas['historico_colaborador'];
$beto = array_values(array_filter($hist, static fn($r) => (int)$r['colaborador_id'] === $colA['Beto'] && (int)$r['treinamento_id'] === $trPas));
if (count($beto) !== 1 || (int)$beto[0]['presenca'] !== 1 || (int)$beto[0]['certificado_emitido'] !== 1) failFast('Histórico do Beto incorreto');
ok('Histórico por colaborador traz turma, presença e certificado');

// filtros
$fSetor = $model->dashboardListasGestao(['cliente_id' => $cliA, 'periodo_inicio' => $passado, 'periodo_fim' => $passado]);
foreach ($fSetor['historico_colaborador'] as $r) { if (substr((string)$r['data_turma'], 0, 10) !== $passado) failFast('Filtro de período não aplicado ao histórico'); }
if (count($fSetor['historico_colaborador']) < 1) failFast('Histórico do período deveria conter o Beto');
ok('Filtros de período se aplicam às listas');

// isolamento
foreach ($listas as $nome => $linhas) {
    foreach ($linhas as $r) { if (str_contains((string)($r['colaborador_nome'] ?? ''), " B $sfx")) failFast("Vazamento da empresa B na lista $nome"); }
}
ok('Lista filtrada por empresa não traz dados da outra empresa');
Auth::login(['id' => 9092, 'nome' => 'Cli B', 'email' => 'clib@test.local', 'tipo_acesso' => 'cliente_admin', 'id_cliente' => $cliB, 'allowed_client_ids' => [$cliB]]);
$_SESSION['user']['allowed_client_ids'] = [$cliB];
$visB = (new TreinamentoModel())->dashboardListasGestao([]);
foreach ($visB as $nome => $linhas) {
    foreach ($linhas as $r) { if (str_contains((string)($r['colaborador_nome'] ?? ''), " A $sfx")) failFast("Escopo violado: cliente B viu a empresa A na lista $nome"); }
}
ok('Escopo: usuário da empresa B não enxerga dados da A');

// exportacao
Auth::login(['id' => 9091, 'nome' => 'Inst Dash', 'email' => 'dash@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
$run = static function (array $get): array {
    $_GET = array_merge(['route' => 'treinamentos/dashboard_export'], $get);
    http_response_code(200);
    ob_start();
    (new TreinamentosController())->dashboardExport();
    return [http_response_code(), (string)ob_get_clean()];
};
[$code] = $run(['lista' => 'nao_existe']);
if ($code !== 404) failFast('Lista inválida deveria dar 404');
ok('Exportação recusa lista desconhecida (404)');
if (!class_exists('ZipArchive')) {
    ok('(pulado) XLSX: extensão zip indisponível neste PHP');
} else {
    foreach (['pendentes_futuros', 'pendentes_colaborador', 'historico_colaborador', 'nao_participaram'] as $lista) {
        [$code, $x] = $run(['lista' => $lista, 'cliente_id' => $cliA]);
        if (substr($x, 0, 2) !== 'PK') failFast("XLSX de $lista inválido");
        $tmp = tempnam(sys_get_temp_dir(), 'x') . '.xlsx';
        file_put_contents($tmp, $x);
        $z = new ZipArchive();
        if ($z->open($tmp) !== true) failFast("XLSX de $lista não abre");
        $sheet = (string)$z->getFromName('xl/worksheets/sheet1.xml');
        $z->close(); @unlink($tmp);
        if (str_contains($sheet, " B $sfx")) failFast("XLSX de $lista com dados de outra empresa");
        if ($lista === 'pendentes_futuros' && !str_contains($sheet, "Trein Futuro $sfx")) failFast('XLSX de pendentes futuros sem o treinamento esperado');
        if ($lista === 'historico_colaborador' && !str_contains($sheet, "Trein Realizado $sfx")) failFast('XLSX de histórico sem o treinamento esperado');
    }
    ok('XLSX gerado para as 4 listas, com filtro de empresa respeitado');
}

echo "treinamentos_dashboard_listas_gestao_test passed.\n";
