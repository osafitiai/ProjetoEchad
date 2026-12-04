SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Núcleo Organizacional & RH
CREATE TABLE IF NOT EXISTS departments (
  id CHAR(36) PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  cost_center_code VARCHAR(50),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employees (
  id CHAR(36) PRIMARY KEY,
  department_id CHAR(36),
  full_name VARCHAR(150) NOT NULL,
  role_title VARCHAR(100) NOT NULL,
  email VARCHAR(150) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  access_level ENUM('admin', 'gestor', 'colaborador', 'financeiro', 'rh') DEFAULT 'colaborador',
  hire_date DATE,
  status ENUM('ativo', 'ferias', 'afastado', 'desligado') DEFAULT 'ativo',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_emp_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Planejamento & Tarefas (Estilo Monday)
CREATE TABLE IF NOT EXISTS workspaces (
  id CHAR(36) PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  module_type ENUM('geral', 'rh', 'planejamento', 'financeiro') DEFAULT 'geral',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tasks (
  id CHAR(36) PRIMARY KEY,
  workspace_id CHAR(36) NOT NULL,
  department_id CHAR(36),
  assignee_id CHAR(36),
  title VARCHAR(200) NOT NULL,
  description TEXT,
  status ENUM('pendente', 'em_andamento', 'revisao', 'concluido', 'bloqueado') DEFAULT 'pendente',
  priority ENUM('baixa', 'media', 'alta', 'urgente') DEFAULT 'media',
  due_date DATE,
  estimated_budget DECIMAL(12,2) DEFAULT 0.00,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_task_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_task_emp FOREIGN KEY (assignee_id) REFERENCES employees(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Documentação & Quadros Visuais (Estilo Notion + Miro)
CREATE TABLE IF NOT EXISTS documents (
  id CHAR(36) PRIMARY KEY,
  workspace_id CHAR(36) NOT NULL,
  author_id CHAR(36),
  title VARCHAR(200) NOT NULL,
  doc_type ENUM('documento', 'quadro_visual') NOT NULL,
  content_json JSON NOT NULL,
  version INT DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_doc_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_doc_author FOREIGN KEY (author_id) REFERENCES employees(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Financeiro Integrado (Custos, Orçamentos e Lançamentos)
CREATE TABLE IF NOT EXISTS financial_entries (
  id CHAR(36) PRIMARY KEY,
  department_id CHAR(36),
  task_id CHAR(36),
  entry_type ENUM('receita', 'despesa', 'orcamento') NOT NULL,
  description VARCHAR(255) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('previsto', 'pago', 'atrasado', 'cancelado') DEFAULT 'previsto',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_fin_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_fin_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
