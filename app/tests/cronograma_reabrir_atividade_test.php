<?php
require_once __DIR__ . '/../autoload.php';

use App\Core\Auth;
use App\Core\CronogramaTrafficLight;
use App\Database\Database;
use App\Models\CronogramaEventoModel;

function ok(string $msg): void { echo "OK: $msg\n"; }
function failFast(string $msg): void { echo "FAIL: $msg\n"; exit(1); }

/**
 * Item 12: reabrir atividade finalizada do Cronograma.
 * Cobre regra de estado, histórico (auditoria), anexos preservados,
 * progresso, requisições repetidas, permissão e isolamento entre empresas.
 */

function runProbe(string $role, int $userId, ?int $idCliente, int $eventoId, int $idCronograma, bool $withCsrf = true, string $method = 'POST'): array
{
    $probe = __DIR__ . '/helpers/cronograma_evento_probe.php';
    $cmd = 'php ' . escapeshellarg($probe) . ' '
        . escapeshellarg($method) . ' '
        . escapeshellarg($role) . ' '
        . escapeshellarg((string)$userId) . ' '
        . escapeshellarg($idCliente !== null ? (string)$idCliente : '') . ' '
        . escapeshellarg('reabrirEvento') . ' '
        . escapeshellarg((string)$eventoId) . ' '
        . escapeshellarg((string)$idCronograma) . ' '
        . escapeshellarg('evento') . ' '
        . escapeshellarg('') . ' '
        . escapeshellarg($withCsrf ? '1' : '0');
    $out = [];
    exec($cmd . ' 2>&1', $out);
    $raw = implode("\n", $out);
    $marker = '---PROBE_RESULT---';
    $pos = strpos($raw, $marker);
    $body = $pos !== false ? trim(substr($raw, 0, $pos)) : $raw;
    $decoded = $pos !== false ? json_decode(trim(substr($raw, $pos + strlen($marker))), true) : null;
    return [
        'body' => $body,
        'json' => json_decode($body, true),
        // http_response_code() devolve false na CLI quando nenhum código foi definido (= sucesso/200).
        'status' => is_array($decoded) ? (($decoded['status'] ?? false) ?: 200) : null,
    ];
}

$pdo = Database::getConnection();
$suffix = 'reab_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteIds = [];
$cronogramaIds = [];

