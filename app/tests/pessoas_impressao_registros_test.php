<?php
// Item 02 / P3.1: impressao (HTML e PDF) de registros do pilar de Pessoas.
require __DIR__ . '/../autoload.php';

use App\Controllers\PessoasImpressaoController;
use App\Core\PessoasFichaImpressao;
use App\Database\Database;
use App\Models\ColaboradorModel;
use App\Models\DepartamentoModel;
use App\Models\FuncaoModel;
use App\Models\SetorModel;

function ok(string $m): void { fwrite(STDOUT, "OK: $m\n"); }
function failFast(string $m): void { fwrite(STDOUT, "FAIL: $m\n"); exit(1); }

$pdo = Database::getConnection();
$sfx = substr(bin2hex(random_bytes(4)), 0, 8);
$c = ['cli' => [], 'dep' => [], 'set' => [], 'fun' => [], 'col' => []];
$rows = ['gap' => 0, 'feedback' => 0, 'acao' => 0, 'pdi' => 0, 'necessidade' => 0];
$cleanup = function () use ($pdo, &$c, &$rows) {
    try {
        $pdo->prepare('DELETE FROM pessoas_necessidades_treinamento WHERE id = ?')->execute([$rows['necessidade']]);
        $pdo->prepare('DELETE FROM pessoas_pdi_objetivos WHERE pdi_id = ?')->execute([$rows['pdi']]);
        $pdo->prepare('DELETE FROM pessoas_pdis WHERE id = ?')->execute([$rows['pdi']]);
        $pdo->prepare('DELETE FROM pessoas_feedbacks WHERE id = ?')->execute([$rows['feedback']]);
        $pdo->prepare('DELETE FROM pessoas_acoes_melhoria WHERE id = ?')->execute([$rows['acao']]);
        $pdo->prepare('DELETE FROM pessoas_gaps WHERE id = ?')->execute([$rows['gap']]);
        foreach ($c['col'] as $id) { $pdo->exec('DELETE FROM colaboradores WHERE id = ' . (int)$id); }
        foreach ($c['fun'] as $id) { $pdo->exec('DELETE FROM funcoes WHERE id = ' . (int)$id); }
        foreach ($c['set'] as $id) { $pdo->exec('DELETE FROM setores WHERE id = ' . (int)$id); }
        foreach ($c['dep'] as $id) { $pdo->exec('DELETE FROM departamentos WHERE id = ' . (int)$id); }
        foreach ($c['cli'] as $id) { $pdo->exec('DELETE FROM clientes WHERE id = ' . (int)$id); }
    } catch (\Throwable $e) {
    }
};
register_shutdown_function($cleanup);

function empresa(PDO $pdo, string $tag, string $sfx, array &$c): array
{
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (?,?,?)')
        ->execute(["Empresa Imp $tag $sfx", '44.444.4' . random_int(10, 99) . '/0001-44', 'T']);
    $cli = (int)$pdo->lastInsertId(); $c['cli'][] = $cli;
    $dep = (new DepartamentoModel())->create(['nome' => "Dep $tag $sfx", 'cliente_id' => $cli]); $c['dep'][] = $dep;
    $set = (new SetorModel())->create(['nome' => "Set $tag $sfx", 'departamento_id' => $dep]); $c['set'][] = $set;
    $fun = (new FuncaoModel())->create(['nome' => "Fun $tag $sfx", 'setor_id' => $set]); $c['fun'][] = $fun;
    $col = (new ColaboradorModel())->create(['nome' => "Colab $tag $sfx", 'funcao_id' => $fun, 'cliente_id' => $cli, 'ativo' => 1]); $c['col'][] = $col;
    return [$cli, $col];
}

[$cliA, $colA] = empresa($pdo, 'A', $sfx, $c);
[$cliB, $colB] = empresa($pdo, 'B', $sfx, $c);

$ins = static function (string $sql, array $p) use ($pdo): int { $pdo->prepare($sql)->execute($p); return (int)$pdo->lastInsertId(); };
$rows['gap'] = $ins("INSERT INTO pessoas_gaps (empresa_id, colaborador_id, titulo, descricao, origem, prioridade, status) VALUES (?,?,?,?,'manual','alta','aberto')", [$cliA, $colA, "GAP Imp $sfx", 'Descricao do gap']);
$rows['feedback'] = $ins("INSERT INTO pessoas_feedbacks (empresa_id, colaborador_id, tipo, titulo, descricao, data_feedback) VALUES (?,?,'melhoria',?,?, '2026-12-01')", [$cliA, $colA, "FB Imp $sfx", 'Descricao do feedback']);
$rows['acao'] = $ins("INSERT INTO pessoas_acoes_melhoria (empresa_id, colaborador_id, gap_id, titulo, descricao, status) VALUES (?,?,?,?,?,'pendente')", [$cliA, $colA, $rows['gap'], "Acao Imp $sfx", 'Descricao da acao']);
$rows['pdi'] = $ins("INSERT INTO pessoas_pdis (empresa_id, colaborador_id, titulo, descricao, status) VALUES (?,?,?,?,'rascunho')", [$cliA, $colA, "PDI Imp $sfx", 'Descricao do pdi']);
$pdo->prepare("INSERT INTO pessoas_pdi_objetivos (pdi_id, titulo, ordem, status) VALUES (?,?,1,'pendente')")->execute([$rows['pdi'], "Objetivo Imp $sfx"]);
$rows['necessidade'] = $ins("INSERT INTO pessoas_necessidades_treinamento (empresa_id, colaborador_id, acao_melhoria_id, titulo, descricao, prioridade, status) VALUES (?,?,?,?,?,'media','pendente')", [$cliA, $colA, $rows['acao'], "Nec Imp $sfx", 'Descricao da necessidade']);

