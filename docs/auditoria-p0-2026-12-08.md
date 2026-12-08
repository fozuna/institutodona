# Auditoria técnica P0 — Dona VIVA+ Digital (ciclo de 08/12/2026)

> Fase P0: **somente leitura**. Nenhum código, banco, migration, deploy ou webhook foi tocado.
> Classificações marcadas **(provisória)** dependem de dados de produção ou de decisão do responsável pelo produto.

## 1. Estado atual do repositório e da aplicação

| Item | Situação verificada |
|---|---|
| Branch / HEAD | `main` em `718da73…` (igual a `origin/main`, 0 commits de diferença) — confirma a última publicação conhecida |
| Árvore de trabalho | Limpa quanto ao código. Untracked: `.serena/`, `docs/10 - Identidade Visual…pdf`, `tests/institutodona.sql`, `tests/institutodona-treinamentocolaboradores.sql` |
| Arquivos de migration | 234 arquivos (apply/rollback/verify), última: `20261104203000_pessoas_menu_desempenho_medio` |
| Histórico de migrations em produção (88) | **Não verificado** — não há acesso a produção nesta fase. Tratar como premissa não confirmada |
| Documento `LISTA DE CORREÇÕES - ATUALIZADA - 05-11-26.docx` | **Não está no repositório nem na máquina.** Esta auditoria usou apenas a descrição dos 15 itens do prompt P0. Recomenda-se conferir o texto literal do cliente antes da aprovação |
| Dados reais (Dinex, Congonhas, Monlevade) | Não existem no dump local de testes; itens 07 e 11 só têm diagnóstico por código |

**Alerta de segurança:** os dois `.sql` em `tests/` são dumps não rastreados. Não commitar; considerar `.gitignore` (mesma lição do incidente de dump em `public/`).

## 2–5. Matriz dos 15 apontamentos

