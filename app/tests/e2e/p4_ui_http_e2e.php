<?php
// P4 — testes de interface via HTTP real (php -S + sessão autenticada), dados fictícios.
// Uso: php -d extension=zip app/tests/e2e/p4_ui_http_e2e.php [http://127.0.0.1:8099]
require __DIR__ . '/../../autoload.php';

use App\Database\Database;

function ok(string $m): void { echo "OK: $m\n"; }
function bad(string $m): void { echo "FAIL: $m\n"; global $failed; $failed++; }
function check(bool $c, string $m): void { $c ? ok($m) : bad($m); }
$failed = 0;
$origin = $argv[1] ?? 'http://127.0.0.1:8099';
$base = $origin . '/index.php';
if (!@fsockopen(parse_url($origin, PHP_URL_HOST), (int)parse_url($origin, PHP_URL_PORT))) { echo "SKIP: servidor HTTP indisponível em $origin\n"; exit(0); }

function http(string $url, ?string $jar, ?array $post = null, array $files = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 240]);
    if ($jar !== null) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        foreach ($files as $k => $path) { $post[$k] = new CURLFile($path, 'application/pdf', basename($path)); }
        curl_setopt($ch, CURLOPT_POSTFIELDS, $files ? $post : http_build_query($post));
    }
    $raw = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $h = substr($raw, 0, $hs);
    preg_match('/^Location:\s*(.+)$/mi', $h, $l);
    preg_match('/^Content-Type:\s*([^;\r\n]+)/mi', $h, $ct);
    return ['code' => $code, 'location' => trim($l[1] ?? ''), 'type' => trim($ct[1] ?? ''), 'body' => substr($raw, $hs)];
}
function csrf(string $html): string { preg_match('/name="csrf" value="([^"]+)"/', $html, $m); return $m[1] ?? ''; }
function login(string $base, string $email, string $senha): string
{
    $jar = tempnam(sys_get_temp_dir(), 'p4jar');
    $p = http($base . '?route=auth/login', $jar);
    $r = http($base . '?route=auth/doLogin', $jar, ['csrf' => csrf($p['body']), 'email' => $email, 'senha' => $senha]);
    if ($r['code'] !== 302 || str_contains($r['location'], 'auth/login')) { echo "FAIL: login $email\n"; exit(1); }
    return $jar;
}
$naoAcessivel = static fn(array $r): bool => in_array($r['code'], [403, 404], true) || str_contains($r['body'], 'Conteúdo não encontrado') || str_contains($r['body'], 'Sem permissão');

$pdo = Database::getConnection();
$sfx = substr(bin2hex(random_bytes(4)), 0, 8);
$senha = 'P4-Teste!' . $sfx;
$c = ['cli' => [], 'dep' => [], 'set' => [], 'fun' => [], 'col' => [], 'usr' => [], 'man' => [], 'files' => []];
$ins = static function (string $sql, array $p) use ($pdo): int { $pdo->prepare($sql)->execute($p); return (int)$pdo->lastInsertId(); };
$rows = [];
register_shutdown_function(function () use ($pdo, &$c, &$rows) {
    try {
        $in = static fn(array $a): string => implode(',', array_map('intval', $a ?: [0]));
        foreach (['pessoas_necessidades_treinamento', 'pessoas_pdi_objetivos'] as $t) { }
        if (!empty($rows['nec'])) { $pdo->exec('DELETE FROM pessoas_necessidades_treinamento WHERE id=' . (int)$rows['nec']); }
        if (!empty($rows['pdi'])) { $pdo->exec('DELETE FROM pessoas_pdi_objetivos WHERE pdi_id=' . (int)$rows['pdi']); $pdo->exec('DELETE FROM pessoas_pdis WHERE id=' . (int)$rows['pdi']); }
        foreach (['fb' => 'pessoas_feedbacks', 'acao' => 'pessoas_acoes_melhoria', 'gap' => 'pessoas_gaps'] as $k => $t) { if (!empty($rows[$k])) { $pdo->exec("DELETE FROM $t WHERE id=" . (int)$rows[$k]); } }
        if (!empty($rows['av'])) { $pdo->exec('DELETE FROM pessoas_avaliacoes WHERE id=' . (int)$rows['av']); }
        if (!empty($rows['ciclo'])) { $pdo->exec('DELETE FROM pessoas_ciclos_avaliacao WHERE id=' . (int)$rows['ciclo']); }
        if (!empty($rows['modelo'])) { $pdo->exec('DELETE FROM pessoas_modelos_avaliacao WHERE id=' . (int)$rows['modelo']); }
        if (!empty($rows['cron'])) { $pdo->exec('DELETE FROM cronograma_eventos WHERE id_cronograma=' . (int)$rows['cron']); $pdo->exec('DELETE FROM cronogramas WHERE id=' . (int)$rows['cron']); }
        $pdo->exec('DELETE FROM manuais WHERE id IN (' . $in($c['man']) . ')');
        $pdo->exec('DELETE FROM manuais WHERE empresa_id IN (' . $in($c['cli']) . ')');
        $pdo->exec('DELETE FROM usuarios WHERE id IN (' . $in($c['usr']) . ')');
        $pdo->exec('DELETE FROM colaboradores WHERE id IN (' . $in($c['col']) . ')');
        $pdo->exec('DELETE FROM funcoes WHERE id IN (' . $in($c['fun']) . ')');
        $pdo->exec('DELETE FROM setores WHERE id IN (' . $in($c['set']) . ')');
        $pdo->exec('DELETE FROM departamento_clientes WHERE departamento_id IN (' . $in($c['dep']) . ')');
        $pdo->exec('DELETE FROM departamentos WHERE id IN (' . $in($c['dep']) . ')');
        $pdo->exec('DELETE FROM clientes WHERE matriz_id IN (' . $in($c['cli']) . ')');
        $pdo->exec('DELETE FROM clientes WHERE id IN (' . $in($c['cli']) . ')');
        foreach ($c['files'] as $f) { @unlink($f); }
    } catch (\Throwable $e) {
    }
});

