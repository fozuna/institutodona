<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\ManuaisController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\ManualModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

/**
 * Item 12: manual da MATRIZ compartilhado seletivamente com uma FILIAL deve
 * ser visivel e baixavel pelo usuario da filial; manual NAO compartilhado, ou
 * compartilhado com outra filial, continua inacessivel. Sem schema novo.
 */
// ---- Modo filho: download() termina com exit; executa isolado e imprime HTTP + corpo ----
if (($argv[1] ?? '') === 'child') {
    Auth::login(['id' => 424242, 'nome' => 'Usuario Filial', 'email' => 'f@example.com', 'tipo_acesso' => 'cliente_admin', 'id_cliente' => (int)$argv[2], 'allowed_client_ids' => [(int)$argv[2]]]);
    $_GET = ['id' => (int)$argv[3]];
    register_shutdown_function(static function () { echo "
__HTTP__" . http_response_code(); });
    (new ManuaisController())->download();
    exit(0);
}

$pdo = Database::getConnection();
$suffix = 'mcomp_' . date('YmdHis') . '_' . random_int(100, 999);
$ids = ['cli' => [], 'dep' => 0, 'man' => []];
$cnpj = static fn(): string => '96.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99);
$tmpFile = null;

try {
    $mk = static function (string $nome, int $isMatriz, ?int $matrizId) use ($pdo, $cnpj, &$ids): int {
        $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz, matriz_id) VALUES (:n,:c,\'x\',:im,:m)')
            ->execute(['n' => $nome, 'c' => $cnpj(), 'im' => $isMatriz, 'm' => $matrizId]);
        return $ids['cli'][] = (int)$pdo->lastInsertId();
    };
    $M = $mk("Matriz $suffix", 1, null);
    $F1 = $mk("Filial1 $suffix", 0, $M);
    $F2 = $mk("Filial2 $suffix", 0, $M);
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')->execute(['n' => "Dep $suffix", 'c' => $M]);
    $dep = $ids['dep'] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (:d,:c)')->execute(['d' => $dep, 'c' => $M]);

    $dir = __DIR__ . '/../../storage/manuais_test_' . $suffix;
    @mkdir($dir, 0775, true);
    $rel = 'storage/manuais_test_' . $suffix . '/m.pdf';
    file_put_contents(__DIR__ . '/../../' . $rel, '%PDF-1.4 teste');
    $tmpFile = [$dir, __DIR__ . '/../../' . $rel];

    Auth::login(['id' => 1, 'nome' => 'Instituto', 'email' => 'i@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
    $model = new ManualModel();
    $newManual = static function (string $nome) use ($model, $M, $dep, $rel, &$ids): int {
        $id = $model->create(['empresa_id' => $M, 'departamento_id' => $dep, 'nome' => $nome, 'descricao' => '', 'arquivo' => $rel, 'tipo_arquivo' => 'pdf', 'tamanho' => 14, 'usuario_id' => 1]);
        if ($id <= 0) { failFast("Falha ao criar manual $nome"); }
        return $ids['man'][] = $id;
    };
    $compartilhado = $newManual("Compartilhado F1 $suffix");
    $privado = $newManual("Privado Matriz $suffix");
    $outraFilial = $newManual("Somente F2 $suffix");
    $model->replaceFilialLinks($compartilhado, [$F1]);
    $model->replaceFilialLinks($outraFilial, [$F2]);
    Auth::logout();

    // Usuario restrito a FILIAL 1
    $loginFilial = static function (int $filial): void {
        Auth::login(['id' => 424242, 'nome' => 'Usuario Filial', 'email' => 'f@example.com', 'tipo_acesso' => 'cliente_admin', 'id_cliente' => $filial, 'allowed_client_ids' => [$filial]]);
    };
    $download = static function (int $filial, int $manualId): array {
        $out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child ' . $filial . ' ' . $manualId . ' 2>NUL');
        preg_match('/__HTTP__(\d*)\s*$/', $out, $m);
        // Em CLI http_response_code() e false quando nenhum codigo foi definido (= sucesso 200).
        return [($m[1] ?? '') === '' ? 200 : (int)$m[1], $out];
    };

    $loginFilial($F1);
    $lista = array_map(static fn($r) => (int)$r['id'], $model->listBiblioteca($F1, $M, []));
    if (!in_array($compartilhado, $lista, true)) { failFast('Listagem da filial nao mostra o manual compartilhado'); }
    if (in_array($privado, $lista, true) || in_array($outraFilial, $lista, true)) { failFast('Listagem da filial mostra manual nao compartilhado'); }
    ok('Listagem da filial: so o manual compartilhado com ela (seletivo preservado)');

    // Detalhe/consulta pelo usuario da filial
    if ($model->findForUser($compartilhado) === null) { failFast('findForUser nao encontra manual compartilhado com a filial'); }
    if ($model->findForUser($privado) !== null || $model->findForUser($outraFilial) !== null) { failFast('findForUser expôs manual nao compartilhado'); }
    ok('findForUser: compartilhado visivel; privado e de outra filial invisiveis');

    [$code, $out] = $download($F1, $compartilhado);
    if ($code !== 200 || strpos($out, '%PDF-1.4 teste') === false) { failFast("Download do compartilhado falhou: HTTP $code '" . substr($out, 0, 120) . "'"); }
    ok('Download do manual compartilhado funciona para o usuario da filial');
    foreach (['privado' => $privado, 'de outra filial' => $outraFilial] as $nome => $mid) {
        [$code] = $download($F1, $mid);
        if ($code !== 403 && $code !== 404) { failFast("Download do manual $nome deveria ser negado (HTTP $code)"); }
    }
    ok('Download negado para manual nao compartilhado e de outra filial');
    Auth::logout();
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if (!empty($ids['man'])) { $pdo->exec('DELETE FROM manual_filial_links WHERE manual_id IN (' . implode(',', $ids['man']) . ')'); $pdo->exec('DELETE FROM manuais WHERE id IN (' . implode(',', $ids['man']) . ')'); }
    if ($ids['dep']) { $pdo->exec("DELETE FROM departamento_clientes WHERE departamento_id = {$ids['dep']}"); $pdo->exec("DELETE FROM departamentos WHERE id = {$ids['dep']}"); }
    if (!empty($ids['cli'])) { $in = implode(',', $ids['cli']); $pdo->exec("DELETE FROM clientes WHERE id IN ($in) AND matriz_id IS NOT NULL"); $pdo->exec("DELETE FROM clientes WHERE id IN ($in)"); }
    if ($tmpFile) { @unlink($tmpFile[1]); @rmdir($tmpFile[0]); }
    Auth::logout();
}
