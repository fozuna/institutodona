<?php
// Correção 02 (LISTA DE CORREÇÕES - VIVA+): "determinadas turmas não
// conseguem gerar certificados de participação".
//
// Causa raiz confirmada com dados reais de produção/dev: o recalculo
// determinístico de status introduzido no commit 6bfef64 (02/06/2026) passou
// a exigir, quando treinamentos.carga_horaria > 0, que a soma de minutos
// calculada a partir de treinamento_participantes.hora_entrada/hora_saida (ou
// de treinamentos_agenda.data_fim como fallback) atinja a carga horária
// configurada. A coluna treinamentos_agenda.data_fim só existe desde a
// migration 20260528130000 (poucos dias antes), então toda turma criada antes
// dela tem data_fim NULL - e, como o recalculo é determinístico e roda sobre
// TODO o histórico, essa exigência de minutos passou a ser aplicada
// retroativamente a presenças já registradas sob a regra antiga (apenas
// comparecimento à agenda), bloqueando para sempre a elegibilidade de quem já
// havia cumprido a regra vigente na época - mesmo com presença confirmada e
// sem nenhuma pendência.
//
// A correção (TreinamentoModel::computeStatusFromAgendas) só aplica a
// exigência de minutos quando existe ao menos uma agenda com tracking de
// horário (data_fim preenchido) na turma; turmas 100% anteriores a esse
// recurso continuam avaliadas apenas por comparecimento, como na época -
// sem atribuir carga horária integral automaticamente: participantes que
// realmente faltaram continuam bloqueados.
require __DIR__ . '/../autoload.php';

use App\Database\Database;
use App\Models\TreinamentoModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

$pdo = Database::getConnection();
$suffix = 'trcert_' . date('YmdHis') . '_' . random_int(100, 999);
$clienteId = 0;
$departamentoId = 0;
$colabPresenteId = 0;
$colabFaltouId = 0;
$colabModernoOkId = 0;
$colabModernoInsuficienteId = 0;
$colabSemHorarioId = 0;
$treinamentoLegadoId = 0;
$treinamentoSemHorarioId = 0;
$treinamentoModernoOkId = 0;
$treinamentoModernoInsuficienteId = 0;
$agendaIds = [];

