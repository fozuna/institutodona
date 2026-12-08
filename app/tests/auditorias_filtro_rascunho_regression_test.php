<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\AuditoriasController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\AuditoriaModel;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }

/**
 * Item 06: o status Rascunho (persistido e valido) deve estar disponivel no
 * filtro de Auditorias, aceito pelo controller e retornar os registros certos,
 * isoladamente e combinado com outros status. Sem alteracao de schema.
 */
$pdo = Database::getConnection();
$suffix = 'audrasc_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteId = 0; $depId = 0; $setorId = 0; $auditoriaIds = [];
$instituto = ['id' => 1, 'nome' => 'Instituto', 'email' => 'instituto@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null];

// 1) A view oferece Rascunho (e Em Auditoria) como opcao de filtro.
$view = (string)file_get_contents(__DIR__ . '/../views/auditorias/index.php');
foreach (['Rascunho', 'Agendada', 'Em Auditoria', 'Realizada'] as $st) {
    if (strpos($view, "['value' => '$st', 'label' => '$st']") === false) { failFast("View sem opcao de status $st"); }
}
ok('View de Auditorias oferece Rascunho, Agendada, Em Auditoria e Realizada');

try {
    Auth::login($instituto);

    // 2) Controller aceita Rascunho (nao o descarta como invalido).
    $collect = static function (array $get): array {
        $_GET = $get;
        $m = (new ReflectionClass(AuditoriasController::class))->getMethod('collectFilters');
        $m->setAccessible(true);
        return $m->invoke(new AuditoriasController());
    };
    $f = $collect(['status' => ['Rascunho']]);
    if (($f['status'] ?? null) !== ['Rascunho']) { failFast('collectFilters descartou Rascunho: ' . json_encode($f['status'] ?? null)); }
    $f = $collect(['status' => ['Rascunho', 'Realizada', 'Inexistente']]);
    if (($f['status'] ?? null) !== ['Rascunho', 'Realizada']) { failFast('Selecao multipla incorreta: ' . json_encode($f['status'] ?? null)); }
    $f = $collect(['status' => ['Inexistente']]);
    if (($f['status'] ?? null) !== ['__invalido__']) { failFast('Status invalido deveria resultar em __invalido__'); }
    ok('collectFilters aceita Rascunho (individual e multiplo) e continua rejeitando status invalidos');

    // 3) Consulta retorna os registros corretos.
    $cnpj = substr(str_pad((string)random_int(1, 99999999999999), 14, '0', STR_PAD_LEFT), 0, 14);
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,:ct,1)')->execute(['n' => "Emp $suffix", 'c' => $cnpj, 'ct' => 'x']);
    $clienteId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')->execute(['n' => "Dep $suffix", 'c' => $clienteId]);
    $depId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (:d,:c)')->execute(['d' => $depId, 'c' => $clienteId]);
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')->execute(['n' => "Setor $suffix", 'd' => $depId]);
    $setorId = (int)$pdo->lastInsertId();

    $model = new AuditoriaModel();
    $mk = static function (string $nome, string $status) use ($model, $pdo, $clienteId, $setorId, &$auditoriaIds): int {
        $id = $model->create([
            'cliente_id' => $clienteId, 'setor_id' => $setorId, 'nome_auditoria' => $nome, 'data_auditoria' => '2026-03-01',
            'questoes' => [['responsavel_nome' => 'Resp', 'pergunta' => 'Pergunta de conformidade', 'referencia_esperada' => 'POP-1', 'processos' => []]],
        ], 1);
        if ($id <= 0) { failFast("Falha ao criar $nome"); }
        $pdo->prepare('UPDATE auditorias SET status = :s WHERE id = :id')->execute(['s' => $status, 'id' => $id]);
        return $auditoriaIds[] = $id;
    };
    $r = $mk("Aud rascunho $suffix", 'Rascunho');
    $a = $mk("Aud agendada $suffix", 'Agendada');
    $e = $mk("Aud emaud $suffix", 'Em Auditoria');
    $scope = ['q' => $suffix];
    $ids = static function (array $filters) use ($model): array {
        $got = array_map(static fn(array $x): int => (int)$x['id'], $model->list($filters, 1, 50)['items']);
        sort($got);
        return $got;
    };
    $expect = static function (string $label, array $got, array $want): void {
        sort($want);
        if ($got !== $want) { failFast("$label | esperado [" . implode(',', $want) . '] obtido [' . implode(',', $got) . ']'); }
        ok($label);
    };
    $expect('Filtro individual Rascunho', $ids($scope + ['status' => ['Rascunho']]), [$r]);
    $expect('Filtro individual Em Auditoria', $ids($scope + ['status' => ['Em Auditoria']]), [$e]);
    $expect('Filtro multiplo Rascunho + Agendada', $ids($scope + ['status' => ['Rascunho', 'Agendada']]), [$r, $a]);
    $expect('Sem filtro de status retorna todos', $ids($scope), [$r, $a, $e]);
    $expect('Rascunho + empresa', $ids($scope + ['status' => ['Rascunho'], 'clientes' => [$clienteId]]), [$r]);
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if ($auditoriaIds) {
        $in = implode(',', array_map('intval', $auditoriaIds));
        $pdo->exec("DELETE FROM auditoria_questoes WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditoria_responsaveis WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditorias WHERE id IN ($in)");
    }
    if ($setorId) { $pdo->exec("DELETE FROM setores WHERE id = $setorId"); }
    if ($depId) { $pdo->exec("DELETE FROM departamento_clientes WHERE departamento_id = $depId"); $pdo->exec("DELETE FROM departamentos WHERE id = $depId"); }
    if ($clienteId) { $pdo->exec("DELETE FROM clientes WHERE id = $clienteId"); }
    Auth::logout();
}
