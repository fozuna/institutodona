<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\AuditoriasController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\AuditoriaModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

/**
 * Item 05: alteracao do auditor responsavel. Permitida (Instituto/Consultor) em
 * auditorias NAO finalizadas, com historico; bloqueada em finalizadas, para
 * usuarios de cliente, para auditores nao elegiveis e fora do escopo.
 */

// ---- Modo filho: a acao redireciona (exit); executa isolada ----
if (($argv[1] ?? '') === 'child') {
    $u = Database::getConnection()->query('SELECT id, nome, email, tipo_acesso, id_cliente FROM usuarios WHERE id = ' . (int)$argv[2])->fetch();
    Auth::login($u);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = ['route' => 'auditorias/alterar_auditor'];
    $_POST = ['csrf' => \App\Core\Security::csrfToken(), 'id' => (int)$argv[3], 'auditor_id' => (int)$argv[4]];
    ob_start();
    register_shutdown_function(static function () { $o = ob_get_clean(); echo $o . "\n__FLASH__" . json_encode([$_SESSION['flash_success'] ?? null, $_SESSION['flash_error'] ?? null]) . "\n__HTTP__" . (int)http_response_code(); });
    (new AuditoriasController())->alterarAuditor();
    exit(0);
}

$pdo = Database::getConnection();
$suffix = 'aud_chg_' . date('YmdHis') . '_' . random_int(100, 999);
$ids = ['users' => [], 'cli' => [], 'dep' => 0, 'set' => 0, 'aud' => []];
$mkUser = static function (string $tipo, ?int $cliente = null) use ($pdo, $suffix, &$ids): int {
    static $n = 0; $n++;
    $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, tipo_acesso, id_cliente) VALUES (:n,:e,:s,:t,:c)')
        ->execute(['n' => "U$n $tipo $suffix", 'e' => "u$n.$suffix@example.test", 's' => password_hash('x', PASSWORD_DEFAULT), 't' => $tipo, 'c' => $cliente]);
    return $ids['users'][] = (int)$pdo->lastInsertId();
};
$cnpj = static fn(): string => '94.' . random_int(100, 999) . '.' . random_int(100, 999) . '/0001-' . random_int(10, 99);

