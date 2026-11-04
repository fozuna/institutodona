<?php
require_once __DIR__ . '/../autoload.php';

$file = __DIR__ . '/../views/auditorias/index.php';
$source = file_get_contents($file);

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        echo "FAIL: {$message}\n";
        exit(1);
    }
    echo "OK: {$message}\n";
}

assert_true($source !== false, 'Carrega a view de listagem de auditorias');
assert_true(str_contains($source, "const storageKey = 'auditorias:index:filters';"), 'View define chave dedicada de sessionStorage');
assert_true(str_contains($source, 'sessionStorage.setItem(storageKey, JSON.stringify(readState()));'), 'View persiste os filtros automaticamente na sessão');
assert_true(str_contains($source, 'btnRedefinirFiltrosSalvos'), 'View expõe ação explícita para redefinir filtros salvos');
// Item 11: a restauracao agora remonta a URL (chave[]) a partir do estado salvo, em vez
// de aplicar checkboxes que podem nem existir na pagina (Setor depende da Empresa).
assert_true(str_contains($source, "window.location.replace('index.php?' + stateToQuery(parsed));"), 'View restaura filtros salvos e reaplica a busca ao retornar para a tela');
assert_true(str_contains($source, 'multiFields.forEach((field)=>{') && str_contains($source, "const multiFields = ['clientes', 'departamentos', 'setores', 'status', 'farol'];"), 'View persiste os filtros de selecao multipla');
assert_true(str_contains($source, 'legacyFields'), 'View converte estado salvo antigo (valor unico) para selecao multipla');

echo "auditorias_filters_session_storage_smoke passed.\n";
