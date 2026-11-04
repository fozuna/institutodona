<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\AuditoriasController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\AuditoriaModel;
use App\Models\UsuarioEmpresaModel;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }
function expectIds(string $label, array $items, array $expected): void
{
    $got = array_map(static fn(array $r): int => (int)$r['id'], $items);
    sort($got);
    sort($expected);
    if ($got !== $expected) {
        failFast($label . ' | esperado [' . implode(',', $expected) . '] obtido [' . implode(',', $got) . ']');
    }
}

/**
 * Item 11: todos os filtros aplicaveis do cabecalho de Auditorias (Empresa,
 * Departamento, Setor, Status e Farol) aceitam selecao multipla.
 * Regra: OR dentro do mesmo filtro, AND entre filtros diferentes; o escopo de
 * empresas autorizadas do usuario nunca e' ampliado. Sem alteracao de schema.
 */

function collectFiltersFor(): array
{
    $m = (new ReflectionClass(AuditoriasController::class))->getMethod('collectFilters');
    $m->setAccessible(true);
    return $m->invoke(new AuditoriasController());
}

// ---- Modo filho: executa index() como usuario restrito e imprime o resultado (denyAccess() chama exit) ----
if (($argv[1] ?? '') === 'child') {
    $_GET = json_decode((string)base64_decode((string)$argv[3]), true) ?: [];
    $_GET['route'] = 'auditorias/index';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $row = Database::getConnection()->query('SELECT id, nome, email, tipo_acesso, id_cliente FROM usuarios WHERE id = ' . (int)$argv[2])->fetch();
    Auth::login($row);
    ob_start();
    (new AuditoriasController())->index();
    echo ob_get_clean();
    echo "\n__CHILD_COMPLETED__";
    exit(0);
}

