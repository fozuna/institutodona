# Controle de esforço — ciclo iniciado em 08/12/2026

**Regras de registro**

- Tempo **medido** e tempo **estimado** ficam em colunas separadas. Estimativa nunca é apresentada como hora trabalhada.
- Execução técnica automatizada (Claude Code) **não** é somada ao trabalho humano. A coluna "Janela automatizada" mostra apenas o horário dos commits (relógio da máquina de desenvolvimento) como evidência de execução, não como hora faturável.
- Tempo humano (validação, reuniões, homologação com o cliente): **não medido neste ciclo até agora** — a coluna fica "não medido" até alguém registrar.
- Todas as migrations foram aplicadas **apenas no banco local de desenvolvimento**. Nada foi publicado em produção.

| Item | Classificação | Data | Janela automatizada (commit) | Tempo humano medido | Tempo estimado (auditoria) | Atividades | Commit | Testes | Situação |
|---|---|---|---|---|---|---|---|---|---|
| P0 | Auditoria técnica (transversal) | 2026-12-08 | — (sem commit; docs) | não medido | — | Leitura de código, rotas, schema e Git; `docs/auditoria-p0-2026-12-08.md` | este commit de docs | nenhum (leitura) | Entregue |
| 01 | Correção | 2026-12-08 | 09:48 | não medido | 6 h | `allActive()` aplicado aos seletores operacionais | `de8d0f5` | `clientes_inativos_seletores_regression_test` | Implementado local |
| 02 | Nova implementação (P3.1) | 2026-12-08 | 10:29 | não medido | 20 h | Rota `pessoas/imprimir` (HTML/PDF) para GAP, Feedback, Ação, PDI, Necessidade e Avaliação | `4026d4c` | `pessoas_impressao_registros_test` | Implementado local |
| 03 | Correção + melhoria | 2026-12-08 | 09:50 | não medido | 6 h | Unidade de medida "Número fracionário" nos Indicadores | `d12991b` | `indicadores_unidade_fracionaria_test` | Implementado local |
| 04 | Correção | 2026-12-08 | 09:51 | não medido | 6 h | Sequência natural das atividades (grade e navegador) | `1d2af60` | `cronograma_sequencia_grade_padrao_test`, `cronograma_sequencia_atividades_test` | Implementado local |
| 05 | Melhoria | 2026-12-08 | 10:18 | não medido | 8 h | Alterar auditor responsável de auditorias não finalizadas | `7807bd8` | `auditorias_alterar_auditor_test` | Implementado local |
| 06 | Correção | 2026-12-08 | 09:45 | não medido | 2 h | Filtros de Auditorias com Rascunho e Em Auditoria | `7a58981` | `auditorias_filtro_rascunho_regression_test` | Implementado local |
| 07 | Correção | 2026-12-08 | 09:45 | não medido | 2 h | Botão Editar do perfil usa a filial selecionada | `30895c3` | `clientes_editar_filial_regression_test` | Implementado local |
| 08 | Nova implementação (P3.2) | 2026-12-08 | 10:31 | não medido | 14 h | Relatório de atividades do próximo mês (tela, PDF, XLSX) por cliente | `2ba1c83` | `cronograma_relatorio_proximo_mes_test` | Implementado local |
| 09 | Contratado/quitado (P3.3) | 2026-12-08 | 10:22 | não medido | 24 h (restante) | Pré-cadastro de manuais, anexo e publicação posteriores | `43273a3` | `manuais_pre_cadastro_test` | Implementado local |
| 10 | Melhoria | 2026-12-08 | 10:15 | não medido | 3 h | Oculta links revogados/expirados da Biblioteca | `9df3d20` | `manuais_links_revogados_ocultos_regression_test` | Implementado local |
| 11 | Diagnóstico | 2026-12-08 | — | não medido | 3 h | Sem acesso de leitura à produção; cópia local sem Congonhas/Monlevade e sem rótulo "desconhecido" no código | nenhum | n/a | **Sem alteração** — depende de dados/acesso de produção |
| 12 | Correção (provisória) | 2026-12-08 | 09:53 | não medido | 4 h | Download de manual da matriz compartilhado com a filial | `cb46a50` | `manuais_compartilhados_filial_regression_test` | Implementado local |
| 13 | Melhoria | 2026-12-08 | 10:14–10:15 | não medido | 1 h | Remove "Colaboradores" do submenu Cadastros (rota e permissões mantidas) | `e85dd12`, `73a9be2` | `menu_colaboradores_removido_regression_test`, `menu_lateral_normalizacao_regression_test` | Implementado local |
| 14 | Nova implementação (P3.4) | 2026-12-08 | 10:33 | não medido | 18 h | Listas de gestão do Dashboard de Treinamentos + XLSX | `07ffc11` | `treinamentos_dashboard_listas_gestao_test` | Implementado local |
| 15 | Correção | 2026-12-08 | 10:13 | não medido | 6 h | Contraste/legibilidade nos temas claro e escuro | `1ae1ff5` | `contraste_tema_regression_test` | Implementado local |
| Testes/publicação | Transversal | — | — | não medido | 8 h | Publicação em produção **não realizada** (fora do escopo autorizado) | — | — | Pendente de autorização |

**Observação sobre a regressão do item 13:** o commit `e85dd12` foi feito enquanto `menu_lateral_normalizacao_regression_test` falhava (a cadeia de comandos do shell não interrompeu). O teste foi corrigido em `73a9be2`, logo em seguida. Registrado aqui por transparência.

## Fase P4 — validação final (08/12/2026)

| Atividade | Janela automatizada | Tempo humano medido | Estimativa | Resultado |
|---|---|---|---|---|
| Diagnóstico e correção das 2 falhas de exportação (baseline `718da73` em worktree isolado) | commit `7cbda12` | não medido | — | Falhas preexistentes/ambientais; corrigidas sem alterar assertions |
| Suíte completa com ZIP e sem ZIP | — | não medido | — | 0 falhas nos dois modos |
| Bateria e2e HTTP autenticada (49 verificações) + evidência mobile | — | não medido | — | 0 falhas |
| Consulta SQL somente leitura do item 11 | — | não medido | — | Preparada e validada localmente |
| Homologação técnica dos 15 itens e preparação de publicação | — | não medido | — | Ver painel de entregas |

Tempo humano (validação, homologação com o cliente, publicação) segue **não medido**; nenhuma hora estimada foi convertida em hora trabalhada.