// ---------- fixtures ----------
$mkEmp = function (string $tag, ?int $matriz = null) use ($ins, &$c, $sfx): int {
    $id = $ins('INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz, matriz_id) VALUES (?,?,?,?,?)', ["Emp $tag $sfx", '55.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-55', 'C', $matriz ? 0 : 1, $matriz]);
    return $c['cli'][] = $id;
};
$eA = $mkEmp('A'); $eFil = $mkEmp('FilialA', $eA); $eB = $mkEmp('B');
$dep = $ins('INSERT INTO departamentos (nome, cliente_id) VALUES (?,?)', ["Dep $sfx", $eA]); $c['dep'][] = $dep;
$pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (?,?)')->execute([$dep, $eA]);
$set = $ins('INSERT INTO setores (nome, departamento_id) VALUES (?,?)', ["Set $sfx", $dep]); $c['set'][] = $set;
$fun = $ins('INSERT INTO funcoes (nome, setor_id) VALUES (?,?)', ["Fun $sfx", $set]); $c['fun'][] = $fun;
$col = $ins('INSERT INTO colaboradores (nome, email, funcao_id, cliente_id) VALUES (?,?,?,?)', ["Colab $sfx", "c.$sfx@test.local", $fun, $eA]); $c['col'][] = $col;
$mkUser = function (string $tipo, ?int $cli) use ($ins, &$c, $senha, $sfx): string {
    $email = "p4.$tipo." . bin2hex(random_bytes(3)) . "@test.local";
    $c['usr'][] = $ins('INSERT INTO usuarios (nome, email, senha_hash, tipo_acesso, id_cliente) VALUES (?,?,?,?,?)', ["P4 $tipo", $email, password_hash($senha, PASSWORD_DEFAULT), $tipo, $cli]);
    return $email;
};
$jInst = login($base, $mkUser('instituto', null), $senha);
$jAdmA = login($base, $mkUser('cliente_admin', $eA), $senha);
$jCliA = login($base, $mkUser('cliente', $eA), $senha);
$jAdmB = login($base, $mkUser('cliente_admin', $eB), $senha);
ok('Login autenticado: instituto, cliente_admin A, cliente A, cliente_admin B');