try {
    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
        ->execute(['n' => 'Cliente Certificado Legado ' . $suffix, 'c' => '33.333.333/0001-' . random_int(10, 99), 't' => 'Contato']);
    $clienteId = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')
        ->execute(['n' => 'Departamento Certificado Legado ' . $suffix, 'c' => $clienteId]);
    $departamentoId = (int)$pdo->lastInsertId();

    $mkColab = static function (string $nome) use ($pdo, $clienteId): int {
        $pdo->prepare("INSERT INTO colaboradores (nome, funcao_id, cliente_id, status_atual, ativo) VALUES (:n, 1, :c, 'ativo', 1)")
            ->execute(['n' => $nome, 'c' => $clienteId]);
        return (int)$pdo->lastInsertId();
    };
    $colabPresenteId = $mkColab('Colaborador Presente Legado ' . $suffix);
    $colabFaltouId = $mkColab('Colaborador Faltou Legado ' . $suffix);
    $colabModernoOkId = $mkColab('Colaborador Moderno OK ' . $suffix);
    $colabModernoInsuficienteId = $mkColab('Colaborador Moderno Insuficiente ' . $suffix);

    $mkTreinamento = static function (float $carga) use ($pdo, $departamentoId, $suffix): int {
        $pdo->prepare('INSERT INTO treinamentos (nome, departamento_id, carga_horaria) VALUES (:n,:d,:c)')
            ->execute(['n' => 'Treinamento Cert Legado ' . $suffix . ' ' . bin2hex(random_bytes(3)), 'd' => $departamentoId, 'c' => $carga]);
        return (int)$pdo->lastInsertId();
    };

    // --- Cenário 1: turma legada (sem data_fim), carga_horaria=8h, presença
    // confirmada com hora_entrada/hora_saida registrando só 4h (prática comum
    // antes do recurso de tracking existir) - deve ficar CONCLUIDO.
    $treinamentoLegadoId = $mkTreinamento(8.0);
    foreach ([$colabPresenteId, $colabFaltouId] as $cid) {
        $pdo->prepare("INSERT INTO treinamento_colaboradores (treinamento_id, colaborador_id, status) VALUES (:t,:c,'pendente')")
            ->execute(['t' => $treinamentoLegadoId, 'c' => $cid]);
    }
    $pdo->prepare('INSERT INTO treinamentos_agenda (treinamento_id, data, data_fim, unidade_id) VALUES (:t, "2026-04-21 08:00:00", NULL, :u)')
        ->execute(['t' => $treinamentoLegadoId, 'u' => $clienteId]);
    $agendaLegadaId = (int)$pdo->lastInsertId();
    $agendaIds[] = $agendaLegadaId;
    $pdo->prepare('INSERT INTO treinamento_participantes (agenda_id, colaborador_id, presenca, hora_entrada, hora_saida) VALUES (:a,:c,1,"08:00:00","12:00:00")')
        ->execute(['a' => $agendaLegadaId, 'c' => $colabPresenteId]);
    $pdo->prepare('INSERT INTO treinamento_participantes (agenda_id, colaborador_id, presenca) VALUES (:a,:c,0)')
        ->execute(['a' => $agendaLegadaId, 'c' => $colabFaltouId]);

    // --- Cenário 2: turma legada isolada, SEM hora_entrada/hora_saida
    // nenhuma (apenas "presente" marcado) - cenário original de "minutos
    // desconhecidos", também deve ficar CONCLUIDO (sem tracking de horário
    // disponível nesta turma, avalia-se só o comparecimento).
    $colabSemHorarioId = $mkColab('Colaborador Sem Horario Legado ' . $suffix);
    $treinamentoSemHorarioId = $mkTreinamento(8.0);
    $pdo->prepare("INSERT INTO treinamento_colaboradores (treinamento_id, colaborador_id, status) VALUES (:t,:c,'pendente')")
        ->execute(['t' => $treinamentoSemHorarioId, 'c' => $colabSemHorarioId]);
    $pdo->prepare('INSERT INTO treinamentos_agenda (treinamento_id, data, data_fim, unidade_id) VALUES (:t, "2026-04-22 08:00:00", NULL, :u)')
        ->execute(['t' => $treinamentoSemHorarioId, 'u' => $clienteId]);
    $agendaSemHorarioId = (int)$pdo->lastInsertId();
    $agendaIds[] = $agendaSemHorarioId;
    $pdo->prepare('INSERT INTO treinamento_participantes (agenda_id, colaborador_id, presenca) VALUES (:a,:c,1)')
        ->execute(['a' => $agendaSemHorarioId, 'c' => $colabSemHorarioId]);

    // --- Cenário 3: turma moderna (com data_fim), carga_horaria=8h, presença
    // confirmada com 4h reais - deve continuar PENDENTE (regra de minutos
    // preservada para dados novos).
    $treinamentoModernoInsuficienteId = $mkTreinamento(8.0);
    $pdo->prepare("INSERT INTO treinamento_colaboradores (treinamento_id, colaborador_id, status) VALUES (:t,:c,'pendente')")
        ->execute(['t' => $treinamentoModernoInsuficienteId, 'c' => $colabModernoInsuficienteId]);
    $pdo->prepare('INSERT INTO treinamentos_agenda (treinamento_id, data, data_fim, unidade_id) VALUES (:t, "2026-09-10 08:00:00", "2026-09-10 12:00:00", :u)')
        ->execute(['t' => $treinamentoModernoInsuficienteId, 'u' => $clienteId]);
    $agendaModernaInsuficienteId = (int)$pdo->lastInsertId();
    $agendaIds[] = $agendaModernaInsuficienteId;
    $pdo->prepare('INSERT INTO treinamento_participantes (agenda_id, colaborador_id, presenca, hora_entrada, hora_saida) VALUES (:a,:c,1,"08:00:00","12:00:00")')
        ->execute(['a' => $agendaModernaInsuficienteId, 'c' => $colabModernoInsuficienteId]);

    // --- Cenário 4: turma moderna, carga_horaria=4h, presença cobrindo as 4h
    // exigidas - deve ficar CONCLUIDO (sanity check: regra de minutos
    // continua funcionando normalmente quando cumprida).
    $treinamentoModernoOkId = $mkTreinamento(4.0);
    $pdo->prepare("INSERT INTO treinamento_colaboradores (treinamento_id, colaborador_id, status) VALUES (:t,:c,'pendente')")
        ->execute(['t' => $treinamentoModernoOkId, 'c' => $colabModernoOkId]);
    $pdo->prepare('INSERT INTO treinamentos_agenda (treinamento_id, data, data_fim, unidade_id) VALUES (:t, "2026-09-10 08:00:00", "2026-09-10 12:00:00", :u)')
        ->execute(['t' => $treinamentoModernoOkId, 'u' => $clienteId]);
    $agendaModernaOkId = (int)$pdo->lastInsertId();
    $agendaIds[] = $agendaModernaOkId;
    $pdo->prepare('INSERT INTO treinamento_participantes (agenda_id, colaborador_id, presenca, hora_entrada, hora_saida) VALUES (:a,:c,1,"08:00:00","12:00:00")')
        ->execute(['a' => $agendaModernaOkId, 'c' => $colabModernoOkId]);

    $model = new TreinamentoModel();
    $model->refreshStatuses($treinamentoLegadoId);
    $model->refreshStatuses($treinamentoSemHorarioId);
    $model->refreshStatuses($treinamentoModernoInsuficienteId);
    $model->refreshStatuses($treinamentoModernoOkId);

    $statusOf = static function (int $treinamentoId, int $colaboradorId) use ($pdo): string {
        $stmt = $pdo->prepare('SELECT status FROM treinamento_colaboradores WHERE treinamento_id = :t AND colaborador_id = :c');
        $stmt->execute(['t' => $treinamentoId, 'c' => $colaboradorId]);
        return (string)($stmt->fetchColumn() ?: '');
    };

    if ($statusOf($treinamentoLegadoId, $colabPresenteId) !== 'concluido') {
        failFast('Turma legada (sem data_fim) com presença confirmada e horas registradas abaixo da carga_horaria deveria ficar concluído (regra de minutos não se aplica retroativamente).');
    }
    ok('Turma legada: presença confirmada fica CONCLUIDO mesmo com minutos registrados abaixo da carga_horaria (regra de tracking não existia na época)');

    if ($statusOf($treinamentoLegadoId, $colabFaltouId) === 'concluido') {
        failFast('Colaborador que faltou na turma legada não deveria ficar concluído (regra legítima de comparecimento deve continuar bloqueando).');
    }
    ok('Turma legada: colaborador que faltou continua bloqueado (elegibilidade por comparecimento preservada)');

    if ($statusOf($treinamentoSemHorarioId, $colabSemHorarioId) !== 'concluido') {
        failFast('Turma legada sem hora_entrada/hora_saida nenhuma deveria ficar concluído (cenário original de "minutos desconhecidos", sem tracking disponível).');
    }
    ok('Turma legada sem nenhum horário de presença registrado: fica CONCLUIDO (avaliação só por comparecimento, sem tracking disponível)');

    if ($statusOf($treinamentoModernoInsuficienteId, $colabModernoInsuficienteId) === 'concluido') {
        failFast('Turma moderna (com data_fim) com horas insuficientes não deveria ficar concluída (regressão na regra de minutos para dados novos).');
    }
    ok('Turma moderna: horas insuficientes continuam bloqueando o certificado (regra de minutos preservada para dados novos)');

    if ($statusOf($treinamentoModernoOkId, $colabModernoOkId) !== 'concluido') {
        failFast('Turma moderna com horas suficientes deveria ficar concluída.');
    }
    ok('Turma moderna: horas suficientes continuam liberando o certificado normalmente');

    echo "treinamentos_certificado_legado_elegibilidade_regression_test passed.\n";
} finally {
    if (!empty($agendaIds)) {
        $in = implode(',', array_fill(0, count($agendaIds), '?'));
        $pdo->prepare("DELETE FROM treinamento_participantes WHERE agenda_id IN ($in)")->execute($agendaIds);
        $pdo->prepare("DELETE FROM treinamentos_agenda WHERE id IN ($in)")->execute($agendaIds);
    }
    $treinamentoIds = array_values(array_filter([$treinamentoLegadoId, $treinamentoSemHorarioId, $treinamentoModernoOkId, $treinamentoModernoInsuficienteId]));
    if (!empty($treinamentoIds)) {
        $in = implode(',', array_fill(0, count($treinamentoIds), '?'));
        $pdo->prepare("DELETE FROM treinamento_colaboradores WHERE treinamento_id IN ($in)")->execute($treinamentoIds);
        $pdo->prepare("DELETE FROM treinamentos WHERE id IN ($in)")->execute($treinamentoIds);
    }
    $colabIds = array_values(array_filter([$colabPresenteId, $colabFaltouId, $colabModernoOkId, $colabModernoInsuficienteId, $colabSemHorarioId]));
    if (!empty($colabIds)) {
        $in = implode(',', array_fill(0, count($colabIds), '?'));
        $pdo->prepare("DELETE FROM colaboradores WHERE id IN ($in)")->execute($colabIds);
    }
    if ($departamentoId) {
        $pdo->prepare('DELETE FROM departamentos WHERE id = :d')->execute(['d' => $departamentoId]);
    }
    if ($clienteId) {
        $pdo->prepare('DELETE FROM clientes WHERE id = :c')->execute(['c' => $clienteId]);
    }
}
