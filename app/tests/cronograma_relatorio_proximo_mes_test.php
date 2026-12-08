<?php
// Item 08 / P3.2: relatorio de atividades do proximo mes (html, pdf, xlsx) por cliente.
require __DIR__ . '/../autoload.php';

use App\Controllers\CronogramaController;
use App\Core\Auth;
use App\Core\CronogramaRelatorioPeriodo;
use App\Database\Database;
use App\Models\CronogramaEventoModel;

function ok(string $m): void { fwrite(STDOUT, "OK: $m\n"); }
function failFast(string $m): void { fwrite(STDOUT, "FAIL: $m\n"); exit(1); }

// ---- Periodo (regra pura) ----
$hoje = new DateTimeImmutable('2026-12-08');
$p = CronogramaRelatorioPeriodo::resolver(null, $hoje);
if ($p['mes'] !== '2027-01' || $p['inicio'] !== '2027-01-01' || $p['fim'] !== '2027-01-31') failFast('Padrão deveria ser o próximo mês (virada de ano)');
$p = CronogramaRelatorioPeriodo::resolver('2026-02', $hoje);
if ($p['fim'] !== '2026-02-28') failFast('Fevereiro/2026 termina em 28');
$p = CronogramaRelatorioPeriodo::resolver('2028-02', $hoje);
if ($p['fim'] !== '2028-02-29') failFast('Fevereiro/2028 (bissexto) termina em 29');
foreach (['abc', '2026-13', '2026-00', '2026/05', "2026-05'; DROP"] as $ruim) {
    if (CronogramaRelatorioPeriodo::resolver($ruim, $hoje)['mes'] !== '2027-01') failFast("Entrada inválida '$ruim' deveria cair no próximo mês");
}
ok('Período: padrão = próximo mês (inclui virada de ano), fim de mês correto e entrada inválida tratada');

// ---- Banco ----
$pdo = Database::getConnection();
$sfx = substr(bin2hex(random_bytes(4)), 0, 8);
$cli = []; $cron = [];
register_shutdown_function(function () use ($pdo, &$cli, &$cron) {
    try {
        if ($cron) { $in = implode(',', $cron); $pdo->exec("DELETE FROM cronograma_eventos WHERE id_cronograma IN ($in)"); $pdo->exec("DELETE FROM cronogramas WHERE id IN ($in)"); }
        if ($cli) { $pdo->exec('DELETE FROM clientes WHERE id IN (' . implode(',', $cli) . ')'); }
    } catch (\Throwable $e) {
    }
});
$mkCliente = function (string $tag) use ($pdo, $sfx, &$cli, &$cron): array {
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (?,?,?)')->execute(["Cli Rel $tag $sfx", '77.777.' . random_int(100, 999) . '/0001-77', 'T']);
    $id = (int)$pdo->lastInsertId(); $cli[] = $id;
    $pdo->prepare('INSERT INTO cronogramas (id_cliente, nome, ano, ativo) VALUES (?,?,?,1)')->execute([$id, "Cron $tag $sfx", 2027]);
    $c = (int)$pdo->lastInsertId(); $cron[] = $c;
    return [$id, $c];
};
[$cliA, $cronA] = $mkCliente('A');
[$cliB, $cronB] = $mkCliente('B');
$pdo->prepare('INSERT INTO cronogramas (id_cliente, nome, ano, ativo) VALUES (?,?,?,0)')->execute([$cliA, "Cron inativo $sfx", 2027]);
$cronInativo = (int)$pdo->lastInsertId(); $cron[] = $cronInativo;

$ev = static function (int $c, string $data, string $atv) use ($pdo, $sfx): void {
    $pdo->prepare("INSERT INTO cronograma_eventos (id_cronograma, data, periodicidade, topico, unidade, atividade, responsavel, modelo, status) VALUES (?,?, 'unico', ?, 'Matriz', ?, 'Resp', 'Online', 'Planejado')")
        ->execute([$c, $data, "Topico $sfx", $atv]);
};
$ev($cronA, '2027-01-20', "10. Fechamento $sfx");
$ev($cronA, '2027-01-20', "2. Diagnostico $sfx");
$ev($cronA, '2027-01-05', "1. Inicio $sfx");
$ev($cronA, '2027-02-01', "Fora do mes $sfx");
$ev($cronA, '2026-12-31', "Mes anterior $sfx");
$ev($cronB, '2027-01-10', "Atividade do B $sfx");
$ev($cronInativo, '2027-01-12', "Cronograma inativo $sfx");

