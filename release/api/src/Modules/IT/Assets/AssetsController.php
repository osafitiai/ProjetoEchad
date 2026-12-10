<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Assets;

use Echad\Core\Database;
use PDO;
use Throwable;

final class AssetsController
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection();
    }

    public function summary(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $companyId = !empty($_GET['company_id']) ? (string) $_GET['company_id'] : null;

        $where = 'WHERE tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];
        if ($companyId !== null) {
            $where .= ' AND company_id = :company_id';
            $params['company_id'] = $companyId;
        }

        $statusStmt = $this->pdo->prepare(
            "SELECT status, COUNT(*) AS total FROM it_assets {$where} GROUP BY status"
        );
        $statusStmt->execute($params);

        $catStmt = $this->pdo->prepare(
            "SELECT category, COUNT(*) AS total FROM it_assets {$where} GROUP BY category"
        );
        $catStmt->execute($params);

        $warrantyStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM it_assets {$where}
             AND warranty_until IS NOT NULL
             AND warranty_until BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)"
        );
        $warrantyStmt->execute($params);

        echo json_encode([
            'ok' => true,
            'data' => [
                'by_status' => $statusStmt->fetchAll(),
                'by_category' => $catStmt->fetchAll(),
                'warranty_expiring_60d' => (int) $warrantyStmt->fetchColumn(),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function list(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $sql = 'SELECT a.*, c.trade_name AS company_name, c.cnpj AS company_cnpj,
                       d.name AS department_name, e.full_name AS employee_name, e.role_title AS employee_role
                FROM it_assets a
                INNER JOIN companies c ON c.id = a.company_id AND c.tenant_id = a.tenant_id
                LEFT JOIN departments d ON d.id = a.department_id AND d.tenant_id = a.tenant_id
                LEFT JOIN employees e ON e.id = a.assigned_employee_id AND e.tenant_id = a.tenant_id
                WHERE a.tenant_id = :tenant_id';

        $params = ['tenant_id' => $tenantId];

        if (!empty($_GET['company_id'])) {
            $sql .= ' AND a.company_id = :company_id';
            $params['company_id'] = (string) $_GET['company_id'];
        }
        if (!empty($_GET['department_id'])) {
            $sql .= ' AND a.department_id = :department_id';
            $params['department_id'] = (string) $_GET['department_id'];
        }
        if (!empty($_GET['status'])) {
            $sql .= ' AND a.status = :status';
            $params['status'] = (string) $_GET['status'];
        }
        if (!empty($_GET['category'])) {
            $sql .= ' AND a.category = :category';
            $params['category'] = (string) $_GET['category'];
        }
        if (!empty($_GET['q'])) {
            $like = '%' . trim((string) $_GET['q']) . '%';
            $sql .= ' AND (a.asset_tag LIKE :q1 OR a.model LIKE :q2 OR a.serial_number LIKE :q3 OR e.full_name LIKE :q4)';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $sql .= ' ORDER BY a.created_at DESC LIMIT 200';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function create(array $authUser): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $companyId = trim((string) ($body['company_id'] ?? ''));
        $assetTag = trim((string) ($body['asset_tag'] ?? ''));
        $category = AssetCategory::tryFrom((string) ($body['category'] ?? ''));
        $manufacturer = trim((string) ($body['manufacturer'] ?? ''));
        $model = trim((string) ($body['model'] ?? ''));
        $serial = trim((string) ($body['serial_number'] ?? ''));

        if ($companyId === '' || $assetTag === '' || $category === null || $manufacturer === '' || $model === '' || $serial === '') {
            $this->jsonError(422, 'Empresa, patrimônio, categoria, fabricante, modelo e número de série são obrigatórios.');
            return;
        }

        $assignedEmployeeId = $this->nullable($body['assigned_employee_id'] ?? null);
        $statusInput = (string) ($body['status'] ?? ($assignedEmployeeId ? AssetStatus::EM_USO->value : AssetStatus::DISPONIVEL->value));
        $status = AssetStatus::tryFrom($statusInput) ?? AssetStatus::DISPONIVEL;

        $specsJson = null;
        if (isset($body['specs_json']) && $body['specs_json'] !== '') {
            $specsJson = is_string($body['specs_json'])
                ? $body['specs_json']
                : (string) json_encode($body['specs_json'], JSON_UNESCAPED_UNICODE);
            if (!json_validate($specsJson)) {
                $this->jsonError(422, 'specs_json inválido.');
                return;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO it_assets (
                    tenant_id, company_id, department_id, assigned_employee_id,
                    asset_tag, category, manufacturer, model, serial_number,
                    acquisition_date, acquisition_value, warranty_until, status, location, specs_json
                 ) VALUES (
                    :tenant_id, :company_id, :department_id, :assigned_employee_id,
                    :asset_tag, :category, :manufacturer, :model, :serial_number,
                    :acquisition_date, :acquisition_value, :warranty_until, :status, :location, :specs_json
                 )
                 RETURNING id'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'department_id' => $this->nullable($body['department_id'] ?? null),
                'assigned_employee_id' => $assignedEmployeeId,
                'asset_tag' => $assetTag,
                'category' => $category->value,
                'manufacturer' => $manufacturer,
                'model' => $model,
                'serial_number' => $serial,
                'acquisition_date' => $this->nullable($body['acquisition_date'] ?? null),
                'acquisition_value' => (float) ($body['acquisition_value'] ?? 0),
                'warranty_until' => $this->nullable($body['warranty_until'] ?? null),
                'status' => $status->value,
                'location' => $this->nullable($body['location'] ?? null),
                'specs_json' => $specsJson,
            ]);
            $assetId = (string) $stmt->fetchColumn();

            if ($assignedEmployeeId !== null) {
                $movStmt = $this->pdo->prepare(
                    "INSERT INTO it_asset_movements (
                        tenant_id, asset_id, to_employee_id, to_location, movement_type, notes, performed_by_user_id
                     ) VALUES (
                        :tenant_id, :asset_id, :to_employee_id, :to_location, 'entrega', 'Alocação inicial no cadastro', :user_id
                     )"
                );
                $movStmt->execute([
                    'tenant_id' => $tenantId,
                    'asset_id' => $assetId,
                    'to_employee_id' => $assignedEmployeeId,
                    'to_location' => $this->nullable($body['location'] ?? null),
                    'user_id' => $userId,
                ]);
            }

            $this->pdo->commit();
            http_response_code(201);
            echo json_encode(['ok' => true, 'data' => ['id' => $assetId]], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function update(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $body = $this->readJsonBody();

        $stmt = $this->pdo->prepare(
            'UPDATE it_assets
             SET department_id = :department_id,
                 manufacturer = :manufacturer,
                 model = :model,
                 serial_number = :serial_number,
                 acquisition_date = :acquisition_date,
                 acquisition_value = :acquisition_value,
                 warranty_until = :warranty_until,
                 location = :location
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'department_id' => $this->nullable($body['department_id'] ?? null),
            'manufacturer' => trim((string) ($body['manufacturer'] ?? '')),
            'model' => trim((string) ($body['model'] ?? '')),
            'serial_number' => trim((string) ($body['serial_number'] ?? '')),
            'acquisition_date' => $this->nullable($body['acquisition_date'] ?? null),
            'acquisition_value' => (float) ($body['acquisition_value'] ?? 0),
            'warranty_until' => $this->nullable($body['warranty_until'] ?? null),
            'location' => $this->nullable($body['location'] ?? null),
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    public function move(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');
        $body = $this->readJsonBody();

        $movementType = MovementType::tryFrom((string) ($body['movement_type'] ?? ''));
        if ($movementType === null) {
            $this->jsonError(422, 'Tipo de movimentação inválido.');
            return;
        }

        $assetStmt = $this->pdo->prepare('SELECT * FROM it_assets WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
        $assetStmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $asset = $assetStmt->fetch();
        if (!$asset) {
            $this->jsonError(404, 'Ativo não encontrado.');
            return;
        }

        $toEmployeeId = $this->nullable($body['to_employee_id'] ?? null);
        $toDepartmentId = $this->nullable($body['department_id'] ?? $asset['department_id']);
        $toLocation = $this->nullable($body['to_location'] ?? $asset['location']);

        $newStatus = match ($movementType) {
            MovementType::ENTREGA, MovementType::TRANSFERENCIA => AssetStatus::EM_USO->value,
            MovementType::DEVOLUCAO => AssetStatus::DISPONIVEL->value,
            MovementType::MANUTENCAO => AssetStatus::MANUTENCAO->value,
            MovementType::BAIXA => AssetStatus::BAIXADO->value,
        };

        if ($movementType === MovementType::DEVOLUCAO || $movementType === MovementType::BAIXA) {
            $toEmployeeId = null;
        }

        $this->pdo->beginTransaction();
        try {
            $upd = $this->pdo->prepare(
                'UPDATE it_assets
                 SET assigned_employee_id = :emp, department_id = :dept, location = :loc, status = :status
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $upd->execute([
                'emp' => $toEmployeeId,
                'dept' => $toDepartmentId,
                'loc' => $toLocation,
                'status' => $newStatus,
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);

            $mov = $this->pdo->prepare(
                'INSERT INTO it_asset_movements (
                    tenant_id, asset_id, from_employee_id, to_employee_id,
                    from_location, to_location, movement_type, notes, performed_by_user_id
                 ) VALUES (
                    :tenant_id, :asset_id, :from_emp, :to_emp,
                    :from_loc, :to_loc, :type, :notes, :user_id
                 )
                 RETURNING id'
            );
            $mov->execute([
                'tenant_id' => $tenantId,
                'asset_id' => $id,
                'from_emp' => $asset['assigned_employee_id'],
                'to_emp' => $toEmployeeId,
                'from_loc' => $asset['location'],
                'to_loc' => $toLocation,
                'type' => $movementType->value,
                'notes' => $this->nullable($body['notes'] ?? null),
                'user_id' => $userId,
            ]);

            $this->pdo->commit();
            echo json_encode(['ok' => true, 'data' => ['movement_id' => (string) $mov->fetchColumn()]], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function history(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'SELECT m.*,
                    ef.full_name AS from_employee_name,
                    et.full_name AS to_employee_name,
                    u.name AS performed_by_name
             FROM it_asset_movements m
             LEFT JOIN employees ef ON ef.id = m.from_employee_id AND ef.tenant_id = m.tenant_id
             LEFT JOIN employees et ON et.id = m.to_employee_id AND et.tenant_id = m.tenant_id
             LEFT JOIN users u ON u.id = m.performed_by_user_id AND u.tenant_id = m.tenant_id
             WHERE m.tenant_id = :tenant_id AND m.asset_id = :asset_id
             ORDER BY m.created_at DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'asset_id' => $id]);

        echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
    }

    public function generateTerm(array $authUser, string $id): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $userId = (string) ($authUser['sub'] ?? '');

        $stmt = $this->pdo->prepare(
            'SELECT a.*, c.legal_name, c.trade_name, c.cnpj,
                    e.full_name AS employee_name, e.role_title AS employee_role
             FROM it_assets a
             INNER JOIN companies c ON c.id = a.company_id AND c.tenant_id = a.tenant_id
             LEFT JOIN employees e ON e.id = a.assigned_employee_id AND e.tenant_id = a.tenant_id
             WHERE a.id = :id AND a.tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $asset = $stmt->fetch();

        if (!$asset) {
            $this->jsonError(404, 'Ativo não encontrado.');
            return;
        }

        $termText = sprintf(
            "TERMO DE RESPONSABILIDADE E GUARDA DE EQUIPAMENTO\n\n" .
            "Empresa: %s (CNPJ: %s)\n" .
            "Colaborador: %s (%s)\n" .
            "Patrimônio: %s | Equipamento: %s %s | Série: %s | Valor: R$ %s\n\n" .
            "Cláusula 1 (Guarda): O colaborador compromete-se a zelar pela integridade física e lógica do equipamento.\n" .
            "Cláusula 2 (LGPD e Segurança): É proibido compartilhar credenciais ou armazenar dados corporativos em dispositivos pessoais não autorizados.\n" .
            "Cláusula 3 (Devolução): O equipamento deverá ser devolvido imediatamente em caso de desligamento ou solicitação da TI.",
            $asset['legal_name'],
            $asset['cnpj'],
            $asset['employee_name'] ?? 'Não atribuído',
            $asset['employee_role'] ?? '—',
            $asset['asset_tag'],
            $asset['manufacturer'],
            $asset['model'],
            $asset['serial_number'],
            number_format((float) $asset['acquisition_value'], 2, ',', '.')
        );

        $wsStmt = $this->pdo->prepare('SELECT id FROM workspaces WHERE tenant_id = :tenant_id ORDER BY created_at ASC LIMIT 1');
        $wsStmt->execute(['tenant_id' => $tenantId]);
        $workspaceId = (string) $wsStmt->fetchColumn();

        $docId = null;
        if ($workspaceId !== '') {
            $contentJson = json_encode([
                'type' => 'doc',
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $termText]]]],
            ], JSON_UNESCAPED_UNICODE);

            $docStmt = $this->pdo->prepare(
                "INSERT INTO documents (tenant_id, workspace_id, author_id, title, doc_type, content_json)
                 VALUES (:tenant_id, :workspace_id, :author_id, :title, 'documento', :content_json)
                 RETURNING id"
            );
            $docStmt->execute([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'author_id' => $userId,
                'title' => 'Termo de Responsabilidade — ' . $asset['asset_tag'],
                'content_json' => $contentJson,
            ]);
            $docId = (string) $docStmt->fetchColumn();

            $updMov = $this->pdo->prepare(
                'UPDATE it_asset_movements SET term_document_id = :doc_id
                 WHERE asset_id = :asset_id AND tenant_id = :tenant_id
                 ORDER BY created_at DESC LIMIT 1'
            );
            $updMov->execute(['doc_id' => $docId, 'asset_id' => $id, 'tenant_id' => $tenantId]);
        }

        echo json_encode([
            'ok' => true,
            'data' => [
                'document_id' => $docId,
                'term_text' => $termText,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    public function confirmSignature(array $authUser, string $movementId): void
    {
        $tenantId = (string) ($authUser['tenant_id'] ?? '');
        $stmt = $this->pdo->prepare(
            'UPDATE it_asset_movements
             SET term_signed = 1, term_signed_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute(['id' => $movementId, 'tenant_id' => $tenantId]);

        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function nullable(mixed $value): ?string
    {
        if ($value === null) return null;
        $str = trim((string) $value);
        return $str === '' ? null : $str;
    }

    private function jsonError(int $status, string $message): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    }
}
