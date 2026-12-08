-- Banco: institutodona
-- Criação das tabelas essenciais com chaves e relacionamentos

CREATE TABLE IF NOT EXISTS clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome_empresa VARCHAR(255) NOT NULL,
  CNPJ VARCHAR(18) NOT NULL,
  contato VARCHAR(255),
  logo_path VARCHAR(255) NULL,
  dominio_publico VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS faturamento_faixas (
  id INT PRIMARY KEY,
  descricao VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO faturamento_faixas (id, descricao) VALUES
  (1, 'Até R$ 100.000,00'),
  (2, 'De R$ 100.001,00 a R$ 250.000,00'),
  (3, 'De R$ 250.001,00 a R$ 500.000,00'),
  (4, 'De R$ 500.001,00 a R$ 750.000,00'),
  (5, 'De R$ 750.001,00 a R$ 1.000.000,00'),
  (6, 'Acima de R$ 1.000.000,00')
ON DUPLICATE KEY UPDATE descricao = VALUES(descricao);

CREATE TABLE IF NOT EXISTS pilares (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS metodologias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_pilar INT NOT NULL,
  item_pilar VARCHAR(255) NOT NULL,
  CONSTRAINT fk_met_pilar FOREIGN KEY (id_pilar) REFERENCES pilares(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS aplicacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_cliente INT NOT NULL,
  id_metodologia INT NOT NULL,
  status ENUM('Planejado','Em Andamento','Concluído','Pendente') NOT NULL DEFAULT 'Planejado',
  consultor_id INT NULL,
  data_prevista DATE NULL,
  data_conclusao DATE NULL,
  CONSTRAINT fk_apl_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_apl_metodologia FOREIGN KEY (id_metodologia) REFERENCES metodologias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(180) NOT NULL UNIQUE,
  senha_hash VARCHAR(255) NOT NULL,
  tipo_acesso ENUM('instituto','cliente','cliente_admin','reader','consultor') NOT NULL DEFAULT 'cliente',
  id_cliente INT NULL,
  platform_access ENUM('WEB','PWA','WEB_PWA') NOT NULL DEFAULT 'WEB_PWA',
  CONSTRAINT fk_usr_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cronogramas e eventos (agenda mensal por cliente)
CREATE TABLE IF NOT EXISTS cronogramas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_cliente INT NOT NULL,
  nome VARCHAR(255) NULL,
  ano INT NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  INDEX idx_cronogramas_cliente_ano_ativo (id_cliente, ano, ativo),
  CONSTRAINT fk_crono_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cronograma_eventos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_cronograma INT NOT NULL,
  evento_pai_id INT NULL,
  data DATE NOT NULL,
  periodicidade VARCHAR(20) NOT NULL DEFAULT 'unico',
  topico VARCHAR(120) NOT NULL,
  unidade VARCHAR(120) NULL,
  atividade VARCHAR(255) NOT NULL,
  responsavel VARCHAR(255) NULL,
  modelo ENUM('Online','Presencial') NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Planejado',
  INDEX idx_crono_eventos_pai (evento_pai_id),
  INDEX idx_crono_eventos_data (id_cronograma, data),
  CONSTRAINT fk_crono_ev_crono FOREIGN KEY (id_cronograma) REFERENCES cronogramas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Estrutura organizacional
CREATE TABLE IF NOT EXISTS departamentos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(180) NOT NULL,
  cliente_id INT NOT NULL,
  compartilhar_todas_filiais TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY dep_unique (cliente_id, nome),
  CONSTRAINT fk_dep_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS departamento_clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  departamento_id INT NOT NULL,
  cliente_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_departamento_cliente (departamento_id, cliente_id),
  KEY idx_departamento_clientes_cliente (cliente_id),
  CONSTRAINT fk_departamento_clientes_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_departamento_clientes_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS manuais (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  departamento_id INT NOT NULL,
  nome VARCHAR(255) NOT NULL,
  descricao VARCHAR(500) NULL,
  arquivo VARCHAR(255) NULL,
  tipo_arquivo VARCHAR(10) NULL,
  tamanho INT UNSIGNED NOT NULL DEFAULT 0,
  usuario_id INT NULL,
  -- Item 04 (Pré-cadastro de Manuais), Sprint 01: status e' a fonte de
  -- verdade do ciclo de vida pre_cadastro -> publicado; arquivo/tipo_arquivo
  -- ficaram nullable porque um pre-cadastro ainda nao tem documento.
  -- tamanho permanece NOT NULL DEFAULT 0 (nao ha upload real com tamanho 0).
  status VARCHAR(20) NOT NULL DEFAULT 'publicado',
  publicado_em DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_manuais_empresa (empresa_id),
  INDEX idx_manuais_departamento (departamento_id),
  INDEX idx_manuais_nome (nome),
  INDEX idx_manuais_status (status),
  CONSTRAINT fk_manuais_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_manuais_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS manual_portal_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  expira_em DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_manual_portal_empresa (empresa_id),
  CONSTRAINT fk_manual_portal_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS setores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(180) NOT NULL,
  departamento_id INT NOT NULL,
  UNIQUE KEY setor_unique (departamento_id, nome),
  CONSTRAINT fk_setor_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS funcoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(180) NOT NULL,
  setor_id INT NOT NULL,
  UNIQUE KEY func_unique (setor_id, nome),
  CONSTRAINT fk_func_setor FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS colaboradores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(180) NOT NULL,
  email VARCHAR(180) NULL,
  funcao_id INT NOT NULL,
  lider ENUM('não','sim') NOT NULL DEFAULT 'não',
  cliente_id INT NULL,
  CONSTRAINT fk_colab_func FOREIGN KEY (funcao_id) REFERENCES funcoes(id) ON DELETE RESTRICT,
  CONSTRAINT fk_colab_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamentos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(180) NOT NULL,
  objetivo TEXT NULL,
  publico VARCHAR(180) NULL,
  carga_horaria DECIMAL(10,2) NULL,
  cliente_id INT NULL,
  departamento_id INT NOT NULL,
  periodicidade VARCHAR(40) NULL,
  fornecedor VARCHAR(180) NULL,
  encerrado_em DATETIME NULL,
  encerrado_por INT NULL,
  encerramento_justificativa VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_treinamentos_cliente (cliente_id),
  INDEX idx_treinamentos_departamento (departamento_id),
  INDEX idx_treinamentos_encerrado_em (encerrado_em),
  CONSTRAINT fk_treinamentos_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamentos_departamento FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamento_setores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  treinamento_id INT NOT NULL,
  setor_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_treinamento_setor (treinamento_id, setor_id),
  INDEX idx_treinamento_setores_setor (setor_id),
  CONSTRAINT fk_treinamento_setores_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamento_setores_setor FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamento_funcoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  treinamento_id INT NOT NULL,
  funcao_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_treinamento_funcao (treinamento_id, funcao_id),
  INDEX idx_treinamento_funcoes_funcao (funcao_id),
  CONSTRAINT fk_treinamento_funcoes_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamento_funcoes_funcao FOREIGN KEY (funcao_id) REFERENCES funcoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamento_colaboradores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  treinamento_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  status ENUM('pendente','concluido') NOT NULL DEFAULT 'pendente',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_treinamento_colaborador (treinamento_id, colaborador_id),
  INDEX idx_treinamento_colaboradores_colaborador (colaborador_id),
  INDEX idx_treinamento_colaboradores_status (status),
  CONSTRAINT fk_treinamento_colaboradores_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamento_colaboradores_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamentos_agenda (
  id INT AUTO_INCREMENT PRIMARY KEY,
  treinamento_id INT NOT NULL,
  data DATETIME NOT NULL,
  unidade_id INT NOT NULL,
  responsavel_id INT NULL,
  instrutor VARCHAR(180) NULL,
  local VARCHAR(180) NULL,
  observacoes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_treinamentos_agenda_data (data),
  INDEX idx_treinamentos_agenda_unidade (unidade_id),
  CONSTRAINT fk_treinamentos_agenda_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamentos_agenda_unidade FOREIGN KEY (unidade_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treinamento_participantes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  agenda_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  presenca TINYINT(1) NOT NULL DEFAULT 0,
  certificado_emitido TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_treinamento_participante (agenda_id, colaborador_id),
  INDEX idx_treinamento_participantes_colaborador (colaborador_id),
  CONSTRAINT fk_treinamento_participantes_agenda FOREIGN KEY (agenda_id) REFERENCES treinamentos_agenda(id) ON DELETE CASCADE,
  CONSTRAINT fk_treinamento_participantes_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabela de consultores (perfil e vínculo opcional com usuário)
CREATE TABLE IF NOT EXISTS consultores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(180) NOT NULL UNIQUE,
  telefone VARCHAR(30) NULL,
  especialidade VARCHAR(255) NULL,
  senioridade ENUM('Junior','Pleno','Senior') NULL,
  cidade VARCHAR(120) NULL,
  estado CHAR(2) NULL,
  observacoes TEXT NULL,
  usuario_id INT NULL,
  CONSTRAINT fk_cons_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Avaliações
CREATE TABLE IF NOT EXISTS avaliacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NULL,
  empresa_nome VARCHAR(255) NULL,
  nome VARCHAR(150) NOT NULL DEFAULT '',
  whatsapp VARCHAR(20) NOT NULL DEFAULT '',
  email VARCHAR(180) NOT NULL DEFAULT '',
  numero_funcionarios INT UNSIGNED NOT NULL DEFAULT 0,
  numero_lideres INT UNSIGNED NOT NULL DEFAULT 0,
  faturamento_medio_anual BIGINT UNSIGNED NOT NULL DEFAULT 0,
  faturamento_faixa_id INT NULL,
  tomador_decisao TINYINT(1) NOT NULL DEFAULT 0,
  origem_cadastro VARCHAR(30) NOT NULL DEFAULT 'cliente_existente',
  created_by_user_id INT NULL,
  cliente_associado_em DATETIME NULL,
  contato VARCHAR(255) NULL,
  respostas_json TEXT NULL,
  nota_financeiro TINYINT NOT NULL DEFAULT 0,
  nota_mercado TINYINT NOT NULL DEFAULT 0,
  nota_pessoas TINYINT NOT NULL DEFAULT 0,
  nota_processo TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_av_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS avaliacoes_publicas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  avaliacao_id INT NULL,
  token CHAR(36) NOT NULL UNIQUE,
  slug VARCHAR(120) NULL UNIQUE,
  created_by_user_id INT NULL,
  nome VARCHAR(150) NULL,
  empresa VARCHAR(255) NULL,
  whatsapp VARCHAR(20) NULL,
  email VARCHAR(180) NULL,
  numero_funcionarios INT UNSIGNED NULL,
  numero_lideres INT UNSIGNED NULL,
  faturamento_anual BIGINT UNSIGNED NULL,
  tomador_decisao TINYINT(1) NULL,
  respostas_json TEXT NULL,
  nota_financeiro TINYINT NOT NULL DEFAULT 0,
  nota_mercado TINYINT NOT NULL DEFAULT 0,
  nota_pessoas TINYINT NOT NULL DEFAULT 0,
  nota_processo TINYINT NOT NULL DEFAULT 0,
  realidade_financeiro TINYINT NULL,
  realidade_mercado TINYINT NULL,
  realidade_pessoas TINYINT NULL,
  realidade_processo TINYINT NULL,
  status ENUM('pendente','iniciada','concluida') NOT NULL DEFAULT 'pendente',
  expiracao DATETIME NULL,
  data_criacao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  data_conclusao DATETIME NULL,
  UNIQUE KEY uq_avaliacao_publica_avaliacao (avaliacao_id),
  CONSTRAINT fk_avaliacoes_publicas_avaliacao FOREIGN KEY (avaliacao_id) REFERENCES avaliacoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Alterações para bases já existentes
ALTER TABLE aplicacoes
  ADD COLUMN IF NOT EXISTS consultor_id INT NULL,
  ADD COLUMN IF NOT EXISTS data_prevista DATE NULL,
  ADD COLUMN IF NOT EXISTS data_conclusao DATE NULL;

ALTER TABLE usuarios MODIFY COLUMN tipo_acesso ENUM('instituto','cliente','cliente_admin','reader','consultor') NOT NULL DEFAULT 'cliente';

ALTER TABLE consultores
  ADD COLUMN IF NOT EXISTS telefone VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS especialidade VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS senioridade ENUM('Junior','Pleno','Senior') NULL,
  ADD COLUMN IF NOT EXISTS cidade VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS estado CHAR(2) NULL,
  ADD COLUMN IF NOT EXISTS observacoes TEXT NULL;

-- Campos adicionais
ALTER TABLE clientes
  ADD COLUMN IF NOT EXISTS is_matriz TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS matriz_id INT NULL;

ALTER TABLE metodologias
  ADD COLUMN IF NOT EXISTS tipo VARCHAR(20) NOT NULL DEFAULT 'tarefa',
  ADD COLUMN IF NOT EXISTS arquivo_path VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS observacoes TEXT NULL,
  ADD COLUMN IF NOT EXISTS cliente_id INT NULL;

ALTER TABLE aplicacoes
  ADD COLUMN IF NOT EXISTS funcao_id INT NULL;
CREATE TABLE IF NOT EXISTS aplicacao_funcoes (
  aplicacao_id INT NOT NULL,
  funcao_id INT NOT NULL,
  PRIMARY KEY (aplicacao_id, funcao_id),
  CONSTRAINT fk_apf_apl FOREIGN KEY (aplicacao_id) REFERENCES aplicacoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_apf_func FOREIGN KEY (funcao_id) REFERENCES funcoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS aplicacao_colaboradores (
  aplicacao_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  PRIMARY KEY (aplicacao_id, colaborador_id),
  CONSTRAINT fk_apc_apl FOREIGN KEY (aplicacao_id) REFERENCES aplicacoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_apc_col FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE colaboradores
  ADD COLUMN IF NOT EXISTS lider ENUM('não','sim') NOT NULL DEFAULT 'não' AFTER funcao_id;

-- Pilares básicos
INSERT INTO pilares (nome) VALUES
  ('Processos'), ('Gestão'), ('Pessoas'), ('Trilha Capacitação')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);
ALTER TABLE clientes
  ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) NULL;

-- PDCA core
CREATE TABLE IF NOT EXISTS pdca_tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_cliente INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao TEXT NULL,
  meta_valor DECIMAL(12,2) NULL,
  meta_unidade VARCHAR(32) NULL,
  prazo DATE NULL,
  responsavel VARCHAR(120) NULL,
  fase ENUM('PLAN','DO','CHECK','ACT') NOT NULL DEFAULT 'PLAN',
  status ENUM('Planejado','Em Andamento','Concluído','Pendente') NOT NULL DEFAULT 'Planejado',
  progresso TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pdca_task_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pdca_metrics (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  nome VARCHAR(120) NOT NULL,
  planejado DECIMAL(12,2) NULL,
  realizado DECIMAL(12,2) NULL,
  unidade VARCHAR(32) NULL,
  CONSTRAINT fk_pdca_metric_task FOREIGN KEY (task_id) REFERENCES pdca_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pdca_checks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  gap DECIMAL(12,2) NULL,
  analise TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pdca_check_task FOREIGN KEY (task_id) REFERENCES pdca_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pdca_actions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  owner VARCHAR(120) NULL,
  due_date DATE NULL,
  status ENUM('Planejado','Em Execução','Concluído') NOT NULL DEFAULT 'Planejado',
  CONSTRAINT fk_pdca_action_task FOREIGN KEY (task_id) REFERENCES pdca_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditorias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  setor_id INT NOT NULL,
  responsavel_id INT NULL,
  data_auditoria DATE NOT NULL,
  nome_auditoria VARCHAR(180) NOT NULL DEFAULT '',
  pergunta VARCHAR(500) NOT NULL,
  objetivo TEXT NOT NULL,
  referencia_esperada VARCHAR(255) NOT NULL,
  status ENUM('Agendada','Em Auditoria','Realizada') NOT NULL DEFAULT 'Agendada',
  avaliacao TEXT NULL,
  obs TEXT NULL,
  realizada_at DATETIME NULL,
  created_by INT NULL,
  updated_by INT NULL,
  -- Item 05: auditor responsavel (usuarios.id); NULL = legado (ultimo usuario que atualizou/criou).
  auditor_id INT NULL,
  lock_version INT NOT NULL DEFAULT 1,
  deleted_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_auditorias_nome (nome_auditoria),
  INDEX idx_auditorias_auditor (auditor_id),
  CONSTRAINT fk_auditorias_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_auditorias_setor FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE RESTRICT,
  CONSTRAINT fk_auditorias_responsavel FOREIGN KEY (responsavel_id) REFERENCES colaboradores(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditoria_relatorios (
  id INT AUTO_INCREMENT PRIMARY KEY,
  auditoria_id INT NOT NULL,
  relatorio_ref VARCHAR(120) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_auditoria_relatorios_auditoria FOREIGN KEY (auditoria_id) REFERENCES auditorias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditoria_historico (
  id INT AUTO_INCREMENT PRIMARY KEY,
  auditoria_id INT NOT NULL,
  dados_anteriores JSON NOT NULL,
  usuario_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_aud_hist_auditoria (auditoria_id),
  CONSTRAINT fk_aud_hist_auditoria FOREIGN KEY (auditoria_id) REFERENCES auditorias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditoria_responsaveis (
  id INT AUTO_INCREMENT PRIMARY KEY,
  auditoria_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_auditoria_responsavel (auditoria_id, colaborador_id),
  INDEX idx_auditoria_responsaveis_auditoria (auditoria_id),
  INDEX idx_auditoria_responsaveis_colaborador (colaborador_id),
  CONSTRAINT fk_auditoria_responsaveis_auditoria FOREIGN KEY (auditoria_id) REFERENCES auditorias(id) ON DELETE CASCADE,
  CONSTRAINT fk_auditoria_responsaveis_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditoria_questao_responsaveis (
  id INT AUTO_INCREMENT PRIMARY KEY,
  questao_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_auditoria_questao_responsavel (questao_id, colaborador_id),
  INDEX idx_auditoria_questao_responsaveis_questao (questao_id),
  INDEX idx_auditoria_questao_responsaveis_colaborador (colaborador_id),
  CONSTRAINT fk_auditoria_questao_responsaveis_questao FOREIGN KEY (questao_id) REFERENCES auditoria_questoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_auditoria_questao_responsaveis_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pilar de Pessoas, Sprint 01: fundação funcional de Avaliações de
-- Desempenho. Reaproveita clientes/departamentos/setores/funcoes/
-- colaboradores/usuarios já existentes - nenhuma entidade duplicada.
CREATE TABLE IF NOT EXISTS pessoas_modelos_avaliacao (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  nome VARCHAR(180) NOT NULL,
  descricao VARCHAR(500) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_modelos_empresa (empresa_id),
  CONSTRAINT fk_pessoas_modelos_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_modelos_grupos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  modelo_id INT NOT NULL,
  nome VARCHAR(180) NOT NULL,
  descricao VARCHAR(500) NULL,
  ordem INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_grupos_modelo (modelo_id),
  CONSTRAINT fk_pessoas_grupos_modelo FOREIGN KEY (modelo_id) REFERENCES pessoas_modelos_avaliacao(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_modelos_perguntas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grupo_id INT NOT NULL,
  pergunta VARCHAR(500) NOT NULL,
  orientacao VARCHAR(500) NULL,
  peso DECIMAL(5,2) NOT NULL DEFAULT 1.00,
  ordem INT NOT NULL DEFAULT 0,
  obrigatoria TINYINT(1) NOT NULL DEFAULT 1,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_perguntas_grupo (grupo_id),
  CONSTRAINT fk_pessoas_perguntas_grupo FOREIGN KEY (grupo_id) REFERENCES pessoas_modelos_grupos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_ciclos_avaliacao (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  modelo_id INT NOT NULL,
  nome VARCHAR(180) NOT NULL,
  descricao VARCHAR(500) NULL,
  data_inicio DATE NULL,
  data_fim DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_ciclos_empresa (empresa_id),
  INDEX idx_pessoas_ciclos_modelo (modelo_id),
  INDEX idx_pessoas_ciclos_status (status),
  CONSTRAINT fk_pessoas_ciclos_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_ciclos_modelo FOREIGN KEY (modelo_id) REFERENCES pessoas_modelos_avaliacao(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_ciclo_participantes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ciclo_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_ciclo_participante (ciclo_id, colaborador_id),
  INDEX idx_pessoas_participantes_colaborador (colaborador_id),
  CONSTRAINT fk_pessoas_participantes_ciclo FOREIGN KEY (ciclo_id) REFERENCES pessoas_ciclos_avaliacao(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_participantes_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_avaliacoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  ciclo_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  avaliador_usuario_id INT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  resultado DECIMAL(4,2) NULL,
  iniciado_em DATETIME NULL,
  finalizado_em DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_avaliacao_ciclo_colaborador (ciclo_id, colaborador_id),
  INDEX idx_pessoas_avaliacoes_empresa (empresa_id),
  INDEX idx_pessoas_avaliacoes_status (status),
  CONSTRAINT fk_pessoas_avaliacoes_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_avaliacoes_ciclo FOREIGN KEY (ciclo_id) REFERENCES pessoas_ciclos_avaliacao(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_avaliacoes_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_avaliacao_respostas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  avaliacao_id INT NOT NULL,
  pergunta_id INT NULL,
  grupo_nome_snapshot VARCHAR(180) NOT NULL,
  grupo_ordem_snapshot INT NOT NULL DEFAULT 0,
  pergunta_snapshot VARCHAR(500) NOT NULL,
  peso_snapshot DECIMAL(5,2) NOT NULL DEFAULT 1.00,
  obrigatoria_snapshot TINYINT(1) NOT NULL DEFAULT 1,
  ordem_snapshot INT NOT NULL DEFAULT 0,
  resposta TINYINT NULL,
  observacao VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_respostas_avaliacao (avaliacao_id),
  CONSTRAINT fk_pessoas_respostas_avaliacao FOREIGN KEY (avaliacao_id) REFERENCES pessoas_avaliacoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_respostas_pergunta FOREIGN KEY (pergunta_id) REFERENCES pessoas_modelos_perguntas(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pilar de Pessoas, Sprint 02: Resultado -> GAP -> Feedback -> Ação de
-- Melhoria.
CREATE TABLE IF NOT EXISTS pessoas_gaps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  avaliacao_id INT NULL,
  resposta_id INT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  origem VARCHAR(20) NOT NULL DEFAULT 'manual',
  prioridade VARCHAR(20) NOT NULL DEFAULT 'media',
  status VARCHAR(20) NOT NULL DEFAULT 'aberto',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  resolvido_em DATETIME NULL,
  UNIQUE KEY uq_pessoas_gap_resposta (resposta_id),
  INDEX idx_pessoas_gaps_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_gaps_status (status),
  INDEX idx_pessoas_gaps_avaliacao (avaliacao_id),
  CONSTRAINT fk_pessoas_gaps_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_gaps_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_gaps_avaliacao FOREIGN KEY (avaliacao_id) REFERENCES pessoas_avaliacoes(id) ON DELETE SET NULL,
  CONSTRAINT fk_pessoas_gaps_resposta FOREIGN KEY (resposta_id) REFERENCES pessoas_avaliacao_respostas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_feedbacks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  avaliacao_id INT NULL,
  gap_id INT NULL,
  tipo VARCHAR(20) NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao TEXT NOT NULL,
  situacao VARCHAR(1000) NULL,
  comportamento VARCHAR(1000) NULL,
  impacto VARCHAR(1000) NULL,
  orientacao VARCHAR(1000) NULL,
  proximo_passo VARCHAR(1000) NULL,
  data_feedback DATE NOT NULL,
  registrado_por INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_feedbacks_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_feedbacks_tipo (tipo),
  INDEX idx_pessoas_feedbacks_avaliacao (avaliacao_id),
  INDEX idx_pessoas_feedbacks_gap (gap_id),
  CONSTRAINT fk_pessoas_feedbacks_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_feedbacks_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_feedbacks_avaliacao FOREIGN KEY (avaliacao_id) REFERENCES pessoas_avaliacoes(id) ON DELETE SET NULL,
  CONSTRAINT fk_pessoas_feedbacks_gap FOREIGN KEY (gap_id) REFERENCES pessoas_gaps(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_acoes_melhoria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  gap_id INT NULL,
  avaliacao_id INT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  responsavel_usuario_id INT NULL,
  data_inicio DATE NULL,
  prazo DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  conclusao VARCHAR(2000) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluido_em DATETIME NULL,
  INDEX idx_pessoas_acoes_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_acoes_gap (gap_id),
  INDEX idx_pessoas_acoes_status (status),
  CONSTRAINT fk_pessoas_acoes_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acoes_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acoes_gap FOREIGN KEY (gap_id) REFERENCES pessoas_gaps(id) ON DELETE SET NULL,
  CONSTRAINT fk_pessoas_acoes_avaliacao FOREIGN KEY (avaliacao_id) REFERENCES pessoas_avaliacoes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pilar de Pessoas, Sprint 03: integração da Ação de Melhoria com Plano de
-- Ação (pdca_tasks) e Treinamentos (treinamentos), mais Necessidade de
-- Treinamento (conceito que não existia no módulo de Treinamentos).
-- Vínculos em tabelas EXPLÍCITAS (sem FK polimórfica): integridade
-- referencial real para cada destino. Nenhuma tabela das Sprints 01/02 nem
-- dos módulos de destino é alterada.

-- No máximo 1 Plano de Ação por Ação de Melhoria (UNIQUE em acao_melhoria_id);
-- UNIQUE em plano_task_id impede o mesmo Plano ser reivindicado por 2 Ações.
-- ON DELETE CASCADE em plano_task_id: excluir o Plano no módulo de Plano de
-- Ação continua funcionando (o vínculo some junto), sem bloquear aquele módulo.
CREATE TABLE IF NOT EXISTS pessoas_acao_planos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  acao_melhoria_id INT NOT NULL,
  plano_task_id INT NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_acao_plano_acao (acao_melhoria_id),
  UNIQUE KEY uq_pessoas_acao_plano_task (plano_task_id),
  INDEX idx_pessoas_acao_planos_empresa (empresa_id),
  CONSTRAINT fk_pessoas_acao_planos_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acao_planos_acao FOREIGN KEY (acao_melhoria_id) REFERENCES pessoas_acoes_melhoria(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acao_planos_task FOREIGN KEY (plano_task_id) REFERENCES pdca_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Uma Ação pode indicar vários Treinamentos, mas nunca o mesmo duas vezes.
CREATE TABLE IF NOT EXISTS pessoas_acao_treinamentos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  acao_melhoria_id INT NOT NULL,
  treinamento_id INT NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_acao_treinamento (acao_melhoria_id, treinamento_id),
  INDEX idx_pessoas_acao_treinamentos_empresa (empresa_id),
  INDEX idx_pessoas_acao_treinamentos_treinamento (treinamento_id),
  CONSTRAINT fk_pessoas_acao_trein_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acao_trein_acao FOREIGN KEY (acao_melhoria_id) REFERENCES pessoas_acoes_melhoria(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_acao_trein_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Demanda de capacitação originada no Pilar de Pessoas (sem treinamento
-- adequado ainda). status: pendente | atendida | cancelada. Ao ser atendida,
-- guarda o treinamento que a atendeu (histórico preservado, nunca apagada).
CREATE TABLE IF NOT EXISTS pessoas_necessidades_treinamento (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  acao_melhoria_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  prioridade VARCHAR(20) NOT NULL DEFAULT 'media',
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  treinamento_id INT NULL,
  atendida_em DATETIME NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pessoas_necessidades_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_necessidades_acao (acao_melhoria_id),
  INDEX idx_pessoas_necessidades_status (status),
  CONSTRAINT fk_pessoas_necessidades_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_necessidades_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_necessidades_acao FOREIGN KEY (acao_melhoria_id) REFERENCES pessoas_acoes_melhoria(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_necessidades_treinamento FOREIGN KEY (treinamento_id) REFERENCES treinamentos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pilar de Pessoas, Sprint 04: PDI (Plano de Desenvolvimento Individual).
-- Camada organizadora sobre GAPs/Ações já existentes: só relacionamentos
-- estruturais, nada é copiado. Nenhuma tabela anterior é alterada.

-- Regra "no máximo 1 PDI ativo por colaborador" garantida pelo BANCO sem
-- trigger: coluna gerada STORED (valor = colaborador_id só quando status =
-- 'ativo', senão NULL) com UNIQUE - múltiplos NULL (rascunho/concluído/
-- cancelado) não colidem. Compatível com MySQL 5.7+/8 e MariaDB 10.2+.
CREATE TABLE IF NOT EXISTS pessoas_pdis (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  data_inicio DATE NULL,
  data_fim_prevista DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
  observacoes_conclusao VARCHAR(2000) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluido_em DATETIME NULL,
  ativo_colaborador_key INT GENERATED ALWAYS AS (IF(status = 'ativo', colaborador_id, NULL)) STORED,
  UNIQUE KEY uq_pessoas_pdi_ativo_colaborador (ativo_colaborador_key),
  INDEX idx_pessoas_pdis_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_pdis_empresa_status (empresa_id, status),
  CONSTRAINT fk_pessoas_pdis_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdis_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_objetivos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pdi_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  criterio_sucesso VARCHAR(1000) NULL,
  prazo DATE NULL,
  ordem INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluido_em DATETIME NULL,
  INDEX idx_pessoas_pdi_objetivos_pdi_status (pdi_id, status),
  INDEX idx_pessoas_pdi_objetivos_status_prazo (status, prazo),
  CONSTRAINT fk_pessoas_pdi_objetivos_pdi FOREIGN KEY (pdi_id) REFERENCES pessoas_pdis(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_gaps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pdi_id INT NOT NULL,
  gap_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_pdi_gap (pdi_id, gap_id),
  INDEX idx_pessoas_pdi_gaps_gap (gap_id),
  CONSTRAINT fk_pessoas_pdi_gaps_pdi FOREIGN KEY (pdi_id) REFERENCES pessoas_pdis(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdi_gaps_gap FOREIGN KEY (gap_id) REFERENCES pessoas_gaps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_objetivo_acoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  objetivo_id INT NOT NULL,
  acao_melhoria_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_pdi_objetivo_acao (objetivo_id, acao_melhoria_id),
  INDEX idx_pessoas_pdi_objetivo_acoes_acao (acao_melhoria_id),
  CONSTRAINT fk_pessoas_pdi_objetivo_acoes_objetivo FOREIGN KEY (objetivo_id) REFERENCES pessoas_pdi_objetivos(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdi_objetivo_acoes_acao FOREIGN KEY (acao_melhoria_id) REFERENCES pessoas_acoes_melhoria(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pilar de Pessoas, Sprint 04: PDI (Plano de Desenvolvimento Individual).
-- Camada organizadora sobre GAPs/Ações já existentes: só relacionamentos
-- estruturais, nada é copiado. Nenhuma tabela anterior é alterada.

-- Regra "no máximo 1 PDI ativo por colaborador" garantida pelo BANCO sem
-- trigger: coluna gerada VIRTUAL (valor = colaborador_id só quando status =
-- 'ativo', senão NULL) com UNIQUE - múltiplos NULL (rascunho/concluído/
-- cancelado) não colidem. VIRTUAL (não STORED) porque o MySQL proíbe FK com CASCADE na coluna-base de uma coluna STORED; índice UNIQUE em coluna virtual é suportado (MySQL 5.7+/8 e MariaDB 10.2+).
CREATE TABLE IF NOT EXISTS pessoas_pdis (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  colaborador_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  data_inicio DATE NULL,
  data_fim_prevista DATE NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'rascunho',
  observacoes_conclusao VARCHAR(2000) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluido_em DATETIME NULL,
  ativo_colaborador_key INT GENERATED ALWAYS AS (IF(status = 'ativo', colaborador_id, NULL)) VIRTUAL,
  UNIQUE KEY uq_pessoas_pdi_ativo_colaborador (ativo_colaborador_key),
  INDEX idx_pessoas_pdis_empresa_colaborador (empresa_id, colaborador_id),
  INDEX idx_pessoas_pdis_empresa_status (empresa_id, status),
  CONSTRAINT fk_pessoas_pdis_empresa FOREIGN KEY (empresa_id) REFERENCES clientes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdis_colaborador FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_objetivos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pdi_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  descricao VARCHAR(2000) NULL,
  criterio_sucesso VARCHAR(1000) NULL,
  prazo DATE NULL,
  ordem INT NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  concluido_em DATETIME NULL,
  INDEX idx_pessoas_pdi_objetivos_pdi_status (pdi_id, status),
  INDEX idx_pessoas_pdi_objetivos_status_prazo (status, prazo),
  CONSTRAINT fk_pessoas_pdi_objetivos_pdi FOREIGN KEY (pdi_id) REFERENCES pessoas_pdis(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_gaps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pdi_id INT NOT NULL,
  gap_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_pdi_gap (pdi_id, gap_id),
  INDEX idx_pessoas_pdi_gaps_gap (gap_id),
  CONSTRAINT fk_pessoas_pdi_gaps_pdi FOREIGN KEY (pdi_id) REFERENCES pessoas_pdis(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdi_gaps_gap FOREIGN KEY (gap_id) REFERENCES pessoas_gaps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pessoas_pdi_objetivo_acoes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  objetivo_id INT NOT NULL,
  acao_melhoria_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pessoas_pdi_objetivo_acao (objetivo_id, acao_melhoria_id),
  INDEX idx_pessoas_pdi_objetivo_acoes_acao (acao_melhoria_id),
  CONSTRAINT fk_pessoas_pdi_objetivo_acoes_objetivo FOREIGN KEY (objetivo_id) REFERENCES pessoas_pdi_objetivos(id) ON DELETE CASCADE,
  CONSTRAINT fk_pessoas_pdi_objetivo_acoes_acao FOREIGN KEY (acao_melhoria_id) REFERENCES pessoas_acoes_melhoria(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
