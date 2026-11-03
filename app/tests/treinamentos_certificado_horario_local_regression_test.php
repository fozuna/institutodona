<?php
// Correção 04 (LISTA DE CORREÇÕES - VIVA+): "os horários apresentados nos
// certificados possuem diferença de aproximadamente quatro horas em relação
// aos horários cadastrados".
//
// Causa raiz: treinamentos_agenda.data/data_fim são preenchidos sem nenhuma
// conversão a partir do <input type="datetime-local"> do formulário (ver
// TreinamentosController::normalizeDateTimeLocal) - ou seja, armazenam o
// horário local (America/Campo_Grande) tal como digitado, não UTC. Porém
// DateHelper::formatDateTime() assume por padrão que valores sem timezone
// explícita estão em UTC (DateHelper::DEFAULT_STORAGE_TIMEZONE) e os converte
// para America/Campo_Grande ao exibir - subtraindo ~4h de um valor que já
// estava correto. A correção passa a timezone de origem explicitamente
// (DateHelper::APP_TIMEZONE) nos pontos do módulo de Treinamentos/Certificados
// que leem treinamentos_agenda.data/data_fim, SEM alterar o comportamento
// padrão global de DateHelper (que continua assumindo UTC quando a origem não
// é informada - correto para timestamps técnicos como encerrado_em/criado_em,
// gerados via NOW() do MySQL, fora do escopo desta correção).
require __DIR__ . '/../autoload.php';

use App\Core\DateHelper;
use App\Services\TreinamentoDocumentService;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

// Cenário 1: horário comum - deve ser exibido exatamente como cadastrado.
$exibidoComum = DateHelper::formatDateTime('2026-11-03 14:00:00', 'd/m/Y H:i', DateHelper::APP_TIMEZONE);
if ($exibidoComum !== '03/11/2026 14:00') {
    failFast("Horário comum deveria ser exibido como 03/11/2026 14:00, obtido: {$exibidoComum}");
}
ok('Horário comum (14:00 cadastrado) é exibido como 14:00, sem deslocamento de 4h');

// Cenário 2: horário próximo à meia-noite não pode mudar a data ao ser
// corrigido (23:50 cadastrado não pode "virar o dia" nem retroceder).
$exibidoMeiaNoite = DateHelper::formatDateTime('2026-11-03 23:50:00', 'd/m/Y H:i', DateHelper::APP_TIMEZONE);
if ($exibidoMeiaNoite !== '03/11/2026 23:50') {
    failFast("Horário próximo à meia-noite deveria permanecer 03/11/2026 23:50, obtido: {$exibidoMeiaNoite}");
}
ok('Horário próximo à meia-noite (23:50) não sofre mudança indevida de data');

$exibidoLogoAposMeiaNoite = DateHelper::formatDateTime('2026-11-04 00:15:00', 'd/m/Y H:i', DateHelper::APP_TIMEZONE);
if ($exibidoLogoAposMeiaNoite !== '04/11/2026 00:15') {
    failFast("Horário logo após a meia-noite deveria permanecer 04/11/2026 00:15, obtido: {$exibidoLogoAposMeiaNoite}");
}
ok('Horário logo após a meia-noite (00:15) não sofre mudança indevida de data');

// Cenário 3: o comportamento PADRÃO de DateHelper (sem informar a timezone de
// origem) não pode ter sido alterado globalmente - continua assumindo UTC,
// correto para timestamps técnicos (encerrado_em/criado_em via NOW()) fora do
// escopo desta correção. Sem isso, estaríamos "corrigindo" o certificado
// introduzindo uma regressão em todo o resto do sistema que usa DateHelper.
$semOverride = DateHelper::formatDateTime('2026-11-03 14:00:00');
if ($semOverride !== '03/11/2026 10:00') {
    failFast("DateHelper::formatDateTime() sem override de timezone não deveria mudar de comportamento (esperado 03/11/2026 10:00 assumindo UTC->Campo Grande, obtido {$semOverride}) - indica alteração indevida do padrão global.");
}
ok('Comportamento padrão de DateHelper (sem override) permanece intacto - nenhuma regressão global introduzida');

// Cenário 4: ponta a ponta no certificado real - a data exibida no PDF deve
// corresponder exatamente ao horário cadastrado na agenda, consistente entre
// a tela (views/treinamentos/show.php e presenca.php, que usam o mesmo
// DateHelper::APP_TIMEZONE) e a impressão (certificado).
$agenda = [
    'id' => 1,
    'data' => '2026-11-03 08:00:00',
    'data_fim' => '2026-11-03 12:00:00',
    'treinamento_nome' => 'Treinamento Teste Horário',
    'carga_horaria' => '4.00',
    'instrutor' => 'Instrutor Teste',
    'responsavel_nome' => 'Instrutor Teste',
];
$participant = [
    'colaborador_id' => 1,
    'colaborador_nome' => 'Colaborador Teste Horário',
    'certificado_numero' => 'CERT-1-1-999',
    'certificado_codigo' => 'XYZ999',
];
$service = new TreinamentoDocumentService();
$html = $service->buildCertificateHtml(['template_certificado' => '', 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (!str_contains($html, '03/11/2026 08:00') || !str_contains($html, '03/11/2026 12:00')) {
    failFast('Certificado não exibe o horário cadastrado da agenda corretamente (08:00 até 12:00 de 03/11/2026).');
}
if (str_contains($html, '04:00') || str_contains($html, '08:00 até 08:00')) {
    failFast('Certificado parece ter aplicado um deslocamento de horário indevido.');
}
ok('Certificado real: horário exibido (08:00 até 12:00) corresponde exatamente ao cadastrado, sem deslocamento de 4h');

echo "treinamentos_certificado_horario_local_regression_test passed.\n";