$pdo = Database::getConnection();
$suffix = 'audmulti_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteIds = $depIds = $setorIds = $auditoriaIds = $userIds = [];
$instituto = ['id' => 1, 'nome' => 'Instituto', 'email' => 'instituto@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null];

$makeCnpj = static function (): string {
    $b = str_pad((string)random_int(1, 99999999999999), 14, '0', STR_PAD_LEFT);
    return substr($b, 0, 2) . '.' . substr($b, 2, 3) . '.' . substr($b, 5, 3) . '/' . substr($b, 8, 4) . '-' . substr($b, 12, 2);
};

try {
    Auth::login($instituto);
    $model = new AuditoriaModel();

    // ===================== Fixtures: 3 empresas, 1 departamento/2 setores por empresa =====================
    $mkEmpresa = static function (string $nome) use ($pdo, $makeCnpj, $suffix, &$clienteIds): int {
        $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,:ct,1)')
            ->execute(['n' => $nome . ' ' . $suffix, 'c' => $makeCnpj(), 'ct' => 'x']);
        return $clienteIds[] = (int)$pdo->lastInsertId();
    };
    $A = $mkEmpresa('Empresa A');
    $B = $mkEmpresa('Empresa B');
    $C = $mkEmpresa('Empresa C');
    $dep = [];
    $setor = [];
    foreach (['A' => $A, 'B' => $B, 'C' => $C] as $k => $cid) {
        $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:cid)')->execute(['n' => "Dep $k $suffix", 'cid' => $cid]);
        $dep[$k] = $depIds[] = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (:d,:c)')->execute(['d' => $dep[$k], 'c' => $cid]);
        foreach ([1, 2] as $n) {
            $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')->execute(['n' => "Setor $k$n $suffix", 'd' => $dep[$k]]);
            $setor["$k$n"] = $setorIds[] = (int)$pdo->lastInsertId();
        }
    }

    $mkAud = static function (int $cid, int $sid, string $nome, string $data) use ($model, &$auditoriaIds): int {
        $id = $model->create([
            'cliente_id' => $cid, 'setor_id' => $sid, 'nome_auditoria' => $nome, 'data_auditoria' => $data,
            'questoes' => [['responsavel_nome' => 'Resp', 'pergunta' => 'Pergunta de conformidade', 'referencia_esperada' => 'POP-1', 'processos' => []]],
        ], 1);
        if ($id <= 0) { failFast("Falha ao criar auditoria $nome"); }
        return $auditoriaIds[] = $id;
    };
    $realizada = static function (int $id, string $farol, float $pct) use ($pdo): void {
        $pdo->prepare("UPDATE auditorias SET status='Realizada', realizada_at=NOW(), semaforo=:f, conformidade_pct=:p WHERE id=:id")
            ->execute(['f' => $farol, 'p' => $pct, 'id' => $id]);
    };
    $a1 = $mkAud($A, $setor['A1'], "Aud A1 $suffix", '2026-03-01');                       // Agendada
    $a2 = $mkAud($A, $setor['A2'], "Aud A2 $suffix", '2026-03-02'); $realizada($a2, 'verde', 100);
    $b1 = $mkAud($B, $setor['B1'], "Aud B1 $suffix", '2026-03-03'); $realizada($b1, 'vermelho', 40);
    $b2 = $mkAud($B, $setor['B2'], "Aud B2 $suffix", '2026-03-04');                       // Agendada
    $c1 = $mkAud($C, $setor['C1'], "Aud C1 $suffix", '2026-03-05'); $realizada($c1, 'amarelo', 80);
    $mine = [$a1, $a2, $b1, $b2, $c1];
    $scope = ['q' => $suffix]; // restringe as listagens as fixtures desta execucao
    ok('Fixtures: 3 empresas, 6 setores, 5 auditorias (status/farol variados)');

    // ===================== SELECAO: nenhuma / uma / duas / varias =====================
    expectIds('nenhuma empresa = sem restricao de empresa', $model->list($scope + ['clientes' => []], 1, 50)['items'], $mine);
    expectIds('uma empresa', $model->list($scope + ['clientes' => [$A]], 1, 50)['items'], [$a1, $a2]);
    expectIds('duas empresas (OR)', $model->list($scope + ['clientes' => [$A, $B]], 1, 50)['items'], [$a1, $a2, $b1, $b2]);
    expectIds('tres empresas', $model->list($scope + ['clientes' => [$A, $B, $C]], 1, 50)['items'], $mine);
    expectIds('departamentos A+C (OR)', $model->list($scope + ['departamentos' => [$dep['A'], $dep['C']]], 1, 50)['items'], [$a1, $a2, $c1]);
    expectIds('status Agendada+Realizada (OR)', $model->list($scope + ['status' => ['Agendada', 'Realizada']], 1, 50)['items'], $mine);
    expectIds('status so Agendada', $model->list($scope + ['status' => ['Agendada']], 1, 50)['items'], [$a1, $b2]);
    expectIds('farol vermelho+amarelo (OR)', $model->list($scope + ['farol' => ['vermelho', 'amarelo']], 1, 50)['items'], [$b1, $c1]);
    ok('Selecao: nenhuma, uma, duas e varias opcoes em Empresa/Departamento/Status/Farol');

    // ===================== COMPATIBILIDADE com parametros escalares antigos =====================
    expectIds('legado cliente escalar', $model->list($scope + ['cliente' => $A], 1, 50)['items'], [$a1, $a2]);
    expectIds('legado departamento escalar', $model->list($scope + ['departamento' => $dep['B']], 1, 50)['items'], [$b1, $b2]);
    expectIds('legado status escalar', $model->list($scope + ['status' => 'Realizada'], 1, 50)['items'], [$a2, $b1, $c1]);
    expectIds('legado farol escalar', $model->list($scope + ['farol' => 'verde'], 1, 50)['items'], [$a2]);
    expectIds('escalares vazios = sem filtro', $model->list($scope + ['cliente' => null, 'departamento' => '', 'status' => '', 'farol' => null], 1, 50)['items'], $mine);
    ok('Compatibilidade: chaves escalares antigas (cliente/departamento/status/farol) continuam funcionando');

    // ===================== COMBINACAO: OR dentro, AND entre filtros =====================
    expectIds('Empresa A|B  E  Status Realizada', $model->list($scope + ['clientes' => [$A, $B], 'status' => ['Realizada']], 1, 50)['items'], [$a2, $b1]);
    expectIds('Empresa A|B  E  Status Agendada  E  Farol(nenhum Agendada tem farol)', $model->list($scope + ['clientes' => [$A, $B], 'status' => ['Agendada'], 'farol' => ['verde']], 1, 50)['items'], []);
    expectIds('3 filtros: Empresa A|B|C, Status Realizada, Farol verde|vermelho', $model->list($scope + ['clientes' => [$A, $B, $C], 'status' => ['Realizada'], 'farol' => ['verde', 'vermelho']], 1, 50)['items'], [$a2, $b1]);
    expectIds('4 filtros: Empresa A|B, Dep A|B, Setor A1|B2, Status Agendada', $model->list($scope + ['clientes' => [$A, $B], 'departamentos' => [$dep['A'], $dep['B']], 'setores' => [$setor['A1'], $setor['B2']], 'status' => ['Agendada']], 1, 50)['items'], [$a1, $b2]);
    expectIds('Empresa A com Setor de B (AND) = vazio', $model->list($scope + ['clientes' => [$A], 'setores' => [$setor['B1']]], 1, 50)['items'], []);
    expectIds('Periodo + multiplas empresas', $model->list($scope + ['clientes' => [$A, $B], 'inicio' => '2026-03-02', 'fim' => '2026-03-03'], 1, 50)['items'], [$a2, $b1]);
    ok('Combinacao: OR dentro do filtro, AND entre filtros (3+ filtros, resultado vazio, periodo)');

    // ===================== PAGINACAO e ORDENACAO com selecoes ativas =====================
    $f = $scope + ['clientes' => [$A, $B, $C], 'status' => ['Agendada', 'Realizada'], 'sort_col' => 'data', 'sort_dir' => 'asc'];
    $p1 = $model->list($f, 1, 2); $p2 = $model->list($f, 2, 2); $p3 = $model->list($f, 3, 2);
    if ($p1['total'] !== 5 || $p2['total'] !== 5) { failFast('Total deve refletir as selecoes em todas as paginas. Obtido ' . $p1['total']); }
    $seq = array_merge(array_column($p1['items'], 'id'), array_column($p2['items'], 'id'), array_column($p3['items'], 'id'));
    if (array_map('intval', $seq) !== [$a1, $a2, $b1, $b2, $c1]) { failFast('Paginacao+ordenacao asc por data: ' . implode(',', $seq)); }
    $desc = $model->list(array_merge($f, ['sort_dir' => 'desc']), 1, 50)['items'];
    if ((int)$desc[0]['id'] !== $c1) { failFast('Ordenacao desc por data com filtros ativos'); }
    $byEmpresa = $model->list(array_merge($f, ['sort_col' => 'empresa', 'sort_dir' => 'desc']), 1, 50)['items'];
    if ((int)$byEmpresa[0]['id'] !== $c1) { failFast('Ordenacao por empresa com filtros ativos'); }
    ok('Paginacao e ordenacao: total e ordem coerentes com selecoes ativas');

    // ===================== TOTALIZADORES / INDICADORES =====================
    $mAll = $model->summarizeMetrics($scope + ['clientes' => [$A, $B]]);
    if ($mAll['geral']['count'] !== 2 || abs((float)$mAll['geral']['media'] - 70.0) > 0.001 || $mAll['filtrada']['count'] !== 2) {
        failFast('Metricas A+B: esperado geral=2 (media 70) e filtrada=2. Obtido ' . json_encode($mAll));
    }
    $mFarol = $model->summarizeMetrics($scope + ['clientes' => [$A, $B], 'farol' => ['verde', 'vermelho']]);
    if ($mFarol['geral']['count'] !== 2 || $mFarol['filtrada']['count'] !== 2) { failFast('Metricas com farol verde|vermelho: ' . json_encode($mFarol)); }
    $mFarol1 = $model->summarizeMetrics($scope + ['clientes' => [$A, $B], 'farol' => ['verde']]);
    if ($mFarol1['geral']['count'] !== 2 || $mFarol1['filtrada']['count'] !== 1 || abs((float)$mFarol1['filtrada']['media'] - 100.0) > 0.001) { failFast('Metricas farol verde: ' . json_encode($mFarol1)); }
    $mEmpresaA = $model->summarizeMetrics($scope + ['clientes' => [$A]]);
    if ($mEmpresaA['geral']['count'] !== 1) { failFast('Indicador "geral" deve respeitar a selecao de empresa (so A). Obtido ' . json_encode($mEmpresaA)); }
    $exec = $model->executiveReportData($scope + ['clientes' => [$A, $B], 'status' => ['Realizada']]);
    if ((int)$exec['total_auditorias'] !== 2) { failFast('Relatorio executivo deve usar o mesmo recorte multi-selecao. Obtido ' . $exec['total_auditorias']); }
    ok('Totalizadores: indicadores, tabela e relatorio executivo usam o mesmo recorte');

    // ===================== ENTRADAS INVALIDAS / INJECAO SQL (model) =====================
    $inj = "1) OR 1=1 -- ";
    expectIds('injecao em clientes nao amplia', $model->list($scope + ['clientes' => [$inj]], 1, 50)['items'], []);
    expectIds('injecao em status nao amplia', $model->list($scope + ['status' => ["Realizada' OR '1'='1"]], 1, 50)['items'], []);
    expectIds('injecao em farol nao amplia', $model->list($scope + ['farol' => ["x' OR 1=1 -- "]], 1, 50)['items'], []);
    expectIds('ids invalidos (abc) = nenhum resultado, nunca "sem filtro"', $model->list($scope + ['departamentos' => ['abc', -5]], 1, 50)['items'], []);
    expectIds('valor valido + invalido = apenas o valido', $model->list($scope + ['status' => ['Agendada', 'Inexistente']], 1, 50)['items'], [$a1, $b2]);
    expectIds('duplicados', $model->list($scope + ['clientes' => [$A, $A, (string)$A]], 1, 50)['items'], [$a1, $a2]);
    expectIds('2000 empresas na lista (lista grande, placeholders)', $model->list($scope + ['clientes' => array_merge(range(900000, 901999), [$C])], 1, 50)['items'], [$c1]);
    $stillThere = (int)$pdo->query("SELECT COUNT(*) FROM auditorias WHERE nome_auditoria LIKE '%$suffix'")->fetchColumn();
    if ($stillThere !== 5) { failFast('Tentativas de injecao nao podem alterar dados'); }
    ok('Seguranca (model): injecao SQL, ids invalidos, duplicados e listas grandes tratados com placeholders');

    // ===================== CONTROLLER: normalizacao e validacao de parametros =====================
    Auth::login($instituto);
    $_GET = ['route' => 'auditorias/index', 'clientes' => [(string)$A, (string)$B, (string)$A, '', '0'], 'status' => ['Agendada', 'Realizada', 'Agendada', 'Hack'], 'farol' => ['verde'], 'departamentos' => [(string)$dep['A'], (string)$dep['B'], (string)$dep['C']]];
    $fc = collectFiltersFor();
    $cl = $fc['clientes']; sort($cl);
    $esperado = [$A, $B]; sort($esperado);
    if ($cl !== $esperado) { failFast('collectFilters: clientes normalizados/deduplicados. Obtido ' . json_encode($fc['clientes'])); }
    if ($fc['status'] !== ['Agendada', 'Realizada']) { failFast('collectFilters: status deduplicado e sem valor invalido. Obtido ' . json_encode($fc['status'])); }
    if ($fc['farol'] !== ['verde']) { failFast('collectFilters: farol'); }
    $deps = $fc['departamentos']; sort($deps);
    $depEsperado = [$dep['A'], $dep['B']]; sort($depEsperado);
    if ($deps !== $depEsperado || ($fc['ignorados']['departamentos'] ?? 0) !== 1) {
        failFast('collectFilters: departamento de empresa nao selecionada (C) deve ser descartado e contabilizado. Obtido ' . json_encode([$fc['departamentos'], $fc['ignorados']]));
    }
    // URL antiga (valores escalares)
    $_GET = ['route' => 'auditorias/index', 'cliente' => (string)$A, 'departamento' => (string)$dep['A'], 'status' => 'Realizada', 'farol' => 'verde', 'setor' => (string)$setor['A2']];
    $fl = collectFiltersFor();
    if ($fl['clientes'] !== [$A] || $fl['departamentos'] !== [$dep['A']] || $fl['status'] !== ['Realizada'] || $fl['farol'] !== ['verde'] || $fl['setores'] !== [$setor['A2']]) {
        failFast('collectFilters: URL antiga (escalares) deve virar listas equivalentes. Obtido ' . json_encode($fl));
    }
    // Filtros vazios
    $_GET = ['route' => 'auditorias/index', 'clientes' => [''], 'status' => '', 'farol' => [''], 'departamentos' => ['']];
    $fe = collectFiltersFor();
    if ($fe['clientes'] !== [] || $fe['status'] !== [] || $fe['farol'] !== [] || $fe['departamentos'] !== []) { failFast('collectFilters: filtros vazios = sem restricao. Obtido ' . json_encode($fe)); }
    // Setores: precisam pertencer as empresas selecionadas; varias empresas
    $_GET = ['route' => 'auditorias/index', 'clientes' => [(string)$A, (string)$B], 'setores' => [(string)$setor['A1'], (string)$setor['B1'], (string)$setor['C1']]];
    $fs = collectFiltersFor();
    $ss = $fs['setores']; sort($ss);
    $sesp = [$setor['A1'], $setor['B1']]; sort($sesp);
    if ($ss !== $sesp) { failFast('collectFilters: setores de varias empresas; setor de empresa nao selecionada descartado. Obtido ' . json_encode($fs['setores'])); }
    // Entradas malformadas / injecao: nao quebram, nao ampliam
    $_GET = ['route' => 'auditorias/index', 'clientes' => ["1 OR 1=1", ['x']], 'status' => "Realizada' OR '1'='1", 'farol' => [['a']], 'departamentos' => 'drop table'];
    $fm = collectFiltersFor();
    if ($fm['clientes'] !== [0] || $fm['status'] !== ['__invalido__'] || $fm['departamentos'] !== [0]) { failFast('collectFilters: entradas invalidas devem virar filtro que nao retorna nada. Obtido ' . json_encode($fm)); }
    expectIds('entrada invalida do controller nao vaza dados', $model->list($scope + $fm, 1, 50)['items'], []);
    // Empresa inexistente para Instituto
    $_GET = ['route' => 'auditorias/index', 'clientes' => ['987654321']];
    $fx = collectFiltersFor();
    if ($fx['clientes'] !== [0]) { failFast('Instituto com empresa inexistente nao deve ampliar. Obtido ' . json_encode($fx['clientes'])); }
    ok('Controller: normalizacao, deduplicacao, legado escalar, vazios, dependencia Empresa->Setor/Departamento e entradas maliciosas');

    // ===================== SEGURANCA / MULTIEMPRESA =====================
    $usuarioEmpresas = new UsuarioEmpresaModel();
    $mkUser = static function (string $tipo, ?int $idCliente, array $empresas) use ($pdo, $suffix, $usuarioEmpresas, $instituto, &$userIds): array {
        static $n = 0; $n++;
        $email = "u{$n}.{$tipo}.{$suffix}@test.local";
        $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, tipo_acesso, id_cliente) VALUES (:n,:e,:h,:t,:c)')
            ->execute(['n' => "U$n $suffix", 'e' => $email, 'h' => password_hash('x', PASSWORD_DEFAULT), 't' => $tipo, 'c' => $idCliente]);
        $id = (int)$pdo->lastInsertId();
        $userIds[] = $id;
        Auth::login($instituto);
        $usuarioEmpresas->syncForUser($id, $empresas);
        return ['id' => $id, 'nome' => "U$n $suffix", 'email' => $email, 'tipo_acesso' => $tipo, 'id_cliente' => $idCliente];
    };
    $consultorAB = $mkUser('consultor', null, [$A, $B]);
    $adminA = $mkUser('cliente_admin', $A, [$A]);

    // Consultor com 2 empresas: seleciona as duas
    Auth::login($consultorAB);
    $_GET = ['route' => 'auditorias/index', 'clientes' => [(string)$A, (string)$B]];
    $fcAB = collectFiltersFor();
    $x = $fcAB['clientes']; sort($x);
    $y = [$A, $B]; sort($y);
    if ($x !== $y) { failFast('Consultor A+B deve poder selecionar as duas empresas autorizadas'); }
    expectIds('Consultor A+B vendo A e B', $model->list($scope + $fcAB, 1, 50)['items'], [$a1, $a2, $b1, $b2]);
    // Sem selecao: todo o escopo autorizado, nunca C
    $_GET = ['route' => 'auditorias/index'];
    $fcNone = collectFiltersFor();
    if ($fcNone['clientes'] !== []) { failFast('Consultor com 2 empresas sem selecao = escopo autorizado inteiro'); }
    expectIds('Consultor sem selecao nao enxerga C', $model->list($scope + $fcNone, 1, 50)['items'], [$a1, $a2, $b1, $b2]);
    // Manipulacao no model: empresa C na lista nao vaza (tenant sempre ANDado)
    expectIds('Consultor com [A,C] direto no model: C nunca aparece', $model->list($scope + ['clientes' => [$A, $C]], 1, 50)['items'], [$a1, $a2]);
    expectIds('Consultor com [C] direto no model = vazio', $model->list($scope + ['clientes' => [$C]], 1, 50)['items'], []);
    expectIds('Consultor, status Realizada, A+B+C', $model->list($scope + ['clientes' => [$A, $B, $C], 'status' => ['Realizada']], 1, 50)['items'], [$a2, $b1]);
    $mC = $model->summarizeMetrics($scope + ['clientes' => [$C]]);
    if ($mC['geral']['count'] !== 0 || $mC['filtrada']['count'] !== 0) { failFast('Indicadores nao podem contar empresa fora do escopo: ' . json_encode($mC)); }
    // Cliente admin de uma unica empresa
    Auth::login($adminA);
    $_GET = ['route' => 'auditorias/index'];
    $fA = collectFiltersFor();
    if ($fA['clientes'] !== [$A]) { failFast('Usuario com uma unica empresa assume essa empresa (comportamento anterior). Obtido ' . json_encode($fA['clientes'])); }
    expectIds('Cliente admin A', $model->list($scope + $fA, 1, 50)['items'], [$a1, $a2]);
    expectIds('Cliente admin com [A,B] direto no model: so A', $model->list($scope + ['clientes' => [$A, $B]], 1, 50)['items'], [$a1, $a2]);
    ok('Seguranca: Instituto global, consultor com varias empresas, cliente admin restrito; tenant sempre ANDado');

    // Empresa nao autorizada pela URL -> mesma politica existente (404), em processo isolado porque denyAccess() chama exit.
    $runChild = static function (int $userId, array $get): string {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . (int)$userId . ' ' . base64_encode(json_encode($get));
        return (string)shell_exec($cmd . ' 2>&1');
    };
    $outBad = $runChild($consultorAB['id'], ['clientes' => [(string)$A, (string)$C]]);
    if (str_contains($outBad, '__CHILD_COMPLETED__') || str_contains($outBad, 'Aud C1') || str_contains($outBad, "Aud A1 $suffix")) {
        failFast("Selecao mista deve ser negada. completed=" . (int)str_contains($outBad, "__CHILD_COMPLETED__") . " C1=" . (int)str_contains($outBad, "Aud C1") . " A1=" . (int)str_contains($outBad, "Aud A1 $suffix") . " len=" . strlen($outBad) . " tail=" . substr($outBad, -300));
    }
    $outLegacyBad = $runChild($consultorAB['id'], ['cliente' => (string)$C]);
    if (str_contains($outLegacyBad, '__CHILD_COMPLETED__') || str_contains($outLegacyBad, 'Aud C1')) {
        failFast('URL antiga cliente=<nao autorizada> continua negada');
    }
    $outArrayCliente = $runChild($consultorAB['id'], ['cliente' => [(string)$A, (string)$B]]);
    if (!str_contains($outArrayCliente, '__CHILD_COMPLETED__')) {
        failFast('cliente[]=A&cliente[]=B (autorizadas, como array) nao pode ser tratado como id invalido. Saida: ' . substr($outArrayCliente, 0, 300));
    }
    $outOk = $runChild($consultorAB['id'], ['clientes' => [(string)$A, (string)$B]]);
    if (!str_contains($outOk, '__CHILD_COMPLETED__')) {
        failFast('Selecao de empresas autorizadas deve renderizar normalmente');
    }
    ok('Seguranca: ID de empresa nao autorizado (isolado ou misturado, array ou escalar) e negado; empresas autorizadas funcionam');

    // ===================== INTERFACE: renderizacao e paginacao =====================
    Auth::login($instituto);
    $_GET = ['route' => 'auditorias/index', 'q' => $suffix, 'clientes' => [(string)$A, (string)$B], 'status' => ['Agendada', 'Realizada'], 'farol' => ['verde'],
        'setores' => [(string)$setor['A1'], (string)$setor['B2']], 'departamentos' => [(string)$dep['A']], 'per' => '10'];
    ob_start();
    (new AuditoriasController())->index();
    $html = (string)ob_get_clean();
    foreach (['clientes', 'departamentos', 'setores', 'status', 'farol'] as $id) {
        if (substr_count($html, 'data-ms-id="' . $id . '"') !== 1) { failFast("Seletor multiplo '$id' nao renderizado"); }
        if (strpos($html, 'name="' . $id . '[]"') === false) { failFast("Checkboxes '{$id}[]' ausentes"); }
    }
    if (preg_match_all('/name="clientes\[\]" value="\d+"\s+data-ms-input[^>]*\schecked/', $html) !== 2) { failFast('Empresas selecionadas devem continuar marcadas'); }
    if (preg_match_all('/name="status\[\]"[^>]*\schecked/', $html) !== 2) { failFast('Status selecionados devem continuar marcados'); }
    if (substr_count($html, 'data-ms-chip="') < 8) { failFast('Selecoes devem aparecer como chips (2 empresas + 2 status + 1 farol + 2 setores + 1 departamento)'); }
    if (substr_count($html, 'data-ms-remove="') < 8 || strpos($html, 'aria-label="Remover Empresa A') === false) { failFast('Cada chip precisa de botao de remocao individual com rotulo acessivel'); }
    if (substr_count($html, 'data-ms-clear') < 5 || strpos($html, 'aria-label="Limpar filtro Empresa"') === false) { failFast('Acao "Limpar" por filtro ausente'); }
    if (strpos($html, 'aria-haspopup="true"') === false || strpos($html, 'aria-expanded="false"') === false || strpos($html, 'aria-controls="ms-clientes-panel"') === false) { failFast('Atributos ARIA do seletor ausentes'); }
    if (strpos($html, '2 selecionado(s)') === false) { failFast('Resumo "N selecionado(s)" ausente'); }
    if (strpos($html, 'grid grid-cols-1 md:grid-cols-12') === false || strpos($html, 'md:min-w-[15rem]') === false) { failFast('Layout responsivo (mobile: 1 coluna; desktop: 12) preservado'); }
    foreach (["e.key === 'Escape'", "'ArrowDown'", 'data-ms-search'] as $needle) {
        if (strpos($html, $needle) === false) { failFast("Navegacao por teclado/busca: '$needle' ausente"); }
    }
    ok('Interface: seletores, chips, remocao individual, Limpar, ARIA, teclado e layout responsivo renderizados');

    // Paginacao preserva todas as selecoes
    for ($i = 0; $i < 12; $i++) { $mkAud($A, $setor['A1'], "Aud Pag $i $suffix", '2026-04-01'); }
    $_GET = ['route' => 'auditorias/index', 'q' => $suffix, 'clientes' => [(string)$A, (string)$B], 'status' => ['Agendada'], 'per' => '10'];
    ob_start();
    (new AuditoriasController())->index();
    $htmlPag = (string)ob_get_clean();
    if (preg_match('/href="(index\.php\?[^"]*page=2[^"]*)"/', $htmlPag, $m) !== 1) { failFast('Link da pagina 2 ausente'); }
    parse_str((string)parse_url(html_entity_decode($m[1]), PHP_URL_QUERY), $linkQs);
    $lc = array_map('strval', $linkQs['clientes'] ?? []); sort($lc);
    $le = [(string)$A, (string)$B]; sort($le);
    if ($lc !== $le || ($linkQs['status'] ?? []) !== ['Agendada']) { failFast('Links de paginacao devem carregar todas as selecoes. Obtido ' . json_encode($linkQs)); }
    ok('Paginacao: links preservam as selecoes multiplas');

    // URL antiga renderiza com a selecao marcada
    $_GET = ['route' => 'auditorias/index', 'q' => $suffix, 'cliente' => (string)$A, 'status' => 'Realizada', 'farol' => 'verde'];
    ob_start();
    (new AuditoriasController())->index();
    $htmlOld = (string)ob_get_clean();
    if (preg_match_all('/name="clientes\[\]" value="' . $A . '"\s+data-ms-input[^>]*\schecked/', $htmlOld) !== 1) { failFast('URL antiga ?cliente=A deve marcar Empresa A'); }
    if (strpos($htmlOld, "Aud A2 $suffix") === false || strpos($htmlOld, "Aud A1 $suffix") !== false) { failFast('URL antiga: lista filtrada por Empresa A + Realizada + verde'); }
    ok('Compatibilidade: URL antiga (cliente=, status=, farol=) continua funcionando e marca os seletores');

    // Relatorio Executivo: mesmo mecanismo, link do PDF carrega todas as selecoes
    $_GET = ['route' => 'auditorias/relatorio_executivo', 'clientes' => [(string)$A, (string)$B]];
    ob_start();
    (new AuditoriasController())->relatorioExecutivo();
    $htmlExec = (string)ob_get_clean();
    if (preg_match('/href="index\.php\?(route=auditorias%2Frelatorio_executivo_pdf[^"]*)"/', $htmlExec, $m) !== 1) { failFast('Link do PDF executivo ausente'); }
    parse_str(html_entity_decode($m[1]), $pdfQs);
    $pc = array_map('strval', $pdfQs['clientes'] ?? []); sort($pc);
    if ($pc !== $le) { failFast('Link do PDF executivo deve carregar todas as empresas selecionadas. Obtido ' . json_encode($pdfQs)); }
    ok('Relatorio Executivo: compartilha o filtro e o link do PDF preserva as selecoes');

    echo "auditorias_filtros_multiselecao_regression_test passed.\n";
} catch (Throwable $e) {
    failFast('Excecao: ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
} finally {
    Auth::login($instituto);
    if (!empty($auditoriaIds)) {
        $in = implode(',', array_map('intval', $auditoriaIds));
        $pdo->exec("DELETE FROM auditoria_questoes WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditoria_responsaveis WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditorias WHERE id IN ($in)");
    }
    if (!empty($setorIds)) { $pdo->exec('DELETE FROM setores WHERE id IN (' . implode(',', array_map('intval', $setorIds)) . ')'); }
    if (!empty($depIds)) {
        $pdo->exec('DELETE FROM departamento_clientes WHERE departamento_id IN (' . implode(',', array_map('intval', $depIds)) . ')');
        $pdo->exec('DELETE FROM departamentos WHERE id IN (' . implode(',', array_map('intval', $depIds)) . ')');
    }
    foreach ($userIds as $uid) {
        $pdo->exec('DELETE FROM usuario_empresas WHERE usuario_id = ' . (int)$uid);
        $pdo->exec('DELETE FROM usuarios WHERE id = ' . (int)$uid);
    }
    if (!empty($clienteIds)) {
        $pdo->exec('DELETE FROM usuario_empresas WHERE cliente_id IN (' . implode(',', array_map('intval', $clienteIds)) . ')');
        $pdo->exec('DELETE FROM clientes WHERE id IN (' . implode(',', array_map('intval', $clienteIds)) . ')');
    }
    Auth::logout();
}
