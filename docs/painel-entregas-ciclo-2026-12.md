# Painel de entregas — ciclo de 08/12/2026 (atualizado na fase P5.1)

Estado: **homologado tecnicamente no ambiente local**. Nada foi publicado em produção, nenhuma migration foi executada em produção, nenhum dado real foi alterado, o webhook não foi usado.

## Resultado dos testes (suíte completa, 211 scripts em `app/tests/*.php`)

| Configuração | Aprovados | Falhos | Ignorados |
|---|---|---|---|
| PHP com extensão ZIP habilitada | 206 | **0** | 5 (testes HTTP/dump que dependem de servidor ou de dump de produção) |
| Configuração padrão original do PHP (sem ZIP) | 202 | **0** | 9 (os 5 acima + 4 testes de XLSX que se auto-ignoram sem ZIP) |

Os testes ignorados são os mesmos que já se auto-ignoravam antes do ciclo (mais os 4 de XLSX sem ZIP). Nenhum teste foi removido, enfraquecido ou ignorado artificialmente.

Bateria de interface HTTP autenticada (`app/tests/e2e/p4_ui_http_e2e.php`, servidor `php -S`, usuários e dados fictícios, limpeza ao final): **49 verificações, 0 falhas**.

### Falhas de exportação do Plano de Ação — resolvidas

- Origem exata de "O sistema não pode encontrar o caminho especificado": os testes montavam o comando com `2> /dev/null`, que não existe no `cmd.exe` do Windows. Reproduzido idêntico no baseline `718da73` (worktree isolado) → **preexistente e ambiental, não é regressão** (arquivos não tocados no ciclo).
- Segunda causa: os processos filhos usavam `php` do PATH, cujo `php.ini` (XAMPP) tinha `;extension=zip` comentado → o filho não gerava XLSX.
- Correção: (1) ZIP habilitado no `php.ini` desta máquina (backup em `php.ini.bak-p4`); (2) testes tornados portáveis (`PHP_BINARY` e dispositivo nulo por SO), sem alterar assertions — commit `7cbda12`.

## Fase P5.1 — preparação final para produção (08/12/2026)

Nada foi publicado, nenhum `push`, nenhuma migration executada em produção, nenhum dado real alterado, webhook não utilizado.

| Entrega | Commit | Resultado |
|---|---|---|
| Desempenho: fim do N+1 do catálogo (departamentos/setores/funções) | `e4b6b94` | `treinamentos/dashboard` 67,4 s / 11.593 consultas → 0,7 s / 68; `manuais/create` 1.821 s / 23.067 consultas → 0,7–1,5 s / 16 (base local de 3.843 clientes). Saída idêntica; teste de equivalência `catalogo_batch_equivalencia_test`. |
| Contraste mobile (Indicadores, claro e escuro) | `1c8ce9b` | 1 violação real corrigida (`text-red-700` no escuro, 2,74:1); 0 violações em index, painel, criar e histórico a 390 px. |
| Webhook sem token versionado; push em `main` não dispara deploy | `f694439` | `webhook.php` lê `DEPLOY_WEBHOOK_TOKEN` (503 sem ela); job `deploy` do workflow só em `workflow_dispatch`. |
| SQL manual das migrations do ciclo (8) | `f694439` | `docs/deploy-migrations-ciclo-2026-12-manual.sql`, com verificação antes de cada registro em `schema_migrations`. |

Testes finais (PHP com ZIP): suíte completa `app/tests/*.php` = 212 scripts → **211 aprovados, 1 falha ambiental** (`pessoas_feedbacks_http_smoke`: o teste sobe o próprio `php -S` com sintaxe de shell POSIX; no Windows ora ignora, ora trava, ora recebe 404 de outro processo. Rota verificada manualmente: HTTP 302 para o login, idêntico no código-base anterior). Bateria HTTP autenticada dos quatro módulos P3 (`app/tests/e2e/p4_ui_http_e2e.php`): **49 verificações, 0 falhas**.

A base local tem **3.843 clientes** (≈3.300 são resíduos de fixtures dos testes), não 526; os tempos acima valem para essa base mais pesada.

## Homologação dos 15 itens