// ---------- 1) Manuais: pré-cadastro → anexo → publicação ----------
$page = http($base . '?route=manuais/create', $jAdmA);
check($page['code'] === 200 && str_contains($page['body'], 'name="pre_cadastro"'), 'Formulário de manuais exibe a opção de pré-cadastro');
$tk = csrf($page['body']);
$nome = "Manual P4 $sfx";
$r = http($base . '?route=manuais/store', $jAdmA, ['csrf' => $tk, 'empresa_id' => $eA, 'departamento_id' => $dep, 'nome' => $nome, 'descricao' => 'desc', 'pre_cadastro' => '1']);
$mid = (int)$pdo->query("SELECT id FROM manuais WHERE nome = " . $pdo->quote($nome))->fetchColumn();
$c['man'][] = $mid;
check($mid > 0 && ($pdo->query("SELECT status FROM manuais WHERE id=$mid")->fetchColumn() === 'pre_cadastro'), "Pré-cadastro criado sem arquivo (HTTP {$r['code']}, id $mid)");
$lista = http($base . "?route=manuais/index&empresa_id=$eA", $jAdmA);
check(str_contains($lista['body'], $nome) && str_contains($lista['body'], 'Pré-cadastro'), 'Gestor vê o manual com selo "Pré-cadastro"');
$listaCli = http($base . "?route=manuais/index&empresa_id=$eA", $jCliA);
check(!str_contains($listaCli['body'], $nome), 'Perfil "cliente" (sem módulo Biblioteca; acesso só via portal) não vê o manual não publicado');
$listaB = http($base . "?route=manuais/index&empresa_id=$eA", $jAdmB);
check(!str_contains($listaB['body'], $nome), 'Cliente_admin de outra empresa não vê o pré-cadastro');
foreach (['gestorA' => $jAdmA, 'cli' => $jCliA, 'admB' => $jAdmB] as $quem => $j) {
    $d = http($base . "?route=manuais/download&id=$mid", $j);
    check($d['code'] === 404 || $naoAcessivel($d), "Download do pré-cadastro bloqueado para $quem (HTTP {$d['code']})");
}
$pdf = sys_get_temp_dir() . "/manual_p4_$sfx.pdf"; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"); $c['files'][] = $pdf;
$edit = http($base . "?route=manuais/edit&id=$mid", $jAdmA);
check($edit['code'] === 200 && str_contains($edit['body'], 'name="publicar"'), 'Edição mostra o aviso e a opção "Publicar ao salvar"');
$rp = http($base . '?route=manuais/update', $jAdmA, ['csrf' => csrf($edit['body']), 'id' => $mid, 'empresa_id' => $eA, 'departamento_id' => $dep, 'nome' => $nome, 'descricao' => 'desc', 'publicar' => '1'], ['arquivo' => $pdf]);
$st = $pdo->query("SELECT status, arquivo, publicado_em FROM manuais WHERE id=$mid")->fetch();
check($st['status'] === 'publicado' && $st['arquivo'] && $st['publicado_em'], "Anexo + publicação via interface (status={$st['status']}, publicado_em preenchido)");
if ($st['arquivo']) { $c['files'][] = dirname(__DIR__, 3) . '/' . ltrim(rawurldecode($st['arquivo']), '/'); }
$listaA = http($base . "?route=manuais/index&empresa_id=$eA", $jAdmA);
check(str_contains($listaA['body'], $nome) && !str_contains($listaA['body'], 'data-status="pre_cadastro"'), 'Após publicar, o selo de pré-cadastro some da listagem do gestor');
$d = http($base . "?route=manuais/download&id=$mid", $jAdmA);
check($d['code'] === 200 && str_starts_with($d['body'], '%PDF'), 'Gestor da empresa baixa o PDF publicado (HTTP 200)');
$d = http($base . "?route=manuais/download&id=$mid", $jAdmB);
check($naoAcessivel($d) || !str_starts_with($d['body'], '%PDF'), 'Cliente de outra empresa não baixa o manual');