| # | Apontamento | Classif. final | Causa raiz / achado | Arquivos principais |
|---|---|---|---|---|
| 01 | Clientes inativos nos filtros | **Correção** (regra já existe, aplicação parcial) | `ClienteModel::allActive()` existe (commit `2cce049`) e é usada só em Coaching, Indicadores (1 de 3 pontos), Processos, Reuniões, Tarefas. ~45 pontos ainda usam `all()` (Dashboard, Auditorias, Cronograma, Manuais, Pessoas, Plano de Ação, Treinamentos, Avaliações, Agenda etc.) | `app/models/ClienteModel.php:105,129`, controllers listados |
| 02 | Impressão de registros de gestão de pessoas | **Nova implementação** | Nenhuma rota de impressão em `pessoas/*` (feedback, gap, ação, PDI, necessidade, avaliação). Há infraestrutura reutilizável: `SimplePdfReport`, `PdfSupport` (Dompdf), `ReportBranding`, `AvaliacaoPdfService` | `PessoasGestaoController`, `PessoasPdiController`, `PessoasOperacionalController`, `PessoasVisaoController`, `app/core/SimplePdfReport.php` |
| 03 | Indicadores fracionários | **Correção + melhoria** (separáveis) | O tipo da unidade (`inteiro`) rejeita valores com casas decimais (`IndicadorModel.php:207,492`; `IndicadorEventoModel.php:297`). O `DecimalParser` já aceita `97.5` e `1.234,56`; a regressão de `bb77a9a` mexeu em metas/zero. Falta uma unidade explícita para fracionários e verificar o catálogo `unidades_medida` | `IndicadorModel`, `IndicadorEventoModel`, `UnidadeMedidaModel`, `DecimalParser`, `public_html/assets/js/app.js` |
| 04 | Ordenação do cronograma | **Correção (causa provisória)** | O commit `20abc5c` só ordenou por **texto natural** e usou a numeração do nome da atividade como **desempate**. A grade usa `topico` como chave primária de ordenação (`buildGridOrder`), depois `primeira_data`, depois atividade; a lista de ocorrências usa `data`. Logo, a sequência pretendida pelo cliente não é a chave primária e o teste só cobriu etapas na mesma data. Não existe campo de sequência | `CronogramaController.php:1423-1535`, `CronogramaOrdering.php`, `CronogramaEventoModel.php:228,575` |
| 05 | Alterar auditor responsável | **Melhoria** | Não há campo editável de auditor na edição. Ambiguidade: "auditor" pode ser `created_by`, ou os responsáveis (`auditoria_responsaveis`, colaboradores do cliente). `responsavel_id` está sempre NULL na criação | `AuditoriaModel.php:752-772`, `views/auditorias/edit.php`, `AuditoriasController::update` |
| 06 | Rascunho nos filtros | **Bug confirmado** | `Rascunho` é status persistido válido (ENUM, default) e aceito no model (`AuditoriaModel.php:544`), mas é **omitido** na lista de opções da view (`views/auditorias/index.php:58-61`) e na whitelist do controller (`AuditoriasController.php:1706`: `['Agendada','Em Auditoria','Realizada']`). Também falta "Em Auditoria" na view | `AuditoriasController.php:1706`, `views/auditorias/index.php:58` |
| 07 | Editar filial abre a matriz | **Bug confirmado** | Em `views/clientes/show.php:21` o botão Editar usa `$item['id']` (matriz). O id da filial selecionada já existe (`$clienteAlvoId` / `$selectedFilialId`) mas não é usado. Na listagem (`clientes/index.php:33`) o link está correto | `app/views/clientes/show.php:21`, `ClientesController::show` |
| 08 | Relatório de atividades do próximo mês | **Nova implementação** | Existem `cronogramas`/`cronograma_eventos` com `data`, `status`, `responsavel`, e `gridPdf` + `dashboard/resumo_mes` como base. Não há relatório por cliente e período futuro | `CronogramaController::gridPdf`, `DashboardController::resumoMes`, `dashboard/resumo_mes*.php` |
| 09 | Pré-cadastro de manuais | **Contratado e quitado — implementação incompleta** | Só existe o **schema** (migration `20260908150519`, commit `74ee8ea`). **Nenhum código usa `status` ou `publicado_em`**: `store()` exige arquivo (`ManuaisController.php:~370`), `create.php` exige arquivo (JS linha 281), `ManualModel` e Biblioteca não filtram por status, não há listagem de pendências nem ação de publicar | `ManuaisController`, `ManualModel`, `views/manuais/*`, `BibliotecaController` |
| 10 | Links revogados da Biblioteca | **Melhoria** | `views/manuais/index.php:~60-80` lista todos os tokens (ativos, revogados, expirados). `ManualPortalTokenModel` já lista todos. Ocultar na UI sem apagar registros | `views/manuais/index.php`, `ManualPortalTokenModel.php:115` |
| 11 | Filiais "desconhecidas" | **Diagnóstico (provisório)** | O filtro do Dashboard renderiza `nome_empresa` cru de `ClienteModel::all()` (`kanban.php:411`); **não há** rótulo "desconhecido" no código. Hipóteses a validar em produção: nomes vazios/duplicados, filial sem `matriz_id`, ou rótulo vindo de outro ponto (JS/PDF). Requer consulta somente leitura em produção | `dashboard/kanban.php:405-415`, `ClienteModel` |
| 12 | Compartilhamento matriz↔filiais | **Provisória (bug ou melhoria)** | Existe compartilhamento seletivo: `manual_filial_links`, `departamentos.compartilhar_todas_filiais`, `departamento_clientes`. Falta reproduzir o caso real; se o cliente espera herança automática, é **nova regra** (melhoria) | `ManualModel.php:92-176,291-324`, `DepartamentoModel` |
| 13 | Menu lateral de colaboradores | **Melhoria de interface** | Item "Colaboradores" em Cadastros (`layouts/main.php:234-235`), condicionado a `canAccessRoute('colaboradores/index')`. Confirmar com o cliente que é este item e não o atalho em Pessoas. Remover só o link; a rota e as permissões permanecem | `app/views/layouts/main.php:95,234` |
| 14 | Dashboard de Treinamentos | **Nova implementação + evolução** | Existe `TreinamentoModel::dashboard()`, `pendingAlerts*`, `eligibleColaboradoresForTraining`, `export_elegiveis`/`export_selecionados` e PDF. Faltam: pendentes em treinamentos futuros, histórico por colaborador, pendentes por colaborador, exportação XLSX dessas listas (`XlsxExport` disponível) | `TreinamentoModel.php`, `TreinamentosController`, `views/treinamentos/dashboard.php`, `treinamento_colaboradores`, `treinamento_participantes` |
| 15 | Contraste em dispositivos móveis | **Bug (causa provisória)** | Hipótese principal: `app.js:252-254` ativa `html.dark` automaticamente via `prefers-color-scheme` (celulares em modo escuro) com overrides mínimos em `theme.css` (`.dark .bg-white`, `.text-gray-500`, `.text-brand-black`), enquanto textos Tailwind (`text-gray-700` etc.) e o CSS do dashboard (`#fff`, `#0f172a`) são fixos. Não validado em dispositivo/emulação | `public_html/assets/js/app.js:250-262`, `theme.css`, `dashboard/kanban.php:186` |

## 6. Impactos no banco de dados

| Item | Impacto |
|---|---|
| 01, 04\*, 06, 07, 10, 13, 15 | Nenhum |
| 03 | Possível novo registro em `unidades_medida` (dado, não schema) |
| 05 | Provável tabela/colunas de histórico de troca de auditor (a definir) |
| 04\* | Só se o cliente optar por campo de sequência/ordem explícito |
| 02, 08, 14 | Nenhum esperado (leitura/relatório) |
| 09 | **Nenhum** — estruturas já regularizadas (não recriar migrations) |
| 11, 12 | Possível correção de dados de produção (exige aprovação e script revisado) |

## 7. Dependências

- 01 → 11 (diagnóstico de filiais usa o mesmo seletor); 07 independente.
- 02, 08, 14 compartilham a camada de exportação (`PdfSupport`, `XlsxExport`, `ReportBranding`): **construir uma vez** (estimativa não duplicada).
- 09 → 10 (Biblioteca precisa respeitar `status`); 12 impacta 09 (escopo por filial na publicação).
- 04 depende de decisão sobre a regra de sequência.
- 05 depende de decisão sobre o conceito de "auditor" e histórico.

