<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\ColaboradoresController;
use App\Core\AccessControl;
use App\Core\Auth;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

/**
 * Item 13: "Colaboradores" nao aparece mais no submenu Cadastros do menu lateral,
 * mas a rota e as permissoes continuam funcionando e a tela segue acessivel
 * pelos demais fluxos (Perfil do Cliente e subnavegacao de Pessoas).
 */
$user = ['id' => 1, 'nome' => 'Instituto', 'email' => 'i@example.com', 'tipo_acesso' => 'instituto', 'id_cliente' => null];
Auth::login($user);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['route' => 'colaboradores/index'];

if (!AccessControl::canAccessRoute('colaboradores/index', 'GET', $_SESSION['user'])) { failFast('Permissao da rota colaboradores/index foi alterada'); }
ok('Permissao da rota colaboradores/index preservada');

ob_start();
(new ColaboradoresController())->index();
$html = (string)ob_get_clean();
if (!preg_match('#<aside id="appSidebar".*?</aside>#s', $html, $m)) { failFast('Menu lateral nao encontrado na renderizacao'); }
$aside = $m[0];
if (strpos($aside, 'colaboradores/index') !== false) { failFast('Menu lateral ainda contem link para colaboradores/index'); }
if (!preg_match('#data-submenu-panel="cadastros"#', $aside)) { failFast('Submenu Cadastros desapareceu'); }
foreach (['clientes/index', 'usuarios/index', 'departamentos/index'] as $keep) {
    if (strpos($aside, $keep) === false) { failFast("Item de Cadastros removido indevidamente: $keep"); }
}
ok('Submenu Cadastros sem "Colaboradores" e com os demais itens');
if (strpos($html, 'Colaboradores') === false) { failFast('A tela de Colaboradores nao renderizou'); }
ok('Tela de Colaboradores continua renderizando pela rota');

$pessoasSubnav = (string)file_get_contents(__DIR__ . '/../views/pessoas/_subnav.php');
$cliente = (string)file_get_contents(__DIR__ . '/../views/clientes/show.php');
if (strpos($pessoasSubnav, 'colaboradores/index') === false || strpos($cliente, 'colaboradores/index') === false) { failFast('Fluxos alternativos de acesso a Colaboradores foram removidos'); }
ok('Fluxos alternativos (Pessoas e Perfil do Cliente) preservados');
Auth::logout();
echo "\nTODOS OS TESTES PASSARAM\n";