try {
    foreach (['A', 'B'] as $k) {
        $pdo->prepare("INSERT INTO clientes (nome_empresa, CNPJ, contato, is_matriz) VALUES (:n,:c,'x',1)")->execute(['n' => "Emp$k $suffix", 'c' => $cnpj()]);
        $ids['cli'][$k] = (int)$pdo->lastInsertId();
    }
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')->execute(['n' => "Dep $suffix", 'c' => $ids['cli']['A']]);
    $ids['dep'] = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamento_clientes (departamento_id, cliente_id) VALUES (:d,:c)')->execute(['d' => $ids['dep'], 'c' => $ids['cli']['A']]);
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')->execute(['n' => "Set $suffix", 'd' => $ids['dep']]);
    $ids['set'] = (int)$pdo->lastInsertId();

    $instituto = $mkUser('instituto');
    $audOriginal = $mkUser('consultor');
    $audNovo = $mkUser('consultor');
    $consultorFora = $mkUser('consultor');
    $clienteAdmin = $mkUser('cliente_admin', $ids['cli']['A']);

    $login = static function (int $uid, array $extra = []) use ($pdo): void {
        $u = $pdo->query("SELECT id, nome, email, tipo_acesso, id_cliente FROM usuarios WHERE id = $uid")->fetch();
        Auth::login($u + $extra);
    };
    $login($instituto);
    $model = new AuditoriaModel();
    $mk = static function (string $nome, string $status) use ($model, $pdo, $ids, $audOriginal, &$ids2): int {
        $id = $model->create([
            'cliente_id' => $ids['cli']['A'], 'setor_id' => $ids['set'], 'nome_auditoria' => $nome, 'data_auditoria' => '2026-03-01',
            'questoes' => [['responsavel_nome' => 'Resp', 'pergunta' => 'Pergunta de conformidade', 'referencia_esperada' => 'POP-1', 'processos' => []]],
        ], $audOriginal);
        if ($id <= 0) { failFast("Falha ao criar $nome"); }
        $pdo->prepare('UPDATE auditorias SET status = :s WHERE id = :id')->execute(['s' => $status, 'id' => $id]);
        return $id;
    };
    $abertaId = $ids['aud'][] = $mk("Aberta $suffix", 'Agendada');
    $rascunhoId = $ids['aud'][] = $mk("Rascunho $suffix", 'Rascunho');
    $finalId = $ids['aud'][] = $mk("Final $suffix", 'Realizada');

    // Legado: sem auditor_id, o auditor e quem criou/atualizou por ultimo
    $item = $model->find($abertaId);
    if (AuditoriaModel::auditorIdOf($item) !== $audOriginal) { failFast('Auditor legado deveria ser o criador/ultimo a atualizar'); }
    ok('Legado: sem auditor_id o auditor segue sendo o criador/ultimo a atualizar');

    // Elegiveis: so Instituto/Consultor
    $elig = array_map(static fn($u) => (int)$u['id'], $model->auditoresElegiveis());
    if (!in_array($audNovo, $elig, true) || in_array($clienteAdmin, $elig, true)) { failFast('Elegiveis incorretos'); }
    ok('Auditores elegiveis: equipe do Instituto/Consultores; usuario de cliente excluido');

    // Troca em aberta e rascunho
    $lockAntes = (int)$model->find($abertaId)['lock_version'];
    $r = $model->changeAuditor($abertaId, $audNovo, $instituto);
    if (empty($r['ok'])) { failFast('Troca deveria funcionar: ' . json_encode($r)); }
    $depois = $model->find($abertaId);
    if ((int)$depois['auditor_id'] !== $audNovo || AuditoriaModel::auditorIdOf($depois) !== $audNovo) { failFast('auditor_id nao persistiu'); }
    if ((int)$depois['lock_version'] !== $lockAntes + 1) { failFast('lock_version deveria incrementar'); }
    if (!$model->changeAuditor($rascunhoId, $audNovo, $instituto)['ok']) { failFast('Troca em rascunho deveria funcionar'); }
    ok('Troca em auditorias Agendada e Rascunho persiste e incrementa lock_version');

    // Historico
    $h = $pdo->query("SELECT dados_anteriores, usuario_id FROM auditoria_historico WHERE auditoria_id = $abertaId ORDER BY id DESC LIMIT 1")->fetch();
    $dados = json_decode((string)$h['dados_anteriores'], true);
    $ev = $dados['evento'] ?? [];
    if (($ev['tipo'] ?? '') !== 'troca_auditor' || (int)$ev['auditor_anterior_id'] !== $audOriginal || (int)$ev['auditor_novo_id'] !== $audNovo || (int)$h['usuario_id'] !== $instituto) { failFast('Historico da troca incorreto: ' . json_encode($ev)); }
    ok('Historico registra auditor anterior, novo e quem alterou');

    // Regras de bloqueio
    $r = $model->changeAuditor($abertaId, $audNovo, $instituto);
    if (($r['reason'] ?? '') !== 'sem_alteracao') { failFast('Mesmo auditor deveria ser sem_alteracao'); }
    if (($model->changeAuditor($abertaId, $clienteAdmin, $instituto)['reason'] ?? '') !== 'auditor_invalido') { failFast('Usuario de cliente nao pode ser auditor'); }
    if (($model->changeAuditor($abertaId, 999999999, $instituto)['reason'] ?? '') !== 'auditor_invalido') { failFast('Usuario inexistente nao pode ser auditor'); }
    $r = $model->changeAuditor($finalId, $audNovo, $instituto);
    if (($r['reason'] ?? '') !== 'finalizada') { failFast('Auditoria finalizada deveria ser bloqueada'); }
    if ((int)($model->find($finalId)['auditor_id'] ?? 0) !== 0) { failFast('Finalizada foi alterada'); }
    ok('Bloqueios: mesmo auditor, nao elegivel, inexistente e auditoria finalizada (inalterada)');

    // Escopo: consultor sem acesso a empresa A nao encontra a auditoria
    $login($consultorFora, ['allowed_client_ids' => [$ids['cli']['B']]]);
    $r = (new AuditoriaModel())->changeAuditor($abertaId, $audOriginal, $consultorFora);
    if (($r['reason'] ?? '') !== 'not_found') { failFast('Fora do escopo deveria ser not_found: ' . json_encode($r)); }
    ok('Isolamento: consultor sem acesso a empresa nao altera a auditoria');

    // Controller: cliente admin negado; view
    $login($clienteAdmin, ['allowed_client_ids' => [$ids['cli']['A']]]);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = ['route' => 'auditorias/alterar_auditor'];
    $_POST = ['csrf' => \App\Core\Security::csrfToken(), 'id' => $abertaId, 'auditor_id' => $audOriginal];
    http_response_code(200);
    ob_start(); (new AuditoriasController())->alterarAuditor(); $out = (string)ob_get_clean();
    if ((int)http_response_code() !== 403) { failFast('Cliente admin deveria receber 403, recebeu ' . http_response_code() . " | $out"); }
    if ((int)$model->find($abertaId)['auditor_id'] !== $audNovo) { failFast('Cliente admin alterou o auditor'); }
    ok('Controller: usuario de cliente recebe 403 e nada muda');

    $renderEdit = static function (int $uid, int $audId, array $extra = []) use ($login): string {
        $login($uid, $extra);
        $_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = ['route' => 'auditorias/edit', 'id' => $audId]; $_POST = [];
        ob_start(); (new AuditoriasController())->edit(); return (string)ob_get_clean();
    };
    $html = $renderEdit($instituto, $abertaId);
    if (strpos($html, 'id="auditorForm"') === false || strpos($html, 'Alterar auditor') === false) { failFast('Instituto deveria ver o formulario de auditor na edicao'); }
    if (!preg_match('#<option value="' . $audNovo . '" selected#', $html)) { failFast('Auditor atual deveria vir selecionado'); }
    if (strpos($renderEdit($instituto, $finalId), 'id="auditorForm"') !== false) { failFast('Finalizada nao deveria exibir o formulario'); }
    ok('View: formulario visivel para Instituto em auditoria aberta (auditor atual selecionado) e oculto em finalizada');

    // Fluxo completo via controller (processo filho; a acao redireciona)
    Auth::logout();
    $child = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " child $instituto $rascunhoId $audOriginal 2>NUL");
    if (strpos($child, 'alterado com sucesso') === false) { failFast('Fluxo via controller falhou: ' . substr($child, -300)); }
    if ((int)$pdo->query("SELECT auditor_id FROM auditorias WHERE id = $rascunhoId")->fetchColumn() !== $audOriginal) { failFast('Troca via controller nao persistiu'); }
    ok('Controller (fluxo completo): Instituto altera o auditor e recebe confirmacao');
    echo "\nTODOS OS TESTES PASSARAM\n";
} finally {
    if (!empty($ids['aud'])) {
        $in = implode(',', $ids['aud']);
        $pdo->exec("DELETE FROM auditoria_historico WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditoria_questoes WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditoria_responsaveis WHERE auditoria_id IN ($in)");
        $pdo->exec("DELETE FROM auditorias WHERE id IN ($in)");
    }
    if ($ids['set']) { $pdo->exec("DELETE FROM setores WHERE id = {$ids['set']}"); }
    if ($ids['dep']) { $pdo->exec("DELETE FROM departamento_clientes WHERE departamento_id = {$ids['dep']}"); $pdo->exec("DELETE FROM departamentos WHERE id = {$ids['dep']}"); }
    if (!empty($ids['users'])) { $pdo->exec('DELETE FROM usuarios WHERE id IN (' . implode(',', $ids['users']) . ')'); }
    if (!empty($ids['cli'])) { $pdo->exec('DELETE FROM clientes WHERE id IN (' . implode(',', $ids['cli']) . ')'); }
    Auth::logout();
}
