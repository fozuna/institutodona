<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\ManuaisController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\ManualPortalTokenModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

/**
 * Item 10: links revogados/expirados da Biblioteca saem da listagem principal,
 * mas continuam gravados (auditoria) e continuam invalidos. `links_inativos=1`
 * os exibe. Sem schema novo; nenhum registro e excluido.
 */
$pdo = Database::getConnection();
$suffix = 'lnk_' . date('YmdHis') . '_' . random_int(100, 999);
$empresa = 0;
try {
    $pdo->prepare("INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,'x',1)")
        ->execute(['n' => "Emp $suffix", 'c' => '95.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99)]);
    $empresa = (int)$pdo->lastInsertId();

    Auth::login(['id' => 1, 'nome' => 'Instituto', 'email' => 'i@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
    $tokens = new ManualPortalTokenModel();
    $ativo = $tokens->issue($empresa);
    $revogado = $tokens->issue($empresa);
    $expirado = $tokens->issue($empresa, date('Y-m-d H:i:s', time() - 3600));
    $rows = $tokens->listByEmpresa($empresa);
    $idRevogado = 0;
    foreach ($rows as $r) { if ($r['token'] === $revogado) { $idRevogado = (int)$r['id']; } }
    if (!$tokens->revoke($idRevogado, $empresa)) { failFast('Falha ao revogar token de teste'); }

    $render = static function (array $get): string {
        $_GET = ['route' => 'manuais/index', 'empresa_id' => $get['empresa_id']] + $get;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        ob_start(); (new ManuaisController())->index(); return (string)ob_get_clean();
    };

    // Listagem principal
    $html = $render(['empresa_id' => $empresa]);
    if (strpos($html, $ativo) === false) { failFast('Link ativo deveria aparecer na listagem'); }
    if (strpos($html, $revogado) !== false) { failFast('Link revogado apareceu na listagem principal'); }
    if (strpos($html, $expirado) !== false) { failFast('Link expirado apareceu na listagem principal'); }
    if (strpos($html, 'Mostrar links revogados/expirados (2)') === false) { failFast('Faltou o atalho com a contagem de inativos (2)'); }
    ok('Listagem principal: so o link ativo; atalho informa 2 links revogados/expirados');

    // Exibicao opcional
    $html = $render(['empresa_id' => $empresa, 'links_inativos' => '1']);
    foreach ([$ativo, $revogado, $expirado] as $t) { if (strpos($html, $t) === false) { failFast('Com links_inativos=1 todos os links deveriam aparecer'); } }
    if (strpos($html, 'Ocultar links revogados/expirados') === false) { failFast('Faltou o atalho para ocultar'); }
    ok('links_inativos=1 exibe revogados/expirados e oferece ocultar');

    // Seguranca e historico preservados
    if ($tokens->findValid($revogado) !== null) { failFast('Link revogado voltou a ser valido'); }
    if ($tokens->findValid($expirado) !== null) { failFast('Link expirado voltou a ser valido'); }
    if ($tokens->findValid($ativo) === null) { failFast('Link ativo deixou de ser valido'); }
    $count = (int)$pdo->query("SELECT COUNT(*) FROM manual_portal_tokens WHERE empresa_id = $empresa")->fetchColumn();
    if ($count !== 3) { failFast("Registros foram excluidos: esperado 3, obtido $count"); }
    ok('Revogacao efetiva, token ativo valido e 3 registros preservados (nenhuma exclusao fisica)');

    // Sem links inativos: sem atalho
    $pdo->exec("DELETE FROM manual_portal_tokens WHERE empresa_id = $empresa AND ativo = 0");
    $pdo->exec("DELETE FROM manual_portal_tokens WHERE empresa_id = $empresa AND expira_em IS NOT NULL");
    $html = $render(['empresa_id' => $empresa]);
    if (strpos($html, 'links revogados/expirados') !== false) { failFast('Atalho nao deveria aparecer sem links inativos'); }
    ok('Sem links inativos o atalho nao aparece');
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if ($empresa) { $pdo->exec("DELETE FROM manual_portal_tokens WHERE empresa_id = $empresa"); $pdo->exec("DELETE FROM clientes WHERE id = $empresa"); }
    Auth::logout();
}
