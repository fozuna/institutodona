<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\AgendaController;
use App\Controllers\DashboardController;
use App\Controllers\PessoasCiclosController;
use App\Controllers\CronogramaController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\ClienteModel;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }

/**
 * Item 01: seletores OPERACIONAIS (Agenda, Dashboard, Pessoas, formularios de
 * criacao) nao listam clientes inativos; consultas HISTORICAS (ClienteModel::all,
 * edicao, listagens) continuam enxergando-os. Sem alteracao de schema.
 */
$pdo = Database::getConnection();
$suffix = 'inat_' . date('YmdHis') . '_' . random_int(100, 999);
$ids = [];
$cnpj = static fn(): string => '98.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99);
$instituto = ['id' => 1, 'nome' => 'Instituto', 'email' => 'instituto@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null];

try {
    foreach ([['Ativo', 1], ['Inativo', 0]] as [$nome, $ativo]) {
        $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz, ativo) VALUES (:n,:c,:ct,1,:a)')
            ->execute(['n' => "$nome $suffix", 'c' => $cnpj(), 'ct' => 'x', 'a' => $ativo]);
        $ids[$nome] = (int)$pdo->lastInsertId();
    }
    Auth::login($instituto);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['route' => 'x'];

    $render = static function (callable $fn): string { ob_start(); try { $fn(); } finally { $out = ob_get_clean(); } return (string)$out; };
    $check = static function (string $label, string $html) use ($suffix): void {
        if (strpos($html, "Ativo $suffix") === false) { failFast("$label: cliente ativo ausente"); }
        if (strpos($html, "Inativo $suffix") !== false) { failFast("$label: cliente inativo apareceu no seletor"); }
        ok("$label: lista ativo e oculta inativo");
    };

    $check('Agenda (filtro)', $render(fn() => (new AgendaController())->index()));
    $check('Dashboard (filtro de empresas)', $render(fn() => (new DashboardController())->index()));
    $check('Pessoas > Ciclos (criar)', $render(fn() => (new PessoasCiclosController())->create()));
    $check('Cronograma (selecionar cliente)', $render(fn() => (new CronogramaController())->selectCliente()));

    // Escopo do Dashboard exclui inativos, mesmo pedindo explicitamente.
    $m = (new ReflectionClass(DashboardController::class))->getMethod('scopeClienteIds');
    $m->setAccessible(true);
    $dash = new DashboardController();
    $scope = $m->invoke($dash, []);
    if (in_array($ids['Inativo'], $scope, true) || !in_array($ids['Ativo'], $scope, true)) { failFast('Escopo do Dashboard incorreto'); }
    $scope = $m->invoke($dash, [$ids['Inativo']]);
    if ($scope !== []) { failFast('Escopo do Dashboard aceitou cliente inativo pedido explicitamente'); }
    ok('Dashboard: escopo (padrao e explicito) exclui cliente inativo');

    // Consultas historicas preservadas.
    $model = new ClienteModel();
    $todos = array_map('intval', array_column($model->all(), 'id'));
    if (!in_array($ids['Inativo'], $todos, true)) { failFast('ClienteModel::all() deixou de enxergar inativos (historico)'); }
    if ($model->find($ids['Inativo']) === null) { failFast('find() nao encontra cliente inativo'); }
    ok('Historico: all() e find() continuam enxergando clientes inativos');

    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if ($ids) { $pdo->exec('DELETE FROM clientes WHERE id IN (' . implode(',', $ids) . ')'); }
    Auth::logout();
}