## 8. Critérios de aceitação (resumo)

- **01**: filtros operacionais não listam clientes inativos; consultas históricas e registros antigos continuam acessíveis; teste por tela.
- **02**: botão Imprimir/PDF em cada módulo; respeita escopo de cliente e permissão; contém identificação do registro, cliente, data e responsável; layout padronizado.
- **03**: indicador com unidade fracionária aceita e exibe `97,5`; inteiros continuam rejeitando decimais; indicadores existentes inalterados.
- **04**: tela, grade e PDF seguem a sequência definida pelo cliente em casos reais; teste com séries de datas diferentes.
- **05**: usuário autorizado altera o auditor em rascunho/agendada; regra para finalizadas definida; histórico registrado.
- **06**: Rascunho (e Em Auditoria) aparecem no filtro e retornam os registros corretos.
- **07**: Editar a partir da filial abre os dados da filial; salvar não altera a matriz.
- **08**: relatório por cliente e período (padrão: próximo mês), PDF/XLSX, ordenado, sem vazamento entre clientes.
- **09**: criar manual sem arquivo (pré-cadastro); listar pendências; anexar e publicar preenchendo `publicado_em`; Biblioteca/portal só mostram `publicado`; testes.
- **10**: links revogados/expirados ocultos por padrão; revogação continua efetiva; nenhum registro excluído.
- **11**: relatório de diagnóstico entregue; nenhum dado alterado sem aprovação.
- **12**: regra documentada e testada; sem ampliar acesso indevido.
- **13**: link removido do menu; rota e permissões intactas.
- **14**: quatro listas funcionando com filtros e exportação XLSX; totais batem com o dashboard existente.
- **15**: contraste mínimo WCAG AA em telas móveis (claro e escuro); identidade visual preservada.

## 9. Estimativas (horas **estimadas**, não medidas)

| Grupo | Itens | Horas |
|---|---|---|
| Correções de bugs | 04 (6), 06 (2), 07 (2), 15 (6), 12 (4, provisória) | **20** |
| Melhorias solicitadas | 01 (6), 03 (6), 05 (8), 10 (3), 11 (3), 13 (1) | **27** |
| Novas implementações | 02 (20), 08 (14), 14 (18) | **52** |
| **Subtotal cobrável deste ciclo** | | **99** |
| Pré-cadastro de manuais (quitado, **não cobrar**) | 09 | 24 (restante, sob revisão) |
| Testes de regressão integrados e publicação | todos (uma vez) | 8 |

Observações: a estimativa de 02/08/14 foi mantida do prompt; a camada de exportação compartilhada não foi contada novamente. O item 09 pode cair para ~18 h se o fluxo de publicação reutilizar o `update()` atual.

## 10. Ordem recomendada

1. **Rápidos e isolados:** 07, 06, 13.
2. **Consistência de filtros:** 01 → 11 (diagnóstico).
3. **Bugs com decisão:** 04, 15, 12.
4. **Melhorias:** 10, 03, 05.
5. **Contratado/quitado:** 09 (antes de 10, para a Biblioteca já respeitar `status`).
6. **Novas implementações:** 14, 08, 02 (infra de exportação compartilhada).
7. **Testes integrados e publicação.**

## 11. Cronograma (sugestão, sem datas contratuais)

| Bloco | Conteúdo | Horas |
|---|---|---|
| Sprint 1 | 07, 06, 13, 01, 11 | ~14 |
| Sprint 2 | 04, 15, 12, 10, 03 | ~23 |
| Sprint 3 | 09 (quitado) + 05 | 24 + 8 |
| Sprint 4 | 14, 08 | 32 |
| Sprint 5 | 02 + testes/publicação | 28 |

## 12. Decisões do responsável pelo produto

1. **04:** qual é a sequência esperada (ordem de cadastro, numeração no nome, campo explícito)? Enviar um cronograma real com o problema.
2. **05:** "auditor" = quem criou, responsável da auditoria ou responsáveis por pergunta? Pode trocar em auditorias finalizadas?
3. **01:** quais telas são consulta histórica (manter inativos) e quais são operacionais?
4. **03:** nome/símbolo da nova unidade fracionária e quantas casas decimais.
5. **12:** o cliente espera herança automática matriz→filiais (nova regra) ou o seletivo atual com correção?
6. **13:** confirmar qual item de navegação deve sair.
7. **11:** autorizar consulta **somente leitura** em produção para o diagnóstico.
8. **09:** confirmar que as 24 h restantes seguem como contratado/quitado.
9. **02/08/14:** formato de saída (PDF, XLSX ou ambos) e quem pode imprimir.
10. Fornecer o `.docx` original ou confirmar que o texto do prompt é fiel.

## Limitações desta auditoria

Não houve acesso ao banco de produção, aos dados do cliente nem a dispositivos móveis; suíte de testes **não foi executada** (MySQL local pode estar parado). Itens 04, 11, 12 e 15 têm causa raiz **provisória**.