| Item | Situação | Commit | Teste realizado | Resultado | Impedimento |
|---|---|---|---|---|---|
| 01 Clientes inativos nos filtros | Homologado | `de8d0f5` | `clientes_inativos_seletores_regression_test` + suíte | Aprovado | — |
| 02 Impressão de Pessoas (6 tipos) | Homologado | `4026d4c` | `pessoas_impressao_registros_test` + e2e HTTP: 6 tipos × (HTML, PDF `%PDF`/`application/pdf`, bloqueio para outra empresa) | Aprovado (18 verificações HTTP) | — |
| 03 Indicadores fracionários | Homologado | `d12991b` | `indicadores_unidade_fracionaria_test` + e2e (formulário oferece "Número fracionário") + verify da migration | Aprovado | — |
| 04 Sequência no Cronograma | Homologado | `1d2af60` | `cronograma_sequencia_*` + e2e (tela do cronograma: 1, 2, 10) | Aprovado | — |
| 05 Alterar auditor responsável | Homologado | `7807bd8` | `auditorias_alterar_auditor_test` + verify (coluna e índice) | Aprovado | Única migration com DDL |
| 06 Rascunho nos filtros | Homologado | `7a58981` | `auditorias_filtro_rascunho_regression_test` | Aprovado | — |
| 07 Edição de filiais | Homologado | `30895c3` | `clientes_editar_filial_regression_test` + e2e (com filial → editar aponta a filial; sem filial → matriz; matriz inalterada) | Aprovado | — |
| 08 Atividades do próximo mês | Homologado | `2ba1c83` | `cronograma_relatorio_proximo_mes_test` + e2e (tela em ordem 1,2,10; PDF; XLSX abre e traz as linhas; outra empresa bloqueada) | Aprovado | — |
| 09 Pré-cadastro de manuais | Homologado | `43273a3` | `manuais_pre_cadastro_test` + e2e do fluxo completo (cria sem arquivo → selo → download 404 p/ gestor, outra empresa e cliente → anexa+publica → status/`publicado_em` → download 200) | Aprovado | — |
| 10 Links revogados ocultos | Homologado | `9df3d20` | `manuais_links_revogados_ocultos_regression_test` | Aprovado | — |
| 11 Filiais desconhecidas | **Pendente** | — | Consulta somente leitura preparada e validada (sintaxe e ausência de escrita) em `docs/item-11-consulta-filiais-somente-leitura.sql` | Não diagnosticado | Falta acesso/dump atual de produção; não bloqueia os demais |
| 12 Manuais matriz ↔ filiais | Homologado | `cb46a50` | `manuais_compartilhados_filial_regression_test` | Aprovado | — |
| 13 Menu sem Colaboradores | Homologado | `e85dd12`, `73a9be2` | `menu_colaboradores_removido_regression_test`, `menu_lateral_normalizacao_regression_test` | Aprovado | — |
| 14 Dashboard de Treinamentos | Homologado | `07ffc11` | `treinamentos_dashboard_listas_gestao_test` + e2e (listas exibidas; 4 XLSX válidos; lista inválida 404; sem login 302) | Aprovado | Ver desempenho abaixo |
| 15 Contraste em dispositivos móveis | Homologado | `1ae1ff5` | `contraste_tema_regression_test` + medição em Chrome emulando 390×844, touch, tema escuro: Agenda 170 textos / 0 violações; Kanban 23 textos / 0 violações. Evidência: `docs/evidencias/p4-kanban-mobile-escuro.png` | Aprovado | — |

Observação de escopo: o perfil `cliente` não tem o módulo Biblioteca (acesso a manuais só via portal por link); por isso a visibilidade para clientes é coberta no nível do modelo (`manuais_pre_cadastro_test`, `manuais_portal_scope_smoke`), e no HTTP foram validados gestor, cliente_admin de outra empresa e perfil `cliente` (bloqueados).

## Achados não introduzidos pelo ciclo (preexistentes)

- **[RESOLVIDO na P5.1, `e4b6b94`] Desempenho com muitos clientes:** com a base local (526 clientes), `manuais/create` (instituto) estoura 120 s e `treinamentos/dashboard` leva ~70 s. Causa: laços N+1 por cliente (`DepartamentoModel::allByCliente` executa DDL/`INSERT IGNORE … SELECT` a cada chamada; `TreinamentosController::setorOptions` ~66 s). Código não alterado no ciclo. Medir o tamanho da base de produção antes do deploy; se for comparável, tratar como pendência de desempenho (fora do escopo aprovado).
- **[PREPARADO na P5.1, `f694439`; revogação pendente] Segredo versionado:** `webhook.php` contém o token do webhook em texto no repositório. Recomenda-se rotacioná-lo e movê-lo para variável de ambiente (não alterado aqui; fora do escopo).
- **Deploy executa `git reset --hard` + `git clean -fd` + migrations automáticas** (webhook e `docker-entrypoint.sh`): um push para `origin/main` aciona migrations em produção. Por isso nada foi enviado.

## Fase P5.2 — Publicação controlada em produção

- **Commit publicado:** `6794f052349210a8eb0e871e4c73a3da33c69f24` (merge `--ff-only` de `718da73`), em 2026-12-09 13:24:08 UTC (09:24 em Campo Grande).
- **Migrations:** 8 aplicadas e verificadas ANTES do código; produção com 96 registradas, 0 pendentes, 0 divergências de checksum.
- **Backup:** `/home/donaconsultorias/backups/p52_20261209T124216Z_718da73` (dump completo, aplicação, não rastreados, 13 logos, configuração, SHA256SUMS, RECUPERACAO.txt) + complemento pré-merge (dump e arquivos novos de `storage/`).
- **Testes:** suíte local 212/212. A CI do GitHub não executou: o workflow "EasyPanel Deploy" está desativado manualmente no repositório (nenhum deploy automático possível).
- **Produção (FPM 8.5.13):** home e login 200; CSS/JS 200; sem erros 5xx e sem novas entradas no log de erros do PHP; Dompdf e XLSX validados; lote de catálogo (63 dep., 167 setores, 536 funções, 17 clientes) em 0,019 s; 13 logos preservados.
- **Item 11:** Congonhas e Monlevade corretos; "Filial nova 1/2" aguardam confirmação do cliente (sem alteração de dados).
- **Limitações:** testes autenticados (Manuais, Treinamentos, Indicadores, rodapé logado) não executados — sem credencial autorizada e sem criar registros na base real.
