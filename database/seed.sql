-- Projeto Echad — Seed inicial (MariaDB 11.8)
-- Senha do Admin (admin@echad.local): Echad@2026

SET NAMES utf8mb4;

SET @tenant_id = UUID();
SET @dept_ti_id = UUID();
SET @dept_rh_id = UUID();
SET @dept_fin_id = UUID();
SET @admin_id = UUID();
SET @workspace_id = UUID();
SET @board_id = UUID();

INSERT INTO tenants (id, name, slug, active)
VALUES (@tenant_id, 'Empresa Matriz', 'empresa-matriz', 1);

INSERT INTO departments (id, tenant_id, name, cost_center_code, budget_limit) VALUES
    (@dept_ti_id, @tenant_id, 'Tecnologia', 'CC-TI-001', 150000.00),
    (@dept_rh_id, @tenant_id, 'RH', 'CC-RH-002', 80000.00),
    (@dept_fin_id, @tenant_id, 'Financeiro', 'CC-FIN-003', 100000.00);

INSERT INTO users (id, tenant_id, name, email, password_hash, role_code, active)
VALUES (
    @admin_id,
    @tenant_id,
    'Administrador Echad',
    'admin@echad.local',
    '$2y$12$Q8zW5nK3vL9mP2xR7tY4uOeJ6hF1bC8dA3sG5kM9pQ2vX4zB7nL1C',
    'ADMIN',
    1
);

INSERT INTO workspaces (id, tenant_id, name, description, module_scope)
VALUES (
    @workspace_id,
    @tenant_id,
    'Workspace Principal',
    'Espaço inicial unificado da Empresa Matriz',
    'geral'
);

INSERT INTO boards (id, tenant_id, workspace_id, name, board_type)
VALUES (
    @board_id,
    @tenant_id,
    @workspace_id,
    'Quadro de Exemplo — Operações',
    'kanban'
);