// ---------- 2) Pessoas: impressão dos 6 tipos ----------
$rows['gap'] = $ins("INSERT INTO pessoas_gaps (empresa_id, colaborador_id, titulo, descricao, origem, prioridade, status) VALUES (?,?,?,?,'manual','alta','aberto')", [$eA, $col, "GAP P4 $sfx", 'd']);
$rows['fb'] = $ins("INSERT INTO pessoas_feedbacks (empresa_id, colaborador_id, tipo, titulo, descricao, data_feedback) VALUES (?,?,'melhoria',?,?, '2026-12-01')", [$eA, $col, "FB P4 $sfx", 'd']);
$rows['acao'] = $ins("INSERT INTO pessoas_acoes_melhoria (empresa_id, colaborador_id, gap_id, titulo, descricao, status) VALUES (?,?,?,?,?,'pendente')", [$eA, $col, $rows['gap'], "Acao P4 $sfx", 'd']);
$rows['pdi'] = $ins("INSERT INTO pessoas_pdis (empresa_id, colaborador_id, titulo, descricao, status) VALUES (?,?,?,?,'rascunho')", [$eA, $col, "PDI P4 $sfx", 'd']);
$rows['nec'] = $ins("INSERT INTO pessoas_necessidades_treinamento (empresa_id, colaborador_id, acao_melhoria_id, titulo, descricao, prioridade, status) VALUES (?,?,?,?,?,'media','pendente')", [$eA, $col, $rows['acao'], "Nec P4 $sfx", 'd']);
$rows['modelo'] = $ins("INSERT INTO pessoas_modelos_avaliacao (empresa_id, nome, created_by) VALUES (?,?,1)", [$eA, "Modelo P4 $sfx"]);
$rows['ciclo'] = $ins("INSERT INTO pessoas_ciclos_avaliacao (empresa_id, modelo_id, nome, status, data_inicio, data_fim, created_by) VALUES (?,?,?, 'aberto', '2026-12-01', '2026-12-31', 1)", [$eA, $rows['modelo'], "Ciclo P4 $sfx"]);
$rows['av'] = $ins("INSERT INTO pessoas_avaliacoes (empresa_id, ciclo_id, colaborador_id, status, resultado) VALUES (?,?,?, 'finalizada', 3.5)", [$eA, $rows['ciclo'], $col]);
$tipos = ['gap' => ['gap', "GAP P4 $sfx"], 'feedback' => ['fb', "FB P4 $sfx"], 'acao' => ['acao', "Acao P4 $sfx"], 'pdi' => ['pdi', "PDI P4 $sfx"], 'necessidade' => ['nec', "Nec P4 $sfx"], 'avaliacao' => ['av', "Ciclo P4 $sfx"]];
foreach ($tipos as $tipo => [$k, $titulo]) {
    $h = http($base . "?route=pessoas/imprimir&tipo=$tipo&id={$rows[$k]}", $jAdmA);
    check($h['code'] === 200 && str_contains($h['body'], $titulo) && str_contains($h['body'], "Emp A $sfx"), "Imprimir $tipo (HTML) como cliente_admin A");
    $p = http($base . "?route=pessoas/imprimir&tipo=$tipo&id={$rows[$k]}&formato=pdf", $jAdmA);
    check($p['code'] === 200 && $p['type'] === 'application/pdf' && str_starts_with($p['body'], '%PDF'), "Imprimir $tipo (PDF válido, Content-Type application/pdf)");
    $x = http($base . "?route=pessoas/imprimir&tipo=$tipo&id={$rows[$k]}", $jAdmB);
    check($naoAcessivel($x) && !str_contains($x['body'], $titulo), "Imprimir $tipo bloqueado para cliente_admin de outra empresa");
}
$x = http($base . "?route=pessoas/imprimir&tipo=gap&id={$rows['gap']}", $jCliA);
check(!str_contains($x['body'], "GAP P4 $sfx"), 'Usuário "cliente" (sem acesso a Pessoas) não imprime');