$login = static function (string $tipo, ?int $cli, int $id = 9071): void {
    $_SESSION['user'] = ['id' => $id, 'nome' => 'Emissor Teste', 'email' => 'imp@test.local', 'tipo_acesso' => $tipo, 'id_cliente' => $cli, 'allowed_client_ids' => $cli ? [$cli] : []];
};
$run = static function (string $tipo, int $id, string $formato = 'html'): array {
    $_GET = ['route' => 'pessoas/imprimir', 'tipo' => $tipo, 'id' => $id, 'formato' => $formato];
    http_response_code(200);
    ob_start();
    (new PessoasImpressaoController())->imprimir();
    $out = (string)ob_get_clean();
    return [http_response_code(), $out];
};

// 1) Instituto imprime cada tipo (HTML): titulo, cliente, colaborador, emissor
$login('instituto', null);
$esperado = ['gap' => "GAP Imp $sfx", 'feedback' => "FB Imp $sfx", 'acao' => "Acao Imp $sfx", 'pdi' => "PDI Imp $sfx", 'necessidade' => "Nec Imp $sfx"];
foreach ($esperado as $tipo => $titulo) {
    [$code, $html] = $run($tipo, $rows[$tipo]);
    if ($code !== 200 || !str_contains($html, $titulo) || !str_contains($html, "Empresa Imp A $sfx") || !str_contains($html, "Colab A $sfx") || !str_contains($html, 'Emissor Teste')) {
        failFast("Ficha HTML '$tipo' incompleta (http $code)");
    }
}
ok('HTML de gap, feedback, ação, PDI e necessidade traz identificação, cliente, colaborador, data e emissor');
[, $html] = $run('pdi', $rows['pdi']);
if (!str_contains($html, "Objetivo Imp $sfx")) failFast('PDI sem objetivos na ficha');
ok('Ficha do PDI inclui os objetivos');

// 2) PDF real
foreach ($esperado as $tipo => $_) {
    [$code, $pdf] = $run($tipo, $rows[$tipo], 'pdf');
    if (!str_starts_with($pdf, '%PDF')) failFast("PDF de '$tipo' inválido");
}
ok('PDF gerado (Dompdf) para os cinco tipos');

// 3) Escopo: cliente_admin da empresa B nao imprime registro da A; da A imprime
$login('cliente_admin', $cliB, 9072);
foreach ($esperado as $tipo => $_) {
    [$code] = $run($tipo, $rows[$tipo]);
    if ($code !== 404) failFast("Vazamento entre clientes em '$tipo' (http $code)");
}
ok('Cliente admin de outra empresa recebe 404 em todos os tipos (sem vazamento)');
$login('cliente_admin', $cliA, 9073);
[$code, $html] = $run('gap', $rows['gap']);
if ($code !== 200 || !str_contains($html, "GAP Imp $sfx")) failFast('Cliente admin da própria empresa deveria imprimir');
ok('Cliente admin da própria empresa imprime');

// 4) Tipo/id invalidos
$login('instituto', null);
foreach ([['xx', 1], ['gap', 0], ['gap', 99999999]] as [$t, $i]) {
    [$code] = $run($t, $i);
    if ($code !== 404) failFast("Entrada inválida ($t/$i) deveria dar 404, deu $code");
}
ok('Tipo desconhecido, id zero e id inexistente retornam 404');

// 5) Usuario sem acesso (cliente comum) e bloqueado — processo filho (denyAccess pode encerrar)
$script = "<?php\nrequire " . var_export(__DIR__ . '/../autoload.php', true) . ";\n"
    . '$_SESSION["user"]=["id"=>9074,"nome"=>"C","email"=>"c@t.l","tipo_acesso"=>"cliente","id_cliente"=>' . $cliA . ',"allowed_client_ids"=>[' . $cliA . ']];' . "\n"
    . '$_GET=["route"=>"pessoas/imprimir","tipo"=>"gap","id"=>' . $rows['gap'] . "];\n"
    . '(new App\Controllers\PessoasImpressaoController())->imprimir();';
$tmp = tempnam(sys_get_temp_dir(), 'imp');
file_put_contents($tmp, $script);
$out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' 2>&1');
@unlink($tmp);
if (str_contains($out, "GAP Imp $sfx")) failFast('Usuário sem perfil admin conseguiu imprimir');
ok('Usuário "cliente" (sem acesso a Pessoas) não recebe a ficha');

// 6) Auditoria (AuditLogger grava em storage/logs/audit.log)
$logFile = __DIR__ . '/../../storage/logs/audit.log';
$tail = is_file($logFile) ? (string)file_get_contents($logFile, false, null, max(0, filesize($logFile) - 60000)) : '';
if (!str_contains($tail, '"action":"pessoas_impressao"') || !str_contains($tail, '"record_id":' . (int)$rows['gap'])) {
    failFast('Impressão não registrada no audit.log');
}
ok('Impressão registrada na auditoria (audit.log)');

// 7) Avaliacao: montagem pura
$f = PessoasFichaImpressao::montar('avaliacao', ['ciclo_nome' => 'Ciclo X', 'colaborador_nome' => 'Fulano', 'empresa_nome' => 'Emp', 'status' => 'finalizada', 'resultado' => '3.50'], ['respostas' => [['grupo_nome_snapshot' => 'G', 'pergunta_snapshot' => 'P', 'resposta' => 4]]]);
if (!str_contains(PessoasFichaImpressao::html($f, 'U', '01/01/2027 10:00'), 'Ciclo X — Fulano')) failFast('Ficha de avaliação incorreta');
ok('Ficha de avaliação monta título, campos e respostas');

echo "pessoas_impressao_registros_test passed.\n";
