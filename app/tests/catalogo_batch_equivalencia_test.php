<?php
/**
 * P5.1 (desempenho): as versoes em lote (allByClientesIndexed / activeByClientesIndexed)
 * devem devolver exatamente o mesmo que o laco antigo por cliente (allByCliente /
 * activeByCliente): visibilidade matriz/filial (compartilhar_todas_filiais e vinculos
 * seletivos), isolamento entre clientes, escopo de tenant e ordenacao.
 */
require __DIR__ . '/../autoload.php';

use App\Database\Database;
use App\Models\DepartamentoModel;
use App\Models\FuncaoModel;
use App\Models\SetorModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

$pdo = Database::getConnection();
$sfx = bin2hex(random_bytes(4));
$ids = ['cli' => [], 'dep' => [], 'set' => [], 'fun' => []];
$ins = static function (string $sql, array $p) use ($pdo): int { $pdo->prepare($sql)->execute($p); return (int)$pdo->lastInsertId(); };
$cleanup = static function () use ($pdo, &$ids): void {
    foreach ($ids['fun'] as $i) { $pdo->exec('DELETE FROM funcoes WHERE id=' . (int)$i); }
    foreach ($ids['set'] as $i) { $pdo->exec('DELETE FROM setores WHERE id=' . (int)$i); }
    foreach ($ids['dep'] as $i) { $pdo->exec('DELETE FROM departamento_clientes WHERE departamento_id=' . (int)$i); $pdo->exec('DELETE FROM departamentos WHERE id=' . (int)$i); }
    foreach ($ids['cli'] as $i) { $pdo->exec('DELETE FROM clientes WHERE id=' . (int)$i); }
};
register_shutdown_function($cleanup);

$_SESSION['user'] = ['id' => 1, 'nome' => 'Instituto', 'tipo_acesso' => 'instituto', 'allowed_client_ids' => []];
// Garante as tabelas/colunas antes de criar fixtures
(new DepartamentoModel())->allByCliente(1); (new SetorModel())->activeByCliente(1); (new FuncaoModel())->activeByCliente(1);

$mk = static function (string $nome, int $matriz = 0) use ($ins, &$ids, $sfx): int {
    $cnpj = substr(preg_replace('/\D/', '', $sfx . random_int(1000000, 9999999) . random_int(1000000, 9999999)), 0, 14);
    $id = $matriz > 0
        ? $ins('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz, matriz_id) VALUES (?,?,?,0,?)', ["$nome $sfx", $cnpj, 'c', $matriz])
        : $ins('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (?,?,?,1)', ["$nome $sfx", $cnpj, 'c']);
    $ids['cli'][] = $id;
    return $id;
};
$matriz = $mk('P51 Matriz');
$filialA = $mk('P51 Filial A', $matriz);
$filialB = $mk('P51 Filial B', $matriz);
$outro = $mk('P51 Outro Grupo');

$depTodas = $ins('INSERT INTO departamentos (nome, cliente_id, compartilhar_todas_filiais) VALUES (?,?,1)', ["Dep Todas $sfx", $matriz]);
$depSel = $ins('INSERT INTO departamentos (nome, cliente_id, compartilhar_todas_filiais) VALUES (?,?,0)', ["Dep Seletivo $sfx", $matriz]);
$depExcl = $ins('INSERT INTO departamentos (nome, cliente_id, compartilhar_todas_filiais) VALUES (?,?,0)', ["Dep Exclusivo B $sfx", $filialB]);
$depOutro = $ins('INSERT INTO departamentos (nome, cliente_id, compartilhar_todas_filiais) VALUES (?,?,0)', ["Dep Outro $sfx", $outro]);
array_push($ids['dep'], $depTodas, $depSel, $depExcl, $depOutro);
foreach ([[$depTodas, $matriz], [$depSel, $matriz], [$depSel, $filialA], [$depExcl, $filialB], [$depOutro, $outro]] as [$d, $c]) {
    $pdo->prepare('INSERT IGNORE INTO departamento_clientes (departamento_id, cliente_id) VALUES (?,?)')->execute([$d, $c]);
}
foreach ([$depTodas, $depSel, $depExcl, $depOutro] as $d) {
    $s = $ins('INSERT INTO setores (nome, departamento_id) VALUES (?,?)', ["Setor $d $sfx", $d]);
    $ids['set'][] = $s;
    $ids['fun'][] = $ins('INSERT INTO funcoes (nome, setor_id) VALUES (?,?)', ["Funcao $d $sfx", $s]);
}

$perfis = [
    'instituto' => ['id' => 1, 'tipo_acesso' => 'instituto', 'allowed_client_ids' => []],
    'cliente_grupo' => ['id' => 2, 'tipo_acesso' => 'cliente_admin', 'allowed_client_ids' => [$matriz, $filialA, $filialB]],
    'cliente_filial_a' => ['id' => 3, 'tipo_acesso' => 'cliente_admin', 'allowed_client_ids' => [$filialA], 'id_cliente' => $filialA],
];
$teste = [$matriz, $filialA, $filialB, $outro, $matriz, 0];
$ids_of = static fn(array $rows): array => array_map(static fn(array $r): int => (int)$r['id'], $rows);

foreach ($perfis as $nome => $user) {
    $_SESSION['user'] = $user;
    $dm = new DepartamentoModel(); $sm = new SetorModel(); $fm = new FuncaoModel();
    $bd = $dm->allByClientesIndexed($teste);
    $bs = $sm->activeByClientesIndexed($teste);
    $bf = $fm->activeByClientesIndexed($teste);
    foreach (array_unique($teste) as $cid) {
        if ($ids_of($dm->allByCliente($cid)) !== $ids_of($bd[$cid] ?? [])) { failFast("departamentos divergem ($nome, cliente $cid)"); }
        if ($dm->allByCliente($cid) !== ($bd[$cid] ?? [])) { failFast("campos de departamentos divergem ($nome, cliente $cid)"); }
        if ($ids_of($sm->activeByCliente($cid)) !== $ids_of($bs[$cid] ?? [])) { failFast("setores divergem ($nome, cliente $cid)"); }
        if ($ids_of($fm->activeByCliente($cid)) !== $ids_of($bf[$cid] ?? [])) { failFast("funcoes divergem ($nome, cliente $cid)"); }
    }
    ok("Equivalencia lote x por cliente ($nome)");
}

// Regras de negocio explicitas (instituto)
$_SESSION['user'] = $perfis['instituto'];
$bd = (new DepartamentoModel())->allByClientesIndexed([$matriz, $filialA, $filialB, $outro]);
$vis = static fn(int $c): array => array_values(array_intersect([$depTodas, $depSel, $depExcl, $depOutro], array_map(static fn(array $r): int => (int)$r['id'], $bd[$c])));
if ($vis($matriz) !== [$depTodas, $depSel]) { failFast('matriz deve ver compartilhado-todas e seletivo'); }
if ($vis($filialA) !== [$depTodas, $depSel]) { failFast('filial A deve ver compartilhado-todas e seletivo vinculado'); }
if ($vis($filialB) !== [$depTodas, $depExcl]) { failFast('filial B nao pode ver o seletivo nao vinculado'); }
if ($vis($outro) !== [$depOutro]) { failFast('outro grupo nao pode ver departamentos da matriz'); }
ok('Compartilhamento seletivo e isolamento entre clientes preservados');
echo "\nTODOS OS TESTES PASSARAM\n";