try {
    Auth::login(['id' => 9052, 'nome' => 'Instituto Reab', 'email' => 'reab@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
    foreach (['A', 'B'] as $i => $label) {
        $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
            ->execute(['n' => "Cliente Reab $label $suffix", 'c' => '7' . $i . '.777.7' . substr($suffix, -2) . '/0001-77', 't' => 'Contato']);
        $clienteIds[$label] = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO cronogramas (id_cliente, nome, ano) VALUES (:c,:n,:a)')
            ->execute(['c' => $clienteIds[$label], 'n' => "Cron $label $suffix", 'a' => (int)date('Y')]);
        $cronogramaIds[$label] = (int)$pdo->lastInsertId();
    }

    $model = new CronogramaEventoModel();
    $mk = static function (int $cron, string $nome, string $status = 'Planejado') use ($model, $suffix): int {
        return $model->create($cron, [
            'data' => date('Y') . '-12-20', 'periodicidade' => 'unico', 'tipo_evento' => 'Tarefa',
            'topico' => 'Pilar ' . $suffix, 'unidade' => 'Matriz', 'atividade' => $nome,
            'responsavel' => 'R', 'modelo' => 'Presencial', 'status' => $status,
        ]);
    };
    $status = static fn(int $id): string => (string)$pdo->query('SELECT status FROM cronograma_eventos WHERE id = ' . (int)$id)->fetchColumn();
    $countFinalizados = static fn(int $cron): int => (int)$pdo->query("SELECT COUNT(*) FROM cronograma_eventos WHERE id_cronograma = $cron AND status = 'Finalizado'")->fetchColumn();

    $a1 = $mk($cronogramaIds['A'], '1. Etapa A1', 'Finalizado');
    $a2 = $mk($cronogramaIds['A'], '2. Etapa A2', 'Finalizado');
    $a3 = $mk($cronogramaIds['A'], '3. Etapa A3', 'Planejado');
    $b1 = $mk($cronogramaIds['B'], '1. Etapa B1', 'Finalizado');

    // Anexo (evidência) que não pode ser perdido na reabertura.
    $pdo->prepare('INSERT INTO cronograma_evento_anexos (evento_id, path, original_name, mime, size) VALUES (:e,:p,:n,:m,:s)')
        ->execute(['e' => $a1, 'p' => '/tmp/' . $suffix . '.pdf', 'n' => 'evidencia.pdf', 'm' => 'application/pdf', 's' => 10]);

    if ($countFinalizados($cronogramaIds['A']) !== 2) {
        failFast('Fixture: esperava 2 finalizadas');
    }

    // ---- Modelo: reabertura ----
    $r = $model->reabrir($a1);
    if (empty($r['ok']) || $status($a1) !== 'Pendente') {
        failFast('Reabrir atividade finalizada deveria resultar em Pendente');
    }
    ok('Reabrir atividade finalizada → Pendente');

    $anexos = (int)$pdo->query('SELECT COUNT(*) FROM cronograma_evento_anexos WHERE evento_id = ' . $a1 . ' AND deleted_at IS NULL')->fetchColumn();
    $row = $model->find($a1);
    if ($anexos !== 1 || ($row['atividade'] ?? '') !== '1. Etapa A1' || ($row['data'] ?? '') !== date('Y') . '-12-20') {
        failFast('Reabertura não pode alterar anexos nem dados da atividade');
    }
    ok('Anexos e dados históricos preservados');

    $r = $model->reabrir($a1);
    if (!empty($r['ok']) || ($r['reason'] ?? '') !== 'estado_invalido' || $status($a1) !== 'Pendente') {
        failFast('Reabrir atividade já pendente deveria ser rejeitado');
    }
    ok('Reabrir atividade já pendente é rejeitado (requisição repetida não duplica efeito)');

    $r = $model->reabrir($a3);
    if (!empty($r['ok']) || $status($a3) !== 'Planejado') {
        failFast('Atividade Planejada não pode ser "reaberta"');
    }
    ok('Estado incompatível (Planejado) é rejeitado sem alteração');

    if (!$model->setStatus($a1, 'Finalizado') || $status($a1) !== 'Finalizado') {
        failFast('Atividade reaberta deveria poder ser concluída novamente');
    }
    ok('Atividade reaberta pode ser concluída novamente');

    $r = $model->reabrir(0);
    if (!empty($r['ok']) || ($r['reason'] ?? '') !== 'nao_encontrado') {
        failFast('Id inválido deveria retornar nao_encontrado');
    }
    ok('Identificador inválido tratado');

    // ---- Progresso ----
    $traffic = static function (int $cron) use ($model): array {
        $keys = [];
        foreach ($model->byCronograma($cron) as $e) {
            $keys[] = CronogramaTrafficLight::occurrence($e)['key'];
        }
        return $keys;
    };
    $before = $countFinalizados($cronogramaIds['A']);
    $model->reabrir($a2);
    $after = $countFinalizados($cronogramaIds['A']);
    if ($before !== 2 || $after !== 1) {
        failFast("Contagem de finalizadas deveria cair de 2 para 1 (antes=$before, depois=$after)");
    }
    if (count(array_keys($traffic($cronogramaIds['A']), 'finalizado', true)) !== 1) {
        failFast('Semáforo/progresso não refletiu a reabertura');
    }
    ok('Progresso (finalizadas e semáforo) recalculado após reabrir');

    // ---- Auditoria ----
    $log = @file_get_contents(__DIR__ . '/../../storage/logs/audit.log');
    $needle = '"action":"cronograma_evento_reaberto","entity":"cronograma_evento","record_id":' . $a2;
    if ($log === false || strpos($log, $needle) === false) {
        failFast('Reabertura não gerou registro de auditoria');
    }
    ok('Reabertura registrada na auditoria (status anterior e novo)');

    // ---- Controller: permissões, CSRF, isolamento ----
    $model->setStatus($a2, 'Finalizado');
    $res = runProbe('instituto', 9052, null, $a2, $cronogramaIds['A']);
    if ($res['status'] !== 200 || empty($res['json']['ok']) || ($res['json']['occurrence']['status'] ?? '') !== 'Pendente') {
        failFast('Instituto deveria reabrir com sucesso: ' . json_encode($res));
    }
    ok('Perfil autorizado (instituto) reabre via controller');

    $res = runProbe('instituto', 9052, null, $a2, $cronogramaIds['A']);
    if ($res['status'] !== 409 || !empty($res['json']['ok'])) {
        failFast('Repetição da requisição deveria retornar 409: ' . json_encode($res));
    }
    ok('Requisição repetida retorna 409 sem efeito colateral');

    $res = runProbe('instituto', 9052, null, $a1, $cronogramaIds['A'], false);
    if ($res['status'] !== 400 || $status($a1) !== 'Finalizado') {
        failFast('Sem CSRF deveria retornar 400 e nada alterar: ' . json_encode($res));
    }
    ok('CSRF obrigatório');

    $res = runProbe('instituto', 9052, null, $a1, $cronogramaIds['A'], true, 'GET');
    if ($res['status'] !== 405 || $status($a1) !== 'Finalizado') {
        failFast('GET deveria retornar 405: ' . json_encode($res));
    }
    ok('Somente POST é aceito');

    $res = runProbe('consultor', 9053, null, $a1, $cronogramaIds['A']);
    if (!in_array($res['status'], [401, 403, 404], true) || !empty($res['json']['ok']) || $status($a1) !== 'Finalizado') {
        failFast('Perfil sem permissão deveria ser negado: ' . json_encode($res));
    }
    ok('Perfil sem permissão (consultor) negado');

    $res = runProbe('cliente_admin', 9054, $clienteIds['A'], $b1, $cronogramaIds['B']);
    if (!in_array($res['status'], [403, 404], true) || $status($b1) !== 'Finalizado') {
        failFast('Cliente admin de outra empresa não pode reabrir: ' . json_encode($res));
    }
    ok('Isolamento multiempresa: cliente_admin da empresa A não reabre atividade da empresa B');

    $res = runProbe('cliente_admin', 9054, $clienteIds['A'], $a1, $cronogramaIds['A']);
    if ($res['status'] !== 200 || $status($a1) !== 'Pendente') {
        failFast('Cliente admin da própria empresa deveria reabrir: ' . json_encode($res));
    }
    ok('cliente_admin reabre atividade da própria empresa');

    $interface = file_get_contents(__DIR__ . '/../views/cronograma/show.php') . file_get_contents(__DIR__ . '/../views/cronograma/evento_drawer.php');
    if (substr_count($interface, 'data-cronograma-reabrir') < 2 || strpos($interface, 'cronograma/reabrirEvento') === false) {
        failFast('Interface sem a ação Reabrir');
    }
    ok('Interface: ação Reabrir presente na listagem e no drawer');

    echo "cronograma_reabrir_atividade_test passed.\n";
} catch (Throwable $e) {
    failFast('Exceção: ' . $e->getMessage());
} finally {
    if (!empty($cronogramaIds)) {
        $in = implode(',', array_map('intval', $cronogramaIds));
        $pdo->exec("DELETE FROM cronograma_evento_anexos WHERE evento_id IN (SELECT id FROM cronograma_eventos WHERE id_cronograma IN ($in))");
        $pdo->exec("DELETE FROM cronograma_eventos WHERE id_cronograma IN ($in)");
        $pdo->exec("DELETE FROM cronogramas WHERE id IN ($in)");
    }
    if (!empty($clienteIds)) {
        $in = implode(',', array_map('intval', $clienteIds));
        $pdo->exec("DELETE FROM clientes WHERE id IN ($in)");
    }
    Auth::logout();
}
