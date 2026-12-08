<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\CronogramaController;
use App\Core\CronogramaOrdering;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }
function invoke_private(object $obj, string $method, array $args = [])
{
    $m = (new ReflectionClass($obj))->getMethod($method);
    $m->setAccessible(true);
    return $m->invokeArgs($obj, $args);
}

/**
 * Item 04 (revisao): a ordem padrao da grade do Cronograma segue a sequencia do
 * cadastro (topicos na ordem de cadastro; etapas numeradas em ordem numerica;
 * demais na ordem de cadastro) e o navegador NAO reordena a grade com colacao
 * alfabetica (causa raiz: Intl.Collator sem numeric:true desfazia a ordem do
 * servidor ao carregar a pagina).
 */

// 1) Numeracao inicial
$casos = ['1. A' => [1], '10 - B' => [10], '1.2 Plano' => [1, 2], '  3) X' => [3], '2º Passo' => null, 'Etapa 2' => null, 'Reunião' => null, '12' => [12]];
foreach ($casos as $txt => $esp) {
    if (CronogramaOrdering::leadingNumber($txt) !== $esp) { failFast("leadingNumber('$txt') = " . json_encode(CronogramaOrdering::leadingNumber($txt))); }
}
ok('leadingNumber reconhece "1.", "10 -", "1.2", "3)" e ignora texto sem numeracao');

// 2) Sequencia padrao: topicos na ordem do cadastro, etapas numericas, resto por cadastro
$grid = [
    ['serie_id' => 30, 'topico' => 'Qualidade', 'atividade' => '10. Encerrar', 'primeira_data' => '2026-01-10'],
    ['serie_id' => 31, 'topico' => 'Qualidade', 'atividade' => '2. Diagnosticar', 'primeira_data' => '2026-09-10'],
    ['serie_id' => 12, 'topico' => 'Pessoas',   'atividade' => 'Reuniao mensal', 'primeira_data' => '2026-05-01'],
    ['serie_id' => 11, 'topico' => 'Pessoas',   'atividade' => '1. Kickoff', 'primeira_data' => '2026-12-01'],
    ['serie_id' => 32, 'topico' => 'Qualidade', 'atividade' => 'Sem numero', 'primeira_data' => '2026-02-01'],
    ['serie_id' => 33, 'topico' => 'qualidade', 'atividade' => '3. Executar', 'primeira_data' => '2026-03-01'],
];
$esperado = [11, 12, 31, 33, 30, 32]; // Pessoas(cadastrado primeiro): 1. Kickoff, depois sem numero; Qualidade: 2,3,10, sem numero
$got = array_column(CronogramaOrdering::sortSeriesBySequence($grid), 'serie_id');
if ($got !== $esperado) { failFast('Sequencia padrao incorreta: ' . implode(',', $got) . ' esperado ' . implode(',', $esperado)); }
$gotRev = array_column(CronogramaOrdering::sortSeriesBySequence(array_reverse($grid)), 'serie_id');
if ($gotRev !== $esperado) { failFast('Sequencia depende da ordem de entrada'); }
ok('Sequencia padrao: topicos por cadastro, "2." < "3." < "10.", nao numeradas depois, deterministica');

// 3) Controller: padrao = sequencia; coluna escolhida continua funcionando
$c = new CronogramaController();
$_GET = [];
$ord = invoke_private($c, 'buildGridOrder');
if ($ord !== ['column' => 'sequencia', 'direction' => 'asc']) { failFast('Ordem padrao da grade deveria ser sequencia'); }
$_GET = ['grid_sort' => 'topico', 'grid_dir' => 'desc'];
$ord = invoke_private($c, 'buildGridOrder');
if ($ord !== ['column' => 'topico', 'direction' => 'desc']) { failFast('Coluna escolhida nao respeitada'); }
$_GET = ['grid_sort' => 'injecao; DROP'];
if (invoke_private($c, 'buildGridOrder')['column'] !== 'sequencia') { failFast('Coluna invalida deveria cair na sequencia'); }
ok('Controller: padrao "sequencia", colunas validas respeitadas, entrada invalida ignorada');
$viaController = array_column(invoke_private($c, 'sortGridRows', [$grid, ['column' => 'sequencia', 'direction' => 'asc']]), 'serie_id');
if ($viaController !== $esperado) { failFast('sortGridRows(sequencia) divergente'); }
$porTopico = array_column(invoke_private($c, 'sortGridRows', [$grid, ['column' => 'topico', 'direction' => 'asc']]), 'topico');
if ($porTopico[0] !== 'Pessoas') { failFast('Ordenacao por topico quebrada'); }
ok('sortGridRows: grade na tela/PDF usa a mesma regra; ordenacao por coluna preservada');

// 4) View: navegador nao reordena a sequencia nem usa colacao sem numeric
$view = (string)file_get_contents(__DIR__ . '/../views/cronograma/show.php');
if (preg_match("/Intl\.Collator\('pt-BR', \{ sensitivity: 'base' \}\)/", $view)) { failFast('Ha Intl.Collator sem numeric:true na view'); }
if (substr_count($view, "numeric: true") < 2) { failFast('Collators da grade e das ocorrencias devem ser numericos'); }
if (strpos($view, "if (column === 'sequencia')") === false) { failFast('JS da grade deve preservar a ordem do servidor para "sequencia"'); }
ok('View: collators numericos e grade padrao sem reordenacao no cliente');
echo "\nTODOS OS TESTES PASSARAM\n";
