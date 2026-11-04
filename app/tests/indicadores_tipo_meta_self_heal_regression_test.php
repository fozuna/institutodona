<?php
// Correção 06/10 (LISTA DE CORREÇÕES - VIVA+): "ao cadastrar ou editar um
// indicador selecionando Teto a ser atingido, o sistema volta a apresentar
// Mínimo a ser atingido".
//
// O fluxo de cadastro/edição/persistência/exibição em si foi reproduzido e
// confirmado correto via HTTP ponta a ponta (login real, store, edit, update,
// reabertura do formulário) em todas as combinações testadas (instituto,
// cliente_admin, com/sem valor_minimo/valor_maximo, unidades percentual e
// decimal) - sem reproduzir o defeito.
//
// Causa raiz identificada por inspeção: IndicadorModel::create()/update()/
// baseSelect() só gravam e leem indicadores.tipo_meta quando
// $this->schema['indicadores_tipo_meta'] é verdadeiro. Se a migration
// 20260623220000_indicadores_tipo_meta nunca rodou num ambiente (mesmo
// mecanismo de deploy defasado já identificado na Correção 01), esse flag
// fica permanentemente falso: a modalidade "maximo" escolhida pelo usuário é
// silenciosamente descartada (create()/update() nunca incluem a coluna no
// INSERT/UPDATE) e baseSelect() passa a devolver sempre o literal 'minimo' -
// reproduzindo exatamente o sintoma relatado, de forma determinística e
// universal (não importa o que o usuário escolha, sempre volta a mínimo).
//
// Este teste simula esse ambiente (coluna ausente, preservando os dados
// reais via backup/restore) e confirma que o auto-reparo
// (IndicadorModel::ensureTipoMetaColumn(), chamado no construtor) corrige o
// problema - cadastro, persistência e leitura de "maximo" voltam a funcionar
// imediatamente na primeira instância do model, sem precisar da migration.
require __DIR__ . '/../autoload.php';

use App\Core\Auth;
use App\Database\Database;
use App\Models\IndicadorModel;

function ok(string $m): void { echo "OK: $m\n"; }

$pdo = Database::getConnection();
if (!Database::columnExists('indicadores', 'tipo_meta')) {
    echo "FAIL: Pré-condição: indicadores.tipo_meta deveria existir antes do teste.\n";
    exit(1);
}

$backupTable = 'indicadores_tipo_meta_backup_selfheal_' . date('YmdHis');
$clienteId = 0;
$departamentoId = 0;
$setorId = 0;
$indicadorId = 0;
$exitCode = 0;
try {
    // Backup de dados (id + tipo_meta reais) antes de remover a coluna -
    // nenhum dado de produção/dev é perdido neste teste.
    $pdo->exec("CREATE TABLE `{$backupTable}` AS SELECT id, tipo_meta FROM indicadores");
    $pdo->exec('ALTER TABLE indicadores DROP COLUMN tipo_meta');
    if (Database::columnExists('indicadores', 'tipo_meta')) {
        throw new RuntimeException('Falha ao simular ausência da coluna indicadores.tipo_meta.');
    }
    ok('Ambiente simulado sem a coluna indicadores.tipo_meta (migration "não aplicada")');

    Auth::login(['id' => 1, 'nome' => 'Instituto', 'email' => 'x@x.com', 'tipo_acesso' => 'instituto', 'allowed_client_ids' => []]);

    $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
        ->execute(['n' => 'Cliente SelfHeal TipoMeta', 'c' => '55.555.555/0001-' . random_int(10, 99), 't' => 'Contato']);
    $clienteId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')
        ->execute(['n' => 'Dep SelfHeal TipoMeta', 'c' => $clienteId]);
    $departamentoId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO setores (nome, departamento_id) VALUES (:n,:d)')
        ->execute(['n' => 'Setor SelfHeal TipoMeta', 'd' => $departamentoId]);
    $setorId = (int)$pdo->lastInsertId();
    $unidadeId = (int)$pdo->query("SELECT id FROM unidades_medida WHERE tipo = 'decimal' LIMIT 1")->fetchColumn();

    // A própria instanciação do model (dentro de create()) já auto-repara a
    // coluna via ensureTipoMetaColumn() no construtor - sem isso, create()
    // sequer incluiria tipo_meta no INSERT.
    $model = new IndicadorModel();
    if (!Database::columnExists('indicadores', 'tipo_meta')) {
        throw new RuntimeException('ensureTipoMetaColumn() deveria ter recriado a coluna ao instanciar o model.');
    }
    ok('Coluna indicadores.tipo_meta foi recriada automaticamente ao instanciar o model');

    $indicadorId = $model->create([
        'cliente_id' => $clienteId,
        'indicador' => 'Indicador SelfHeal Teto ' . bin2hex(random_bytes(3)),
        'departamento_id' => $departamentoId,
        'setor_id' => $setorId,
        'periodicidade_tipo' => 'mensal',
        'data_inicial' => '2026-01-01',
        'data_final' => '2026-12-31',
        'valor' => '50',
        'tipo_meta' => 'maximo',
        'unidade_medida_id' => $unidadeId,
        'valor_minimo' => null,
        'valor_maximo' => null,
    ], 1);
    if ($indicadorId <= 0) {
        throw new RuntimeException('Falha ao criar indicador no cenário de auto-reparo.');
    }

    $found = $model->find($indicadorId);
    if (($found['tipo_meta'] ?? '') !== 'maximo') {
        throw new RuntimeException('Após o auto-reparo, "maximo" deveria persistir e ser lido corretamente, obtido: ' . var_export($found['tipo_meta'] ?? null, true));
    }
    ok('Com a coluna auto-reparada, "Teto máximo permitido" é persistido e lido corretamente (não volta a "mínimo")');

    echo "indicadores_tipo_meta_self_heal_regression_test passed.\n";
} catch (\Throwable $e) {
    echo "FAIL: " . $e->getMessage() . "\n";
    $exitCode = 1;
} finally {
    if ($indicadorId) {
        $pdo->prepare('DELETE FROM indicador_responsavel WHERE indicador_id = :id')->execute(['id' => $indicadorId]);
        $pdo->prepare('DELETE FROM indicador_eventos WHERE indicador_id = :id')->execute(['id' => $indicadorId]);
        $pdo->prepare('DELETE FROM indicadores WHERE id = :id')->execute(['id' => $indicadorId]);
    }
    if ($setorId) {
        $pdo->prepare('DELETE FROM setores WHERE id = :id')->execute(['id' => $setorId]);
    }
    if ($departamentoId) {
        $pdo->prepare('DELETE FROM departamentos WHERE id = :id')->execute(['id' => $departamentoId]);
    }
    if ($clienteId) {
        $pdo->prepare('DELETE FROM clientes WHERE id = :id')->execute(['id' => $clienteId]);
    }
    // Restaura os valores reais de tipo_meta a partir do backup (a coluna já
    // existe de volta, recriada pelo auto-reparo, mas com todas as linhas
    // originais em 'minimo' por padrão - repõe os valores reais).
    if (Database::tableExists($backupTable)) {
        $pdo->exec(
            "UPDATE indicadores i JOIN `{$backupTable}` b ON b.id = i.id SET i.tipo_meta = b.tipo_meta"
        );
        $pdo->exec("DROP TABLE `{$backupTable}`");
    }
}

exit($exitCode);
