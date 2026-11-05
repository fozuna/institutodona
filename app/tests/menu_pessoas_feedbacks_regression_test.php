<?php
require_once __DIR__ . '/../autoload.php';

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }

/**
 * Item 05: o menu lateral de Pessoas passa a ter acesso direto a GAPs,
 * Feedbacks e Ações de Melhoria. Cada link só aparece se o perfil puder
 * acessar a rota (mesmo RBAC da faixa de navegação interna) - nenhuma regra
 * de permissão foi alterada.
 */
function renderMenu(array $user, string $route): string
{
    $_SESSION['user'] = $user;
    $_GET['route'] = $route;
    $content = '<div>Painel de teste</div>';
    ob_start();
    require __DIR__ . '/../views/layouts/main.php';
    return (string)ob_get_clean();
}

function pessoasPanel(string $html): string
{
    $pos = strpos($html, 'data-submenu-panel="pessoas"');
    if ($pos === false) { return ''; }
    $end = strpos($html, 'submenu-group', $pos);
    return substr($html, $pos, ($end === false ? 4000 : $end - $pos));
}

$mk = static fn(string $tipo): array => ['id' => 1, 'nome' => $tipo, 'email' => $tipo . '@t.local', 'tipo_acesso' => $tipo, 'id_cliente' => 1, 'allowed_client_ids' => [1]];
$rotas = ['pessoas/gaps' => 'GAPs', 'pessoas/feedbacks' => 'Feedbacks', 'pessoas/acoes' => 'Ações de Melhoria'];

foreach (['instituto', 'cliente_admin'] as $perfil) {
    $panel = pessoasPanel(renderMenu($mk($perfil), 'dashboard/index'));
    if ($panel === '') { failFast("$perfil deveria ver o submenu Pessoas"); }
    foreach ($rotas as $rota => $rotulo) {
        if (!str_contains($panel, 'href="index.php?route=' . $rota . '"')) { failFast("$perfil deveria ver o link $rotulo ($rota) no menu Pessoas"); }
    }
}
ok('Instituto e Cliente Admin veem GAPs, Feedbacks e Ações de Melhoria no menu lateral de Pessoas');

foreach (['consultor', 'cliente', 'reader'] as $perfil) {
    $html = renderMenu($mk($perfil), 'dashboard/index');
    foreach (array_keys($rotas) as $rota) {
        if (str_contains($html, 'route=' . $rota . '"')) { failFast("$perfil não pode ver o link $rota (sem permissão no módulo pessoas)"); }
    }
}
ok('Consultor, Cliente e Leitor continuam sem os links (permissões inalteradas)');

$html = renderMenu($mk('cliente_admin'), 'pessoas/feedbacks');
if (!preg_match('/<a class="[^"]*is-active[^"]*" href="index\.php\?route=pessoas\/feedbacks"/', $html)) { failFast('Em pessoas/feedbacks o link Feedbacks deveria estar ativo'); }
if (preg_match('/<a class="[^"]*is-active[^"]*" href="index\.php\?route=pessoas\/index"/', $html)) { failFast('Em pessoas/feedbacks, Avaliações de Desempenho não deveria estar ativo'); }
$htmlShow = renderMenu($mk('cliente_admin'), 'pessoas/feedbackShow');
if (!preg_match('/<a class="[^"]*is-active[^"]*" href="index\.php\?route=pessoas\/feedbacks"/', $htmlShow)) { failFast('Em pessoas/feedbackShow o link Feedbacks deveria estar ativo'); }
$htmlGap = renderMenu($mk('cliente_admin'), 'pessoas/gapShow');
if (!preg_match('/<a class="[^"]*is-active[^"]*" href="index\.php\?route=pessoas\/gaps"/', $htmlGap)) { failFast('Em pessoas/gapShow o link GAPs deveria estar ativo'); }
ok('Destaque do item ativo correto para Feedbacks (lista e detalhe) e GAPs, sem duplicar o destaque de Avaliações');

echo "menu_pessoas_feedbacks_regression_test passed.\n";
