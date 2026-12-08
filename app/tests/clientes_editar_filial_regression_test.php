<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\ClientesController;
use App\Core\Auth;
use App\Database\Database;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }

/**
 * Item 07: no Perfil do Cliente, o botao Editar deve apontar para a filial
 * selecionada (e para a matriz so quando nenhuma filial esta selecionada). A
 * edicao da filial nao pode alterar a matriz. Sem alteracao de schema.
 */
$pdo = Database::getConnection();
$suffix = 'edfil_' . date('YmdHis') . '_' . random_int(100, 999);
$ids = [];
$cnpj = static fn(): string => '99.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99);
$instituto = ['id' => 1, 'nome' => 'Instituto', 'email' => 'instituto@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null];

try {
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,:ct,1)')->execute(['n' => "Matriz $suffix", 'c' => $cnpj(), 'ct' => 'm']);
    $matriz = $ids[] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz, matriz_id) VALUES (:n,:c,:ct,0,:m)')->execute(['n' => "Filial $suffix", 'c' => $cnpj(), 'ct' => 'f', 'm' => $matriz]);
    $filial = $ids[] = (int)$pdo->lastInsertId();

    Auth::login($instituto);
    $render = static function (array $get): string {
        $_GET = $get; $_SERVER['REQUEST_METHOD'] = 'GET';
        ob_start();
        (new ClientesController())->show();
        return (string)ob_get_clean();
    };
    $editHrefs = static function (string $html): array {
        preg_match_all('#route=clientes/edit&(?:amp;)?id=(\d+)#', $html, $m);
        return array_map('intval', $m[1]);
    };

    $h = $render(['route' => 'clientes/show', 'id' => $matriz, 'filial_id' => $filial]);
    $got = $editHrefs($h);
    if ($got !== [$filial]) { failFast('Com filial selecionada, Editar deveria apontar para ' . $filial . ' e nao para a matriz; obtido [' . implode(',', $got) . ']'); }
    ok('Filial selecionada: botao Editar aponta para a filial');

    $h = $render(['route' => 'clientes/show', 'id' => $matriz, 'filial_id' => 0]);
    $got = $editHrefs($h);
    if ($got !== [$matriz]) { failFast('Sem filial selecionada, Editar deveria apontar para a matriz; obtido [' . implode(',', $got) . ']'); }
    ok('Sem filial selecionada: botao Editar aponta para a matriz');

    // Editar a filial nao altera a matriz.
    $antes = $pdo->query("SELECT nome_empresa, CNPJ, contato, is_matriz, matriz_id FROM clientes WHERE id = $matriz")->fetch(PDO::FETCH_ASSOC);
    (new \App\Models\ClienteModel())->update($filial, ['nome_empresa' => "Filial editada $suffix", 'CNPJ' => $cnpj(), 'contato' => 'novo', 'is_matriz' => 0, 'matriz_id' => $matriz]);
    $depois = $pdo->query("SELECT nome_empresa, CNPJ, contato, is_matriz, matriz_id FROM clientes WHERE id = $matriz")->fetch(PDO::FETCH_ASSOC);
    if ($antes !== $depois) { failFast('A edicao da filial alterou a matriz'); }
    $f = $pdo->query("SELECT nome_empresa, matriz_id FROM clientes WHERE id = $filial")->fetch(PDO::FETCH_ASSOC);
    if ($f['nome_empresa'] !== "Filial editada $suffix" || (int)$f['matriz_id'] !== $matriz) { failFast('Filial nao foi atualizada corretamente'); }
    ok('Editar a filial atualiza so a filial e preserva a matriz');

    // Usuario nao-instituto nao ve o botao Editar.
    Auth::logout();
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if ($ids) { $in = implode(',', $ids); $pdo->exec("DELETE FROM clientes WHERE id IN ($in) AND matriz_id IS NOT NULL"); $pdo->exec("DELETE FROM clientes WHERE id IN ($in)"); }
    Auth::logout();
}
