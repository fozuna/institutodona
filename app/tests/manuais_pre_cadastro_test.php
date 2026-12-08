<?php
require_once __DIR__ . '/../autoload.php';

use App\Controllers\ManuaisController;
use App\Core\Auth;
use App\Database\Database;
use App\Models\ManualModel;

function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }

/**
 * Item 09: pre-cadastro de manuais. Registrar sem arquivo, nao aparecer para
 * usuarios sem gestao nem no portal, nao ser baixavel, e publicar so com arquivo.
 */
$pdo = Database::getConnection();
$suffix = 'pre_' . date('His') . random_int(100, 999);
$empresas = [];
$manuais = [];
$deptIds = [];
try {
    $mkEmpresa = function (string $tag) use ($pdo, $suffix, &$empresas): int {
        $pdo->prepare('INSERT INTO clientes (nome_empresa, CNPJ, contato) VALUES (:n,:c,:t)')
            ->execute(['n' => "Cliente Pre $tag $suffix", 'c' => '55.555.' . random_int(100, 999) . '/0001-55', 't' => 'C']);
        return $empresas[] = (int)$pdo->lastInsertId();
    };
    $emp = $mkEmpresa('A');
    $outra = $mkEmpresa('B');
    $pdo->prepare('INSERT INTO departamentos (nome, cliente_id) VALUES (:n,:c)')->execute(['n' => "Dep $suffix", 'c' => $emp]);
    $dep = (int)$pdo->lastInsertId();
    $deptIds[] = $dep;
    $pdo->prepare('INSERT IGNORE INTO departamento_clientes (departamento_id, cliente_id) VALUES (?, ?)')->execute([$dep, $emp]);

    Auth::login(['id' => 9061, 'nome' => 'Inst', 'email' => 'pre@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);
    $model = new ManualModel();

    $preId = $model->create(['empresa_id' => $emp, 'departamento_id' => $dep, 'nome' => "Manual Pre $suffix", 'status' => 'pre_cadastro', 'usuario_id' => 9061]);
    if ($preId <= 0) failFast('Pré-cadastro sem arquivo não foi criado');
    $manuais[] = $preId;
    $row = $model->findAny($preId);
    if (($row['status'] ?? '') !== 'pre_cadastro' || !empty($row['arquivo']) || !empty($row['publicado_em'])) {
        failFast('Registro de pré-cadastro com dados inesperados');
    }
    ok('Pré-cadastro criado sem arquivo (status pre_cadastro, sem publicado_em)');

    $pubId = $model->create(['empresa_id' => $emp, 'departamento_id' => $dep, 'nome' => "Manual Pub $suffix", 'arquivo' => "storage/manuais/$emp/$dep/x.pdf", 'tipo_arquivo' => 'pdf', 'tamanho' => 5, 'usuario_id' => 9061]);
    $manuais[] = $pubId;
    if (($model->findAny($pubId)['status'] ?? '') !== 'publicado') failFast('Manual com arquivo deveria nascer publicado');
    ok('Manual comum com arquivo continua nascendo publicado');

    $ids = static fn(array $l): array => array_map('intval', array_column($l, 'id'));
    if (!in_array($preId, $ids($model->list(['empresa_id' => $emp])), true)) failFast('Gestor deve ver o pré-cadastro');
    if ($ids($model->list(['empresa_id' => $emp, 'status' => 'pre_cadastro'])) !== [$preId]) failFast('Filtro pre_cadastro incorreto');
    if ($model->countPendentes($emp) !== 1) failFast('Contagem de pendentes incorreta');
    if ($model->countPendentes($outra) !== 0) failFast('Contagem vazou para outra empresa');
    ok('Gestor vê, filtra e conta pré-cadastros (isolado por empresa)');

    // Cliente sem gestao: nao ve pre-cadastro
    Auth::login(['id' => 9062, 'nome' => 'Cli', 'email' => 'prec@test.local', 'tipo_acesso' => 'cliente', 'id_cliente' => $emp]);
    $m2 = new ManualModel();
    $vis = $ids($m2->list(['empresa_id' => $emp]));
    if (in_array($preId, $vis, true)) failFast('Cliente comum enxergou pré-cadastro');
    if (!in_array($pubId, $vis, true)) failFast('Cliente comum deveria ver o publicado');
    if ($m2->publish($preId)) failFast('Cliente comum não pode publicar via tenant fora/escopo? (publish permitiu)');
    ok('Cliente comum não vê pré-cadastro e continua vendo publicados');
    Auth::login(['id' => 9061, 'nome' => 'Inst', 'email' => 'pre@test.local', 'tipo_acesso' => 'instituto', 'id_cliente' => null]);

    // Download -> 404 para pre-cadastro (processo filho, controller usa exit)
    $script = 'require ' . var_export(__DIR__ . '/../autoload.php', true) . ';'
        . '$_SESSION["user"]=["id"=>9061,"nome"=>"I","email"=>"i@t.l","tipo_acesso"=>"instituto","allowed_client_ids"=>[]];'
        . '$_GET=["id"=>' . $preId . '];(new App\Controllers\ManuaisController())->download();'
        . 'echo "HTTP=".http_response_code();';
    $tmp = tempnam(sys_get_temp_dir(), 'pre');
    file_put_contents($tmp, "<?php
" . $script);
    $out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' 2>&1');
    @unlink($tmp);
    if (!str_contains($out, 'indisponível') && !str_contains($out, 'HTTP=404')) failFast('Download de pré-cadastro deveria dar 404: ' . $out);
    ok('Download de pré-cadastro retorna 404 (Arquivo indisponível)');

    // Publicar sem arquivo falha
    if ($model->publish($preId)) failFast('Publicou sem arquivo');
    ok('Publicar sem arquivo é recusado');

    // Anexa arquivo e publica
    $model->update($preId, ['empresa_id' => $emp, 'departamento_id' => $dep, 'nome' => "Manual Pre $suffix", 'descricao' => null,
        'arquivo' => "storage/manuais/$emp/$dep/y.pdf", 'tipo_arquivo' => 'pdf', 'tamanho' => 10]);
    if (($model->findAny($preId)['status'] ?? '') !== 'pre_cadastro') failFast('Anexar arquivo não deve publicar sozinho');
    if (!$model->publish($preId)) failFast('Publicação com arquivo falhou');
    $row = $model->findAny($preId);
    if ($row['status'] !== 'publicado' || empty($row['publicado_em'])) failFast('Publicação não registrou status/publicado_em');
    if ($model->publish($preId)) failFast('Republicar deveria ser no-op');
    if ($model->countPendentes($emp) !== 0) failFast('Pendentes deveria zerar');
    ok('Anexo + publicação: status publicado, publicado_em preenchido, idempotente');

    Auth::login(['id' => 9062, 'nome' => 'Cli', 'email' => 'prec@test.local', 'tipo_acesso' => 'cliente', 'id_cliente' => $emp]);
    if (!in_array($preId, $ids((new ManualModel())->list(['empresa_id' => $emp])), true)) failFast('Publicado deveria aparecer ao cliente');
    ok('Após publicar, o cliente passa a ver o manual');

    echo "manuais_pre_cadastro_test passed.\n";
} catch (Throwable $e) {
    failFast('Exceção: ' . $e->getMessage());
} finally {
    if ($manuais) $pdo->exec('DELETE FROM manuais WHERE id IN (' . implode(',', array_map('intval', $manuais)) . ')');
    if ($deptIds) {
        $in = implode(',', $deptIds);
        $pdo->exec("DELETE FROM departamento_clientes WHERE departamento_id IN ($in)");
        $pdo->exec("DELETE FROM departamentos WHERE id IN ($in)");
    }
    if ($empresas) $pdo->exec('DELETE FROM clientes WHERE id IN (' . implode(',', $empresas) . ')');
    Auth::logout();
}
