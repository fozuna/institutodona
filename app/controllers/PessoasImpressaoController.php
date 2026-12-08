<?php
namespace App\Controllers;

use App\Core\AuditLogger;
use App\Core\BaseController;
use App\Core\DateHelper;
use App\Core\PdfSupport;
use App\Core\PessoasFichaImpressao;
use App\Core\ReportBranding;
use App\Models\ColaboradorModel;
use App\Models\PessoaAcaoMelhoriaModel;
use App\Models\PessoaAvaliacaoModel;
use App\Models\PessoaFeedbackModel;
use App\Models\PessoaGapModel;
use App\Models\PessoaOperacionalModel;
use App\Models\PessoaPdiModel;

/**
 * Item 02 / P3.1: impressao (HTML imprimivel ou PDF) de registros do pilar de Pessoas.
 * Mesmo controle de acesso das telas de detalhe (Instituto/Cliente Admin) e escopo de
 * cliente garantido pelos Models (tenantInCondition) + canAccessCliente().
 */
class PessoasImpressaoController extends BaseController
{
    public function imprimir(): void
    {
        $this->requireClienteAdminAccess();
        $tipo = (string)($_GET['tipo'] ?? '');
        $id = (int)($_GET['id'] ?? 0);
        if (!in_array($tipo, PessoasFichaImpressao::TIPOS, true) || $id <= 0) {
            http_response_code(404);
            echo 'Registro não encontrado.';
            return;
        }

        [$registro, $extra] = $this->carregar($tipo, $id);
        if ($registro === null || !$this->canAccessCliente((int)($registro['empresa_id'] ?? 0))) {
            http_response_code(404);
            echo 'Registro não encontrado.';
            return;
        }

        $ficha = PessoasFichaImpressao::montar($tipo, $registro, $extra);
        $user = $_SESSION['user'] ?? [];
        $emitidoPor = (string)($user['nome'] ?? 'Usuário');
        $branding = ReportBranding::aplicarBrandingRelatorio('pdf', []);
        $formato = (string)($_GET['formato'] ?? 'html') === 'pdf' ? 'pdf' : 'html';

        AuditLogger::log('pessoas_impressao', 'pessoas_' . $tipo, $id, [
            'empresa_id' => (int)$registro['empresa_id'],
            'formato' => $formato,
            'usuario_id' => (int)($user['id'] ?? 0),
        ]);

        if ($formato === 'html') {
            header('Content-Type: text/html; charset=utf-8');
            echo PessoasFichaImpressao::html($ficha, $emitidoPor, DateHelper::now(), $branding, true);
            return;
        }

        if (!PdfSupport::isDompdfAvailable()) {
            http_response_code(503);
            echo PdfSupport::missingDompdfMessage() . ' Código: ' . PdfSupport::newErrorId();
            return;
        }
        $html = PessoasFichaImpressao::html($ficha, $emitidoPor, DateHelper::now(), $branding, false);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setChroot(dirname(__DIR__, 2));
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        $pdf = (string)$dompdf->output();
        while (PHP_SAPI !== 'cli' && ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf));
        header('Content-Disposition: attachment; filename="pessoas_' . $tipo . '_' . $id . '.pdf"');
        echo $pdf;
    }

    /** @return array{0:?array,1:array} registro (ja escopado pelo Model) e dados extras */
    private function carregar(string $tipo, int $id): array
    {
        switch ($tipo) {
            case 'gap':
                return [(new PessoaGapModel())->find($id), []];
            case 'feedback':
                return [(new PessoaFeedbackModel())->find($id), []];
            case 'acao':
                $acao = (new PessoaAcaoMelhoriaModel())->find($id);
                $extra = [];
                if ($acao && !empty($acao['gap_id'])) {
                    $gap = (new PessoaGapModel())->find((int)$acao['gap_id']);
                    $extra['gap_titulo'] = $gap['titulo'] ?? '';
                }
                if ($acao && empty($acao['empresa_nome'])) {
                    $acao['empresa_nome'] = $this->nomeEmpresa((int)$acao['empresa_id']);
                }
                return [$acao, $extra];
            case 'pdi':
                $model = new PessoaPdiModel();
                $pdi = $model->find($id);
                return [$pdi, $pdi ? ['objetivos' => $model->objetivosDoPdi($id)] : []];
            case 'necessidade':
                return [(new PessoaOperacionalModel())->findNecessidade($id), []];
            case 'avaliacao':
                $model = new PessoaAvaliacaoModel();
                $av = $model->find($id);
                if ($av && empty($av['empresa_nome'])) {
                    $av['empresa_nome'] = $this->nomeEmpresa((int)$av['empresa_id']);
                }
                return [$av, $av ? ['respostas' => $model->listRespostas($id)] : []];
        }
        return [null, []];
    }

    private function nomeEmpresa(int $empresaId): string
    {
        $c = (new \App\Models\ClienteModel())->find($empresaId);
        return (string)($c['nome_empresa'] ?? '');
    }
}
