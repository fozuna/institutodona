# Painel de entregas — ciclo de 08/12/2026

Estado: **implementado e testado no ambiente local**. Nada foi publicado em produção, nenhuma migration foi aplicada em produção, nenhum dado real foi alterado.

## Resumo

| Prioridade | Itens | Situação |
|---|---|---|
| P1 — Correções | 01, 03, 04, 06, 07, 11, 12, 15 | 01, 03, 04, 06, 07, 12, 15 implementados; **11 sem alteração** (diagnóstico impossível sem acesso/dados de produção) |
| P2 — Melhorias | 05, 10, 13 | 3 de 3 implementados |
| P3 — Novos | P3.1 (item 02), P3.2 (item 08), P3.3 (item 09), P3.4 (item 14) | 4 de 4 implementados |

## Entregas por item

| Item | Entrega | Onde ver | Commit |
|---|---|---|---|
| 01 | Clientes inativos fora dos seletores operacionais | Todos os filtros/seletores de cliente dos módulos operacionais | `de8d0f5` |
| 02 | Imprimir / baixar PDF dos registros de Pessoas | Botões "Imprimir" e "Baixar PDF" em GAP, Feedback, Ação de Melhoria, PDI, Resultado da Avaliação e lista de Necessidades; rota `pessoas/imprimir` | `4026d4c` |
| 03 | Unidade "Número fracionário" em Indicadores | Formulário de Indicadores | `d12991b` |
| 04 | Sequência natural das atividades (1, 2, … 10) | Cronograma (grade anual e tela do cronograma) | `1d2af60` |
| 05 | Alterar auditor responsável | Edição de auditoria não finalizada | `7807bd8` |
| 06 | Filtros Rascunho e Em Auditoria | Listagem de Auditorias | `7a58981` |
| 07 | Botão Editar do perfil usa a filial selecionada | Perfil do cliente / filiais | `30895c3` |
| 08 | Relatório de atividades do próximo mês | Cronograma → "Atividades do próximo mês" (tela, PDF, XLSX) | `2ba1c83` |
| 09 | Pré-cadastro de manuais | Biblioteca → Novo → "Registrar como pré-cadastro"; filtro "Situação"; editar → "Publicar ao salvar" | `43273a3` |
| 10 | Links revogados/expirados ocultos | Listagem da Biblioteca | `9df3d20` |
| 11 | **Sem alteração** | — | — |
| 12 | Download de manual compartilhado da matriz pela filial | Biblioteca da filial | `cb46a50` |
| 13 | "Colaboradores" removido do submenu Cadastros | Menu lateral (rota e permissões mantidas) | `e85dd12`, `73a9be2` |
| 14 | Listas de gestão + XLSX no Dashboard de Treinamentos | Treinamentos → Dashboard (3 novas listas + exportação de 4) | `07ffc11` |
| 15 | Contraste nos temas claro/escuro | Agenda, Kanban e componentes com tokens de tema | `1ae1ff5` |

## Pontos que dependem de decisão ou acesso (não bloqueiam o que foi entregue)

- **Item 11:** precisa de leitura da base de produção (ou dump atualizado com Congonhas/Monlevade) para localizar o rótulo "desconhecido".
- **Itens 02, 08, 14:** foram entregues em tela + PDF (02, 08) e XLSX (08, 14). Se o cliente quiser outro formato (ex.: PDF também no item 14), é incremento pequeno.
- **Publicação:** exige autorização explícita; nenhuma migration precisa de DDL novo neste ciclo (todas as migrations novas são `no_schema_change`).
- **Ambiente local:** a extensão `zip` do PHP não está habilitada por padrão nesta máquina; os testes de XLSX rodam com `php -d extension=zip` e são pulados sem ela. Em produção a exportação XLSX já depende dessa extensão (como o export de Planos de Ação existente).
