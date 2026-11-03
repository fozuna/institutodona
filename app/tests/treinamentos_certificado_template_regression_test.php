<?php
// Correção 03 (LISTA DE CORREÇÕES - VIVA+): o campo "Template do Certificado"
// (treinamentos.template_certificado - ver app/views/treinamentos/form_fields.php,
// "Permite personalizar a mensagem principal exibida no certificado") era
// calculado em TreinamentoDocumentService::renderCertificatePdf() mas nunca
// inserido no HTML gerado: o texto configurado pelo cliente era descartado
// silenciosamente e o certificado sempre mostrava a frase padrão fixa.
//
// Valida, a partir do HTML real montado por buildCertificateHtml() (mesmo
// código usado por renderCertificatePdf()/certificado()/certificadoLote()):
//  - texto configurado aparece no certificado quando preenchido;
//  - frase padrão continua aparecendo quando o campo está vazio (certificados
//    legados/sem personalização não mudam de comportamento);
//  - treinamento/carga horária/data continuam presentes mesmo quando o texto
//    personalizado substitui a frase padrão (não há perda de informação
//    obrigatória);
//  - conteúdo potencialmente inseguro (HTML/script) é escapado, não injetado
//    cru;
//  - quebras de linha do textarea são preservadas na renderização.
require __DIR__ . '/../autoload.php';

use App\Services\TreinamentoDocumentService;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

$agenda = [
    'id' => 1,
    'data' => '2026-07-29 06:00:00',
    'data_fim' => '2026-07-29 07:00:00',
    'treinamento_nome' => 'Treinamento Teste Template',
    'carga_horaria' => '2.00',
    'instrutor' => 'Instrutor Teste',
    'responsavel_nome' => 'Instrutor Teste',
];
$participant = [
    'colaborador_id' => 1,
    'colaborador_nome' => 'Colaborador Teste',
    'certificado_numero' => 'CERT-1-1-123',
    'certificado_codigo' => 'ABC123',
];
$service = new TreinamentoDocumentService();

// Cenário 1: template vazio - comportamento legado/padrão preservado.
$htmlSemTemplate = $service->buildCertificateHtml(['template_certificado' => '', 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (!str_contains($htmlSemTemplate, 'participou do treinamento')) {
    failFast('Frase padrão ausente quando template_certificado está vazio (regressão no comportamento legado).');
}
ok('Template vazio: frase padrão continua sendo usada (compatibilidade com certificados legados)');

// Cenário 2: template preenchido - texto deve aparecer, frase padrão não.
$textoPersonalizado = 'MENSAGEM PERSONALIZADA DE TESTE - PARABENS PELA CONCLUSAO';
$htmlComTemplate = $service->buildCertificateHtml(['template_certificado' => $textoPersonalizado, 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (!str_contains($htmlComTemplate, $textoPersonalizado)) {
    failFast('Texto configurado em template_certificado não aparece no certificado.');
}
if (str_contains($htmlComTemplate, 'participou do treinamento')) {
    failFast('Frase padrão ainda aparece mesmo com template_certificado preenchido (deveria ser substituída).');
}
ok('Template preenchido: texto configurado aparece e substitui a frase padrão');

// Treinamento/carga horária/data continuam presentes (não podem se perder
// quando o corpo principal passa a ser o texto personalizado).
if (!str_contains($htmlComTemplate, 'Treinamento Teste Template')) {
    failFast('Nome do treinamento não é preservado quando o template personalizado é usado.');
}
if (!str_contains($htmlComTemplate, '2.00 hora(s)') && !str_contains($htmlComTemplate, '2,00 hora(s)')) {
    failFast('Carga horária não é preservada quando o template personalizado é usado.');
}
if (!str_contains($htmlComTemplate, '29/07/2026')) {
    failFast('Data de realização não é preservada quando o template personalizado é usado.');
}
ok('Treinamento, carga horária e data continuam presentes com o texto personalizado');

// Cenário 3: conteúdo potencialmente inseguro deve ser escapado.
$templateInseguro = '<script>alert(1)</script><img src=x onerror=alert(2)>';
$htmlInseguro = $service->buildCertificateHtml(['template_certificado' => $templateInseguro, 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (str_contains($htmlInseguro, '<script>alert(1)</script>') || str_contains($htmlInseguro, '<img src=x onerror=alert(2)>')) {
    failFast('Conteúdo de template_certificado foi inserido sem escapar (risco de XSS no PDF/HTML gerado).');
}
if (!str_contains($htmlInseguro, '&lt;script&gt;')) {
    failFast('Conteúdo potencialmente inseguro não foi escapado corretamente.');
}
ok('Conteúdo potencialmente inseguro é escapado, não injetado como HTML cru');

// Cenário 4: quebras de linha do textarea devem ser preservadas (<br>).
$templateMultilinha = "Primeira linha.\nSegunda linha.";
$htmlMultilinha = $service->buildCertificateHtml(['template_certificado' => $templateMultilinha, 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (!str_contains($htmlMultilinha, 'Primeira linha.<br') || !str_contains($htmlMultilinha, 'Segunda linha.')) {
    failFast('Quebras de linha do template personalizado não são preservadas na renderização.');
}
ok('Quebras de linha do template personalizado são preservadas');

// Cenário 5: robustez de layout com template personalizado razoavelmente
// longo (duas ou três frases, uso realista do campo) - ainda deve gerar
// exatamente 1 página, mesma garantia estrutural já cobrada para o caminho
// sem personalização. Um texto arbitrariamente extenso (muito além do que
// cabe em "mensagem complementar") pode legitimamente exigir mais de uma
// página - isso não é o defeito original (página extra indevida por erro de
// cálculo de layout, não por volume real de conteúdo).
$templateLongo = str_repeat('Texto personalizado para validar que o certificado continua em uma única página. ', 4);
$pdfLongo = $service->renderCertificatePdf(['template_certificado' => $templateLongo, 'assinatura_responsavel' => 'Resp'], $agenda, $participant);
if (strpos($pdfLongo, '%PDF-') !== 0) {
    failFast('PDF com template longo não foi gerado corretamente.');
}
preg_match_all('/\/Type\s*\/Page[^s]/', $pdfLongo, $pageMatches);
if (count($pageMatches[0]) !== 1) {
    failFast('Certificado com template personalizado longo não ficou em exatamente 1 página (obtido ' . count($pageMatches[0]) . ').');
}
ok('Template personalizado longo continua gerando certificado em 1 página');

echo "treinamentos_certificado_template_regression_test passed.\n";