// ---------- 3) Relatório de atividades do próximo mês ----------
$rows['cron'] = $ins('INSERT INTO cronogramas (id_cliente, nome, ano, ativo) VALUES (?,?,?,1)', [$eA, "Cron P4 $sfx", (int)date('Y') + 1]);
$mesProx = date('Y-m', strtotime('first day of next month'));
foreach (['10. Fechamento', '2. Diagnóstico', '1. Início'] as $i => $a) {
    $pdo->prepare("INSERT INTO cronograma_eventos (id_cronograma, data, periodicidade, topico, unidade, atividade, responsavel, modelo, status) VALUES (?,?, 'unico', ?, 'Matriz', ?, 'Resp', 'Online', 'Planejado')")->execute([$rows['cron'], $mesProx . '-15', "Top $sfx", "$a $sfx"]);
}
$rel = http($base . "?route=cronograma/relatorioProximoMes&cliente_id=$eA", $jAdmA);
$p1 = strpos($rel['body'], "1. Início $sfx"); $p2 = strpos($rel['body'], "2. Diagnóstico $sfx"); $p10 = strpos($rel['body'], "10. Fechamento $sfx");
check($rel['code'] === 200 && $p1 !== false && $p1 < $p2 && $p2 < $p10, 'Relatório do próximo mês (padrão) lista atividades em sequência 1, 2, 10');
$relPdf = http($base . "?route=cronograma/relatorioProximoMes&cliente_id=$eA&formato=pdf", $jAdmA);
check($relPdf['type'] === 'application/pdf' && str_starts_with($relPdf['body'], '%PDF'), 'Relatório PDF válido');
$relX = http($base . "?route=cronograma/relatorioProximoMes&cliente_id=$eA&formato=xlsx", $jAdmA);
$xl = sys_get_temp_dir() . "/p4_$sfx.xlsx"; file_put_contents($xl, $relX['body']); $c['files'][] = $xl;
$z = new ZipArchive();
check(str_contains($relX['type'], 'spreadsheetml') && $z->open($xl) === true && str_contains((string)$z->getFromName('xl/worksheets/sheet1.xml'), "1. Início $sfx"), 'Relatório XLSX abre como planilha e traz as atividades');
$relB = http($base . "?route=cronograma/relatorioProximoMes&cliente_id=$eA", $jAdmB);
check($naoAcessivel($relB) && !str_contains($relB['body'], "1. Início $sfx"), 'Cliente_admin de outra empresa não obtém o relatório do cliente A');
$show = http($base . "?route=cronograma/show&id={$rows['cron']}", $jAdmA);
$q1 = strpos($show['body'], "1. Início $sfx"); $q2 = strpos($show['body'], "2. Diagnóstico $sfx"); $q10 = strpos($show['body'], "10. Fechamento $sfx");
check($show['code'] === 200 && $q1 !== false && $q1 < $q2 && $q2 < $q10, 'Tela do cronograma ordena 1, 2, 10 (ordenação natural)');

// ---------- 4) Dashboard de Treinamentos: exportações ----------
$dash = http($base . "?route=treinamentos/dashboard&cliente_id=$eA", $jInst);
check($dash['code'] === 200 && str_contains($dash['body'], 'Pendentes em treinamentos futuros') && str_contains($dash['body'], 'Histórico por colaborador'), 'Dashboard de Treinamentos exibe as novas listas');
foreach (['pendentes_futuros', 'pendentes_colaborador', 'historico_colaborador', 'nao_participaram'] as $l) {
    $e = http($base . "?route=treinamentos/dashboard_export&lista=$l&cliente_id=$eA", $jInst);
    $f = sys_get_temp_dir() . "/p4_$l$sfx.xlsx"; file_put_contents($f, $e['body']); $c['files'][] = $f;
    $zz = new ZipArchive();
    check(str_contains($e['type'], 'spreadsheetml') && $zz->open($f) === true && $zz->getFromName('xl/worksheets/sheet1.xml') !== false, "Exportação XLSX '$l' é uma planilha válida");
}
$e = http($base . '?route=treinamentos/dashboard_export&lista=invalida', $jInst);
check($e['code'] === 404, 'Exportação com lista inválida retorna 404');
$e = http($base . '?route=treinamentos/dashboard_export&lista=historico_colaborador', null);
check($e['code'] === 302, 'Exportação sem login redireciona para o login');

// ---------- 5) Indicadores fracionários + filial ----------
$ind = http($base . "?route=indicadores/create&cliente=$eA", $jInst);
check($ind['code'] === 200 && str_contains($ind['body'], 'Número fracionário'), 'Formulário de Indicadores oferece "Número fracionário"');
$cl = http($base . "?route=clientes/show&id=$eA&filial_id=$eFil", $jInst);
check($cl['code'] === 200 && str_contains($cl['body'], "route=clientes/edit&id=$eFil"), 'Perfil com filial selecionada: botão Editar aponta para a FILIAL');
$cl2 = http($base . "?route=clientes/show&id=$eA&filial_id=0", $jInst);
check(str_contains($cl2['body'], "route=clientes/edit&id=$eA") && !str_contains($cl2['body'], "route=clientes/edit&id=$eFil"), 'Perfil sem filial: botão Editar aponta para a MATRIZ');
$mat = $pdo->query("SELECT nome_empresa, is_matriz, matriz_id FROM clientes WHERE id=$eA")->fetch();
check($mat['nome_empresa'] === "Emp A $sfx" && (int)$mat['is_matriz'] === 1 && $mat['matriz_id'] === null, 'Matriz permaneceu inalterada');

echo $failed === 0 ? "p4_ui_http_e2e passed.\n" : "p4_ui_http_e2e: $failed falha(s).\n";
exit($failed === 0 ? 0 : 1);