Auth::login(['id' => 9081, 'nome' => 'Inst Rel', 'email' => 'rel@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
$model = new CronogramaEventoModel();
$todas = array_values(array_filter($model->atividadesPorPeriodo('2027-01-01', '2027-01-31', null), fn($r) => in_array((int)$r['cliente_id'], [$cliA, $cliB], true)));
$nomes = array_map(fn($r) => $r['atividade'], $todas);
$esperado = ["1. Inicio $sfx", "2. Diagnostico $sfx", "10. Fechamento $sfx", "Atividade do B $sfx"];
// ordem por data: 05 (A), 10 (B), 20 (A: 2. antes de 10.)
$esperado = ["1. Inicio $sfx", "Atividade do B $sfx", "2. Diagnostico $sfx", "10. Fechamento $sfx"];
if ($nomes !== $esperado) failFast('Filtro/ordem incorretos: ' . implode(' | ', $nomes));
ok('Só atividades do mês, de cronogramas ativos, ordenadas por data e sequência natural');

$soA = $model->atividadesPorPeriodo('2027-01-01', '2027-01-31', $cliA);
if (count($soA) !== 3) failFast('Filtro por cliente deveria retornar 3, retornou ' . count($soA));
foreach ($soA as $r) { if ((int)$r['cliente_id'] !== $cliA) failFast('Filtro por cliente vazou outro cliente'); }
ok('Filtro por cliente retorna apenas o cliente escolhido');

// Escopo: cliente_admin do B nao enxerga A
Auth::login(['id' => 9082, 'nome' => 'Admin B', 'email' => 'adminb@test.local', 'tipo_acesso' => 'cliente_admin', 'id_cliente' => $cliB, 'allowed_client_ids' => [$cliB]]);
$_SESSION['user']['allowed_client_ids'] = [$cliB];
$vis = (new CronogramaEventoModel())->atividadesPorPeriodo('2027-01-01', '2027-01-31', null);
foreach ($vis as $r) { if ((int)$r['cliente_id'] === $cliA) failFast('Vazamento: cliente_admin B viu atividades do A'); }
if (!in_array("Atividade do B $sfx", array_column($vis, 'atividade'), true)) failFast('Admin B deveria ver a própria atividade');
ok('Escopo: cliente_admin vê só o próprio cliente');

$run = static function (array $get): array {
    $_GET = array_merge(['route' => 'cronograma/relatorioProximoMes'], $get);
    http_response_code(200);
    ob_start();
    (new CronogramaController())->relatorioProximoMes();
    $out = (string)ob_get_clean();
    return [http_response_code(), $out];
};
// Admin B pedindo cliente A: a guarda do framework (denyAccess) encerra o processo -> processo filho
$script = "<?php
require " . var_export(__DIR__ . '/../autoload.php', true) . ";
"
    . '$_SESSION["user"]=["id"=>9082,"nome"=>"B","email"=>"b@t.l","tipo_acesso"=>"cliente_admin","id_cliente"=>' . $cliB . ',"allowed_client_ids"=>[' . $cliB . ']];' . "
"
    . '$_GET=["route"=>"cronograma/relatorioProximoMes","mes"=>"2027-01","cliente_id"=>' . $cliA . '];' . "
"
    . '(new App\Controllers\CronogramaController())->relatorioProximoMes();';
$tmpS = tempnam(sys_get_temp_dir(), 'rel');
file_put_contents($tmpS, $script);
$out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpS) . ' 2>&1');
@unlink($tmpS);
if (str_contains($out, "1. Inicio $sfx") || str_contains($out, "Cli Rel A $sfx")) failFast('Vazamento: cliente_admin B obteve dados do cliente A pelo controller');
ok('Controller não entrega dados de cliente fora do escopo');

// Controller como instituto: html / pdf / xlsx
Auth::login(['id' => 9081, 'nome' => 'Inst Rel', 'email' => 'rel@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
[$code, $html] = $run(['mes' => '2027-01', 'cliente_id' => $cliA]);
if ($code !== 200 || !str_contains($html, "1. Inicio $sfx") || str_contains($html, "Atividade do B $sfx") || str_contains($html, "Cronograma inativo $sfx")) failFast('HTML do relatório incorreto');
ok('Tela HTML lista as atividades do cliente e do mês');
[$code, $pdf] = $run(['mes' => '2027-01', 'cliente_id' => $cliA, 'formato' => 'pdf']);
if (!str_starts_with($pdf, '%PDF')) failFast('PDF inválido');
ok('PDF gerado');
if (!class_exists('ZipArchive')) {
    ok('(pulado) XLSX: extensão zip indisponível neste PHP');
} else {
    [$code, $xlsx] = $run(['mes' => '2027-01', 'cliente_id' => $cliA, 'formato' => 'xlsx']);
    if (substr($xlsx, 0, 2) !== 'PK') failFast('XLSX inválido');
    $tmp = tempnam(sys_get_temp_dir(), 'x') . '.xlsx';
    file_put_contents($tmp, $xlsx);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) failFast('XLSX não abre como zip');
    $sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close(); @unlink($tmp);
    if (!str_contains($sheet, "1. Inicio $sfx") || str_contains($sheet, "Atividade do B $sfx")) failFast('Conteúdo do XLSX incorreto');
    ok('XLSX gerado com as linhas esperadas e sem outro cliente');

}

[$code, $vazio] = $run(['mes' => '2031-07']);
if ($code !== 200 || !str_contains($vazio, 'Nenhuma atividade planejada')) failFast('Mês sem atividades deveria mostrar mensagem');
ok('Mês sem atividades mostra mensagem vazia');

echo "cronograma_relatorio_proximo_mes_test passed.\n";
